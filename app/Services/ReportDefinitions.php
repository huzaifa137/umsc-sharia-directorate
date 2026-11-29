<?php

namespace App\Services;

use App\Models\ConsultancyApplication;
use App\Models\ConvertApplication;
use App\Models\DivorceApplication;
use App\Models\GuardianshipApplication;
use App\Models\InheritanceApplication;
use App\Models\NikkahApplication;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for what a "report" looks like per module — used
 * by both the on-screen preview table and the PDF/CSV/Word exporters, so
 * they never drift out of sync with each other.
 */
class ReportDefinitions
{
    public static function modules(): array
    {
        return [
            'nikah' => 'Nikah',
            'divorce' => 'Divorce',
            'inheritance' => 'Inheritance',
            'guardianship' => 'Guardianship',
            'convert' => 'Converts',
            'consultancy' => 'Consultancy',
        ];
    }

    /** Accent colour, icon and the columns a free-text search looks in, per module. */
    public static function meta(string $module): array
    {
        return match ($module) {
            'nikah' => ['color' => '#136a3b', 'icon' => 'bx-heart', 'dashboard' => 'nikah-dashboard',
                'search' => ['application_id', 'groom_given_name', 'groom_surname', 'bride_given_name', 'bride_surname']],
            'divorce' => ['color' => '#b45309', 'icon' => 'bx-unlink', 'dashboard' => 'divorce-dashboard',
                'search' => ['application_id', 'groom_given_name', 'groom_surname', 'bride_given_name', 'bride_surname']],
            'inheritance' => ['color' => '#0e7490', 'icon' => 'bx-balance', 'dashboard' => 'inheritance-dashboard',
                'search' => ['application_id', 'deceased_name', 'applicant_name']],
            'guardianship' => ['color' => '#6d28d9', 'icon' => 'bx-shield-alt-2', 'dashboard' => 'guardianship-dashboard',
                'search' => ['application_id', 'ward_name', 'guardian_name']],
            'convert' => ['color' => '#be185d', 'icon' => 'bx-refresh', 'dashboard' => 'convert-dashboard',
                'search' => ['application_id', 'former_names', 'new_names']],
            'consultancy' => ['color' => '#5d6b62', 'icon' => 'bx-conversation', 'dashboard' => 'consultancy/dashboard',
                'search' => ['application_id', 'applicant_name', 'subject', 'applicant_phone']],
            default => ['color' => '#136a3b', 'icon' => 'bx-bar-chart-alt-2', 'dashboard' => 'user-dashboard', 'search' => ['application_id']],
        };
    }

