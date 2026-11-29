<?php

namespace App\Services\Approvals;

use App\Http\Controllers\GuardianshipController;
use App\Http\Controllers\Helper;
use App\Http\Controllers\InheritanceController;
use App\Models\ConvertApplication;
use App\Models\DivorceApplication;
use App\Models\GuardianshipApplication;
use App\Models\InheritanceApplication;
use App\Models\NikkahApplication;
use App\Models\SearchIndex;
use App\Models\User;
use App\Services\RecordSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Everything the approval engine needs to know about a module, in one place.
 *
 * The engine never writes to an application table directly. It asks this
 * registry to move the record to its final state, so the legacy `status`
 * column (which every dashboard, certificate, search result and public
 * verification page already reads) stays the single source of truth and each
 * module's own rules (guardianship expiry, inheritance readiness ...) are kept.
 *
 * To put a NEW module under approval: add it to MODULES, give its model the
 * HasApprovalWorkflow trait, run `php artisan approvals:install`.
 */
class ModuleRegistry
{
    /**
     * `cancelled_status` is what the legacy column shows for a cancelled case.
     * The module vocabulary has no "cancelled", and adding one would change
     * every dashboard count, so cancelled cases read as "rejected" there while
     * the approval request keeps the true state. Change it here if you later
     * add a real status.
     */
    private const MODULES = [
        'nikah' => ['label' => 'Nikah', 'icon' => 'bx-heart', 'model' => NikkahApplication::class, 'done' => 'approved', 'done_label' => 'Approved'],
        'divorce' => ['label' => 'Divorce', 'icon' => 'bx-unlink', 'model' => DivorceApplication::class, 'done' => 'accomplished', 'done_label' => 'Accomplished'],
        'inheritance' => ['label' => 'Inheritance', 'icon' => 'bx-pie-chart-alt', 'model' => InheritanceApplication::class, 'done' => 'accomplished', 'done_label' => 'Accomplished'],
        'guardianship' => ['label' => 'Guardianship', 'icon' => 'bx-shield-quarter', 'model' => GuardianshipApplication::class, 'done' => 'accomplished', 'done_label' => 'Approved'],
        'convert' => ['label' => 'Converts', 'icon' => 'bx-user-plus', 'model' => ConvertApplication::class, 'done' => 'accomplished', 'done_label' => 'Certified'],
    ];

    public const PENDING = 'submitted';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'rejected';

    /** Fields never offered in the condition builder. */
    private const HIDDEN_FIELDS = ['id', 'password', 'deleted_at', 'created_at', 'updated_at', 'created_by', 'reviewed_by', 'status'];

    public function all(): array
    {
        return self::MODULES;
    }

    public function keys(): array
    {
        return array_keys(self::MODULES);
    }

    public function has(?string $module): bool
    {
        return $module !== null && isset(self::MODULES[$module]);
    }

    public function get(string $module): array
    {
        return self::MODULES[$module] ?? throw new ApprovalException("Unknown module \"{$module}\".");
    }

    public function label(string $module): string
    {
        return self::MODULES[$module]['label'] ?? ucfirst($module);
    }

    public function icon(string $module): string
    {
        return self::MODULES[$module]['icon'] ?? 'bx-file';
    }

    public function permission(string $module): string
    {
        return "{$module}.approve";
    }

    public function moduleOf(Model|string $record): ?string
    {
        $class = is_string($record) ? $record : $record::class;

        foreach (self::MODULES as $key => $cfg) {
            if ($cfg['model'] === $class) {
                return $key;
            }
        }

        return null;
    }

    public function find(string $module, int $id): ?Model
    {
        $class = $this->get($module)['model'];

        return $class::withTrashed()->find($id);
    }

    public function title(string $module, Model $record): string
    {
        try {
            $title = trim((string) (RecordSchema::for($module)['title'])($record));
        } catch (\Throwable) {
            $title = '';
        }

        return $title !== '' ? $title : ($record->application_id ?? ucfirst($module) . ' #' . $record->getKey());
    }

    public function url(string $module, int $id): string
    {
        return url("/records/{$module}/{$id}");
    }

    public function isPending(Model $record): bool
    {
        return in_array(strtolower((string) $record->status), [self::PENDING, 'pending'], true);
    }

    public function isDone(string $module, Model $record): bool
    {
        return strtolower((string) $record->status) === $this->get($module)['done'];
    }

