<?php

namespace App\Services;

use App\Models\ConsultancyApplication;
use App\Models\ConvertApplication;
use App\Models\DivorceApplication;
use App\Models\GuardianshipApplication;
use App\Models\InheritanceApplication;
use App\Models\InheritanceHeir;
use App\Models\InheritanceProperty;
use App\Models\NikkahApplication;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Everything a single service dashboard (Nikah, Divorce, Inheritance,
 * Guardianship, Converts, Consultancy) shows: KPI cards, trend, status split,
 * module-specific breakdowns, the approval queue and the latest records.
 *
 * Same rules as DashboardData: every query goes through
 * AccessControl::scopeApplications(), so an officer only ever sees the records
 * their role allows, and each block is wrapped in safe() so one failing query
 * can never take the page down.
 */
class ModuleDashboardData
{
    public const PERIODS = ['30', '90', '365', 'all'];
    public const OVERDUE_DAYS = 14;

    /** Colours shared with the main dashboard (see DashboardData::MODULES). */
    private const PALETTE = ['#136a3b', '#c9a227', '#2f7fa3', '#8a5a9e', '#d9722b', '#5d6b62', '#bd3560', '#0e7c86'];

    /** Per-request memo for the heavier derived blocks (reset at the start of every build). */
    private static array $memo = [];

    private const MODULES = [
        'nikah' => [
            'model' => NikkahApplication::class, 'label' => 'Nikah', 'icon' => 'bx-heart', 'color' => '#136a3b',
            'pending' => ['submitted'], 'done' => ['approved'], 'rejected' => ['rejected'],
            'done_label' => 'Approved', 'noun' => 'marriage registrations',
            'lede' => 'Marriage registrations, approvals and certificates across your area.',
        ],
        'divorce' => [
            'model' => DivorceApplication::class, 'label' => 'Divorce', 'icon' => 'bx-unlink', 'color' => '#c9a500',
            'pending' => ['submitted'], 'done' => ['accomplished'], 'rejected' => ['rejected'],
            'done_label' => 'Finalised', 'noun' => 'divorce applications',
            'lede' => 'Divorce applications, hearings and finalised cases.',
        ],
        'inheritance' => [
            'model' => InheritanceApplication::class, 'label' => 'Inheritance', 'icon' => 'bx-pie-chart-alt', 'color' => '#2f7fa3',
            'pending' => ['submitted'], 'done' => ['accomplished'], 'rejected' => ['rejected'],
            'done_label' => 'Completed', 'noun' => 'estates',
            'lede' => 'Sharia-compliant asset distribution and legal heirship.',
        ],
        'guardianship' => [
            'model' => GuardianshipApplication::class, 'label' => 'Guardianship', 'icon' => 'bx-shield-quarter', 'color' => '#8a5a9e',
            'pending' => ['submitted'], 'done' => ['accomplished', 'active'], 'rejected' => ['rejected'],
            'done_label' => 'Approved', 'noun' => 'guardianship applications',
            'lede' => 'Applications for the care and custody of wards.',
        ],
        'convert' => [
            'model' => ConvertApplication::class, 'label' => 'Converts', 'icon' => 'bx-user-plus', 'color' => '#d9722b',
            'pending' => ['pending', 'submitted'], 'done' => ['accomplished'], 'rejected' => ['rejected'],
            'done_label' => 'Certified', 'noun' => 'conversion records',
            'lede' => 'Conversion records, guardians and certification.',
        ],
        'consultancy' => [
            'model' => ConsultancyApplication::class, 'label' => 'Consultancy', 'icon' => 'bx-conversation', 'color' => '#5d6b62',
            'pending' => ['submitted', 'under_review', 'reviewed'], 'done' => ['approved', 'accomplished'], 'rejected' => ['rejected'],
            'done_label' => 'Approved', 'noun' => 'consultation requests',
            'lede' => 'Consultation requests, guidance and review activity.',
        ],
    ];

    /* ================================================================== */

    public static function modules(): array
    {
        return array_keys(self::MODULES);
    }