    public static function for(string $module): array
    {
        return match ($module) {
            'nikah' => [
                'title' => 'Nikah Applications Report',
                'permission' => 'nikah.view',
                'model' => NikkahApplication::class,
                'statusOptions' => ['submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected'],
                'columns' => [
                    ['key' => 'application_id', 'label' => 'Application ID', 'weight' => 1.3],
                    ['key' => 'groom', 'label' => 'Groom', 'weight' => 1.4],
                    ['key' => 'bride', 'label' => 'Bride', 'weight' => 1.4],
                    ['key' => 'district', 'label' => 'District', 'weight' => 1.1],
                    ['key' => 'status', 'label' => 'Status', 'weight' => 0.8],
                    ['key' => 'date', 'label' => 'Date', 'weight' => 0.9],
                ],
                'map' => fn ($a) => [
                    'application_id' => $a->application_id,
                    'groom' => trim(($a->groom_given_name ?? '') . ' ' . ($a->groom_surname ?? '')),
                    'bride' => trim(($a->bride_given_name ?? '') . ' ' . ($a->bride_surname ?? '')),
                    'district' => $a->officer_district ?? '-',
                    'status' => ucfirst($a->status ?? '-'),
                    'date' => optional($a->created_at)->format('d M Y') ?? '-',
                ],
            ],

            'divorce' => [
                'title' => 'Divorce Applications Report',
                'permission' => 'divorce.view',
                'model' => DivorceApplication::class,
                'statusOptions' => ['submitted' => 'Submitted', 'accomplished' => 'Accomplished', 'rejected' => 'Rejected'],
                'columns' => [
                    ['key' => 'application_id', 'label' => 'Application ID', 'weight' => 1.3],
                    ['key' => 'husband', 'label' => 'Husband', 'weight' => 1.3],
                    ['key' => 'wife', 'label' => 'Wife', 'weight' => 1.3],
                    ['key' => 'type', 'label' => 'Type', 'weight' => 0.9],
                    ['key' => 'district', 'label' => 'District', 'weight' => 1.1],
                    ['key' => 'status', 'label' => 'Status', 'weight' => 0.8],
                    ['key' => 'date', 'label' => 'Date', 'weight' => 0.9],
                ],
                'map' => fn ($a) => [
                    'application_id' => $a->application_id,
                    'husband' => trim(($a->groom_given_name ?? '') . ' ' . ($a->groom_surname ?? '')),
                    'wife' => trim(($a->bride_given_name ?? '') . ' ' . ($a->bride_surname ?? '')),
                    'type' => ucfirst($a->divorce_type ?? '-'),
                    'district' => $a->officer_district ?? '-',
                    'status' => ucfirst($a->status ?? '-'),
                    'date' => optional($a->created_at)->format('d M Y') ?? '-',
                ],
            ],

            'inheritance' => [
                'title' => 'Inheritance Applications Report',
                'permission' => 'inheritance.view',
                'model' => InheritanceApplication::class,
                'statusOptions' => ['submitted' => 'Submitted', 'accomplished' => 'Accomplished', 'rejected' => 'Rejected'],
                'columns' => [
                    ['key' => 'application_id', 'label' => 'Application ID', 'weight' => 1.2],
                    ['key' => 'deceased', 'label' => 'Deceased', 'weight' => 1.3],
                    ['key' => 'applicant', 'label' => 'Applicant', 'weight' => 1.3],
                    ['key' => 'estate_value', 'label' => 'Estate Value (UGX)', 'weight' => 1.2],
                    ['key' => 'district', 'label' => 'District', 'weight' => 1.0],
                    ['key' => 'status', 'label' => 'Status', 'weight' => 0.8],
                    ['key' => 'date', 'label' => 'Date', 'weight' => 0.9],
                ],
                'map' => fn ($a) => [
                    'application_id' => $a->application_id,
                    'deceased' => $a->deceased_name ?? '-',
                    'applicant' => $a->applicant_name ?? '-',
                    'estate_value' => $a->total_estate_value !== null ? number_format((float) $a->total_estate_value) : '-',
                    'district' => $a->officer_district ?? '-',
                    'status' => ucfirst($a->status ?? '-'),
                    'date' => optional($a->created_at)->format('d M Y') ?? '-',
                ],
            ],

            'guardianship' => [
                'title' => 'Guardianship Applications Report',
                'permission' => 'guardianship.view',
                'model' => GuardianshipApplication::class,
                'statusOptions' => ['pending' => 'Pending', 'active' => 'Active', 'accomplished' => 'Approved', 'rejected' => 'Rejected'],
                'columns' => [
                    ['key' => 'application_id', 'label' => 'Application ID', 'weight' => 1.2],
                    ['key' => 'ward', 'label' => 'Ward', 'weight' => 1.2],
                    ['key' => 'guardian', 'label' => 'Guardian', 'weight' => 1.2],
                    ['key' => 'relationship', 'label' => 'Relationship', 'weight' => 1.0],
                    ['key' => 'district', 'label' => 'District', 'weight' => 1.0],
                    ['key' => 'status', 'label' => 'Status', 'weight' => 0.8],
                    ['key' => 'date', 'label' => 'Date', 'weight' => 0.9],
                ],
                'map' => fn ($a) => [
                    'application_id' => $a->application_id,
                    'ward' => $a->ward_name ?? '-',
                    'guardian' => $a->guardian_name ?? '-',
                    'relationship' => $a->relationship_to_ward ?? '-',
                    'district' => $a->officer_district ?? '-',
                    'status' => ucfirst($a->status ?? '-'),
                    'date' => optional($a->created_at)->format('d M Y') ?? '-',
                ],
            ],

            'convert' => [
                'title' => 'Convert Applications Report',
                'permission' => 'convert.view',
                'model' => ConvertApplication::class,
                'statusOptions' => ['submitted' => 'Pending', 'accomplished' => 'Certified', 'rejected' => 'Rejected'],
                'columns' => [
                    ['key' => 'application_id', 'label' => 'Application ID', 'weight' => 1.2],
                    ['key' => 'former_name', 'label' => 'Former Name', 'weight' => 1.3],
                    ['key' => 'new_name', 'label' => 'New Name', 'weight' => 1.3],
                    ['key' => 'former_religion', 'label' => 'Former Religion', 'weight' => 1.1],
                    ['key' => 'district', 'label' => 'District', 'weight' => 1.0],
                    ['key' => 'status', 'label' => 'Status', 'weight' => 0.8],
                    ['key' => 'date', 'label' => 'Date', 'weight' => 0.9],
                ],
                'map' => fn ($a) => [
                    'application_id' => $a->application_id,
                    'former_name' => $a->former_names ?? '-',
                    'new_name' => $a->new_names ?? '-',
                    'former_religion' => $a->former_religion ?? '-',
                    'district' => $a->officer_district ?? '-',
                    'status' => ucfirst($a->status ?? '-'),
                    'date' => optional($a->created_at)->format('d M Y') ?? '-',
                ],
            ],

            'consultancy' => [
                'title' => 'Consultancy Requests Report',
                'permission' => 'consultancy.view',
                'model' => ConsultancyApplication::class,
                'statusOptions' => [
                    'submitted' => 'Submitted', 'under_review' => 'Under review', 'reviewed' => 'Reviewed',
                    'approved' => 'Approved', 'accomplished' => 'Completed', 'rejected' => 'Rejected',
                ],
                'columns' => [
                    ['key' => 'application_id', 'label' => 'Application ID', 'weight' => 1.2],
                    ['key' => 'applicant', 'label' => 'Applicant', 'weight' => 1.3],
                    ['key' => 'type', 'label' => 'Type', 'weight' => 1.1],
                    ['key' => 'subject', 'label' => 'Subject', 'weight' => 1.8],
                    ['key' => 'urgency', 'label' => 'Urgency', 'weight' => 0.8],
                    ['key' => 'district', 'label' => 'District', 'weight' => 1.0],
                    ['key' => 'status', 'label' => 'Status', 'weight' => 0.9],
                    ['key' => 'date', 'label' => 'Date', 'weight' => 0.9],
                ],
                'map' => fn ($a) => [
                    'application_id' => $a->application_id,
                    'applicant' => $a->applicant_name ?? '-',
                    'type' => $a->consultation_type_label ?: '-',
                    'subject' => \Illuminate\Support\Str::limit((string) ($a->subject ?? ''), 80) ?: '-',
                    'urgency' => ucfirst((string) ($a->urgency ?: 'normal')),
                    'district' => $a->applicant_district ?: ($a->officer_district ?? '-'),
                    'status' => $a->status_label ?: '-',
                    'date' => optional($a->created_at)->format('d M Y') ?? '-',
                ],
            ],

            default => throw new \InvalidArgumentException("Unknown report module: {$module}"),
        };
    }

