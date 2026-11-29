<?php

namespace App\Services\Approvals;

use App\Models\Approval\ApprovalReason;
use App\Services\AccessControl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

/**
 * Keeps the OLD status buttons (list pages, the "Change status" modal) honest.
 *
 * Each module's updateStatus() endpoint calls handle() first. If the record is
 * under an approval workflow, the click is translated into a real chain action
 * for the logged-in officer, or refused with a pointer to the case page. If the
 * module has no active workflow, handle() returns null and the legacy code runs.
 */
class ApprovalBridge
{
    public static function handle(string $module, Model $application, string $newStatus, ?string $reason): ?JsonResponse
    {
        $engine = ApprovalEngine::make();
        $modules = $engine->modules;
        $request = $engine->requestFor($application) ?? ($modules->isPending($application) ? $engine->ensure($application) : null);

        if (!$request) {
            return null;
        }

        $actor = AccessControl::user();
        $caseUrl = route('approvals.show', $request);
        $done = [$modules->get($module)['done'], 'active'];

        try {
            if (in_array($newStatus, $done, true)) {
                if ($request->isOpen()) {
                    $request = $engine->approve($request, $actor, null);
                    $msg = $request->status === 'approved' ? 'Approved. The record is finalised.' : 'Your approval is recorded. The case moved to "' . ($request->currentStep?->name ?? 'the next step') . '".';

                    return response()->json(['success' => true, 'message' => $msg, 'status' => $application->fresh()->status]);
                }
            } elseif ($newStatus === 'rejected') {
                if ($request->isOpen()) {
                    $code = ApprovalReason::where('type', 'reject')->where('is_active', true)->orderByRaw("code = 'other' desc")->value('code');
                    $engine->reject($request, $actor, $code, $reason);

                    return response()->json(['success' => true, 'message' => 'Rejected.', 'status' => $application->fresh()->status]);
                }
            } elseif ($newStatus === 'submitted' && !$request->isOpen()) {
                $engine->reopen($request, $actor, 'Reopened from the applications list by ' . $actor->full_name . '.');

                return response()->json(['success' => true, 'message' => 'Reopened. The case is back in the approval chain.', 'status' => $application->fresh()->status]);
            }
        } catch (ApprovalException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'redirect' => $caseUrl], $e->httpStatus);
        }

        return response()->json([
            'success' => false,
            'message' => 'This case is ' . strtolower($request->statusLabel()) . ' in the approval chain. Open the case to see the trail and act on it.',
            'redirect' => $caseUrl,
        ], 422);
    }
}
