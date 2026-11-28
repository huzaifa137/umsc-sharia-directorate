<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\AccessControl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityLogController extends Controller
{
    private const PER_PAGE = 25;
    private const EXPORT_LIMIT = 5000;
    private const FAILED = ['fail', 'failed', 'error'];

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $me = AccessControl::user();
        $scopeKey = (AccessControl::hasFullAccess() ? 'all' : 'u' . ($me?->id ?? 0));

        $base = ActivityLog::query()->visibleToOfficer();

        $logs = $this->applyFilters((clone $base), $filters)
            ->with('user')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Result tabs count everything except the result filter itself.
        $forTabs = $this->applyFilters((clone $base), $filters, ['status']);
        $failedExpr = fn ($q) => $q->whereIn('status', self::FAILED);
        $tabCounts = [
            'all' => (clone $forTabs)->count(),
            'fail' => $failedExpr(clone $forTabs)->count(),
        ];
        $tabCounts['success'] = $tabCounts['all'] - $tabCounts['fail'];

        // Headline figures ignore the filters on purpose: they describe the log, not the search.
        $stats = Cache::remember("activity-log:stats:{$scopeKey}", 60, fn () => [
            'today' => (clone $base)->where('created_at', '>=', now()->startOfDay())->count(),
            'failed' => $failedExpr((clone $base)->where('created_at', '>=', now()->subDays(7)))->count(),
            'officers' => (clone $base)->where('created_at', '>=', now()->subDays(7))
                ->whereNotNull('user_id')->distinct()->count('user_id'),
            'total' => (clone $base)->count(),
        ]);
        $stats['matching'] = $logs->total();

        $actions = Cache::remember("activity-log:actions:{$scopeKey}", 600, fn () => (clone $base)
            ->select('action')->distinct()->orderBy('action')->limit(80)->pluck('action')->all());

        return view('admin.activity-logs', compact('logs', 'filters', 'stats', 'actions', 'tabCounts'));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);

        $query = $this->applyFilters(ActivityLog::query()->visibleToOfficer(), $filters)
            ->with('user')
            ->orderByDesc('id')
            ->limit(self::EXPORT_LIMIT);

        Helper::auditTrail(
            'Activity Log Exported (CSV)',
            'Report',
            null,
            'success',
            null,
            array_filter($filters),
            'Exported the activity log as CSV.'
        );

        $filename = 'activity-log-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens Arabic names correctly
            fputcsv($out, ['Time', 'Officer', 'Role', 'Action', 'Target', 'Target ID', 'Result', 'IP address', 'Description']);

            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $log) {
                    fputcsv($out, array_map([self::class, 'safeCell'], [
                        optional($log->created_at)->format('Y-m-d H:i:s'),
                        $log->officer_name,
                        $log->user_role,
                        $log->action,
                        $log->target_type,
                        $log->target_id,
                        $log->is_failure ? 'Failed' : 'Success',
                        $log->ip_address,
                        $log->description,
                    ]));
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** Stops spreadsheet apps from treating a cell as a formula. */
    public static function safeCell($value)
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    private function filters(Request $request): array
    {
        $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'status' => 'nullable|in:success,fail',
            'q' => 'nullable|string|max:100',
            'action' => 'nullable|string|max:120',
        ], [
            'date_to.after_or_equal' => 'The "To" date must be on or after the "From" date.',
        ]);

        return [
            'q' => trim((string) $request->query('q', '')),
            'action' => (string) $request->query('action', ''),
            'status' => (string) $request->query('status', ''),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
        ];
    }

    /** $skip names filters to leave out (the result tabs count without the result filter). */
    private function applyFilters($query, array $f, array $skip = [])
    {
        if ($f['q'] !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('description', 'like', $like)
                    ->orWhere('action', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhereHas('user', function ($u) use ($like) {
                        $u->where('username', 'like', $like)
                            ->orWhere('firstname', 'like', $like)
                            ->orWhere('lastname', 'like', $like);
                    });
            });
        }

        if ($f['action'] !== '') {
            $query->where('action', $f['action']);
        }

        if (!in_array('status', $skip, true)) {
            if ($f['status'] === 'fail') {
                $query->whereIn('status', self::FAILED);
            } elseif ($f['status'] === 'success') {
                // a NULL status is a success, so NOT IN alone would drop those rows
                $query->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', self::FAILED));
            }
        }

        if ($f['date_from'] !== '') {
            $query->where('created_at', '>=', $f['date_from'] . ' 00:00:00');
        }

        if ($f['date_to'] !== '') {
            $query->where('created_at', '<=', $f['date_to'] . ' 23:59:59');
        }

        return $query;
    }
}