    /** Columns a condition may look at (e.g. total_estate_value > 500000000). */
    public function conditionFields(string $module): array
    {
        $table = (new ($this->get($module)['model']))->getTable();

        return collect(Schema::getColumnListing($table))
            ->reject(fn ($c) => in_array($c, self::HIDDEN_FIELDS, true) || str_ends_with($c, '_path') || str_ends_with($c, '_id') && $c !== 'application_id')
            ->values()
            ->all();
    }

    /* ------------------------------------------------------------------
     * Guards: problems that must be fixed before the FINAL approval.
     * Same rules the legacy status endpoints enforce.
     * ------------------------------------------------------------------ */

    /** @return string[] */
    public function finalApprovalProblems(string $module, Model $record): array
    {
        return match ($module) {
            'divorce' => $this->linkedNikahProblem($record, 'This divorce cannot be finalised.'),
            'inheritance' => $this->inheritanceProblems($record),
            'guardianship' => $this->guardianshipProblems($record),
            default => [],
        };
    }

    private function linkedNikahProblem(Model $record, string $prefix): array
    {
        if (!$record->nikah_reference) {
            return [];
        }

        $marriage = NikkahApplication::where('application_id', $record->nikah_reference)->first();

        return (!$marriage || $marriage->status !== 'approved')
            ? ["{$prefix} The linked Nikah record {$record->nikah_reference} no longer has an issued certificate."]
            : [];
    }

    private function inheritanceProblems(Model $record): array
    {
        $record->loadMissing(['heirs', 'properties', 'members']);

        return app(InheritanceController::class)->readinessProblems($record);
    }

    private function guardianshipProblems(Model $record): array
    {
        if ($record->guardianship_type !== 'incapacitated' && $record->ward_dob
            && (int) $record->ward_dob->age >= GuardianshipController::MAJORITY_AGE) {
            return ['The ward is now over ' . GuardianshipController::MAJORITY_AGE . ', so this guardianship cannot be approved.'];
        }

        return [];
    }

    /* ------------------------------------------------------------------
     * Final-state writers
     * ------------------------------------------------------------------ */

    public function applyApproved(string $module, Model $record, ?User $actor): void
    {
        $old = $record->status;
        $changes = [
            'status' => $this->get($module)['done'],
            'reviewed_by' => $actor?->id,
            'approved_at' => now(),
            'rejected_at' => null,
            'rejection_reason' => null,
        ];

        if ($module === 'convert') {
            $changes['officer_name'] = $actor ? trim($actor->firstname . ' ' . $actor->lastname) : $record->officer_name;
            $changes['officer_position'] = $actor?->role?->name ?? $record->officer_position;
            $changes['verification_date'] = now()->toDateString();
        }

        $record->forceFill($changes);

        // A fixed guardianship period starts the day it is approved.
        if ($module === 'guardianship' && $record->guardianship_duration === 'specific_period') {
            $record->expiry_date = $record->duration_months
                ? $record->approved_at->copy()->addMonths((int) $record->duration_months)->format('Y-m-d')
                : null;
        }

        $record->save();
        $this->sync($module, $record, $old, null);
    }

    public function applyRejected(string $module, Model $record, ?User $actor, string $reason, string $prefix = 'Rejected'): void
    {
        $old = $record->status;
        $record->forceFill([
            'status' => self::REJECTED,
            'reviewed_by' => $actor?->id,
            'approved_at' => null,
            'rejected_at' => now(),
            'rejection_reason' => mb_substr($reason, 0, 500),
        ]);

        if ($module === 'guardianship') {
            $record->expiry_date = null;
        }

        $record->save();
        $this->sync($module, $record, $old, $prefix . '. Reason: ' . $reason);
    }

    public function applyReopened(string $module, Model $record, ?User $actor, string $reason): void
    {
        $old = $record->status;
        $record->forceFill([
            'status' => self::PENDING,
            'reviewed_by' => $actor?->id,
            'approved_at' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ]);

        if ($module === 'guardianship') {
            $record->expiry_date = null;
        }

        $record->save();
        $this->sync($module, $record, $old, 'Reopened for approval. Reason: ' . $reason);
    }

    private function sync(string $module, Model $record, ?string $old, ?string $note): void
    {
        SearchIndex::where('module', $module)->where('reference_id', $record->id)->update(['status' => $record->status]);

        // Same action name the legacy endpoints used, so the Activity Log reads the same.
        Helper::auditTrail(
            "{$module}.status_changed",
            $module,
            (int) $record->id,
            'success',
            ['application_id' => $record->application_id, 'status' => $old],
            ['status' => $record->status],
            $note
        );
    }
}
