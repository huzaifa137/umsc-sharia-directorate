<?php

namespace App\Models\Approval;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One link of the chain as resolved for a specific record. */
class ApprovalRequestStep extends Model
{
    protected $fillable = [
        'request_id', 'workflow_step_id', 'step_key', 'position', 'name', 'approver_type', 'role_id', 'user_id',
        'assigned_user_id', 'scope_type', 'scope_value', 'required_approvals', 'approvals_count', 'status',
        'skip_reason', 'carried_over', 'sla_hours', 'escalate_to_role_id', 'escalation_role_id', 'can_return',
        'can_reject', 'require_comment', 'if_no_approver', 'no_approver', 'activated_at', 'due_at',
        'completed_at', 'completed_by', 'escalated_at',
    ];

    protected $casts = [
        'carried_over' => 'boolean',
        'can_return' => 'boolean',
        'can_reject' => 'boolean',
        'require_comment' => 'boolean',
        'no_approver' => 'boolean',
        'activated_at' => 'datetime',
        'due_at' => 'datetime',
        'completed_at' => 'datetime',
        'escalated_at' => 'datetime',
        'position' => 'integer',
        'required_approvals' => 'integer',
        'approvals_count' => 'integer',
    ];

    public function request()
    {
        return $this->belongsTo(ApprovalRequest::class, 'request_id');
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function completer()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isOverdue(): bool
    {
        return $this->isActive() && $this->due_at?->isPast() === true;
    }

    /** "County: Kampala", "Region: Central", "National". */
    public function scopeLabel(): string
    {
        return match ($this->scope_type) {
            'national' => 'National',
            default => ucfirst($this->scope_type) . ($this->scope_value ? ': ' . $this->scope_value : ': unresolved'),
        };
    }
}
