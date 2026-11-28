<?php

namespace App\Services;

use App\Http\Controllers\Helper;
use App\Models\NikkahApplication;
use App\Models\RecordTombstone;
use App\Models\SearchIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Two-stage removal of a Nikah record.
 *
 *  1. trash():   reversible. The record leaves lists, search and certificate
 *                verification, but nothing is destroyed. Reason is mandatory.
 *  2. purge():   irreversible. Photos are deleted from disk, the database row
 *                is erased, the search entry goes, and a personal-data-free
 *                tombstone stays so the public verifier can say "withdrawn".
 *
 * Anything left in the recycle bin longer than RETENTION_DAYS is purged by
 * the scheduled `nikah:purge-trash` command.
 *
 * Audit entries deliberately carry only the reference number, stage and
 * reason, never names or ID numbers, so the log itself cannot become a
 * second copy of the data that was just erased.
 */
class NikahRecordEraser
{
    public const RETENTION_DAYS = 30;

    /** Photos are only ever stored under this folder; refuse to delete anything else. */
    private const FILE_ROOT = 'nikkah/';

    public function trash(NikkahApplication $application, string $reason): void
    {
        $reason = trim($reason);

        DB::transaction(function () use ($application, $reason) {
            $application->forceFill([
                'deleted_by' => AccessControl::user()?->id,
                'deletion_reason' => $reason,
            ])->save();

            $application->delete();

            Helper::removeFromSearchIndex('nikah', (int) $application->id);
        });

        Helper::auditTrail(
            'nikah.moved_to_recycle_bin',
            'nikah',
            (int) $application->id,
            'success',
            ['application_id' => $application->application_id, 'status' => $application->status],
            null,
            'Moved to recycle bin. Reason: ' . $reason
        );
    }

    public function restore(NikkahApplication $application): void
    {
        DB::transaction(function () use ($application) {
            $application->restore();
            $application->forceFill(['deleted_by' => null, 'deletion_reason' => null])->save();

            $this->reindex($application);
        });

        Helper::auditTrail(
            'nikah.restored',
            'nikah',
            (int) $application->id,
            'success',
            null,
            ['application_id' => $application->application_id, 'status' => $application->status],
            'Restored from recycle bin.'
        );
    }

    /**
     * Erase a record for good. Works on a record that is already in the
     * recycle bin or on a live one.
     *
     * @return array{files_removed:int, files_failed:string[]}
     */
    public function purge(NikkahApplication $application, string $reason): array
    {
        $reason = trim($reason);
        $paths = $this->filePaths($application);

        $id = (int) $application->id;
        $reference = $application->application_id;
        $status = $application->status;

        DB::transaction(function () use ($application, $reason) {
            if (filled($application->application_id)) {
                RecordTombstone::updateOrCreate(
                    ['module' => 'nikah', 'application_id' => $application->application_id],
                    [
                        'status_at_removal' => $application->status,
                        'reason' => $reason,
                        'removed_by' => AccessControl::user()?->id,
                        'officer_district' => $application->officer_district,
                        'removed_at' => now(),
                    ]
                );
            }

            Helper::removeFromSearchIndex('nikah', (int) $application->id);

            $application->forceDelete();
        });

        // Files go after the database commit: if a file cannot be removed the
        // record is still gone, and the path is logged for a manual sweep.
        $removed = 0;
        $failed = [];
        $disk = Storage::disk('public');

        foreach ($paths as $path) {
            try {
                if (! $disk->exists($path)) {
                    continue;
                }
                $disk->delete($path) ? $removed++ : $failed[] = $path;
            } catch (\Throwable $e) {
                $failed[] = $path;
                Log::warning('Nikah purge: could not delete file', ['path' => $path, 'error' => $e->getMessage()]);
            }
        }

        Helper::auditTrail(
            'nikah.purged',
            'nikah',
            $id,
            $failed ? 'failed' : 'success',
            ['application_id' => $reference, 'status' => $status],
            ['files_removed' => $removed, 'files_failed' => $failed],
            'Permanently erased. Reason: ' . $reason
                . ($failed ? ' (' . count($failed) . ' file(s) could not be deleted and need a manual sweep.)' : '')
        );

        return ['files_removed' => $removed, 'files_failed' => $failed];
    }

    /** Purge everything that has sat in the recycle bin longer than $days. */
    public function purgeExpired(int $days = self::RETENTION_DAYS): int
    {
        $count = 0;

        // get(), not chunk()/each(): rows are deleted while we walk them, which
        // would make offset-based chunking skip records.
        NikkahApplication::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->orderBy('id')
            ->get()
            ->each(function (NikkahApplication $application) use ($days, &$count) {
                $this->purge($application, "Automatically erased after {$days} days in the recycle bin.");
                $count++;
            });

        return $count;
    }

    /** Stored files that belong to this record and are safe to delete. */
    public function filePaths(NikkahApplication $application): array
    {
        return collect([$application->groom_photo_path, $application->bride_photo_path])
            ->filter(fn ($p) => is_string($p) && str_starts_with($p, self::FILE_ROOT) && ! str_contains($p, '..'))
            ->unique()
            ->values()
            ->all();
    }

    private function reindex(NikkahApplication $a): void
    {
        $title = collect([
            trim($a->groom_given_name . ' ' . $a->groom_surname),
            trim($a->bride_given_name . ' ' . $a->bride_surname),
        ])->filter()->implode(' And ');

        SearchIndex::updateOrCreate(
            ['module' => 'nikah', 'reference_id' => $a->id],
            [
                'application_id' => $a->application_id,
                'title' => 'Nikah Application - ' . $title,
                'keywords' => implode(' ', array_filter([
                    $a->application_id,
                    $a->groom_given_name, $a->groom_surname, $a->groomNIN, $a->groom_email,
                    $a->bride_given_name, $a->bride_surname, $a->brideNIN, $a->bride_email,
                    $a->groom_father_given_name, $a->groom_father_surname, $a->groom_father_nin, $a->groomFatherDistrict,
                    $a->groom_mother_given_name, $a->groom_mother_surname,
                ])),
                'status' => $a->status,
                'application_date' => optional($a->created_at)->toDateString(),
                'required_role' => 1,
                'created_by' => $a->created_by,
                'officer_district' => $a->officer_district,
                'officer_county' => $a->officer_county,
            ]
        );
    }
}
