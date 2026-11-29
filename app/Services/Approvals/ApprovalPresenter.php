<?php

namespace App\Services\Approvals;

use App\Models\Approval\ApprovalAction;
use App\Models\Approval\ApprovalRequest;
use App\Models\Approval\ApprovalRequestStep;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Turns a request into plain arrays so the Blade views carry no logic. */
class ApprovalPresenter
{
    public function __construct(private ApprovalEngine $engine, private ApproverResolver $resolver)
    {
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public function case(ApprovalRequest $r, ?User $user): array
    {
        $r->loadMissing(['steps', 'currentStep', 'requester.role', 'version']);

        return [
            'id' => $r->id,
            'reference' => $r->reference,
            'module' => $r->module,
            'module_label' => $this->engine->modules->label($r->module),
            'status' => $r->status,
            'status_label' => $r->statusLabel(),
            'tone' => $this->tone($r->status),
            'priority' => $r->priority,
            'cycle' => $r->cycle,
            'lock_version' => (int) $r->lock_version,
            'overdue' => $r->isOverdue(),
            'version' => $r->version?->version,
            'lodged_by' => $r->requester ? trim($r->requester->firstname . ' ' . $r->requester->lastname) : 'Unknown',
            'lodged_role' => $r->requester?->role?->name,
            'submitted' => $r->submitted_at?->format('d M Y, H:i'),
            'completed' => $r->completed_at?->format('d M Y, H:i'),
            'outcome' => $r->outcome_reason,
            'current_step' => $r->currentStep ? ['name' => $r->currentStep->name, 'require_comment' => (bool) $r->currentStep->require_comment] : null,
            'steps' => $this->steps($r),
            'progress' => $this->progress($r),
            'caps' => $this->engine->capabilities($r, $user),
            'trail' => $this->trail($r),
            'integrity' => $this->engine->verifyChain($r),
            'url' => route('approvals.show', $r),
            'record_url' => $this->engine->modules->url($r->module, (int) $r->approvable_id),
            'act_url' => route('approvals.act', $r),
        ];
    }

    public function tone(string $status): string
    {
        return match ($status) {
            'approved' => 'ok',
            'rejected', 'cancelled' => 'bad',
            'returned' => 'warn',
            default => 'info',
        };
    }

    public function steps(ApprovalRequest $r): array
    {
        return $r->steps->map(function (ApprovalRequestStep $s) use ($r) {
            $people = in_array($s->status, ['active', 'waiting'], true)
                ? $this->resolver->eligibleUsers($s, $r)->take(4)
                : collect();

            return [
                'id' => $s->id,
                'position' => $s->position,
                'name' => $s->name,
                'status' => $s->status,
                'tone' => match ($s->status) {
                    'approved' => 'ok', 'active' => 'info', 'rejected' => 'bad', 'returned' => 'warn', 'cancelled' => 'idle', 'skipped' => 'idle', default => 'wait',
                },
                'label' => ['waiting' => 'Waiting', 'active' => 'Awaiting decision', 'approved' => 'Approved', 'skipped' => 'Skipped', 'returned' => 'Sent back here', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'][$s->status] ?? $s->status,
                'who' => $s->assigned_user_id ? ($s->assignee?->full_name . ' (assigned)') : ($s->approver_type === 'user' ? $s->user?->full_name : $s->role?->name),
                'scope' => $s->scopeLabel(),
                'signatures' => $s->required_approvals > 1 ? $s->approvals_count . ' of ' . $s->required_approvals . ' signatures' : null,
                'skip_reason' => $s->skip_reason,
                'carried' => $s->carried_over,
                'due' => $s->due_at?->format('d M, H:i'),
                'due_human' => $s->due_at ? ($s->due_at->isPast() ? 'overdue by ' . $s->due_at->diffForHumans(null, true) : 'due ' . $s->due_at->diffForHumans()) : null,
                'overdue' => $s->isOverdue(),
                'escalated' => (bool) $s->escalated_at,
                'no_approver' => $s->no_approver && $s->status === 'active',
                'people' => $people->map(fn ($u) => ['name' => trim($u->firstname . ' ' . $u->lastname), 'role' => $u->role?->name])->values()->all(),
                'done_at' => $s->completed_at?->format('d M Y, H:i'),
            ];
        })->all();
    }

    public function progress(ApprovalRequest $r): array
    {
        $counted = $r->steps->reject(fn ($s) => $s->status === 'skipped');
        $total = max(1, $counted->count());
        $done = $counted->where('status', 'approved')->count();

        return ['done' => $done, 'total' => $total, 'pct' => $r->status === 'approved' ? 100 : (int) round($done / $total * 100)];
    }

    public function trail(ApprovalRequest $r): array
    {
        return $r->actions()->get()->map(function (ApprovalAction $a) {
            $target = $a->meta['target_name'] ?? null;
            $title = match ($a->action) {
                'submitted' => 'Submitted for approval',
                'approved' => 'Approved' . ($a->step_name ? ': ' . $a->step_name : ''),
                'completed' => 'Fully approved, record finalised',
                'returned' => 'Sent back' . (($a->meta['to'] ?? '') === 'originator' ? ' to the originator' : (isset($a->meta['to_step']) ? ' to ' . $a->meta['to_step'] : '')),
                'resubmitted' => 'Resubmitted after correction',
                'rejected' => 'Rejected' . ($a->step_name ? ' at ' . $a->step_name : ''),
                'cancelled' => 'Cancelled',
                'reassigned' => $target ? 'Assigned to ' . $target : 'Assignment cleared',
                'escalated' => 'Escalated: deadline passed' . ($a->step_name ? ' at ' . $a->step_name : ''),
                'overridden' => 'Director override: ' . (($a->meta['decision'] ?? '') === 'approve' ? 'approved' : 'rejected'),
                'reopened' => 'Reopened',
                'rerouted' => 'Moved to chain version ' . ($a->meta['to_version'] ?? '?'),
                'skipped' => 'Step skipped' . ($a->step_name ? ': ' . $a->step_name : ''),
                'priority' => 'Priority changed',
                default => $a->label(),
            };

            return [
                'seq' => $a->seq,
                'action' => $a->action,
                'tone' => match ($a->action) {
                    'approved', 'completed' => 'ok', 'rejected', 'cancelled' => 'bad', 'returned', 'escalated', 'overridden' => 'warn', 'commented' => 'note', default => 'idle',
                },
                'title' => $title,
                'actor' => $a->actor_name ?: 'System',
                'role' => $a->actor_role,
                'for' => $a->acting_for_name,
                'comment' => $a->comment,
                'meta' => $a->meta,
                'cycle' => $a->cycle,
                'when' => $a->created_at?->format('d M Y, H:i'),
                'ago' => $a->created_at?->diffForHumans(),
            ];
        })->reverse()->values()->all();
    }
}
