<?php

namespace App\Models\Approval;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ApprovalRequest extends Model
{
    public const OPEN = ['in_progress', 'returned'];

    public const STATUS_LABELS = [
        'in_progress' => 'In progress',
        'returned' => 'Sent back',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'reference', 'workflow_id', 'version_id', 'module', 'approvable_type', 'approvable_id',
        'subject_reference', 'subject_title', 'status', 'priority', 'current_step_id', 'cycle', 'requested_by',
        'officer_region', 'officer_district', 'officer_county', 'resubmit_mode', 'allow_requester_cancel',
        'allow_self_approval', 'separation_of_duties', 'suspended', 'submitted_at', 'due_at', 'completed_at', 'completed_by',
        'outcome_reason', 'lock_version', 'last_action_at', 'last_hash', 'meta',
    ];

    protected $casts = [
        'meta' => 'array',
        'allow_requester_cancel' => 'boolean',
        'allow_self_approval' => 'boolean',
        'separation_of_duties' => 'boolean',
        'suspended' => 'boolean',
        'submitted_at' => 'datetime',
        'due_at' => 'datetime',
        'completed_at' => 'datetime',
        'last_action_at' => 'datetime',
    ];

    public function workflow()
    {
        return $this->belongsTo(ApprovalWorkflow::class, 'workflow_id');
    }

    public function version()
    {
        return $this->belongsTo(ApprovalWorkflowVersion::class, 'version_id');
    }

    public function approvable()
    {
        return $this->morphTo();
    }

    public function steps()
    {
        return $this->hasMany(ApprovalRequestStep::class, 'request_id')->orderBy('position');
    }

    public function currentStep()
    {
        return $this->belongsTo(ApprovalRequestStep::class, 'current_step_id');
    }

    public function actions()
    {
        return $this->hasMany(ApprovalAction::class, 'request_id')->orderBy('seq');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function completer()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'in_progress' && $this->currentStep?->due_at?->isPast() === true;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }

    public function scopeOpen($q)
    {
        return $q->whereIn('status', self::OPEN);
    }
}
