<?php

namespace App\Models\Approval;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One approval chain per module. Points at the live (published) version. */
class ApprovalWorkflow extends Model
{
    protected $fillable = ['module', 'name', 'description', 'is_active', 'current_version_id', 'created_by', 'updated_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function versions()
    {
        return $this->hasMany(ApprovalWorkflowVersion::class, 'workflow_id')->orderByDesc('version');
    }

    public function currentVersion()
    {
        return $this->belongsTo(ApprovalWorkflowVersion::class, 'current_version_id');
    }

    public function draft()
    {
        return $this->hasOne(ApprovalWorkflowVersion::class, 'workflow_id')->where('status', 'draft');
    }

    public function requests()
    {
        return $this->hasMany(ApprovalRequest::class, 'workflow_id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
