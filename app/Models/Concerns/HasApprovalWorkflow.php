<?php

namespace App\Models\Concerns;

use App\Models\Approval\ApprovalRequest;
use App\Services\Approvals\ApprovalEngine;
use Throwable;

/**
 * Put an application model under the approval workflow.
 *
 *  - a new record that starts life as "pending" is submitted automatically;
 *  - sending a record to the recycle bin hides its request from every queue,
 *    restoring it brings the request back.
 *
 * Failures here are reported but never block lodging an application.
 */
trait HasApprovalWorkflow
{
    public static function bootHasApprovalWorkflow(): void
    {
        static::created(function ($model) {
            try {
                ApprovalEngine::make()->ensure($model);
            } catch (Throwable $e) {
                report($e);
            }
        });

        if (method_exists(static::class, 'bootSoftDeletes')) {
            static::deleted(function ($model) {
                if (!$model->isForceDeleting()) {
                    static::flagApproval($model, true);
                }
            });
            static::restored(fn ($model) => static::flagApproval($model, false));
        }
    }

    private static function flagApproval($model, bool $suspended): void
    {
        try {
            ApprovalRequest::where('approvable_type', $model::class)
                ->where('approvable_id', $model->getKey())
                ->update(['suspended' => $suspended]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function approvalRequest()
    {
        return $this->morphOne(ApprovalRequest::class, 'approvable');
    }
}
