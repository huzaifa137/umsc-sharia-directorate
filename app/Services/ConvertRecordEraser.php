<?php

namespace App\Services;

use App\Http\Controllers\Helper;
use App\Models\ConvertApplication;
use App\Models\RecordTombstone;
use App\Models\SearchIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Two-stage removal of a Converts record.
 *
 *  1. trash():   reversible. The record leaves lists, search and certificate
 *                verification, but nothing is destroyed. Reason is mandatory.
 *  2. purge():   irreversible. The photograph and signature are deleted from disk,
 *                the database row is erased, the search entry goes, and a
 *                personal-data-free tombstone stays so the public verifier can
 *                say "withdrawn".
 *
 * Anything left in the recycle bin longer than RETENTION_DAYS is purged by the
 * scheduled `convert:purge-trash` command.
 *
 * A conversion is among the most sensitive things a register can hold, so the
 * audit entries deliberately carry only the reference number, stage and reason,
 * never names or ID numbers: the log must not become a second copy of what was erased.
 */
class ConvertRecordEraser
{
    public const RETENTION_DAYS = 30;

    public function trash(ConvertApplication $application, string $reason): void
    {
        $reason = trim($reason);

        DB::transaction(function () use ($application, $reason) {
            $application->forceFill([
                'deleted_by' => AccessControl::user()?->id,
                'deletion_reason' => $reason,
            ])->save();

            $application->delete();

            Helper::removeFromSearchIndex('convert', (int) $application->id);
        });

        Helper::auditTrail(
            'convert.moved_to_recycle_bin',
            'convert',
            (int) $application->id,
            'success',
            ['application_id' => $application->application_id, 'status' => $application->status],
            null,
            'Moved to recycle bin. Reason: ' . $reason
        );
    }

    public function restore(ConvertApplication $application): void
    {
        DB::transaction(function () use ($application) {
            $application->restore();
            $application->forceFill(['deleted_by' => null, 'deletion_reason' => null])->save();

            $this->reindex($application);
        });

        Helper::auditTrail(
            'convert.restored',
            'convert',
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
    public function purge(ConvertApplication $application, string $reason): array
    {
        $reason = trim($reason);
        $paths = $this->filePaths($application);

        $id = (int) $application->id;
        $reference = $application->application_id;
        $status = $application->status;

        DB::transaction(function () use ($application, $reason) {
            if (filled($application->application_id)) {
                RecordTombstone::updateOrCreate(
                    ['module' => 'convert', 'application_id' => $application->application_id],
                    [
                        'status_at_removal' => $application->status,
                        'reason' => $reason,
                        'removed_by' => AccessControl::user()?->id,
                        'officer_district' => $application->officer_district,
                        'removed_at' => now(),
                    ]
                );
            }

            Helper::removeFromSearchIndex('convert', (int) $application->id);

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
                Log::warning('Convert purge: could not delete file', ['path' => $path, 'error' => $e->getMessage()]);
            }
        }

        Helper::auditTrail(
            'convert.purged',
            'convert',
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
        ConvertApplication::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->orderBy('id')
            ->get()
            ->each(function (ConvertApplication $application) use ($days, &$count) {
                $this->purge($application, "Automatically erased after {$days} days in the recycle bin.");
                $count++;
            });

        return $count;
    }

    /** Stored files that belong to this record and are safe to delete. */
    public function filePaths(ConvertApplication $application): array
    {
        $roots = ConvertApplication::FILE_ROOTS;

        return collect([
            $application->photo_path, $application->signature,
            $application->officer_signature, $application->official_stamp,
        ])
            ->filter(fn ($p) => is_string($p) && $p !== '' && ! str_contains($p, '..')
                && collect($roots)->contains(fn ($root) => str_starts_with($p, $root)))
            ->unique()
            ->values()
            ->all();
    }

    private function reindex(ConvertApplication $a): void
    {
        SearchIndex::updateOrCreate(
            ['module' => 'convert', 'reference_id' => $a->id],
            [
                'application_id' => $a->application_id,
                'title' => self::searchTitle($a),
                'keywords' => self::searchKeywords($a),
                'status' => $a->status,
                'application_date' => optional($a->created_at)->toDateString(),
                'required_role' => 1,
                'created_by' => $a->created_by,
                'officer_district' => $a->officer_district,
                'officer_county' => $a->officer_county,
            ]
        );
    }

    /** "Convert Application - Former Name TO New Name": how a record is named in search. */
    public static function searchTitle(ConvertApplication $a): string
    {
        $names = collect([trim((string) $a->former_names), trim((string) $a->new_names)])->filter()->unique();

        return 'Convert Application - ' . $names->implode(' TO ');
    }

    /** Words the global search matches on. Never includes anything about the former faith. */
    public static function searchKeywords(ConvertApplication $a): string
    {
        return implode(' ', array_filter([
            $a->application_id, $a->former_names, $a->new_names, $a->nin, $a->contact, $a->email,
            $a->father_name, $a->mother_name, $a->conversion_place, $a->mosque_name,
            $a->imam_name, $a->imam_reg, $a->guardian_name, $a->registration_number,
        ]));
    }
}
