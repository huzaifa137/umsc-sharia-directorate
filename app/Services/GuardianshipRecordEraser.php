<?php

namespace App\Services;

use App\Http\Controllers\Helper;
use App\Models\GuardianshipApplication;
use App\Models\RecordTombstone;
use App\Models\SearchIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Two-stage removal of a Guardianship record.
 *
 *  1. trash():   reversible. The record leaves lists, search and certificate
 *                verification, but nothing is destroyed. Reason is mandatory.
 *  2. purge():   irreversible. Photos and documents are deleted from disk, the database row
 *                is erased, the search entry goes, and a personal-data-free
 *                tombstone stays so the public verifier can say "withdrawn".
 *
 * Anything left in the recycle bin longer than RETENTION_DAYS is purged by
 * the scheduled `guardianship:purge-trash` command.
 *
 * Audit entries deliberately carry only the reference number, stage and
 * reason, never names or ID numbers, so the log itself cannot become a
 * second copy of the data that was just erased.
 */
class GuardianshipRecordEraser
{
    public const RETENTION_DAYS = 30;

    /** Photos and documents are only ever stored under this folder; refuse to delete anything else. */
    private const FILE_ROOT = 'guardianship/';

    public function trash(GuardianshipApplication $application, string $reason): void
    {
        $reason = trim($reason);

        DB::transaction(function () use ($application, $reason) {
            $application->forceFill([
                'deleted_by' => AccessControl::user()?->id,
                'deletion_reason' => $reason,
            ])->save();

            $application->delete();

            Helper::removeFromSearchIndex('guardianship', (int) $application->id);
        });

        Helper::auditTrail(
            'guardianship.moved_to_recycle_bin',
            'guardianship',
            (int) $application->id,
            'success',
            ['application_id' => $application->application_id, 'status' => $application->status],
            null,
            'Moved to recycle bin. Reason: ' . $reason
        );
    }

    public function restore(GuardianshipApplication $application): void
    {
        DB::transaction(function () use ($application) {
            $application->restore();
            $application->forceFill(['deleted_by' => null, 'deletion_reason' => null])->save();

            $this->reindex($application);
        });

        Helper::auditTrail(
            'guardianship.restored',
            'guardianship',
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
    public function purge(GuardianshipApplication $application, string $reason): array
    {
        $reason = trim($reason);
        $paths = $this->filePaths($application);

        $id = (int) $application->id;
        $reference = $application->application_id;
        $status = $application->status;

        DB::transaction(function () use ($application, $reason) {
            if (filled($application->application_id)) {
                RecordTombstone::updateOrCreate(
                    ['module' => 'guardianship', 'application_id' => $application->application_id],
                    [
                        'status_at_removal' => $application->status,
                        'reason' => $reason,
                        'removed_by' => AccessControl::user()?->id,
                        'officer_district' => $application->officer_district,
                        'removed_at' => now(),
                    ]
                );
            }

            Helper::removeFromSearchIndex('guardianship', (int) $application->id);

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
                Log::warning('Guardianship purge: could not delete file', ['path' => $path, 'error' => $e->getMessage()]);
            }
        }

        Helper::auditTrail(
            'guardianship.purged',
            'guardianship',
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
        GuardianshipApplication::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->orderBy('id')
            ->get()
            ->each(function (GuardianshipApplication $application) use ($days, &$count) {
                $this->purge($application, "Automatically erased after {$days} days in the recycle bin.");
                $count++;
            });

        return $count;
    }

    /** Stored files that belong to this record and are safe to delete. */
    public function filePaths(GuardianshipApplication $application): array
    {
        return collect(array_map(fn ($column) => $application->{$column}, GuardianshipApplication::FILE_FIELDS))
            ->filter(fn ($p) => is_string($p) && str_starts_with($p, self::FILE_ROOT) && ! str_contains($p, '..'))
            ->unique()
            ->values()
            ->all();
    }

    private function reindex(GuardianshipApplication $a): void
    {
        SearchIndex::updateOrCreate(
            ['module' => 'guardianship', 'reference_id' => $a->id],
            [
                'application_id' => $a->application_id,
                'title' => 'Guardianship Application - ' . $a->ward_name,
                'keywords' => implode(' ', array_filter([
                    $a->application_id, $a->ward_name, $a->birth_certificate_number,
                    $a->father_name, $a->mother_name,
                    $a->guardian_name, $a->guardian_nin, $a->guardian_phone, $a->guardian_email,
                    $a->imam_name, $a->imam_reg_number, $a->mosque_name, $a->qadhi_area,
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
