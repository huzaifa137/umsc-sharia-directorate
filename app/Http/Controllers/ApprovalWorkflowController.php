<?php

namespace App\Http\Controllers;

use App\Models\Approval\ApprovalReason;
use App\Models\Approval\ApprovalRequest;
use App\Models\Approval\ApprovalWorkflow;
use App\Models\Approval\ApprovalWorkflowVersion;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ConditionEvaluator;
use App\Services\Approvals\ModuleRegistry;
use App\Services\Approvals\WorkflowManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The Workflow Designer. Everything here needs approvals.manage. */
class ApprovalWorkflowController extends Controller
{
    public function __construct(private WorkflowManager $manager, private ModuleRegistry $modules)
    {
    }

    public function index()
    {
        $workflows = ApprovalWorkflow::with(['currentVersion.steps.role', 'draft'])->get()->keyBy('module');
        $cards = [];

        foreach ($this->modules->all() as $key => $cfg) {
            $wf = $workflows[$key] ?? null;
            $steps = $wf?->currentVersion?->steps ?? collect();
            $cards[] = [
                'module' => $key, 'label' => $cfg['label'], 'icon' => $cfg['icon'], 'exists' => (bool) $wf,
                'active' => (bool) $wf?->is_active, 'version' => $wf?->currentVersion?->version, 'has_draft' => (bool) $wf?->draft,
                'steps' => $steps->map(fn ($s) => ['name' => $s->name, 'who' => $this->manager->approverLabel($s), 'quorum' => $s->required_approvals])->values()->all(),
                'in_flight' => $wf ? ApprovalRequest::where('workflow_id', $wf->id)->open()->count() : 0,
                'updated' => $wf?->updated_at?->diffForHumans(),
            ];
        }

        return view('approvals.workflows.index', [
            'cards' => $cards,
            'reasons' => ApprovalReason::orderBy('type')->orderBy('sort')->get()->groupBy('type'),
        ]);
    }

    public function designer(string $module)
    {
        abort_unless($this->modules->has($module), 404);
        $wf = ApprovalWorkflow::with(['currentVersion', 'draft'])->where('module', $module)->firstOrFail();
        $version = $wf->draft ?? $wf->currentVersion;
        $version->load('steps');

        $history = $wf->versions()->where('status', '!=', 'draft')->with('publisher')->get();
        $older = null;
        $history = $history->reverse()->map(function ($v) use (&$older) {
            $diff = $this->manager->diff($older, $v);
            $older = $v;

            return ['version' => $v->version, 'status' => $v->status, 'note' => $v->change_note, 'by' => $v->publisher?->full_name, 'at' => $v->published_at?->format('d M Y, H:i'), 'changes' => $diff];
        })->reverse()->values();

        return view('approvals.workflows.designer', [
            'wf' => $wf,
            'module' => $module,
            'moduleLabel' => $this->modules->label($module),
            'live' => $wf->currentVersion,
            'isDraft' => $version->isDraft(),
            'state' => [
                'settings' => $version->allSettings(),
                'steps' => $version->steps->map(fn ($s) => [
                    'step_key' => $s->step_key, 'name' => $s->name, 'description' => $s->description, 'approver_type' => $s->approver_type,
                    'role_id' => $s->role_id, 'user_id' => $s->user_id, 'user_name' => $s->user?->full_name, 'scope' => $s->scope,
                    'required_approvals' => $s->required_approvals, 'sla_hours' => $s->sla_hours, 'escalate_to_role_id' => $s->escalate_to_role_id,
                    'can_return' => $s->can_return, 'can_reject' => $s->can_reject, 'require_comment' => $s->require_comment,
                    'if_no_approver' => $s->if_no_approver, 'conditions' => $s->conditions ?? [],
                ])->values(),
                'urls' => [
                    'save' => route('approvals.workflows.save', $module), 'publish' => route('approvals.workflows.publish', $module),
                    'discard' => route('approvals.workflows.discard', $module), 'simulate' => route('approvals.workflows.simulate', $module),
                    'users' => route('approvals.workflows.users'), 'toggle' => route('approvals.workflows.toggle', $module),
                    'back' => route('approvals.workflows.index'),
                ],
                'active' => $wf->is_active, 'draft' => $isDraft = $version->isDraft(), 'version' => $version->version, 'live_version' => $wf->currentVersion?->version,
                'in_flight' => ApprovalRequest::where('workflow_id', $wf->id)->where('status', 'in_progress')->count(),
                'module' => $module, 'module_label' => $this->modules->label($module),
            ],
            'roles' => Role::orderByDesc('level')->get(['id', 'name', 'level', 'data_scope', 'color', 'slug']),
            'fields' => $this->modules->conditionFields($module),
            'operators' => ConditionEvaluator::OPERATORS,
            'history' => $history,
            'places' => [
                'regions' => User::whereNotNull('region')->where('region', '!=', '')->distinct()->orderBy('region')->pluck('region'),
                'districts' => User::whereNotNull('district')->where('district', '!=', '')->distinct()->orderBy('district')->pluck('district'),
                'counties' => User::whereNotNull('county')->where('county', '!=', '')->distinct()->orderBy('county')->pluck('county'),
            ],
        ]);
    }

