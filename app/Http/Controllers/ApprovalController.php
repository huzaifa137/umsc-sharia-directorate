<?php

namespace App\Http\Controllers;

use App\Models\Approval\ApprovalAction;
use App\Models\Approval\ApprovalRequest;
use App\Models\Approval\ApprovalRequestStep;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Approvals\ApprovalAccess;
use App\Services\Approvals\ApprovalEngine;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalPresenter;
use App\Services\Approvals\ApproverResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Inbox, case page, and the one endpoint every approval action goes through. */
class ApprovalController extends Controller
{
    public function __construct(private ApprovalEngine $engine, private ApproverResolver $resolver, private ApprovalPresenter $presenter)
    {
    }

    /* ---------------- inbox ---------------- */

    public function inbox(Request $http)
    {
        $user = AccessControl::user();
        $tab = $http->string('tab', 'mine')->toString();
        $canMonitor = $user->hasPermission('approvals.monitor') || $user->hasPermission('approvals.manage');
        abort_if($tab === 'all' && !$canMonitor, 403);

        $module = $this->engine->modules->has($http->input('module')) ? $http->input('module') : null;
        $q = trim((string) $http->input('q', ''));
        $overdueOnly = $http->boolean('overdue');

        $counts = [
            'mine' => $this->resolver->awaiting($user)->count(),
            'returned' => $this->returnedQuery($user)->count(),
            'lodged' => ApprovalRequest::where('suspended', false)->where('requested_by', $user->id)->open()->count(),
            'decided' => ApprovalAction::where('actor_id', $user->id)->whereIn('action', ['approved', 'rejected', 'returned', 'overridden'])->distinct()->count('request_id'),
            'all' => $canMonitor ? ApprovalAccess::visible($user)->open()->count() : null,
        ];

        $query = match ($tab) {
            'returned' => $this->returnedQuery($user),
            'lodged' => ApprovalRequest::where('suspended', false)->where('requested_by', $user->id),
            'decided' => ApprovalRequest::where('suspended', false)->whereIn('id', ApprovalAction::where('actor_id', $user->id)->whereIn('action', ['approved', 'rejected', 'returned', 'overridden'])->select('request_id')),
            'all' => ApprovalAccess::visible($user),
            default => ApprovalRequest::where('suspended', false)->whereIn('current_step_id', $this->resolver->awaiting($user)->select('approval_request_steps.id')),
        };

        $query->with(['currentStep', 'requester'])
            ->when($module, fn ($w) => $w->where('module', $module))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('reference', 'like', "%{$q}%")->orWhere('subject_reference', 'like', "%{$q}%")->orWhere('subject_title', 'like', "%{$q}%")))
            ->when($overdueOnly, fn ($w) => $w->where('status', 'in_progress')->whereHas('currentStep', fn ($s) => $s->where('due_at', '<', now())))
            ->orderByRaw("FIELD(priority,'urgent','high','normal')")
            ->orderBy($tab === 'mine' ? 'submitted_at' : 'last_action_at', $tab === 'mine' ? 'asc' : 'desc');

        $page = $query->paginate(20)->withQueryString();
        $page->getCollection()->transform(fn (ApprovalRequest $r) => $this->row($r));

        return view('approvals.inbox', [
            'tab' => $tab, 'rows' => $page, 'counts' => $counts, 'module' => $module, 'q' => $q, 'overdue' => $overdueOnly,
            'modules' => $this->engine->modules->all(), 'canMonitor' => $canMonitor,
            'delegations' => \App\Models\Approval\ApprovalDelegation::inEffect()->where('delegate_id', $user->id)->with('delegator')->get(),
        ]);
    }

    private function returnedQuery(User $user)
    {
        return ApprovalRequest::where('suspended', false)->where('status', 'returned')
            ->where(fn ($w) => $w->where('requested_by', $user->id)
                ->orWhere(fn ($x) => $user->hasPermission('approvals.manage')));
    }

    private function row(ApprovalRequest $r): array
    {
        $step = $r->currentStep;

        return [
            'id' => $r->id, 'url' => route('approvals.show', $r), 'reference' => $r->reference, 'subject_reference' => $r->subject_reference,
            'title' => $r->subject_title ?: $r->subject_reference, 'module' => $r->module, 'module_label' => $this->engine->modules->label($r->module),
            'icon' => $this->engine->modules->icon($r->module), 'status' => $r->status, 'status_label' => $r->statusLabel(), 'tone' => $this->presenter->tone($r->status),
            'priority' => $r->priority, 'step' => $step?->name, 'who' => $step ? ($step->role?->name ?? 'Officer') : null,
            'lodged_by' => $r->requester ? trim($r->requester->firstname . ' ' . $r->requester->lastname) : '—',
            'where' => collect([$r->officer_county, $r->officer_district])->filter()->implode(', '),
            'waiting' => $step?->activated_at?->diffForHumans(null, true),
            'due' => $step?->due_at?->isPast() ? 'Overdue ' . $step->due_at->diffForHumans(null, true) : ($step?->due_at ? 'Due ' . $step->due_at->diffForHumans() : null),
            'overdue' => $step?->due_at?->isPast() && $r->status === 'in_progress',
            'no_approver' => (bool) ($step?->no_approver),
            'last' => $r->last_action_at?->diffForHumans(),
            'record_url' => $this->engine->modules->url($r->module, (int) $r->approvable_id),
        ];
    }

    /* ---------------- case ---------------- */

    public function show(ApprovalRequest $approval)
    {
        $user = AccessControl::user();
        abort_unless(ApprovalAccess::canSee($user, $approval), 404);

        return view('approvals.show', [
            'case' => $this->presenter->case($approval, $user),
            'record' => $this->engine->recordOf($approval),
            'moduleIcon' => $this->engine->modules->icon($approval->module),
            'subject' => $approval->subject_title ?: $approval->subject_reference,
        ]);
    }

    /** JSON copy of the case, used by the record page after an action instead of a full reload. */
    public function data(ApprovalRequest $approval): JsonResponse
    {
        $user = AccessControl::user();
        abort_unless(ApprovalAccess::canSee($user, $approval), 404);

        return response()->json($this->presenter->case($approval, $user));
    }

    /* ---------------- act ---------------- */

    public function act(Request $http, ApprovalRequest $approval): JsonResponse
    {
        $user = AccessControl::user();
        abort_unless(ApprovalAccess::canSee($user, $approval), 404);

        $http->validate([
            'action' => 'required|in:approve,return,reject,cancel,resubmit,reassign,comment,override,reopen,priority',
            'comment' => 'nullable|string|max:2000',
            'reason' => 'nullable|string|max:40',
            'target' => 'nullable|string|max:60',
            'user_id' => 'nullable|integer',
            'decision' => 'nullable|in:approve,reject',
            'priority' => 'nullable|in:normal,high,urgent',
            'lock_version' => 'nullable|integer',
        ]);

        $engine = $this->engine->expecting($http->filled('lock_version') ? (int) $http->input('lock_version') : null);
        $comment = $http->input('comment');

        try {
            $result = match ($http->input('action')) {
                'approve' => $engine->approve($approval, $user, $comment),
                'return' => $engine->returnBack($approval, $user, (string) $http->input('target', 'previous'), $comment, $http->input('reason')),
                'reject' => $engine->reject($approval, $user, $http->input('reason'), $comment),
                'cancel' => $engine->cancel($approval, $user, $http->input('reason'), $comment),
                'resubmit' => $engine->resubmit($approval, $user, $comment),
                'reassign' => $engine->reassign($approval, $user, $http->filled('user_id') ? User::with('role')->findOrFail($http->input('user_id')) : null, $comment),
                'comment' => $engine->comment($approval, $user, (string) $comment),
                'override' => $engine->override($approval, $user, (string) $http->input('decision'), $comment),
                'reopen' => $engine->reopen($approval, $user, $comment),
                'priority' => $engine->setPriority($approval, $user, (string) $http->input('priority')),
            };
        } catch (ApprovalException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->httpStatus);
        }

        $messages = [
            'approve' => $result->status === 'approved' ? 'Approved. The record is finalised.' : ($result->status === 'in_progress' ? 'Approved. The case moved on to "' . $result->currentStep?->name . '".' : 'Approved.'),
            'return' => 'Sent back.', 'reject' => 'Rejected.', 'cancel' => 'Cancelled.', 'resubmit' => 'Resubmitted into the approval chain.',
            'reassign' => 'Assignment updated.', 'comment' => 'Comment added.', 'override' => 'Override recorded.', 'reopen' => 'Case reopened.', 'priority' => 'Priority updated.',
        ];

        return response()->json([
            'success' => true,
            'message' => $messages[$http->input('action')],
            'case' => $this->presenter->case($result, $user),
        ]);
    }

    /** Officers a step could be assigned to. */
    public function assignees(Request $http, ApprovalRequest $approval): JsonResponse
    {
        $user = AccessControl::user();
        abort_unless(ApprovalAccess::canSee($user, $approval), 404);

        $q = trim((string) $http->input('q', ''));
        $users = User::with('role')->where('account_status', 10)->where('id', '!=', $approval->requested_by)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('firstname', 'like', "%{$q}%")->orWhere('lastname', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%")))
            ->orderBy('firstname')->limit(40)->get()
            ->filter(fn ($u) => $this->resolver->hasModulePermission($u, $approval->module))
            ->take(15)
            ->map(fn ($u) => ['id' => $u->id, 'name' => trim($u->firstname . ' ' . $u->lastname), 'role' => $u->role?->name, 'where' => collect([$u->county, $u->district, $u->region])->filter()->first()])
            ->values();

        return response()->json($users);
    }

    public function verify(ApprovalRequest $approval): JsonResponse
    {
        abort_unless(ApprovalAccess::canSee(AccessControl::user(), $approval), 404);

        return response()->json($this->engine->verifyChain($approval));
    }

    /* ---------------- monitor ---------------- */

    public function monitor()
    {
        $user = AccessControl::user();
        $base = fn () => ApprovalAccess::visible($user);

        $open = $base()->open();
        $stepQuery = ApprovalRequestStep::query()->where('status', 'active')
            ->whereIn('request_id', $base()->open()->select('approval_requests.id'));

        $byStep = (clone $stepQuery)->select('name', DB::raw('COUNT(*) as total'), DB::raw('SUM(CASE WHEN due_at < NOW() THEN 1 ELSE 0 END) as overdue'), DB::raw('AVG(TIMESTAMPDIFF(HOUR, activated_at, NOW())) as avg_wait'))
            ->groupBy('name')->orderByDesc('total')->get();

        $stats = [
            'open' => (clone $open)->count(),
            'overdue' => (clone $stepQuery)->where('due_at', '<', now())->count(),
            'no_approver' => (clone $stepQuery)->where('no_approver', true)->count(),
            'returned' => $base()->where('status', 'returned')->count(),
            'urgent' => $base()->open()->whereIn('priority', ['high', 'urgent'])->count(),
            'approved_30' => $base()->where('status', 'approved')->where('completed_at', '>=', now()->subDays(30))->count(),
            'rejected_30' => $base()->whereIn('status', ['rejected', 'cancelled'])->where('completed_at', '>=', now()->subDays(30))->count(),
            'avg_hours' => (int) round((float) $base()->where('status', 'approved')->where('completed_at', '>=', now()->subDays(90))->selectRaw('AVG(TIMESTAMPDIFF(HOUR, submitted_at, completed_at)) as h')->value('h')),
        ];

        $byModule = $base()->open()->select('module', DB::raw('COUNT(*) as total'))->groupBy('module')->pluck('total', 'module');
        $byRegion = $base()->open()->select(DB::raw("COALESCE(NULLIF(officer_region,''),'Unassigned') as region"), DB::raw('COUNT(*) as total'))->groupBy('region')->orderByDesc('total')->limit(8)->get();

        $attention = $base()->open()->with(['currentStep'])
            ->where(fn ($w) => $w->whereHas('currentStep', fn ($s) => $s->where('no_approver', true)->orWhere('due_at', '<', now()))->orWhereIn('priority', ['high', 'urgent']))
            ->orderBy('submitted_at')->limit(12)->get()->map(fn ($r) => $this->row($r));

        return view('approvals.monitor', [
            'stats' => $stats, 'byStep' => $byStep, 'byModule' => $byModule, 'byRegion' => $byRegion, 'attention' => $attention,
            'modules' => $this->engine->modules->all(),
        ]);
    }
}
