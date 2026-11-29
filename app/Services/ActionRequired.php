<?php

namespace App\Services;

use App\Models\ConsultancyApplication;
use App\Models\ConvertApplication;
use App\Models\DivorceApplication;
use App\Models\GuardianshipApplication;
use App\Models\InheritanceApplication;
use App\Models\NikkahApplication;
use Throwable;

/**
 * "What is waiting for ME?" for the logged-in officer.
 *
 * One small query per service the officer is allowed to decide on (the
 * `<module>.approve` permission, or `consultancy.review`), already narrowed to
 * their jurisdiction by AccessControl. The sidebar badges and the dashboard
 * "Action required" sections both read from here so the numbers always agree.
 * The result is memoised for the request only (never cached across requests),
 * so a badge drops as soon as an application is decided.
 */
class ActionRequired
{
    public const OVERDUE_DAYS = 14;

    private const MODULES = [
        'nikah' => [
            'model' => NikkahApplication::class, 'label' => 'Nikah', 'icon' => 'bx-heart',
            'pending' => ['submitted'], 'permission' => 'nikah.approve', 'color' => '#136a3b',
            'list' => 'nikah-status-applications/0',
        ],
        'divorce' => [
            'model' => DivorceApplication::class, 'label' => 'Divorce', 'icon' => 'bx-unlink',
            'pending' => ['submitted'], 'permission' => 'divorce.approve', 'color' => '#c9a500',
            'list' => 'divorce-status-applications/0',
        ],
        'inheritance' => [
            'model' => InheritanceApplication::class, 'label' => 'Inheritance', 'icon' => 'bx-pie-chart-alt',
            'pending' => ['submitted'], 'permission' => 'inheritance.approve', 'color' => '#2f7fa3',
            'list' => 'inheritance-status-applications/0',
        ],
        'guardianship' => [
            'model' => GuardianshipApplication::class, 'label' => 'Guardianship', 'icon' => 'bx-shield-quarter',
            'pending' => ['submitted'], 'permission' => 'guardianship.approve', 'color' => '#8a5a9e',
            'list' => 'guardianship-status-applications/0',
        ],
        'convert' => [
            'model' => ConvertApplication::class, 'label' => 'Converts', 'icon' => 'bx-user-plus',
            'pending' => ['submitted', 'pending'], 'permission' => 'convert.approve', 'color' => '#d9722b',
            'list' => 'convert-status-applications/0',
        ],
        'consultancy' => [
            'model' => ConsultancyApplication::class, 'label' => 'Consultancy', 'icon' => 'bx-conversation',
            'pending' => ['submitted', 'under_review', 'reviewed'], 'permission' => 'consultancy.review', 'color' => '#5d6b62',
            'list' => 'consultancy-status-applications/0',
        ],
    ];

    private static ?array $memo = null;

    /**
     * Every service with something waiting, keyed by module:
     * ['nikah' => ['label', 'icon', 'color', 'pending', 'overdue', 'oldest_days', 'url'], ...]
     * Services with nothing waiting (or that the officer cannot decide on) are left out.
     */
    public static function items(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }

        $out = [];

        foreach (self::MODULES as $key => $def) {
            if (!AccessControl::can("{$key}.view") || !AccessControl::can($def['permission'])) {
                continue;
            }

            try {
                $row = AccessControl::scopeApplications($def['model']::query())
                    ->whereIn('status', $def['pending'])
                    ->reorder()
                    ->selectRaw('COUNT(*) as total, MIN(created_at) as oldest')
                    ->first();

                $pending = (int) ($row->total ?? 0);
                if ($pending === 0) {
                    continue;
                }

                $cutoff = now()->subDays(self::OVERDUE_DAYS);
                $overdue = AccessControl::scopeApplications($def['model']::query())
                    ->whereIn('status', $def['pending'])
                    ->where('created_at', '<', $cutoff)
                    ->count();

                $oldest = $row->oldest ? \Illuminate\Support\Carbon::parse($row->oldest) : null;

                $out[$key] = [
                    'key' => $key,
                    'label' => $def['label'],
                    'icon' => $def['icon'],
                    'color' => $def['color'],
                    'pending' => $pending,
                    'overdue' => $overdue,
                    'oldest_days' => $oldest ? (int) $oldest->diffInDays(now()) : 0,
                    'url' => url($def['list']),
                ];
            } catch (Throwable $e) {
                // A broken count must never take a page down; that service just shows no badge.
                report($e);
            }
        }

        return self::$memo = $out;
    }

    /** Pending count for one service (0 when none or not permitted). */
    public static function count(string $module): int
    {
        return self::items()[$module]['pending'] ?? 0;
    }

    /** Total waiting across every service this officer decides on. */
    public static function total(): int
    {
        return (int) array_sum(array_column(self::items(), 'pending'));
    }

    public static function totalOverdue(): int
    {
        return (int) array_sum(array_column(self::items(), 'overdue'));
    }

    /** Short "99+" style label for a badge. */
    public static function badge(int $n): string
    {
        return $n > 99 ? '99+' : (string) $n;
    }
}