    public static function build(string $module, ?string $period = null): array
    {
        $def = self::MODULES[$module] ?? null;
        if (!$def) {
            throw new \InvalidArgumentException("Unknown dashboard module [{$module}]");
        }

        self::$memo = [];
        $period = in_array((string) $period, self::PERIODS, true) ? (string) $period : 'all';
        $role = AccessControl::role();
        $since = $period === 'all' ? null : Carbon::today()->subDays((int) $period - 1);
        $now = now();

        // ---- cohort (the selected period) ---------------------------------
        $cohort = self::safe(fn () => self::statusCounts($def, $since), ['total' => 0, 'pending' => 0, 'done' => 0, 'rejected' => 0, 'other' => 0]);
        $decided = $cohort['done'] + $cohort['rejected'];
        $completion = $cohort['total'] ? (int) round($cohort['done'] / $cohort['total'] * 100) : null;
        $approval = $decided ? (int) round($cohort['done'] / $decided * 100) : null;

        // ---- queue (always "right now", never narrowed by the period) -----
        $queue = self::safe(fn () => self::queue($module, $def), ['waiting' => 0, 'overdue' => 0, 'oldest' => null, 'buckets' => [0, 0, 0, 0], 'rows' => []]);

        // ---- activity series ---------------------------------------------
        $series = self::safe(fn () => self::series($def, $now), null);
        $month = self::safe(fn () => self::base($def)->where('created_at', '>=', $now->copy()->startOfMonth())->count(), 0);
        $lastMonth = self::safe(fn () => self::base($def)
            ->whereBetween('created_at', [$now->copy()->subMonth()->startOfMonth(), $now->copy()->startOfMonth()->subSecond()])->count(), 0);
        $turnaround = self::safe(fn () => self::turnaround($def, $since), null);

        // ---- KPI cards -----------------------------------------------------
        $kpis = [];
        $kpis[] = [
            'key' => 'total', 'label' => 'All records', 'icon' => 'bx-folder-open', 'tone' => 'green',
            'value' => $cohort['total'], 'sub' => self::periodText($period),
            'spark' => $series ? array_slice($series['daily']['registered'], -30) : null,
            'url' => self::statusUrl($module, 'all'),
        ];
        $kpis[] = [
            'key' => 'pending', 'label' => 'Awaiting decision', 'icon' => 'bx-time-five', 'tone' => 'amber', 'pulse' => $queue['waiting'] > 0,
            'value' => $queue['waiting'],
            'sub' => $queue['waiting'] ? ($queue['oldest'] !== null ? 'Oldest has waited ' . self::days($queue['oldest']) : 'In the queue now') : 'Nothing is waiting',
            'url' => self::statusUrl($module, 'pending'),
        ];
        $kpis[] = [
            'key' => 'done', 'label' => $def['done_label'], 'icon' => 'bx-check-circle', 'tone' => 'green',
            'value' => $cohort['done'], 'sub' => $completion === null ? 'No records yet' : $completion . '% of all records',
            'progress' => $completion, 'url' => self::statusUrl($module, 'done'),
        ];
        $kpis[] = [
            'key' => 'rejected', 'label' => 'Rejected', 'icon' => 'bx-x-circle', 'tone' => 'red',
            'value' => $cohort['rejected'], 'sub' => $decided ? (100 - (int) $approval) . '% of decided records' : 'No decisions yet',
            'url' => self::statusUrl($module, 'rejected'),
        ];
        $kpis[] = [
            'key' => 'month', 'label' => 'New this month', 'icon' => 'bx-calendar-plus', 'tone' => 'blue',
            'value' => $month, 'sub' => $lastMonth . ' last month', 'delta' => self::delta($month, $lastMonth),
            'spark' => $series ? $series['monthly']['registered'] : null,
        ];
        $kpis[] = [
            'key' => 'turnaround', 'label' => 'Avg. processing time', 'icon' => 'bx-timer', 'tone' => 'teal',
            'value' => $turnaround, 'decimals' => 1, 'suffix' => $turnaround === null ? null : ($turnaround == 1.0 ? 'day' : 'days'),
            'sub' => $turnaround === null ? 'No completed records yet' : 'Registration to decision',
        ];
        foreach (self::safe(fn () => self::extraKpis($module, $def, $since, $now), []) as $extra) {
            $kpis[] = $extra;
        }

        // ---- charts ---------------------------------------------------------
        $charts = [];
        if ($series) {
            $charts['trend'] = ['kind' => 'trend', 'monthly' => $series['monthly'], 'daily' => $series['daily'], 'color' => $def['color']];
            $charts['weekday'] = ['kind' => 'radar', 'name' => 'Registrations', 'values' => $series['weekday'], 'color' => $def['color']];
        }
        $charts['status'] = [
            'kind' => 'donut', 'total' => $cohort['total'], 'totalLabel' => 'Total',
            'labels' => ['Awaiting decision', $def['done_label'], 'Rejected', 'In progress'],
            'values' => [$cohort['pending'], $cohort['done'], $cohort['rejected'], $cohort['other']],
            'colors' => ['#E0A526', '#136a3b', '#D64545', '#94A3B8'],
        ];
        $charts['aging'] = ['kind' => 'aging', 'values' => $queue['buckets'], 'overdueDays' => self::OVERDUE_DAYS];

        $insights = [];
        foreach (self::safe(fn () => self::insights($module, $def, $since), []) as $i => $panel) {
            $id = 'ins' . $i;
            $charts[$id] = $panel['chart'] + ['color' => $def['color']];
            $insights[] = ['id' => $id, 'title' => $panel['title'], 'sub' => $panel['sub'] ?? self::periodText($period), 'span' => $panel['span'] ?? 4];
        }

        // ---- tables ----------------------------------------------------------
        $recent = self::safe(fn () => self::recent($module, $def), []);

        return [
            'module' => $module,
            'label' => $def['label'],
            'icon' => $def['icon'],
            'color' => $def['color'],
            'lede' => $def['lede'],
            'who' => ['role' => $role?->name ?? 'Officer', 'scope' => $role ? $role->visibilityLabel() : 'Own records only'],
            'period' => $period,
            'periods' => ['30' => '30d', '90' => '90d', '365' => '12m', 'all' => 'All'],
            'completion' => $completion,
            'approval' => $approval,
            'waiting' => $queue['waiting'],
            'overdue' => $queue['overdue'],
            'oldest' => $queue['oldest'],
            'month' => $month,
            'total' => $cohort['total'],
            'kpis' => $kpis,
            'charts' => $charts,
            'insights' => $insights,
            'pending_rows' => $queue['rows'],
            'recent_rows' => $recent,
            'links' => [
                'all' => self::statusUrl($module, 'all'),
                'pending' => self::statusUrl($module, 'pending'),
                'create' => self::createUrl($module),
                'reports' => url('reports/' . $module),
            ],
            'generated_at' => $now->toIso8601String(),
        ];
    }

