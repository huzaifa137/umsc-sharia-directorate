<?php

namespace App\Models\Approval;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ApprovalWorkflowVersion extends Model
{
    /** Rules every version carries. Anything missing falls back to these. */
    public const DEFAULT_SETTINGS = [
        'resubmit_mode' => 'resume',          // resume = back to the step that sent it back, restart = from step 1
        'allow_requester_cancel' => true,     // originator may withdraw while it is still open
        'allow_self_approval' => false,       // can the person who lodged a record also approve it?
        'separation_of_duties' => true,       // one person may sign only ONE step of the same request
        'auto_skip_lower_levels' => true,     // lodged by a District Khadhi? County Sheikh step is skipped
        'default_sla_hours' => 72,
    ];

    protected $fillable = [
        'workflow_id', 'version', 'status', 'change_note', 'settings',
        'published_at', 'published_by', 'created_by',
    ];

    protected $casts = [
        'settings' => 'array',
        'published_at' => 'datetime',
    ];

    public function workflow()
    {
        return $this->belongsTo(ApprovalWorkflow::class, 'workflow_id');
    }

    public function steps()
    {
        return $this->hasMany(ApprovalWorkflowStep::class, 'version_id')->orderBy('position');
    }

    public function publisher()
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function setting(string $key)
    {
        return ($this->settings[$key] ?? null) ?? (self::DEFAULT_SETTINGS[$key] ?? null);
    }

    public function allSettings(): array
    {
        return array_merge(self::DEFAULT_SETTINGS, $this->settings ?? []);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
