<?php

namespace App\Models\Approval;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ApprovalWorkflowStep extends Model
{
    protected $fillable = [
        'version_id', 'step_key', 'position', 'name', 'description', 'approver_type', 'role_id', 'user_id',
        'scope', 'required_approvals', 'sla_hours', 'escalate_to_role_id', 'can_return', 'can_reject',
        'require_comment', 'if_no_approver', 'conditions',
    ];

    protected $casts = [
        'conditions' => 'array',
        'can_return' => 'boolean',
        'can_reject' => 'boolean',
        'require_comment' => 'boolean',
        'required_approvals' => 'integer',
        'sla_hours' => 'integer',
        'position' => 'integer',
    ];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function escalationRole()
    {
        return $this->belongsTo(Role::class, 'escalate_to_role_id');
    }
}