    /* ================================================================== */
    /*  Building blocks                                                    */
    /* ================================================================== */

    private static function base(array $def): Builder
    {
        return AccessControl::scopeApplications($def['model']::query());
    }

    private static function cohortQuery(array $def, ?Carbon $since): Builder
    {
        $q = self::base($def);
        if ($since) {
            $q->where('created_at', '>=', $since);
        }

        return $q;
    }

    private static function statusCounts(array $def, ?Carbon $since): array
    {
        $counts = self::cohortQuery($def, $since)
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $sum = fn (array $statuses) => (int) collect($statuses)->sum(fn ($s) => (int) ($counts[$s] ?? 0));
        $total = (int) $counts->sum();
        $pending = $sum($def['pending']);
        $done = $sum($def['done']);
        $rejected = $sum($def['rejected']);

        return [
            'total' => $total, 'pending' => $pending, 'done' => $done, 'rejected' => $rejected,
            'other' => max(0, $total - $pending - $done - $rejected),
        ];
    }

    /** Pending queue as it stands today: count, overdue, oldest, age buckets and the oldest rows. */
    private static function queue(string $module, array $def): array
    {
        $today = now();
        $buckets = [0, 0, 0, 0];
        $overdue = 0;
        $oldest = null;

        $dates = self::base($def)->whereIn('status', $def['pending'])->limit(5000)->pluck('created_at');
        foreach ($dates as $d) {
            if (!$d) {
                continue;
            }
            $days = (int) Carbon::parse($d)->diffInDays($today);
            $oldest = $oldest === null ? $days : max($oldest, $days);
            if ($days >= self::OVERDUE_DAYS) {
                $overdue++;
            }
            $buckets[$days <= 3 ? 0 : ($days <= 7 ? 1 : ($days < self::OVERDUE_DAYS ? 2 : 3))]++;
        }

        $waiting = (int) self::base($def)->whereIn('status', $def['pending'])->count();

        $rows = self::base($def)->whereIn('status', $def['pending'])->orderBy('created_at')->limit(8)->get()
            ->map(function ($r) use ($module, $def, $today) {
                $days = $r->created_at ? (int) $r->created_at->diffInDays($today) : 0;
                $row = self::describe($module, $r);
                // Modules without a per-record page send the reviewer to the pending list.
                if (!in_array($module, ['divorce', 'consultancy'], true)) {
                    $row['url'] = self::statusUrl($module, 'pending');
                }

                return $row + [
                    'days' => $days,
                    'age' => $days === 0 ? 'Today' : self::days($days),
                    'age_tone' => $days >= self::OVERDUE_DAYS ? 'late' : ($days >= 7 ? 'warn' : ''),
                ];
            })->all();

        return ['waiting' => $waiting, 'overdue' => $overdue, 'oldest' => $oldest, 'buckets' => $buckets, 'rows' => $rows];
    }

    /**
     * Registered per day (last 84 days, enough for the weekday view and the 30-day chart)
     * and per month (last 12 months), plus how many of those reached a "done" status.
     */
    private static function series(array $def, Carbon $now): array
    {
        // ---- daily -----------------------------------------------------------
        $start = Carbon::today()->subDays(83);
        $dates = [];
        for ($i = 0; $i < 84; $i++) {
            $dates[] = $start->copy()->addDays($i)->toDateString();
        }
        $reg = self::base($def)->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')->groupBy('d')->pluck('c', 'd');
        $done = self::base($def)->whereIn('status', $def['done'])->where('updated_at', '>=', $start)
            ->selectRaw('DATE(updated_at) as d, COUNT(*) as c')->groupBy('d')->pluck('c', 'd');

        $dailyReg = [];
        $dailyDone = [];
        $weekday = array_fill(0, 7, 0);
        foreach ($dates as $d) {
            $c = (int) ($reg[$d] ?? 0);
            $dailyReg[] = $c;
            $dailyDone[] = (int) ($done[$d] ?? 0);
            if ($c) {
                $weekday[Carbon::parse($d)->dayOfWeekIso - 1] += $c;
            }
        }
        $last30 = array_slice($dates, -30);

        // ---- monthly ---------------------------------------------------------
        $keys = [];
        $labels = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = $now->copy()->startOfMonth()->subMonths($i);
            $keys[] = $m->format('Y-m');
            $labels[] = $m->format('M') . ' ' . $m->format('y');
        }
        $first = Carbon::createFromFormat('Y-m-d', $keys[0] . '-01')->startOfDay();
        $regM = self::base($def)->where('created_at', '>=', $first)
            ->selectRaw(self::monthExpr('created_at') . ' as m, COUNT(*) as c')->groupBy('m')->pluck('c', 'm');
        $doneM = self::base($def)->whereIn('status', $def['done'])->where('updated_at', '>=', $first)
            ->selectRaw(self::monthExpr('updated_at') . ' as m, COUNT(*) as c')->groupBy('m')->pluck('c', 'm');