    /**
     * Apply the standard report filters on top of whatever jurisdiction scope the
     * caller has already applied. $skip names filters to leave out, which is how
     * the status counts ignore "status" and the trend ignores the date range.
     */
    public static function applyFilters($query, array $filters, string $module = 'nikah', array $skip = [])
    {
        $on = fn (string $key) => !in_array($key, $skip, true) && !empty($filters[$key]);

        if ($on('status')) {
            $query->where('status', $filters['status']);
        }

        if ($on('district')) {
            $query->where('officer_district', $filters['district']);
        }

        if ($on('q')) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']) . '%';
            $columns = self::meta($module)['search'];
            $query->where(function ($w) use ($columns, $like) {
                foreach ($columns as $i => $col) {
                    $i === 0 ? $w->where($col, 'like', $like) : $w->orWhere($col, 'like', $like);
                }
            });
        }

        if ($on('date_from')) {
            $query->whereDate('created_at', '>=', Carbon::parse($filters['date_from']));
        }

        if ($on('date_to')) {
            $query->whereDate('created_at', '<=', Carbon::parse($filters['date_to']));
        }

        return $query;
    }

    /** [status => count] for a query, in one grouped query. */
    public static function statusCounts($query): array
    {
        return (clone $query)->reorder()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)->all();
    }

    /** The last $months calendar months as ['2026-06' => count, ...], zero-filled, oldest first. */
    public static function monthlyTrend($query, int $months = 6): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $expr = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m')";

        $found = (clone $query)->reorder()->where('created_at', '>=', $start)
            ->selectRaw("{$expr} as ym, count(*) as n")->groupBy('ym')->pluck('n', 'ym');

        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $key = $start->copy()->addMonths($i)->format('Y-m');
            $out[$key] = (int) ($found[$key] ?? 0);
        }

        return $out;
    }
}
