<?php

namespace App\Services\Approvals;

use App\Models\Approval\ApprovalReason;
use App\Models\Approval\ApprovalRequest;
use App\Models\Approval\ApprovalRequestStep;
use App\Models\Approval\ApprovalWorkflow;
use App\Models\Approval\ApprovalWorkflowStep;
use App\Models\Approval\ApprovalWorkflowVersion;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything the Workflow Designer does: drafts, validation, publishing,
 * re-routing in-flight cases, defaults, and a "who would approve this?" simulator.
 *
 * A published version is never edited. Changing the hierarchy means editing a
 * DRAFT and publishing it as the next version, so every historic request can
 * still say exactly which chain it ran through.
 */
class WorkflowManager
{
    public const MAX_STEPS = 12;
    public const SCOPES = ['auto', 'county', 'district', 'region', 'national'];

    public function __construct(private ModuleRegistry $modules, private ApprovalEngine $engine)
    {
    }

    /* ---------------- install ---------------- */

    /** Create the workflow shell for every module that has none, with the standard chain. */
    public function installDefaults(bool $active = true, ?int $userId = null): array
    {
        $created = [];

        foreach ($this->modules->keys() as $module) {
            if (ApprovalWorkflow::where('module', $module)->exists()) {
                continue;
            }

            DB::transaction(function () use ($module, $active, $userId, &$created) {
                $workflow = ApprovalWorkflow::create([
                    'module' => $module,
                    'name' => $this->modules->label($module) . ' approval',
                    'description' => 'Approval chain for ' . strtolower($this->modules->label($module)) . ' applications.',
                    'is_active' => $active,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);

                $version = $workflow->versions()->create([
                    'version' => 1,
                    'status' => 'published',
                    'change_note' => 'Standard chain installed',
                    'settings' => ApprovalWorkflowVersion::DEFAULT_SETTINGS,
                    'published_at' => now(),
                    'published_by' => $userId,
                    'created_by' => $userId,
                ]);

                $this->replaceSteps($version, $this->defaultChain());
                $workflow->update(['current_version_id' => $version->id]);
                $created[] = $module;
            });
        }

        $this->installReasons();

        return $created;
    }

    /** County Sheikh, then District Khadhi, then Regional Assistant, then the Director for the final decision. */
    public function defaultChain(): array
    {
        $role = fn (string $slug) => Role::where('slug', $slug)->value('id');

        return array_values(array_filter([
            ['name' => 'County Sheikh review', 'role_id' => $role('county_sheikh'), 'sla_hours' => 48, 'escalate_to_role_id' => $role('district_khadhi'),
                'description' => 'First check of the application by the Sheikh of the county where it was lodged.'],
            ['name' => 'District Khadhi verification', 'role_id' => $role('district_khadhi'), 'sla_hours' => 72, 'escalate_to_role_id' => $role('regional_assistant'),
                'description' => 'Verification by the Khadhi of the district.'],
            ['name' => 'Regional Assistant verification', 'role_id' => $role('regional_assistant'), 'sla_hours' => 72, 'escalate_to_role_id' => $role('director'),
                'description' => 'Regional oversight before the file reaches the Director.'],
            ['name' => 'Director for Sharia: final approval', 'role_id' => $role('director'), 'sla_hours' => 96, 'scope' => 'national',
                'description' => 'Final decision. Approving here finalises the record and issues the certificate.'],
        ], fn ($s) => $s['role_id']));
    }

    public function installReasons(): void
    {
        $defaults = [
            'return' => [
                ['incomplete_documents', 'Documents incomplete or unreadable', true], ['id_mismatch', 'Identity details do not match (NIN / name)', true],
                ['missing_witness', 'Witness or guardian details missing', true], ['wrong_details', 'Wrong or inconsistent details', true],
                ['wrong_jurisdiction', 'Lodged under the wrong county / district', true], ['other', 'Other (explain below)', true],
            ],
            'reject' => [
                ['not_eligible', 'Applicant does not meet the requirements', true], ['duplicate', 'Duplicate of an existing record', true],
                ['false_information', 'False or forged information', true], ['sharia_non_compliance', 'Not compliant with Sharia requirements', true],
                ['other', 'Other (explain below)', true],
            ],
            'cancel' => [
                ['withdrawn', 'Withdrawn by the applicant', false], ['entered_in_error', 'Entered in error', false],
                ['duplicate', 'Duplicate entry', false], ['other', 'Other (explain below)', true],
            ],
        ];

        foreach ($defaults as $type => $list) {
            foreach ($list as $i => [$code, $label, $needsComment]) {
                ApprovalReason::firstOrCreate(['type' => $type, 'code' => $code], ['label' => $label, 'requires_comment' => $needsComment, 'sort' => $i * 10]);
            }
        }
    }

    /* ---------------- drafts ---------------- */

    /** The draft being edited, or a fresh copy of the live version. */
    public function draftFor(ApprovalWorkflow $workflow, ?int $userId = null): ApprovalWorkflowVersion
    {
        if ($draft = $workflow->versions()->where('status', 'draft')->first()) {
            return $draft;
        }

        $live = $workflow->currentVersion;

        return DB::transaction(function () use ($workflow, $live, $userId) {
            $draft = $workflow->versions()->create([
                'version' => (int) $workflow->versions()->max('version') + 1,
                'status' => 'draft',
                'settings' => $live?->allSettings() ?? ApprovalWorkflowVersion::DEFAULT_SETTINGS,
                'created_by' => $userId,
            ]);

            if ($live) {
                foreach ($live->steps as $s) {
                    $draft->steps()->create($s->only([
                        'step_key', 'position', 'name', 'description', 'approver_type', 'role_id', 'user_id', 'scope',
                        'required_approvals', 'sla_hours', 'escalate_to_role_id', 'can_return', 'can_reject',
                        'require_comment', 'if_no_approver', 'conditions',
                    ]));
                }
            }

            return $draft;
        });
    }

    public function discardDraft(ApprovalWorkflow $workflow): void
    {
        $workflow->versions()->where('status', 'draft')->get()->each->delete();
    }

    /**
     * Validate and store the whole editor state into a draft.
     * @return array{errors: string[], warnings: string[]}
     */
    public function saveDraft(ApprovalWorkflowVersion $draft, array $settings, array $steps): array
    {
        if (!$draft->isDraft()) {
            throw new ApprovalException('Only a draft can be edited. Published versions are permanent.');
        }

        $result = $this->validate($draft->workflow->module, $steps, $settings);
        if ($result['errors']) {
            return $result;
        }

        DB::transaction(function () use ($draft, $settings, $result) {
            $draft->update(['settings' => $result['settings']]);
            $this->replaceSteps($draft, $result['steps']);
        });

        unset($result['steps'], $result['settings']);

        return $result;
    }

    /** @return array{errors: string[], warnings: string[], steps: array, settings: array} */
    public function validate(string $module, array $steps, array $settings): array
    {
        $errors = [];
        $warnings = [];
        $clean = [];
        $keys = [];

        if (count($steps) < 1) {
            $errors[] = 'Add at least one approval step.';
        }
        if (count($steps) > self::MAX_STEPS) {
            $errors[] = 'A chain can have at most ' . self::MAX_STEPS . ' steps.';
        }

        $roles = Role::whereIn('id', collect($steps)->pluck('role_id')->merge(collect($steps)->pluck('escalate_to_role_id'))->filter()->all())->get()->keyBy('id');
        $users = User::whereIn('id', collect($steps)->pluck('user_id')->filter()->all())->get()->keyBy('id');
        $fields = $this->modules->conditionFields($module);

        foreach (array_values($steps) as $i => $s) {
            $n = $i + 1;
            $name = trim((string) ($s['name'] ?? ''));
            $type = ($s['approver_type'] ?? 'role') === 'user' ? 'user' : 'role';
            $roleId = $type === 'role' ? (int) ($s['role_id'] ?? 0) : null;
            $userId = $type === 'user' ? (int) ($s['user_id'] ?? 0) : null;
            $scope = in_array($s['scope'] ?? 'auto', self::SCOPES, true) ? ($s['scope'] ?? 'auto') : 'auto';
            $required = (int) ($s['required_approvals'] ?? 1);
            $sla = ($s['sla_hours'] ?? '') === '' || $s['sla_hours'] === null ? null : (int) $s['sla_hours'];

            if ($name === '') {
                $errors[] = "Step {$n} needs a name.";
            }
            if ($type === 'role' && !$roleId) {
                $errors[] = "Step {$n} (\"{$name}\") needs a role.";
            } elseif ($type === 'role' && !$roles->has($roleId)) {
                $errors[] = "Step {$n} (\"{$name}\") uses a role that no longer exists.";
            }
            if ($type === 'user' && (!$userId || !$users->has($userId))) {
                $errors[] = "Step {$n} (\"{$name}\") needs a valid officer.";
            }
            if ($required < 1 || $required > 10) {
                $errors[] = "Step {$n}: required approvals must be between 1 and 10.";
            }
            if ($sla !== null && ($sla < 1 || $sla > 24 * 90)) {
                $errors[] = "Step {$n}: the deadline must be between 1 hour and 90 days.";
            }

            $conditions = [];
            foreach ((array) ($s['conditions'] ?? []) as $c) {
                $field = trim((string) ($c['field'] ?? ''));
                $op = $c['op'] ?? 'eq';
                if ($field === '') {
                    continue;
                }
                if (!isset(ConditionEvaluator::OPERATORS[$op])) {
                    $errors[] = "Step {$n}: unknown condition operator.";
                    continue;
                }
                if (!in_array($field, $fields, true)) {
                    $errors[] = "Step {$n}: \"{$field}\" is not a field of " . $this->modules->label($module) . ' records.';
                    continue;
                }
                $conditions[] = ['field' => $field, 'op' => $op, 'value' => in_array($op, ['filled', 'empty'], true) ? null : trim((string) ($c['value'] ?? ''))];
            }

            $role = $roleId ? $roles->get($roleId) : null;
            if ($role && !$role->full_access && !$role->hasPermission($this->modules->permission($module))) {
                $warnings[] = "\"{$role->name}\" does not have the " . $this->modules->permission($module) . " permission, so nobody in that role will be able to act on step {$n} until you grant it in Roles & Privileges.";
            }
            if ($role && $scope === 'auto' && $role->data_scope === 'self') {
                $warnings[] = "Step {$n}: \"{$role->name}\" only sees its own records, so the county of the application is used to find the approver.";
            }

            $key = preg_match('/^[a-z0-9_]{3,40}$/', (string) ($s['step_key'] ?? '')) ? $s['step_key'] : 's_' . Str::lower(Str::random(10));
            if (isset($keys[$key])) {
                $key = 's_' . Str::lower(Str::random(10));
            }
            $keys[$key] = true;

            $clean[] = [
                'step_key' => $key,
                'name' => mb_substr($name, 0, 120),
                'description' => filled($s['description'] ?? null) ? mb_substr(trim($s['description']), 0, 500) : null,
                'approver_type' => $type,
                'role_id' => $roleId ?: null,
                'user_id' => $userId ?: null,
                'scope' => $scope,
                'required_approvals' => max(1, min(10, $required)),
                'sla_hours' => $sla,
                'escalate_to_role_id' => !empty($s['escalate_to_role_id']) && $roles->has((int) $s['escalate_to_role_id']) ? (int) $s['escalate_to_role_id'] : null,
                'can_return' => (bool) ($s['can_return'] ?? true),
                'can_reject' => (bool) ($s['can_reject'] ?? true),
                'require_comment' => (bool) ($s['require_comment'] ?? false),
                'if_no_approver' => ($s['if_no_approver'] ?? 'block') === 'skip' ? 'skip' : 'block',
                'conditions' => $conditions ?: null,
            ];
        }

        $mode = in_array($settings['resubmit_mode'] ?? 'resume', ['resume', 'restart'], true) ? ($settings['resubmit_mode'] ?? 'resume') : 'resume';
        $cleanSettings = [
            'resubmit_mode' => $mode,
            'allow_requester_cancel' => (bool) ($settings['allow_requester_cancel'] ?? true),
            'allow_self_approval' => (bool) ($settings['allow_self_approval'] ?? false),
            'separation_of_duties' => (bool) ($settings['separation_of_duties'] ?? true),
            'auto_skip_lower_levels' => (bool) ($settings['auto_skip_lower_levels'] ?? true),
            'default_sla_hours' => max(0, min(24 * 90, (int) ($settings['default_sla_hours'] ?? 72))),
        ];

        if ($cleanSettings['allow_self_approval']) {
            $warnings[] = 'Self-approval is ON: an officer may approve a record he lodged himself.';
        }
        if (!$cleanSettings['separation_of_duties']) {
            $warnings[] = 'Separation of duties is OFF: one person may sign several steps of the same case.';
        }
        if ($clean && end($clean)['if_no_approver'] === 'skip') {
            $warnings[] = 'The last step is set to "skip when nobody is available", but a final step can never be skipped, so it will wait instead.';
        }

        return ['errors' => $errors, 'warnings' => $warnings, 'steps' => $clean, 'settings' => $cleanSettings];
    }

    private function replaceSteps(ApprovalWorkflowVersion $version, array $steps): void
    {
        $version->steps()->delete();

        foreach (array_values($steps) as $i => $s) {
            $version->steps()->create(array_merge([
                'step_key' => 's_' . Str::lower(Str::random(10)),
                'approver_type' => 'role',
                'scope' => 'auto',
                'required_approvals' => 1,
                'can_return' => true,
                'can_reject' => true,
                'require_comment' => false,
                'if_no_approver' => 'block',
            ], $s, ['position' => $i + 1]));
        }
    }

    /* ---------------- publish ---------------- */

    /**
     * Make the draft the live version.
     * @param bool $reroute also move cases that are in progress onto the new chain (their signatures are kept)
     * @return array{version: int, rerouted: int, failed: int}
     */
    public function publish(ApprovalWorkflowVersion $draft, User $by, ?string $note = null, bool $reroute = false): array
    {
        if (!$draft->isDraft()) {
            throw new ApprovalException('This version is already published.');
        }

        $workflow = $draft->workflow;
        $check = $this->validate($workflow->module, $draft->steps->map->toArray()->all(), $draft->allSettings());
        if ($check['errors']) {
            throw new ApprovalException('Fix these first: ' . implode(' ', $check['errors']));
        }

        DB::transaction(function () use ($draft, $workflow, $by, $note) {
            $workflow->versions()->where('status', 'published')->update(['status' => 'archived']);
            $draft->update(['status' => 'published', 'published_at' => now(), 'published_by' => $by->id, 'change_note' => $note ? mb_substr($note, 0, 250) : null]);
            $workflow->update(['current_version_id' => $draft->id, 'updated_by' => $by->id]);
        });

        $moved = 0;
        $failed = 0;

        if ($reroute) {
            ApprovalRequest::where('workflow_id', $workflow->id)->where('status', 'in_progress')->where('version_id', '!=', $draft->id)
                ->get()->each(function ($r) use ($draft, $by, &$moved, &$failed) {
                    try {
                        $this->engine->reroute($r, $draft, $by, 'Moved to version ' . $draft->version . ' by ' . $by->full_name);
                        $moved++;
                    } catch (\Throwable $e) {
                        report($e);
                        $failed++;
                    }
                });
        }

        return ['version' => $draft->version, 'rerouted' => $moved, 'failed' => $failed];
    }

    /** Human-readable differences between two versions, matched by step_key. */
    public function diff(?ApprovalWorkflowVersion $old, ApprovalWorkflowVersion $new): array
    {
        $old?->loadMissing('steps.role');
        $new->loadMissing('steps.role');
        $before = $old ? $old->steps->keyBy('step_key') : collect();
        $after = $new->steps->keyBy('step_key');
        $out = [];

        foreach ($after as $key => $s) {
            if (!$before->has($key)) {
                $out[] = ['type' => 'added', 'text' => "Added step \"{$s->name}\" (" . $this->approverLabel($s) . ')'];
                continue;
            }
            $b = $before[$key];
            $changes = [];
            foreach (['name' => 'name', 'role_id' => 'approver', 'user_id' => 'approver', 'scope' => 'jurisdiction', 'required_approvals' => 'signatures needed', 'sla_hours' => 'deadline', 'can_return' => 'send-back', 'can_reject' => 'reject', 'if_no_approver' => 'when nobody is available'] as $col => $label) {
                if ($b->{$col} != $s->{$col}) {
                    $changes[$label] = true;
                }
            }
            if (json_encode($b->conditions) !== json_encode($s->conditions)) {
                $changes['conditions'] = true;
            }
            if ($b->position !== $s->position) {
                $changes['order'] = true;
            }
            if ($changes) {
                $out[] = ['type' => 'changed', 'text' => "Changed \"{$s->name}\": " . implode(', ', array_keys($changes))];
            }
        }

        foreach ($before as $key => $s) {
            if (!$after->has($key)) {
                $out[] = ['type' => 'removed', 'text' => "Removed step \"{$s->name}\""];
            }
        }

        if ($old && $old->allSettings() != $new->allSettings()) {
            $out[] = ['type' => 'changed', 'text' => 'Workflow rules changed'];
        }

        return $out;
    }

    public function approverLabel(ApprovalWorkflowStep $s): string
    {
        return $s->approver_type === 'user' ? ($s->user?->full_name ?? 'Officer') : ($s->role?->name ?? 'Role');
    }

    /* ---------------- simulate ---------------- */

    /**
     * "If an officer of role X in district Y lodged a record, who would have to approve it?"
     * Nothing is saved.
     */
    public function simulate(ApprovalWorkflowVersion $version, array $input, $steps = null): array
    {
        $module = $version->workflow->module;
        $class = $this->modules->get($module)['model'];
        $record = new $class();
        foreach (['officer_region', 'officer_district', 'officer_county'] as $col) {
            $record->{$col} = filled($input[$col] ?? null) ? trim($input[$col]) : null;
        }
        foreach ((array) ($input['fields'] ?? []) as $k => $v) {
            $record->{$k} = $v;
        }

        $submitter = !empty($input['submitter_role_id']) ? new User(['firstname' => 'Simulated', 'lastname' => 'officer']) : null;
        $submitter?->setRelation('role', Role::find($input['submitter_role_id']));

        $request = new ApprovalRequest([
            'module' => $module, 'allow_self_approval' => (bool) $version->setting('allow_self_approval'),
            'officer_region' => $record->officer_region, 'officer_district' => $record->officer_district, 'officer_county' => $record->officer_county,
        ]);

        $rows = [];
        foreach ($this->engine->buildChain($record, $version, $submitter, $steps) as $row) {
            $step = new ApprovalRequestStep($row);
            $people = $row['status'] === 'waiting' ? $this->engine->resolver->eligibleUsers($step, $request) : collect();
            $rows[] = [
                'position' => $row['position'], 'name' => $row['name'], 'status' => $row['status'], 'skip_reason' => $row['skip_reason'],
                'scope' => $step->scopeLabel(), 'required' => $row['required_approvals'], 'sla_hours' => $row['sla_hours'],
                'people' => $people->map(fn ($u) => ['name' => $u->full_name, 'role' => $u->role?->name, 'where' => collect([$u->county, $u->district, $u->region])->filter()->first()])->values()->all(),
            ];
        }

        return $rows;
    }
}