    public function save(Request $http, string $module): JsonResponse
    {
        $wf = $this->workflow($module);
        $http->validate(['steps' => 'required|array', 'settings' => 'array']);

        $draft = $this->manager->draftFor($wf, AccessControl::user()->id);
        $result = $this->manager->saveDraft($draft, (array) $http->input('settings', []), (array) $http->input('steps', []));

        if ($result['errors']) {
            return response()->json(['success' => false, 'message' => $result['errors'][0], 'errors' => $result['errors']], 422);
        }

        return response()->json(['success' => true, 'message' => 'Draft saved.', 'warnings' => $result['warnings'], 'version' => $draft->version]);
    }

    public function discard(string $module): JsonResponse
    {
        $this->manager->discardDraft($this->workflow($module));

        return response()->json(['success' => true, 'message' => 'Draft discarded.']);
    }

    public function publish(Request $http, string $module): JsonResponse
    {
        $wf = $this->workflow($module);
        $draft = $wf->versions()->where('status', 'draft')->first();
        if (!$draft) {
            return response()->json(['success' => false, 'message' => 'There is no draft to publish. Make a change first.'], 422);
        }

        try {
            $res = $this->manager->publish($draft, AccessControl::user(), $http->input('note'), $http->boolean('reroute'));
        } catch (ApprovalException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        Helper::auditTrail('approvals.workflow_published', 'approval_workflow', (int) $wf->id, 'success', null, ['module' => $module, 'version' => $res['version']], $http->input('note'));

        return response()->json(['success' => true, 'message' => "Version {$res['version']} is live." . ($res['rerouted'] ? " {$res['rerouted']} case(s) moved onto it." : '') . ($res['failed'] ? " {$res['failed']} could not be moved." : '')] + $res);
    }

    public function toggle(Request $http, string $module): JsonResponse
    {
        $wf = $this->workflow($module);
        $wf->update(['is_active' => $http->boolean('active'), 'updated_by' => AccessControl::user()->id]);
        Helper::auditTrail('approvals.workflow_toggled', 'approval_workflow', (int) $wf->id, 'success', null, ['active' => $wf->is_active], $module);

        return response()->json(['success' => true, 'active' => $wf->is_active, 'message' => $wf->is_active ? 'Approval workflow is ON.' : 'Approval workflow is OFF. Records are decided directly again.']);
    }

    public function simulate(Request $http, string $module): JsonResponse
    {
        $wf = $this->workflow($module);

        // Simulate the chain exactly as it is in the editor, without saving.
        $result = $this->manager->validate($module, (array) $http->input('steps', []), (array) $http->input('settings', []));
        if ($result['errors']) {
            return response()->json(['success' => false, 'message' => $result['errors'][0]], 422);
        }

        $temp = new ApprovalWorkflowVersion(['workflow_id' => $wf->id, 'version' => 0, 'status' => 'draft', 'settings' => $result['settings']]);
        $temp->setRelation('workflow', $wf);
        $roles = Role::all()->keyBy('id');
        $steps = collect($result['steps'])->values()->map(function ($s, $i) use ($roles) {
            $step = new \App\Models\Approval\ApprovalWorkflowStep($s + ['position' => $i + 1]);
            $step->id = 100000 + $i;
            $step->setRelation('role', $roles->get($s['role_id']));

            return $step;
        });

        $rows = $this->manager->simulate($temp, $http->only(['officer_region', 'officer_district', 'officer_county', 'submitter_role_id', 'fields']), $steps);

        return response()->json(['success' => true, 'rows' => $rows]);
    }

    public function users(Request $http): JsonResponse
    {
        $q = trim((string) $http->input('q', ''));

        return response()->json(User::where('account_status', 10)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('firstname', 'like', "%{$q}%")->orWhere('lastname', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%")))
            ->with('role')->orderBy('firstname')->limit(12)->get()
            ->map(fn ($u) => ['id' => $u->id, 'name' => trim($u->firstname . ' ' . $u->lastname), 'role' => $u->role?->name]));
    }

    /* ---------------- reason codes ---------------- */

    public function saveReason(Request $http): JsonResponse
    {
        $data = $http->validate([
            'id' => 'nullable|integer', 'type' => 'required|in:return,reject,cancel', 'label' => 'required|string|max:160',
            'requires_comment' => 'boolean', 'is_active' => 'boolean',
        ]);

        if (!empty($data['id'])) {
            $reason = ApprovalReason::findOrFail($data['id']);
            $reason->update(['label' => $data['label'], 'requires_comment' => $http->boolean('requires_comment'), 'is_active' => $http->boolean('is_active', true)]);
        } else {
            $code = \Illuminate\Support\Str::slug($data['label'], '_');
            $code = substr($code ?: 'reason', 0, 30);
            $n = 1;
            while (ApprovalReason::where('type', $data['type'])->where('code', $code)->exists()) {
                $code = substr($code, 0, 26) . '_' . (++$n);
            }
            $reason = ApprovalReason::create(['type' => $data['type'], 'code' => $code, 'label' => $data['label'], 'requires_comment' => $http->boolean('requires_comment'), 'is_active' => true, 'sort' => (int) ApprovalReason::where('type', $data['type'])->max('sort') + 10]);
        }

        return response()->json(['success' => true, 'reason' => $reason]);
    }

    public function deleteReason(ApprovalReason $reason): JsonResponse
    {
        // Past decisions keep the code they used in the ledger, so a reason is only ever switched off.
        $reason->update(['is_active' => false]);

        return response()->json(['success' => true]);
    }

    private function workflow(string $module): ApprovalWorkflow
    {
        abort_unless($this->modules->has($module), 404);

        return ApprovalWorkflow::with('currentVersion')->where('module', $module)->firstOrFail();
    }
}
