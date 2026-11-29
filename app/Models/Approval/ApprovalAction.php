<?php

namespace App\Models\Approval;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only ledger row. Every row stores the hash of the previous one, so
 * editing or deleting history anywhere in the chain is detectable
 * (ApprovalEngine::verifyChain). The model itself refuses updates and deletes.
 */
class ApprovalAction extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'submitted' => 'Submitted for approval',
        'approved' => 'Approved',
        'returned' => 'Sent back',
        'resubmitted' => 'Resubmitted',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
        'reassigned' => 'Reassigned',
        'escalated' => 'Escalated',
        'commented' => 'Comment',
        'overridden' => 'Director override',
        'reopened' => 'Reopened',
        'rerouted' => 'Chain updated',
        'priority' => 'Priority changed',
        'skipped' => 'Step skipped',
        'completed' => 'Completed',
    ];

    protected $fillable = [
        'request_id', 'seq', 'cycle', 'request_step_id', 'action', 'actor_id', 'actor_name', 'actor_role',
        'acting_for_id', 'acting_for_name', 'from_status', 'to_status', 'step_name', 'step_position',
        'reason_code', 'comment', 'target_user_id', 'meta', 'ip_address', 'user_agent', 'prev_hash', 'hash',
        'created_at',
    ];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The approval ledger is append-only.'));
        static::deleting(fn () => throw new LogicException('The approval ledger is append-only.'));
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function request()
    {
        return $this->belongsTo(ApprovalRequest::class, 'request_id');
    }

    public function label(): string
    {
        return self::LABELS[$this->action] ?? ucfirst($this->action);
    }

    /** Fields that go into the hash. Order matters. */
    public function hashPayload(): string
    {
        return json_encode([
            $this->request_id, $this->seq, $this->cycle, $this->request_step_id, $this->action,
            $this->actor_id, $this->acting_for_id, $this->from_status, $this->to_status,
            $this->step_position, $this->reason_code, $this->comment, $this->target_user_id,
            $this->created_at?->format('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function computeHash(?string $prev, string $payload): string
    {
        return hash('sha256', ($prev ?? '') . '|' . $payload);
    }
}