        return [
            'daily' => [
                'labels' => array_map(fn ($d) => Carbon::parse($d)->format('j M'), $last30),
                'registered' => array_slice($dailyReg, -30),
                'completed' => array_slice($dailyDone, -30),
            ],
            'monthly' => [
                'labels' => $labels,
                'registered' => array_map(fn ($k) => (int) ($regM[$k] ?? 0), $keys),
                'completed' => array_map(fn ($k) => (int) ($doneM[$k] ?? 0), $keys),
            ],
            'weekday' => $weekday,
        ];
    }

    private static function monthExpr(string $col): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$col})"
            : "DATE_FORMAT({$col}, '%Y-%m')";
    }

    /** Average days from registration to a completed decision (updated_at stands in for the decision date). */
    private static function turnaround(array $def, ?Carbon $since): ?float
    {
        $diff = DB::connection()->getDriverName() === 'sqlite'
            ? '(julianday(updated_at) - julianday(created_at))'
            : 'DATEDIFF(updated_at, created_at)';

        $q = self::cohortQuery($def, $since)->whereIn('status', $def['done']);
        $avg = $q->selectRaw("AVG({$diff}) as d")->value('d');

        return $avg === null ? null : round(max(0, (float) $avg), 1);
    }

    private static function recent(string $module, array $def): array
    {
        return self::base($def)->latest()->limit(8)->get()
            ->map(fn ($r) => self::describe($module, $r) + [
                'date' => $r->created_at ? $r->created_at->format('d M Y') : '',
                'status' => (string) $r->status,
            ])->all();
    }

    /* ================================================================== */
    /*  Module specific                                                    */
    /* ================================================================== */

    /** One row of a table: reference, a human title, a line of context and where it came from. */
    private static function describe(string $module, $r): array
    {
        $name = fn (...$parts) => trim(preg_replace('/\s+/', ' ', implode(' ', array_filter($parts))));

        [$title, $meta, $place] = match ($module) {
            'nikah' => [
                $name($r->groom_given_name, $r->groom_surname) . ' & ' . $name($r->bride_given_name, $r->bride_surname),
                $r->masjid_name ?: ($r->imam_name ? 'Imam ' . $r->imam_name : 'Nikah registration'),
                $r->groom_district,
            ],
            'divorce' => [
                $name($r->groom_given_name, $r->groom_surname) . ' & ' . $name($r->bride_given_name, $r->bride_surname),
                self::pretty((string) $r->divorce_type) ?: 'Divorce application',
                $r->groom_district,
            ],
            'inheritance' => [
                'Late ' . $r->deceased_name,
                'Applicant: ' . $r->applicant_name . ($r->total_estate_value ? ' · UGX ' . number_format((float) $r->total_estate_value) : ''),
                $r->place_of_death,
            ],
            'guardianship' => [
                (string) $r->ward_name,
                'Guardian: ' . $r->guardian_name . ' · ' . self::pretty((string) $r->guardianship_type),
                $r->ward_age !== null ? $r->ward_age . ' years old' : null,
            ],
            'convert' => [
                $name($r->new_names ?: $r->former_names),
                $r->new_names && $r->former_names ? 'Formerly ' . $name($r->former_names) : self::pretty((string) $r->former_religion),
                $r->district,
            ],
            default => [
                (string) $r->applicant_name,
                (self::pretty((string) ($r->consultation_type ?? '')) ?: 'Consultation')
                    . ($r->subject ? ' · ' . self::pretty((string) $r->subject) : '')
                    . (in_array($r->urgency, ['urgent', 'emergency'], true) ? ' · ' . ucfirst((string) $r->urgency) : ''),
                $r->applicant_district ?: $r->applicant_address,
            ],
        };

        return [
            'id' => $r->id,
            'ref' => (string) $r->application_id,
            'title' => $title !== '' && $title !== '&' ? $title : (string) $r->application_id,
            'meta' => (string) $meta,
            'place' => (string) $place,
            'url' => self::recordUrl($module, $r),
        ];
    }

    private static function recordUrl(string $module, $r): string
    {
        return match ($module) {
            'divorce' => url('divorce/' . $r->id . '/view'),
            'consultancy' => url('consultancy/' . $r->id),
            default => self::statusUrl($module, 'all'),
        };
    }

    public static function statusUrl(string $module, string $which): string
    {
        $id = match ($which) {
            'pending' => 0,
            'done' => 10,
            'rejected' => -10,
            default => 100,
        };

        return url("{$module}-status-applications/{$id}");
    }

    private static function createUrl(string $module): string
    {
        return match ($module) {
            'nikah' => url('nikah'),
            'divorce' => url('divorce-application'),
            'inheritance' => url('inheritance-application'),
            'guardianship' => url('guardianship-application'),
            'convert' => url('convert-application'),
            default => url('consultancy/create'),
        };
    }

    /** The two module-specific KPI cards that complete the second row. */
    private static function extraKpis(string $module, array $def, ?Carbon $since, Carbon $now): array
    {
        $cq = fn () => self::cohortQuery($def, $since);

        switch ($module) {
            case 'nikah':
                $ages = self::nikahAges($def, $since);

                return [
                    ['key' => 'groom_age', 'label' => 'Average groom age', 'icon' => 'bx-male', 'tone' => 'indigo',
                        'value' => $ages['groom_avg'], 'decimals' => 1, 'suffix' => $ages['groom_avg'] === null ? null : 'yrs',
                        'sub' => $ages['groom_avg'] === null ? 'No birth years recorded' : 'At registration'],
                    ['key' => 'bride_age', 'label' => 'Average bride age', 'icon' => 'bx-female', 'tone' => 'rose',
                        'value' => $ages['bride_avg'], 'decimals' => 1, 'suffix' => $ages['bride_avg'] === null ? null : 'yrs',
                        'sub' => $ages['bride_avg'] === null ? 'No birth years recorded' : 'At registration'],
                ];

            case 'divorce':
                $children = (int) $cq()->where('num_children', '>', 0)->sum('num_children');
                $cases = (int) $cq()->where('num_children', '>', 0)->count();

                return [
                    ['key' => 'children', 'label' => 'Children affected', 'icon' => 'bx-child', 'tone' => 'purple',
                        'value' => $children, 'sub' => $cases ? $cases . ' case' . ($cases === 1 ? '' : 's') . ' with children' : 'No cases with children'],
                    ['key' => 'overdue', 'label' => 'Overdue', 'icon' => 'bx-alarm-exclamation', 'tone' => 'red',
                        'value' => self::overdueCount($def), 'sub' => 'Pending for ' . self::OVERDUE_DAYS . '+ days'],
                ];

            case 'inheritance':
                $sum = (float) $cq()->sum('total_estate_value');
                $avg = (float) $cq()->avg('total_estate_value');
                [$sv, $ss] = self::money($sum);
                [$av, $as] = self::money($avg);

                return [
                    ['key' => 'estate', 'label' => 'Total estate value', 'icon' => 'bx-wallet', 'tone' => 'teal',
                        'value' => $sv, 'decimals' => $ss === 'UGX' ? 0 : 2, 'suffix' => $ss, 'sub' => 'Across the records in view'],
                    ['key' => 'estate_avg', 'label' => 'Average estate', 'icon' => 'bx-line-chart', 'tone' => 'gold',
                        'value' => $av, 'decimals' => $as === 'UGX' ? 0 : 2, 'suffix' => $as, 'sub' => 'Per application'],
                ];

            case 'guardianship':
                $avgAge = $cq()->avg('ward_age');
                $orphans = (int) $cq()->where('ward_type', 'orphan')->count();

                return [
                    ['key' => 'ward_age', 'label' => 'Average ward age', 'icon' => 'bx-child', 'tone' => 'purple',
                        'value' => $avgAge === null ? null : round((float) $avgAge, 1), 'decimals' => 1, 'suffix' => $avgAge === null ? null : 'yrs',
                        'sub' => 'At application'],
                    ['key' => 'orphans', 'label' => 'Orphans', 'icon' => 'bx-home-heart', 'tone' => 'rose',
                        'value' => $orphans, 'sub' => 'Wards recorded as orphans'],
                ];

            case 'convert':
                $thisYear = (int) self::base($def)->where('created_at', '>=', $now->copy()->startOfYear())->count();
                $religions = (int) $cq()->whereNotNull('former_religion')->where('former_religion', '<>', '')->distinct()->count('former_religion');

                return [
                    ['key' => 'year', 'label' => 'Registered this year', 'icon' => 'bx-calendar-star', 'tone' => 'indigo',
                        'value' => $thisYear, 'sub' => 'Since 1 January ' . $now->year],
                    ['key' => 'religions', 'label' => 'Former religions', 'icon' => 'bx-world', 'tone' => 'teal',
                        'value' => $religions, 'sub' => 'Distinct backgrounds'],
                ];

            default: // consultancy
                $signed = (int) $cq()->whereNotNull('signed_at')->count();
                $urgent = (int) self::base($def)->whereIn('status', $def['pending'])->whereIn('urgency', ['urgent', 'emergency'])->count();

                return [
                    ['key' => 'signed', 'label' => 'Signed guidance', 'icon' => 'bx-edit', 'tone' => 'indigo',
                        'value' => $signed, 'sub' => 'Issued with a signature'],
                    ['key' => 'urgent', 'label' => 'Urgent and open', 'icon' => 'bx-alarm-exclamation', 'tone' => 'red',
                        'value' => $urgent, 'sub' => 'Marked urgent or an emergency'],
                ];
        }
    }

    private static function overdueCount(array $def): int
    {
        return (int) self::base($def)->whereIn('status', $def['pending'])
            ->where('created_at', '<=', now()->subDays(self::OVERDUE_DAYS))->count();
    }

    /** Breakdown panels for the module: [title, sub?, span, chart spec]. */
    private static function insights(string $module, array $def, ?Carbon $since): array
    {
        $top = fn (string $col, int $limit = 6) => self::safe(fn () => self::topValues($def, $since, $col, $limit), null);
        $out = [];
        $add = function (string $title, ?array $data, string $kind, int $span, ?string $sub = null, array $extra = []) use (&$out) {
            if ($data && array_sum($data['values']) > 0) {
                $out[] = ['title' => $title, 'sub' => $sub, 'span' => $span, 'chart' => ['kind' => $kind, 'labels' => $data['labels'], 'values' => $data['values']] + $extra];
            }
        };

        switch ($module) {
            case 'nikah':
                $add('Dowry type', $top('dowery_type'), 'donut', 4, 'How mahr was agreed');
                $add('Top mosques', $top('masjid_name'), 'hbar', 4, 'Where nikah was solemnised');
                $add("Groom's district", $top('groom_district', 8), 'hbar', 4, 'Where grooms live');
                $ages = self::safe(fn () => self::nikahAges($def, $since), null);
                if ($ages && (array_sum($ages['groom']) + array_sum($ages['bride'])) > 0) {
                    $out[] = ['title' => 'Age at registration', 'sub' => 'Grooms and brides by age group', 'span' => 8,
                        'chart' => ['kind' => 'groupcol', 'labels' => self::NIKAH_BRACKETS[1],
                            'series' => [['name' => 'Grooms', 'data' => $ages['groom']], ['name' => 'Brides', 'data' => $ages['bride']]],
                            'colors' => ['#136a3b', '#c9a227']]];
                }
                $add('Officiating imams', $top('imam_name'), 'hbar', 4, 'Most registrations');
                break;

            case 'divorce':
                $add('Divorce type', $top('divorce_type'), 'donut', 4);
                $add('Initiated by', $top('divorce_initiated_by', 4), 'donut', 4);
                $add('Talaq count', self::safe(fn () => self::talaqCounts($def, $since), null), 'column', 4, 'Where talaq was pronounced');
                $add('Children involved', $top('children_involved', 3), 'donut', 4);
                $add('Custody arrangement', $top('custody_arrangement'), 'hbar', 4);
                $add("Groom's district", $top('groom_district', 8), 'hbar', 4, 'Where cases come from');
                break;

            case 'inheritance':
                $add('Estate value bands', self::safe(fn () => self::estateBands($def, $since), null), 'column', 6, 'Number of estates by value (UGX)');
                $add('Applicant relationship', $top('relationship', 8), 'hbar', 6, 'Who is applying for the estate');
                $add('Deceased marital status', $top('marital_status'), 'donut', 4);
                $add('Cause of death', $top('cause_of_death'), 'hbar', 4);
                $add('Property by type', self::safe(fn () => self::propertyTypes($def, $since), null), 'donut', 4, 'Share of declared value', ['money' => true]);
                $heirs = self::safe(fn () => self::heirTotals($def, $since), null);
                $add('Declared heirs', $heirs, 'hbar', 12, 'Close family named across the records in view');
                break;

            case 'guardianship':
                $add('Guardianship type', $top('guardianship_type'), 'donut', 4);
                $add('Ward type', $top('ward_type'), 'donut', 4);
                $add('Ward gender', $top('ward_gender', 2), 'donut', 4);
                $add('Ward age groups', self::safe(fn () => self::wardAges($def, $since), null), 'column', 6, 'Age at application');
                $add('Education level', $top('ward_education_level', 6), 'hbar', 6);
                $add("Guardian's relationship", $top('relationship_to_ward', 5), 'hbar', 6);
                $add('Duration requested', $top('guardianship_duration', 3), 'donut', 6);
                break;

            case 'convert':
                $add('Former religion', $top('former_religion'), 'donut', 4);
                $add('District', $top('district', 8), 'hbar', 4, 'Where converts live');
                $add('Occupation', $top('occupation', 8), 'hbar', 4);
                $add('Age at registration', self::safe(fn () => self::convertAges($def, $since), null), 'column', 6);
                $add('Place of conversion', $top('conversion_place', 6), 'hbar', 6);
                $add('Gender', $top('gender', 2), 'donut', 4);
                $add('Marital status', $top('marital_status', 5), 'donut', 4);
                $add('Family awareness', $top('family_aware', 3), 'donut', 4, 'Does the family know?');
                break;

            default: // consultancy
                $add('Consultation type', $top('consultation_type', 8), 'donut', 4, 'What people ask about');
                $add('Urgency', $top('urgency', 3), 'donut', 4, 'How quickly a reply is needed');
                $add('How they want to be advised', $top('consultation_mode', 4), 'donut', 4);
                $add('District', $top('applicant_district', 8), 'hbar', 6, 'Where applicants live');
                $add('Referred by', $top('referral_source', 6), 'hbar', 6, 'How applicants found the Directorate');
                $add('Applicant occupation', $top('applicant_occupation', 8), 'hbar', 6);
                $add('Asking for', $top('capacity', 2), 'donut', 6, 'Themselves, or someone else');
                break;
        }

        return $out;
    }

    /* ---------------------------------------------------------------- */
    /*  Breakdown helpers                                                 */
    /* ---------------------------------------------------------------- */

    /** Most common values of one column, case-insensitively merged. */
    private static function topValues(array $def, ?Carbon $since, string $col, int $limit): ?array
    {
        $rows = self::cohortQuery($def, $since)
            ->whereNotNull($col)->where($col, '<>', '')
            ->selectRaw("{$col} as label, COUNT(*) as c")->groupBy($col)->get();

        $merged = [];
        foreach ($rows as $r) {
            $raw = trim((string) $r->label);
            $key = mb_strtolower($raw);
            $merged[$key] ??= ['label' => self::pretty($raw), 'c' => 0];
            $merged[$key]['c'] += (int) $r->c;
        }
        if (!$merged) {
            return null;
        }
        uasort($merged, fn ($a, $b) => $b['c'] <=> $a['c']);
        $merged = array_slice($merged, 0, $limit);

        return ['labels' => array_values(array_column($merged, 'label')), 'values' => array_values(array_column($merged, 'c'))];
    }

    private const NIKAH_BRACKETS = [[0, 20, 25, 30, 35, 45], ['Under 20', '20–24', '25–29', '30–34', '35–44', '45+']];

    /** Groom and bride age (registration year minus birth year) as brackets and averages. */
    private static function nikahAges(array $def, ?Carbon $since): array
    {
        $key = 'nikah_ages:' . ($since ? $since->toDateString() : 'all');
        if (isset(self::$memo[$key])) {
            return self::$memo[$key];
        }

        $rows = self::cohortQuery($def, $since)
            ->select(['groom_year_date_of_birth', 'bride_year_date_of_birth', 'created_at'])->limit(20000)->get();

        [$groom, $groomAvg] = self::ageStats($rows, 'groom_year_date_of_birth', self::NIKAH_BRACKETS[0]);
        [$bride, $brideAvg] = self::ageStats($rows, 'bride_year_date_of_birth', self::NIKAH_BRACKETS[0]);

        return self::$memo[$key] = ['groom' => $groom, 'bride' => $bride, 'groom_avg' => $groomAvg, 'bride_avg' => $brideAvg];
    }

    /** [bucket counts, average age] from a birth-year column measured against each record's registration year. */
    private static function ageStats($rows, string $col, array $edges): array
    {
        $buckets = array_fill(0, count($edges), 0);
        $sum = 0;
        $n = 0;
        foreach ($rows as $r) {
            $birthYear = (int) $r->{$col};
            if ($birthYear <= 1900) {
                continue;
            }
            $year = $r->created_at ? (int) $r->created_at->format('Y') : (int) date('Y');
            $age = $year - $birthYear;
            if ($age < 10 || $age > 100) {
                continue;
            }
            $buckets[self::bracket($age, $edges)]++;
            $sum += $age;
            $n++;
        }

        return [$buckets, $n ? round($sum / $n, 1) : null];
    }

    private static function bracket(int|float $value, array $edges): int
    {
        $idx = 0;
        foreach ($edges as $i => $edge) {
            if ($value >= $edge) {
                $idx = $i;
            }
        }

        return $idx;
    }

    private static function talaqCounts(array $def, ?Carbon $since): ?array
    {
        $rows = self::cohortQuery($def, $since)->whereNotNull('talaq_count')->where('talaq_count', '>', 0)
            ->selectRaw('talaq_count as t, COUNT(*) as c')->groupBy('talaq_count')->orderBy('t')->get();
        if ($rows->isEmpty()) {
            return null;
        }

        return ['labels' => $rows->map(fn ($r) => ((int) $r->t) . (((int) $r->t) === 1 ? ' talaq' : ' talaqs'))->all(), 'values' => $rows->map(fn ($r) => (int) $r->c)->all()];
    }

    private static function estateBands(array $def, ?Carbon $since): ?array
    {
        $values = self::cohortQuery($def, $since)->limit(20000)->pluck('total_estate_value');
        $edges = [0, 5e6, 20e6, 50e6, 100e6, 500e6];
        $counts = array_fill(0, count($edges), 0);
        foreach ($values as $v) {
            $counts[self::bracket((float) $v, $edges)]++;
        }

        return ['labels' => ['< 5M', '5–20M', '20–50M', '50–100M', '100–500M', '500M+'], 'values' => $counts];
    }

    private static function propertyTypes(array $def, ?Carbon $since): ?array
    {
        $ids = self::cohortQuery($def, $since)->select('id');
        $rows = InheritanceProperty::query()->whereIn('inheritance_application_id', $ids)
            ->whereNotNull('type')->selectRaw('type as label, SUM(value) as v')->groupBy('type')->get();

        $merged = [];
        foreach ($rows as $r) {
            $key = mb_strtolower(trim((string) $r->label));
            $merged[$key] ??= ['label' => self::pretty((string) $r->label), 'v' => 0.0];
            $merged[$key]['v'] += (float) $r->v;
        }
        if (!$merged) {
            return null;
        }
        uasort($merged, fn ($a, $b) => $b['v'] <=> $a['v']);
        $merged = array_slice($merged, 0, 6);

        return ['labels' => array_values(array_column($merged, 'label')), 'values' => array_map(fn ($v) => (int) round($v), array_column($merged, 'v'))];
    }

    private static function heirTotals(array $def, ?Carbon $since): ?array
    {
        $ids = self::cohortQuery($def, $since)->select('id');
        $q = InheritanceHeir::query()->whereIn('inheritance_application_id', $ids);
        $spouses = (int) (clone $q)->whereNotNull('spouse_name')->where('spouse_name', '<>', '')->count();
        $row = $q->selectRaw('COALESCE(SUM(sons_count),0) as sons, COALESCE(SUM(daughters_count),0) as daughters, COALESCE(SUM(full_brothers),0) as fb, COALESCE(SUM(full_sisters),0) as fs')->first();
        if (!$row) {
            return null;
        }

        return [
            'labels' => ['Spouses', 'Sons', 'Daughters', 'Full brothers', 'Full sisters'],
            'values' => [$spouses, (int) $row->sons, (int) $row->daughters, (int) $row->fb, (int) $row->fs],
        ];
    }

    private static function wardAges(array $def, ?Carbon $since): ?array
    {
        $ages = self::cohortQuery($def, $since)->whereNotNull('ward_age')->limit(20000)->pluck('ward_age');
        $edges = [0, 5, 10, 15, 18];
        $counts = array_fill(0, count($edges), 0);
        foreach ($ages as $a) {
            $counts[self::bracket((int) $a, $edges)]++;
        }

        return ['labels' => ['0–4', '5–9', '10–14', '15–17', '18+'], 'values' => $counts];
    }

    private static function convertAges(array $def, ?Carbon $since): ?array
    {
        $rows = self::cohortQuery($def, $since)->select(['date_of_birth', 'conversion_date', 'created_at'])->limit(20000)->get();
        $edges = [0, 18, 25, 35, 45, 60];
        $counts = array_fill(0, count($edges), 0);
        foreach ($rows as $r) {
            if (!$r->date_of_birth) {
                continue;
            }
            $at = $r->conversion_date ?: $r->created_at;
            $age = (int) Carbon::parse($r->date_of_birth)->diffInYears($at ?: now());
            if ($age < 0 || $age > 110) {
                continue;
            }
            $counts[self::bracket($age, $edges)]++;
        }

        return ['labels' => ['Under 18', '18–24', '25–34', '35–44', '45–59', '60+'], 'values' => $counts];
    }

    /* ================================================================== */
    /*  Small helpers                                                      */
    /* ================================================================== */

    /** [scaled value, suffix] for large UGX amounts. */
    private static function money(float $v): array
    {
        if ($v >= 1e9) {
            return [round($v / 1e9, 2), 'B UGX'];
        }
        if ($v >= 1e6) {
            return [round($v / 1e6, 2), 'M UGX'];
        }

        return [round($v), 'UGX'];
    }

    private static function periodText(string $period): string
    {
        return match ($period) {
            '30' => 'Registered in the last 30 days',
            '90' => 'Registered in the last 90 days',
            '365' => 'Registered in the last 12 months',
            default => 'All time',
        };
    }

    private static function days(int $n): string
    {
        return $n . ' day' . ($n === 1 ? '' : 's');
    }

    private static function delta(int|float $current, int|float $previous): ?array
    {
        if ($previous == 0) {
            return $current > 0 ? ['direction' => 'up', 'percent' => null] : null;
        }
        $pct = (int) round(($current - $previous) / $previous * 100);

        return ['direction' => $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat'), 'percent' => abs($pct)];
    }

    private static function pretty(string $v): string
    {
        $v = trim(str_replace('_', ' ', $v));
        if ($v === '') {
            return '';
        }
        $v = mb_strlen($v) > 28 ? rtrim(mb_substr($v, 0, 27)) . '…' : $v;

        return $v === mb_strtolower($v) ? ucfirst($v) : $v;
    }

    private static function safe(callable $fn, $fallback)
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            Log::warning('ModuleDashboardData block failed: ' . $e->getMessage());

            return $fallback;
        }
    }
}
