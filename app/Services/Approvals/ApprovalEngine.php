<?php

namespace App\Services\Approvals;

use App\Models\Approval\ApprovalAction;
use App\Models\Approval\ApprovalReason;
use App\Models\Approval\ApprovalRequest;
use App\Models\Approval\ApprovalRequestStep;
use App\Models\Approval\ApprovalWorkflow;
use App\Models\Approval\ApprovalWorkflowVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The approval state machine.
 *
 *   request:  in_progress -> approved | rejected | cancelled
 *             in_progress <-> returned (sent back to the originator)
 *   step:     waiting -> active -> approved | skipped | returned | rejected | cancelled
 *
 * Every public action runs in one transaction on a locked request row, appends
 * to the hash-chained ledger, and only ever touches the application record
 * through ModuleRegistry. Nothing here knows about HTTP or sessions, so the
 * same code serves controllers, console commands and tests.
 */
class ApprovalEngine
{
    /** While true, new records are NOT auto-submitted (bulk import, seeders). */
    public static bool $suspended = false;

    private ?int $expectedVersion = null;

    public function __construct(public ModuleRegistry $modules, public ApproverResolver $resolver)
    {
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public static function withoutSubmission(callable $fn)
    {
        $previous = static::$suspended;
        static::$suspended = true;

        try {
            return $fn();
        } finally {
            static::$suspended = $previous;
        }
    }

    /** Optimistic lock: refuse the next action if the request changed since the page was drawn. */
    public function expecting(?int $lockVersion): static
    {
        $this->expectedVersion = $lockVersion;

        return $this;
    }

    /* ==================================================================
     * Lookups
     * ================================================================== */

    public function workflowFor(string $module): ?ApprovalWorkflow
    {
        return ApprovalWorkflow::with('currentVersion')
            ->where('module', $module)
            ->where('is_active', true)
            ->whereNotNull('current_version_id')
            ->first();
    }

    public function requestFor(Model $record): ?ApprovalRequest
    {
        return ApprovalRequest::where('approvable_type', $record::class)
            ->where('approvable_id', $record->getKey())
            ->first();
    }

    public function recordOf(ApprovalRequest $r): ?Model
    {
        return $this->modules->find($r->module, (int) $r->approvable_id);
    }

    /** Submit a pending record that has no request yet (used for lazy attach and back-fill). */
    public function ensure(Model $record): ?ApprovalRequest
    {
        if ($existing = $this->requestFor($record)) {
            return $existing;
        }

        if (static::$suspended || !$this->modules->moduleOf($record) || !$this->modules->isPending($record)) {
            return null;
        }

        return $this->submit($record);
    }

    /**
     * Bring a record that was ALREADY decided (approved or rejected before the chain existed, or loaded by a
     * seeder) into the approval system as a closed case. Nothing is re-decided and the record is not touched:
     * the case simply exists, shows its outcome, and can be reopened by an administrator like any other.
     */
    public function adopt(Model $record): ?ApprovalRequest
    {
        $module = $this->modules->moduleOf($record);

        if (!$module || ($existing = $this->requestFor($record))) {
            return $existing ?? null;
        }

        $workflow = $this->workflowFor($module);
        $status = strtolower((string) $record->status);
        $outcome = $this->modules->isDone($module, $record) || $status === 'active' ? 'approved' : ($status === 'rejected' ? 'rejected' : null);

        if (!$workflow || !$outcome) {
            return null;
        }

        $version = $workflow->currentVersion;
        $submitter = $record->created_by ? User::with('role')->find($record->created_by) : null;
        $settings = $version->allSettings();
        $decidedAt = $outcome === 'approved' ? ($record->approved_at ?? null) : ($record->rejected_at ?? null);
        $decidedAt = $decidedAt ? Carbon::parse($decidedAt) : now();
        $note = 'Decided before the approval chain was switched on.';

        return DB::transaction(function () use ($record, $module, $workflow, $version, $submitter, $settings, $outcome, $decidedAt, $note) {
            $request = ApprovalRequest::create([
                'reference' => 'TMP-' . Str::random(18),
                'workflow_id' => $workflow->id,
                'version_id' => $version->id,
                'module' => $module,
                'approvable_type' => $record::class,
                'approvable_id' => $record->getKey(),
                'subject_reference' => $record->application_id ?? null,
                'subject_title' => mb_substr($this->modules->title($module, $record), 0, 250),
                'status' => $outcome,
                'priority' => 'normal',
                'cycle' => 1,
                'requested_by' => $submitter?->id,
                'officer_region' => $record->officer_region ?? null,
                'officer_district' => $record->officer_district ?? null,
                'officer_county' => $record->officer_county ?? null,
                'resubmit_mode' => $settings['resubmit_mode'],
                'allow_requester_cancel' => (bool) $settings['allow_requester_cancel'],
                'allow_self_approval' => (bool) $settings['allow_self_approval'],
                'separation_of_duties' => (bool) $settings['separation_of_duties'],
                'submitted_at' => $record->created_at ?? $decidedAt,
                'completed_at' => $decidedAt,
                'completed_by' => $record->reviewed_by ?? null,
                'outcome_reason' => $outcome === 'rejected' ? ($record->rejection_reason ?? null) : null,
            ]);
            $request->update(['reference' => sprintf('APR-%s-%06d', now()->format('Y'), $request->id)]);

            $this->log($request, 'submitted', $submitter, ['to_status' => 'in_progress', 'comment' => $note, 'meta' => ['imported' => true]]);

            foreach ($this->buildChain($record, $version, $submitter) as $row) {
                $request->steps()->create(array_merge($row, [
                    'status' => 'skipped',
                    'skip_reason' => 'Decided before the approval chain was switched on',
                    'completed_at' => $decidedAt,
                ]));
            }

            $this->log($request, $outcome === 'approved' ? 'completed' : 'rejected', null, [
                'from_status' => 'in_progress', 'to_status' => $outcome, 'comment' => $note, 'meta' => ['imported' => true],
            ]);

            return $request->fresh(['steps']);
        });
    }

    /* ==================================================================
     * Submit
     * ================================================================== */

    public function submit(Model $record, ?User $submitter = null, array $opts = []): ?ApprovalRequest
    {
        $module = $this->modules->moduleOf($record);

        if (!$module || ($existing = $this->requestFor($record))) {
            return $existing ?? null;
        }

        $workflow = $this->workflowFor($module);
        if (!$workflow) {
            return null; // module is not under approval: legacy direct decisions apply
        }

        $version = $workflow->currentVersion;
        $submitter ??= $record->created_by ? User::with('role')->find($record->created_by) : null;
        $settings = $version->allSettings();

        return DB::transaction(function () use ($record, $module, $workflow, $version, $submitter, $settings, $opts) {
            $request = ApprovalRequest::create([
                'reference' => 'TMP-' . Str::random(18),
                'workflow_id' => $workflow->id,
                'version_id' => $version->id,
                'module' => $module,
                'approvable_type' => $record::class,
                'approvable_id' => $record->getKey(),
                'subject_reference' => $record->application_id ?? null,
                'subject_title' => mb_substr($this->modules->title($module, $record), 0, 250),
                'status' => 'in_progress',
                'priority' => $opts['priority'] ?? 'normal',
                'cycle' => 1,
                'requested_by' => $submitter?->id,
                'officer_region' => $record->officer_region ?? null,
                'officer_district' => $record->officer_district ?? null,
                'officer_county' => $record->officer_county ?? null,
                'resubmit_mode' => $settings['resubmit_mode'],
                'allow_requester_cancel' => (bool) $settings['allow_requester_cancel'],
                'allow_self_approval' => (bool) $settings['allow_self_approval'],
                'separation_of_duties' => (bool) $settings['separation_of_duties'],
                'submitted_at' => now(),
            ]);
            $request->update(['reference' => sprintf('APR-%s-%06d', now()->format('Y'), $request->id)]);

            $this->log($request, 'submitted', $submitter, [
                'from_status' => null,
                'to_status' => 'in_progress',
                'comment' => $opts['comment'] ?? null,
                'meta' => ['workflow_version' => $version->version],
            ]);

            $this->installChain($request, $record, $version, $submitter);
            $this->advance($request, $submitter, 0);

            return $request->fresh(['steps', 'currentStep']);
        });
    }

    /**
     * Turn a version's steps into this record's steps: resolve each step's
     * jurisdiction from the record, apply conditions, and skip the levels the
     * lodging officer already outranks.
     *
     * @return array<int, array> rows ready for ApprovalRequestStep::create
     */
    public function buildChain(Model $record, ApprovalWorkflowVersion $version, ?User $submitter, $steps = null): array
    {
        $settings = $version->allSettings();
        $steps ??= $version->steps()->with('role')->get();
        $rows = [];

        foreach ($steps as $s) {
            [$scopeType, $scopeValue] = $this->resolveScope($s->scope, $s->approver_type, $s->role?->data_scope, $record);

            $row = [
                'workflow_step_id' => $s->id,
                'step_key' => $s->step_key,
                'position' => $s->position,
                'name' => $s->name,
                'approver_type' => $s->approver_type,
                'role_id' => $s->role_id,
                'user_id' => $s->user_id,
                'scope_type' => $scopeType,
                'scope_value' => $scopeValue,
                'required_approvals' => max(1, (int) $s->required_approvals),
                'sla_hours' => $s->sla_hours ?: ($settings['default_sla_hours'] ?: null),
                'escalate_to_role_id' => $s->escalate_to_role_id,
                'can_return' => $s->can_return,
                'can_reject' => $s->can_reject,
                'require_comment' => $s->require_comment,
                'if_no_approver' => $s->if_no_approver,
                'status' => 'waiting',
                'skip_reason' => null,
            ];

            if (!ConditionEvaluator::passes($s->conditions, $record)) {
                $row['status'] = 'skipped';
                $row['skip_reason'] = 'Not required: ' . collect($s->conditions)->map(fn ($c) => ConditionEvaluator::describe($c))->implode(' and ') . ' is not met';
            }

            $rows[] = $row;
        }

        // Lodged by a senior officer? The levels beneath them add nothing.
        // The last applicable step is never skipped, so there is always a final sign-off.
        if ($settings['auto_skip_lower_levels'] && $submitter?->role) {
            $open = array_keys(array_filter($rows, fn ($r) => $r['status'] === 'waiting'));
            $last = end($open);

            foreach ($open as $i) {
                $step = $steps->firstWhere('step_key', $rows[$i]['step_key']);
                if ($i !== $last && $step?->approver_type === 'role' && $step->role && $step->role->level <= $submitter->role->level) {
                    $rows[$i]['status'] = 'skipped';
                    $rows[$i]['skip_reason'] = 'Lodged by ' . $submitter->role->name . ', who ranks at or above this step';
                }
            }
        }

        return $rows;
    }

    /** @return array{0: string, 1: ?string} */
    public function resolveScope(string $scope, string $approverType, ?string $roleScope, Model $record): array
    {
        if ($approverType === 'user') {
            return ['national', null];
        }

        if ($scope === 'auto') {
            $scope = match ($roleScope) {
                'county', 'self' => 'county',
                'district' => 'district',
                'region' => 'region',
                default => 'national',
            };
        }

        if ($scope === 'national') {
            return ['national', null];
        }

        $value = $record->{'officer_' . $scope} ?? null;

        return [$scope, filled($value) ? trim((string) $value) : null];
    }

    private function installChain(ApprovalRequest $request, Model $record, ApprovalWorkflowVersion $version, ?User $submitter, array $carry = []): void
    {
        foreach ($this->buildChain($record, $version, $submitter) as $row) {
            if ($row['status'] === 'waiting' && in_array($row['step_key'], $carry, true)) {
                $row['status'] = 'approved';
                $row['carried_over'] = true;
                $row['approvals_count'] = $row['required_approvals'];
                $row['completed_at'] = now();
            }

            $step = $request->steps()->create($row);

            if ($row['status'] === 'skipped') {
                $this->log($request, 'skipped', null, ['step' => $step, 'comment' => $row['skip_reason']]);
            }
        }
    }

    /* ==================================================================
     * Moving along the chain
     * ================================================================== */

    /** Activate the next waiting step after $afterPosition, or complete the request. */
    private function advance(ApprovalRequest $r, ?User $actor, int $afterPosition): void
    {
        $steps = $r->steps()->where('position', '>', $afterPosition)->orderBy('position')->get();

        foreach ($steps as $step) {
            if ($step->status !== 'waiting') {
                continue;
            }

            $this->activate($r, $step, $steps);

            if ($step->status === 'active') {
                $r->forceFill(['current_step_id' => $step->id, 'due_at' => $step->due_at])->save();

                return;
            }
        }

        // Nothing left to sign: the chain is complete.
        $this->complete($r, $actor);
    }

    private function activate(ApprovalRequest $r, ApprovalRequestStep $step, $laterSteps = null): void
    {
        $step->forceFill([
            'status' => 'active',
            'approvals_count' => 0,
            'activated_at' => now(),
            'due_at' => $step->sla_hours ? now()->addHours($step->sla_hours) : null,
            'completed_at' => null,
            'completed_by' => null,
            'escalated_at' => null,
            'escalation_role_id' => null,
            'no_approver' => false,
        ])->save();

        if ($this->resolver->eligibleUsers($step, $r)->isNotEmpty()) {
            return;
        }

        $laterSteps ??= $r->steps()->get();
        $hasLater = $laterSteps->contains(fn ($s) => $s->position > $step->position && in_array($s->status, ['waiting', 'active'], true));

        if ($step->if_no_approver === 'skip' && $hasLater) {
            $step->forceFill(['status' => 'skipped', 'skip_reason' => 'No approver available'])->save();
            $this->log($r, 'skipped', null, ['step' => $step, 'comment' => 'No eligible approver (' . $step->name . ', ' . $step->scopeLabel() . ')']);

            return;
        }

        // Nobody can act: stay put and flag it, so the Director sees it in the monitor.
        $step->forceFill(['no_approver' => true])->save();
    }

    private function complete(ApprovalRequest $r, ?User $actor, ?string $note = null): void
    {
        $this->finalize($r, 'approved', $actor);
        $this->log($r, 'completed', $actor, [
            'from_status' => 'in_progress',
            'to_status' => 'approved',
            'comment' => $note,
        ]);
    }

    /** Move the request (and the record) to a terminal state. */
    private function finalize(ApprovalRequest $r, string $status, ?User $actor, string $reasonText = ''): void
    {
        $record = $this->recordOf($r);

        if ($status === 'approved' && $record && ($problems = $this->modules->finalApprovalProblems($r->module, $record))) {
            throw new ApprovalException('This record cannot be finalised yet: ' . implode(' ', $problems));
        }

        // Whatever is still open closes with the request: skipped when it was approved by override,
        // cancelled otherwise. (A step that was just rejected is already final and is not touched.)
        $r->steps()->whereIn('status', ['waiting', 'active', 'returned'])->update(
            $status === 'approved'
                ? ['status' => 'skipped', 'skip_reason' => 'Not needed: closed by override', 'no_approver' => false]
                : ['status' => 'cancelled', 'no_approver' => false]
        );

        $r->forceFill([
            'status' => $status,
            'current_step_id' => null,
            'due_at' => null,
            'completed_at' => now(),
            'completed_by' => $actor?->id,
            'outcome_reason' => $reasonText !== '' ? $reasonText : null,
        ])->save();

        if ($record) {
            match ($status) {
                'approved' => $this->modules->applyApproved($r->module, $record, $actor),
                'rejected' => $this->modules->applyRejected($r->module, $record, $actor, $reasonText ?: 'Rejected'),
                'cancelled' => $this->modules->applyRejected($r->module, $record, $actor, $reasonText ?: 'Cancelled', 'Cancelled'),
            };
        }
    }

    /* ==================================================================
     * Decisions
     * ================================================================== */

    public function approve(ApprovalRequest $request, User $actor, ?string $comment = null): ApprovalRequest
    {
        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $comment) {
            [$step, $for] = $this->authorise($r, $actor);
            $comment = trim((string) $comment);

            if ($step->require_comment && mb_strlen($comment) < 5) {
                throw new ApprovalException('This step needs a comment with your approval (at least 5 characters).');
            }

            $this->assertCanSign($r, $step, $actor, $for);

            $count = $step->approvals_count + 1;
            $step->approvals_count = $count;
            $this->log($r, 'approved', $actor, [
                'step' => $step, 'acting_for' => $for, 'comment' => $comment ?: null,
                'from_status' => 'in_progress', 'to_status' => 'in_progress',
                'meta' => ['signatures' => $count . '/' . $step->required_approvals],
            ]);

            if ($count < $step->required_approvals) {
                $step->save(); // waiting for the remaining signatures

                return;
            }

            $step->forceFill(['status' => 'approved', 'completed_at' => now(), 'completed_by' => $actor->id])->save();
            $this->advance($r, $actor, $step->position);
        });
    }

    /**
     * Send the case back.
     * $target: "previous" (nearest earlier approved step), "originator" (the officer who lodged it,
     * so he can correct and resubmit), or the step_key of any earlier approved step.
     */
    public function returnBack(ApprovalRequest $request, User $actor, string $target, ?string $comment, ?string $reasonCode = null): ApprovalRequest
    {
        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $target, $comment, $reasonCode) {
            [$step, $for] = $this->authorise($r, $actor);

            if (!$step->can_return) {
                throw new ApprovalException('Sending back is not allowed at the "' . $step->name . '" step.');
            }

            [$code, $label, $comment] = $this->reason('return', $reasonCode, $comment, alwaysComment: true);

            if ($target === 'originator') {
                $step->forceFill(['status' => 'returned', 'no_approver' => false])->save();
                $r->forceFill(['status' => 'returned', 'due_at' => null])->save();
                $this->log($r, 'returned', $actor, [
                    'step' => $step, 'acting_for' => $for, 'reason' => $code, 'comment' => $this->joinReason($label, $comment),
                    'from_status' => 'in_progress', 'to_status' => 'returned', 'meta' => ['to' => 'originator'],
                ]);

                return;
            }

            $earlier = $r->steps()->where('position', '<', $step->position)->where('status', 'approved')->orderByDesc('position')->get();
            $dest = $target === 'previous' ? $earlier->first() : $earlier->firstWhere('step_key', $target);

            if (!$dest) {
                throw new ApprovalException('There is no earlier approved step to send this back to. Send it back to the originator instead.');
            }

            foreach ($r->steps()->where('position', '>', $dest->position)->where('position', '<=', $step->position)->get() as $between) {
                if (in_array($between->status, ['approved', 'active'], true)) {
                    $between->forceFill(['status' => 'waiting', 'approvals_count' => 0, 'completed_at' => null, 'completed_by' => null, 'no_approver' => false, 'due_at' => null, 'activated_at' => null])->save();
                }
            }

            $this->log($r, 'returned', $actor, [
                'step' => $step, 'acting_for' => $for, 'reason' => $code, 'comment' => $this->joinReason($label, $comment),
                'from_status' => 'in_progress', 'to_status' => 'in_progress', 'meta' => ['to' => 'step', 'to_step' => $dest->name],
            ]);

            $this->activate($r, $dest);
            $r->forceFill(['current_step_id' => $dest->id, 'due_at' => $dest->due_at])->save();
        });
    }

    public function reject(ApprovalRequest $request, User $actor, ?string $reasonCode, ?string $comment): ApprovalRequest
    {
        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $reasonCode, $comment) {
            [$step, $for] = $this->authorise($r, $actor);

            if (!$step->can_reject) {
                throw new ApprovalException('Rejecting is not allowed at the "' . $step->name . '" step. Send it back instead.');
            }

            [$code, $label, $comment] = $this->reason('reject', $reasonCode, $comment);
            $text = $this->joinReason($label, $comment) ?? 'Rejected';

            $step->forceFill(['status' => 'rejected', 'completed_at' => now(), 'completed_by' => $actor->id, 'no_approver' => false])->save();
            $this->log($r, 'rejected', $actor, [
                'step' => $step, 'acting_for' => $for, 'reason' => $code, 'comment' => $text,
                'from_status' => 'in_progress', 'to_status' => 'rejected',
            ]);
            $this->finalize($r, 'rejected', $actor, $text);
        });
    }

    public function cancel(ApprovalRequest $request, User $actor, ?string $reasonCode, ?string $comment): ApprovalRequest
    {
        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $reasonCode, $comment) {
            if (!$r->isOpen()) {
                throw ApprovalException::conflict('This request is already ' . strtolower($r->statusLabel()) . '.');
            }

            $isLodger = (int) $r->requested_by === (int) $actor->id && $r->allow_requester_cancel;
            if (!$isLodger && !$actor->hasPermission('approvals.manage') && !$actor->hasPermission('approvals.override')) {
                throw ApprovalException::denied('Only the officer who lodged this record or an administrator can cancel it.');
            }

            [$code, $label, $comment] = $this->reason('cancel', $reasonCode, $comment);
            $text = $this->joinReason($label, $comment) ?? 'Cancelled';
            $from = $r->status;
            $step = $r->currentStep ?? $r->steps()->whereIn('status', ['active', 'returned'])->first();

            $this->log($r, 'cancelled', $actor, [
                'step' => $step, 'reason' => $code, 'comment' => $text, 'from_status' => $from, 'to_status' => 'cancelled',
            ]);
            $this->finalize($r, 'cancelled', $actor, $text);
        });
    }

    /** The originator fixed what was asked and puts the case back into the chain. */
    public function resubmit(ApprovalRequest $request, User $actor, ?string $comment = null): ApprovalRequest
    {
        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $comment) {
            if ($r->status !== 'returned') {
                throw ApprovalException::conflict('This request has not been sent back to you.');
            }

            $mayEdit = $actor->hasPermission($r->module . '.edit') && $this->resolver->coversRecord($actor, $r);
            if ((int) $r->requested_by !== (int) $actor->id && !$mayEdit && !$actor->hasPermission('approvals.manage')) {
                throw ApprovalException::denied('Only the officer who lodged this record can resubmit it.');
            }

            $record = $this->recordOf($r) ?? throw new ApprovalException('The record no longer exists.');
            $r->cycle++;
            $r->status = 'in_progress';

            if ($r->resubmit_mode === 'restart') {
                $r->steps()->delete();
                $this->installChain($r, $record, $r->version, $r->requester);
                $r->save();
                $this->log($r, 'resubmitted', $actor, ['comment' => $comment, 'from_status' => 'returned', 'to_status' => 'in_progress', 'meta' => ['mode' => 'restart']]);
                $this->advance($r, $actor, 0);

                return;
            }

            $this->refreshConditions($r, $record);
            $back = $r->steps()->where('status', 'returned')->orderBy('position')->first();
            $r->save();
            $this->log($r, 'resubmitted', $actor, [
                'step' => $back, 'comment' => $comment, 'from_status' => 'returned', 'to_status' => 'in_progress', 'meta' => ['mode' => 'resume'],
            ]);

            if ($back) {
                $this->activate($r, $back);
                $r->forceFill(['current_step_id' => $back->id, 'due_at' => $back->due_at])->save();
            } else {
                $this->advance($r, $actor, 0);
            }
        });
    }

    /** The record was edited while sent back: re-evaluate the conditions of steps not yet signed. */
    private function refreshConditions(ApprovalRequest $r, Model $record): void
    {
        foreach ($r->steps()->whereIn('status', ['waiting', 'skipped'])->get() as $s) {
            $def = $s->workflow_step_id ? \App\Models\Approval\ApprovalWorkflowStep::find($s->workflow_step_id) : null;
            if (!$def || (blank($def->conditions) && $s->status === 'waiting')) {
                continue;
            }

            $passes = ConditionEvaluator::passes($def->conditions, $record);
            $conditionSkipped = $s->status === 'skipped' && str_starts_with((string) $s->skip_reason, 'Not required:');

            if ($s->status === 'waiting' && !$passes) {
                $s->forceFill(['status' => 'skipped', 'skip_reason' => 'Not required after correction'])->save();
            } elseif ($conditionSkipped && $passes) {
                $s->forceFill(['status' => 'waiting', 'skip_reason' => null])->save();
            }
        }
    }

    /** Hand the active step to one named officer (or back to the role when $to is null). */
    public function reassign(ApprovalRequest $request, User $actor, ?User $to, ?string $comment = null): ApprovalRequest
    {
        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $to, $comment) {
            $step = $this->activeStep($r);
            [$ok, $for] = $this->resolver->canAct($actor, $step, $r);

            if (!$ok && !$actor->hasPermission('approvals.manage') && !$actor->hasPermission('approvals.override')) {
                throw ApprovalException::denied('Only the current approver or an administrator can reassign this step.');
            }

            if ($to) {
                if (!$this->resolver->isActive($to) || !$this->resolver->hasModulePermission($to, $r->module)) {
                    throw new ApprovalException($to->full_name . ' cannot approve ' . $this->modules->label($r->module) . ' records.');
                }
                if ($this->resolver->isLodger($to, $r)) {
                    throw new ApprovalException('A record cannot be assigned to the officer who lodged it.');
                }
            }

            $step->forceFill(['assigned_user_id' => $to?->id, 'no_approver' => false])->save();
            $this->log($r, 'reassigned', $actor, [
                'step' => $step, 'acting_for' => $ok ? $for : null, 'target' => $to, 'comment' => $comment ?: null,
                'from_status' => $r->status, 'to_status' => $r->status,
                'meta' => ['to' => $to ? 'user' : 'role'],
            ]);
        });
    }

    public function comment(ApprovalRequest $request, User $actor, string $comment): ApprovalRequest
    {
        $comment = trim($comment);
        if (mb_strlen($comment) < 2) {
            throw new ApprovalException('Write a comment first.');
        }

        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $comment) {
            $this->log($r, 'commented', $actor, [
                'step' => $r->currentStep, 'comment' => mb_substr($comment, 0, 2000),
                'from_status' => $r->status, 'to_status' => $r->status,
            ]);
        });
    }

    public function setPriority(ApprovalRequest $request, User $actor, string $priority): ApprovalRequest
    {
        if (!in_array($priority, ['normal', 'high', 'urgent'], true)) {
            throw new ApprovalException('Unknown priority.');
        }

        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $priority) {
            if (!$r->isOpen()) {
                throw ApprovalException::conflict('Only open requests can be prioritised.');
            }
            $from = $r->priority;
            $r->priority = $priority;
            $this->log($r, 'priority', $actor, ['comment' => "{$from} to {$priority}", 'from_status' => $r->status, 'to_status' => $r->status]);
        });
    }

    /** Director-level decision that bypasses the chain. Always flagged, always needs a real reason. */
    public function override(ApprovalRequest $request, User $actor, string $decision, ?string $reason): ApprovalRequest
    {
        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $decision, $reason) {
            if (!$actor->hasPermission('approvals.override')) {
                throw ApprovalException::denied('You are not allowed to override the approval chain.');
            }
            if (!$r->isOpen()) {
                throw ApprovalException::conflict('This request is already ' . strtolower($r->statusLabel()) . '.');
            }
            if (!in_array($decision, ['approve', 'reject'], true)) {
                throw new ApprovalException('Choose approve or reject.');
            }

            $reason = trim((string) $reason);
            if (mb_strlen($reason) < 10) {
                throw new ApprovalException('An override needs a clear reason (at least 10 characters).');
            }

            $step = $r->currentStep ?? $r->steps()->whereIn('status', ['active', 'returned'])->first();
            $this->log($r, 'overridden', $actor, [
                'step' => $step, 'comment' => $reason, 'from_status' => $r->status,
                'to_status' => $decision === 'approve' ? 'approved' : 'rejected', 'meta' => ['decision' => $decision],
            ]);

            $this->finalize($r, $decision === 'approve' ? 'approved' : 'rejected', $actor, 'Director override: ' . $reason);
        });
    }

    /** Re-open a closed case (rejected, cancelled, or an issued approval being revoked) and run the chain again. */
    public function reopen(ApprovalRequest $request, User $actor, ?string $reason): ApprovalRequest
    {
        return $this->transact($request, function (ApprovalRequest $r) use ($actor, $reason) {
            if (!$actor->hasPermission('approvals.override') && !$actor->hasPermission('approvals.manage')) {
                throw ApprovalException::denied('Only an administrator can reopen a closed case.');
            }
            if ($r->isOpen()) {
                throw ApprovalException::conflict('This request is still open.');
            }

            $reason = trim((string) $reason);
            if (mb_strlen($reason) < 10) {
                throw new ApprovalException('Reopening needs a clear reason (at least 10 characters).');
            }

            $record = $this->recordOf($r);
            if (!$record || (method_exists($record, 'trashed') && $record->trashed())) {
                throw new ApprovalException('The record is in the recycle bin or no longer exists.');
            }

            $workflow = $this->workflowFor($r->module);
            $version = $workflow?->currentVersion ?? $r->version;
            $from = $r->status;
            $settings = $version->allSettings();

            $r->steps()->delete();
            $r->forceFill([
                'status' => 'in_progress', 'cycle' => $r->cycle + 1, 'version_id' => $version->id,
                'completed_at' => null, 'completed_by' => null, 'outcome_reason' => null,
                'resubmit_mode' => $settings['resubmit_mode'], 'allow_requester_cancel' => (bool) $settings['allow_requester_cancel'],
                'allow_self_approval' => (bool) $settings['allow_self_approval'], 'separation_of_duties' => (bool) $settings['separation_of_duties'],
            ])->save();

            $this->modules->applyReopened($r->module, $record, $actor, $reason);
            $this->log($r, 'reopened', $actor, ['comment' => $reason, 'from_status' => $from, 'to_status' => 'in_progress']);
            $this->installChain($r, $record, $version, $r->requester);
            $this->advance($r, $actor, 0);
        });
    }

    /** Move an in-flight request onto another version of its workflow, keeping every signature that still applies. */
    public function reroute(ApprovalRequest $request, ApprovalWorkflowVersion $version, ?User $actor, ?string $note = null): ApprovalRequest
    {
        return $this->transact($request, function (ApprovalRequest $r) use ($version, $actor, $note) {
            if ($r->status !== 'in_progress') {
                throw ApprovalException::conflict('Only requests that are in progress can be re-routed.');
            }

            $record = $this->recordOf($r) ?? throw new ApprovalException('The record no longer exists.');
            $carry = $r->steps()->where('status', 'approved')->pluck('step_key')->all();
            $fromVersion = $r->version?->version;
            $settings = $version->allSettings();

            $r->steps()->delete();
            $r->forceFill([
                'version_id' => $version->id,
                'resubmit_mode' => $settings['resubmit_mode'], 'allow_requester_cancel' => (bool) $settings['allow_requester_cancel'],
                'allow_self_approval' => (bool) $settings['allow_self_approval'], 'separation_of_duties' => (bool) $settings['separation_of_duties'],
            ])->save();

            $this->log($r, 'rerouted', $actor, [
                'comment' => $note, 'from_status' => 'in_progress', 'to_status' => 'in_progress',
                'meta' => ['from_version' => $fromVersion, 'to_version' => $version->version, 'kept_signatures' => count($carry)],
            ]);
            $this->installChain($r, $record, $version, $r->requester, $carry);
            $this->advance($r, $actor, 0);
        });
    }

    /* ==================================================================
     * Housekeeping (scheduled)
     * ================================================================== */

    /** Flag steps past their SLA and open them to the escalation role. @return int steps escalated */
    public function escalateOverdue(): int
    {
        $count = 0;

        ApprovalRequestStep::with('request')
            ->where('status', 'active')->whereNotNull('due_at')->where('due_at', '<', now())->whereNull('escalated_at')
            ->get()
            ->each(function (ApprovalRequestStep $step) use (&$count) {
                if ($step->request?->status !== 'in_progress') {
                    return;
                }

                $this->transact($step->request, function (ApprovalRequest $r) use ($step) {
                    $step->forceFill([
                        'escalated_at' => now(),
                        'escalation_role_id' => $step->escalate_to_role_id,
                    ])->save();
                    $this->log($r, 'escalated', null, [
                        'step' => $step, 'from_status' => $r->status, 'to_status' => $r->status,
                        'comment' => 'Not decided within ' . $step->sla_hours . ' hours' . ($step->escalate_to_role_id ? '; opened to the escalation role.' : '.'),
                    ]);
                });
                $count++;
            });

        return $count;
    }

    /** Re-check whether active steps still have somebody who can act. @return int steps whose flag changed */
    public function refreshApproverFlags(): int
    {
        $changed = 0;

        ApprovalRequestStep::with('request')->where('status', 'active')->get()->each(function ($step) use (&$changed) {
            if (!$step->request || $step->request->status !== 'in_progress') {
                return;
            }
            $none = $this->resolver->eligibleUsers($step, $step->request)->isEmpty();
            if ($none !== (bool) $step->no_approver) {
                $step->forceFill(['no_approver' => $none])->save();
                $changed++;
            }
        });

        return $changed;
    }

    /* ==================================================================
     * Rights (what the UI may offer this officer)
     * ================================================================== */

    public function capabilities(ApprovalRequest $r, ?User $user): array
    {
        $caps = [
            'approve' => false, 'return' => false, 'reject' => false, 'cancel' => false, 'resubmit' => false,
            'reassign' => false, 'comment' => (bool) $user, 'override' => false, 'reopen' => false, 'prioritise' => false,
            'acting_for' => null, 'why' => null, 'is_approver' => false,
            'return_targets' => [], 'reasons' => $this->reasons(),
        ];

        if (!$user) {
            return $caps;
        }

        $manager = $user->hasPermission('approvals.manage');
        $overrider = $user->hasPermission('approvals.override');
        $step = $r->status === 'in_progress' ? $r->currentStep : null;

        if ($step) {
            [$ok, $for, $why] = $this->resolver->canAct($user, $step, $r);
            $caps['is_approver'] = $ok;
            $caps['acting_for'] = $for ? ['id' => $for->id, 'name' => $for->full_name] : null;
            $caps['why'] = $ok ? null : $why;

            if ($ok) {
                try {
                    $this->assertCanSign($r, $step, $user, $for);
                    $caps['approve'] = true;
                } catch (ApprovalException $e) {
                    $caps['why'] = $e->getMessage();
                    $caps['is_approver'] = true;
                }
                $caps['reject'] = $step->can_reject;
                $caps['return'] = $step->can_return;
            }

            $caps['reassign'] = $ok || $manager || $overrider;

            if ($caps['return']) {
                $caps['return_targets'] = $this->returnTargets($r, $step);
            }
        }

        if ($r->isOpen()) {
            $caps['override'] = $overrider;
            $caps['prioritise'] = $manager || $overrider;
            $caps['cancel'] = ((int) $r->requested_by === (int) $user->id && $r->allow_requester_cancel) || $manager || $overrider;
        }

        if ($r->status === 'returned') {
            $caps['resubmit'] = (int) $r->requested_by === (int) $user->id
                || ($user->hasPermission($r->module . '.edit') && $this->resolver->coversRecord($user, $r))
                || $manager;
        }

        $caps['reopen'] = in_array($r->status, ['rejected', 'cancelled', 'approved'], true) && ($overrider || $manager);

        return $caps;
    }

    /** Where a case can be sent back to from $step. */
    public function returnTargets(ApprovalRequest $r, ApprovalRequestStep $step): array
    {
        $targets = [];
        $earlier = $r->steps()->where('position', '<', $step->position)->where('status', 'approved')->orderByDesc('position')->get();

        if ($earlier->isNotEmpty()) {
            $targets[] = ['key' => 'previous', 'label' => 'Previous step: ' . $earlier->first()->name];
            foreach ($earlier->skip(1) as $e) {
                $targets[] = ['key' => $e->step_key, 'label' => 'Back to: ' . $e->name];
            }
        }

        $targets[] = ['key' => 'originator', 'label' => 'The officer who lodged it (to correct and resubmit)'];

        return $targets;
    }

    public function reasons(): array
    {
        return ApprovalReason::where('is_active', true)->orderBy('sort')->orderBy('label')->get()
            ->groupBy('type')
            ->map(fn ($g) => $g->map(fn ($r) => ['code' => $r->code, 'label' => $r->label, 'requires_comment' => $r->requires_comment])->values()->all())
            ->all();
    }

    /* ==================================================================
     * Ledger
     * ================================================================== */

    /** @return array{valid: bool, count: int, broken_at: ?int} */
    public function verifyChain(ApprovalRequest $r): array
    {
        $prev = null;
        $count = 0;

        foreach (ApprovalAction::where('request_id', $r->id)->orderBy('seq')->get() as $row) {
            $count++;
            if ($row->prev_hash !== $prev || $row->hash !== ApprovalAction::computeHash($prev, $row->hashPayload())) {
                return ['valid' => false, 'count' => $count, 'broken_at' => $row->seq];
            }
            $prev = $row->hash;
        }

        return ['valid' => $prev === $r->last_hash || $count === 0, 'count' => $count, 'broken_at' => null];
    }

    private function log(ApprovalRequest $r, string $action, ?User $actor, array $d = []): ApprovalAction
    {
        $step = $d['step'] ?? null;
        $forUser = $d['acting_for'] ?? null;
        $target = $d['target'] ?? null;
        $seq = (int) ApprovalAction::where('request_id', $r->id)->max('seq') + 1;
        $http = !app()->runningInConsole();

        $row = new ApprovalAction([
            'request_id' => $r->id,
            'seq' => $seq,
            'cycle' => $r->cycle,
            'request_step_id' => $step?->id,
            'action' => $action,
            'actor_id' => $actor?->id,
            'actor_name' => $actor ? trim($actor->firstname . ' ' . $actor->lastname) : 'System',
            'actor_role' => $actor?->role?->name,
            'acting_for_id' => $forUser?->id,
            'acting_for_name' => $forUser ? trim($forUser->firstname . ' ' . $forUser->lastname) : null,
            'from_status' => $d['from_status'] ?? null,
            'to_status' => $d['to_status'] ?? null,
            'step_name' => $step?->name,
            'step_position' => $step?->position,
            'reason_code' => $d['reason'] ?? null,
            'comment' => $d['comment'] ?? null,
            'target_user_id' => $target?->id,
            'meta' => $target ? array_merge($d['meta'] ?? [], ['target_name' => $target->full_name]) : ($d['meta'] ?? null),
            'ip_address' => $http ? request()->ip() : null,
            'user_agent' => $http ? mb_substr((string) request()->userAgent(), 0, 255) : null,
            'prev_hash' => $r->last_hash,
        ]);
        $row->created_at = Carbon::now()->setMicroseconds(0);
        $row->hash = ApprovalAction::computeHash($row->prev_hash, $row->hashPayload());
        $row->save();

        $r->forceFill(['last_hash' => $row->hash, 'last_action_at' => $row->created_at])->save();

        return $row;
    }

    /* ==================================================================
     * Internals
     * ================================================================== */

    private function transact(ApprovalRequest $request, callable $fn): ApprovalRequest
    {
        $expected = $this->expectedVersion;
        $this->expectedVersion = null;

        return DB::transaction(function () use ($request, $fn, $expected) {
            $locked = ApprovalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($expected !== null && (int) $locked->lock_version !== $expected) {
                throw ApprovalException::conflict('Someone else has just acted on this case. Reload the page to see the latest state.');
            }

            $fn($locked);
            $locked->lock_version = (int) $locked->lock_version + 1;
            $locked->save();

            return $locked->fresh(['steps', 'currentStep']);
        });
    }

    private function activeStep(ApprovalRequest $r): ApprovalRequestStep
    {
        if ($r->status !== 'in_progress') {
            throw ApprovalException::conflict('This request is ' . strtolower($r->statusLabel()) . ', so no decision is pending.');
        }

        return $r->currentStep ?? throw ApprovalException::conflict('This request has no active step.');
    }

    /** @return array{0: ApprovalRequestStep, 1: ?User} */
    private function authorise(ApprovalRequest $r, User $actor): array
    {
        $step = $this->activeStep($r);
        [$ok, $for, $why] = $this->resolver->canAct($actor, $step, $r);

        if (!$ok) {
            throw ApprovalException::denied($why ?? 'You cannot act on this step.');
        }

        return [$step, $for];
    }

    /** One signature per person per step, and (optionally) one step per person per request. */
    private function assertCanSign(ApprovalRequest $r, ApprovalRequestStep $step, User $actor, ?User $for): void
    {
        $people = array_filter([$actor->id, $for?->id]);

        $alreadyHere = ApprovalAction::where('request_id', $r->id)
            ->where('action', 'approved')
            ->where('request_step_id', $step->id)
            ->where('created_at', '>=', $step->activated_at ?? Carbon::create(2000))
            ->where(fn ($q) => $q->whereIn('actor_id', $people)->orWhereIn('acting_for_id', $people))
            ->exists();

        if ($alreadyHere) {
            throw new ApprovalException('You have already signed this step. Another officer must sign next.');
        }

        if ($r->separation_of_duties) {
            $signedSteps = $r->steps()->where('status', 'approved')->where('id', '!=', $step->id)->pluck('id');
            $earlier = $signedSteps->isNotEmpty() && ApprovalAction::where('request_id', $r->id)
                ->where('action', 'approved')->whereIn('request_step_id', $signedSteps)
                ->where(fn ($q) => $q->whereIn('actor_id', $people)->orWhereIn('acting_for_id', $people))
                ->exists();

            if ($earlier) {
                throw new ApprovalException('You already approved an earlier step of this case. Another officer must sign this step (separation of duties).');
            }
        }
    }

    /**
     * Validate a reason code + comment for return / reject / cancel.
     * @return array{0: ?string, 1: ?string, 2: string} [code, label, comment]
     */
    private function reason(string $type, ?string $code, ?string $comment, bool $alwaysComment = false): array
    {
        $comment = trim((string) $comment);
        $reasons = ApprovalReason::where('type', $type)->where('is_active', true)->get();
        $picked = null;

        if ($reasons->isNotEmpty()) {
            $picked = $reasons->firstWhere('code', $code);
            if (!$picked) {
                throw new ApprovalException('Please choose a reason.');
            }
        }

        $needs = $alwaysComment || !$picked || $picked->requires_comment;
        if ($needs && mb_strlen($comment) < 5) {
            throw new ApprovalException('Please add a note explaining this (at least 5 characters).');
        }

        return [$picked?->code, $picked?->label, mb_substr($comment, 0, 1500)];
    }

    private function joinReason(?string $label, ?string $comment): ?string
    {
        return collect([$label, $comment])->filter(fn ($v) => filled($v))->implode(': ') ?: null;
    }
}
