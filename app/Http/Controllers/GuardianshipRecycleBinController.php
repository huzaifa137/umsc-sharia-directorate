<?php

namespace App\Http\Controllers;

use App\Models\GuardianshipApplication;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\GuardianshipRecordEraser;
use Illuminate\Http\Request;

class GuardianshipRecycleBinController extends Controller
{
    public function restore(int $id, GuardianshipRecordEraser $eraser)
    {
        $application = AccessControl::scopeApplications(GuardianshipApplication::onlyTrashed())->findOrFail($id);

        $eraser->restore($application);

        return response()->json(['success' => true, 'message' => 'Application restored.']);
    }

    public function purge(Request $request, int $id, GuardianshipRecordEraser $eraser)
    {
        abort_unless(AccessControl::hasFullAccess(), 403, 'Only the Director can erase a record permanently.');

        $data = $request->validate([
            'reason' => 'required|string|min:5|max:500',
            'confirm' => 'required|string',
        ]);

        $application = AccessControl::scopeApplications(GuardianshipApplication::onlyTrashed())->findOrFail($id);

        // The person must type the reference number: a deliberate act, not a mis-click.
        if (strcasecmp(trim($data['confirm']), (string) $application->application_id) !== 0) {
            return response()->json([
                'success' => false,
                'message' => 'The reference number you typed does not match this record.',
            ], 422);
        }

        $result = $eraser->purge($application, $data['reason']);

        $message = 'Record erased permanently, including ' . $result['files_removed'] . ' stored file(s).';
        if ($result['files_failed']) {
            $message .= ' ' . count($result['files_failed']) . ' file(s) could not be deleted and were logged for a manual sweep.';
        }

        return response()->json(['success' => true, 'message' => $message]);
    }
}
