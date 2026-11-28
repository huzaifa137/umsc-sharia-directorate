<?php

namespace App\Services;

use App\Http\Controllers\Helper;
use App\Models\InheritanceApplication;
use App\Models\RecordTombstone;
use App\Models\SearchIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Two-stage removal of a Inheritance record.
 *
 *  1. trash():   reversible. The record leaves lists, search and certificate
 *                verification, but nothing is destroyed. Reason is mandatory.
 *  2. purge():   irreversible. Documents (death certificate, will, family tree, LC1 letter) are deleted from disk, the database row
 *                is erased, the search entry goes, and a personal-data-free
 *                tombstone stays so the public verifier can say "withdrawn".
 *
 * Anything left in the recycle bin longer than RETENTION_DAYS is purged by
 * the scheduled `inheritance:purge-trash` command.
 *
 * Audit entries deliberately carry only the reference number, stage and
 * reason, never names or ID numbers, so the log itself cannot become a
 * second copy of the data that was just erased.
 */
class InheritanceRecordEraser
{
    public const RETENTION_DAYS = 30;

    /** Documents are only ever stored under these folders; refuse to delete anything else. */
    private const FILE_ROOTS = ['inheritance/', 'death_certificates/'];   // the second is where the original form stored its upload

    public function trash(InheritanceApplication $application, string $reason): void
    {
        $reason = trim($reason);

        DB::transaction(function () use ($application, $reason) {
            $application->forceFill([
                'deleted_by' => AccessControl::user()?->id,
                'deletion_reason' => $reason,
            ])->save();

            $application->delete();

            Helper::removeFromSearchIndex('inheritance', (int) $application->id);
        });

        Helper::auditTrail(
            'inheritance.moved_to_recycle_bin',
            'inheritance',
            (int) $application->id,
            'success',
            ['application_id' => $application->application_id, 'status' => $application->status],
            null,
            'Moved to recycle bin. Reason: ' . $reason
        );
    }

    public function restore(InheritanceApplication $application): void
    {
        DB::transaction(function () use ($application) {
            $application->restore();
            $application->forceFill(['deleted_by' => null, 'deletion_reason' => null])->save();

            $this->reindex($application);
        });

        Helper::auditTrail(
            'inheritance.restored',
            'inheritance',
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
    public function purge(InheritanceApplication $application, string $reason): array
    {
        $reason = trim($reason);
        $paths = $this->filePaths($application);

        $id = (int) $application->id;
        $reference = $application->application_id;
        $status = $application->status;

        DB::transaction(function () use ($application, $reason) {
            if (filled($application->application_id)) {
                RecordTombstone::updateOrCreate(
                    ['module' => 'inheritance', 'application_id' => $application->application_id],
                    [
                        'status_at_removal' => $application->status,
                        'reason' => $reason,
                        'removed_by' => AccessControl::user()?->id,
                        'officer_district' => $application->officer_district,
                        'removed_at' => now(),
                    ]
                );
            }

            Helper::removeFromSearchIndex('inheritance', (int) $application->id);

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
                Log::warning('Inheritance purge: could not delete file', ['path' => $path, 'error' => $e->getMessage()]);
            }
        }

        Helper::auditTrail(
            'inheritance.purged',
            'inheritance',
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
        InheritanceApplication::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->orderBy('id')
            ->get()
            ->each(function (InheritanceApplication $application) use ($days, &$count) {
                $this->purge($application, "Automatically erased after {$days} days in the recycle bin.");
                $count++;
            });

        return $count;
    }

    /** Stored files that belong to this record and are safe to delete. */
    public function filePaths(InheritanceApplication $application): array
    {
        $safe = function ($p) {
            if (! is_string($p) || str_contains($p, '..')) {
                return false;
            }
            foreach (self::FILE_ROOTS as $root) {
                if (str_starts_with($p, $root)) {
                    return true;
                }
            }

            return false;
        };

        return collect($application->documentPaths())->filter($safe)->unique()->values()->all();
    }

    private function reindex(InheritanceApplication $a): void
    {
        SearchIndex::updateOrCreate(
            ['module' => 'inheritance', 'reference_id' => $a->id],
            [
                'application_id' => $a->application_id,
                'title' => $a->searchTitle(),
                'keywords' => $a->searchKeywords(),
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
