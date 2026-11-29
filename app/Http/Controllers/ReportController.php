<?php

namespace App\Http\Controllers;

use App\Services\AccessControl;
use App\Services\Export\CsvExport;
use App\Services\Export\ExportDocument;
use App\Services\Export\PdfExport;
use App\Services\Export\XlsxExport;
use App\Services\ReportDefinitions;
use App\Http\Requests\ReportFilterRequest;

class ReportController extends Controller
{
    private const MAX_EXPORT_ROWS = 3000;

    /**
     * Landing page for /reports: one card per module the officer may report on,
     * with the officer's own figures (data scope applied) and a six-month trend.
     */
    public function hub()
    {
        $cards = [];

        foreach (ReportDefinitions::modules() as $slug => $label) {
            $definition = ReportDefinitions::for($slug);

            if (!AccessControl::can($definition['permission'])) {
                continue;
            }

            $meta = ReportDefinitions::meta($slug);
            $query = AccessControl::scopeApplications($definition['model']::query());

            $byStatus = ReportDefinitions::statusCounts($query);
            $trend = ReportDefinitions::monthlyTrend($query, 6);

            $cards[] = [
                'slug' => $slug,
                'label' => $label,
                'title' => $definition['title'],
                'color' => $meta['color'],
                'icon' => $meta['icon'],
                'total' => array_sum($byStatus),
                'month' => (int) end($trend),
                'pending' => (int) (($byStatus['submitted'] ?? 0) + ($byStatus['pending'] ?? 0) + ($byStatus['under_review'] ?? 0) + ($byStatus['reviewed'] ?? 0)),
                'statuses' => collect($byStatus)->map(fn ($n, $status) => [
                    'label' => $definition['statusOptions'][$status] ?? ucfirst((string) $status),
                    'status' => $status,
                    'n' => $n,
                ])->sortByDesc('n')->values()->all(),
                'trend' => $trend,
                'latest' => (clone $query)->max('created_at'),
            ];
        }

        return view('reports.hub', [
            'cards' => $cards,
            'totals' => [
                'records' => collect($cards)->sum('total'),
                'month' => collect($cards)->sum('month'),
                'pending' => collect($cards)->sum('pending'),
                'reports' => count($cards),
            ],
        ]);
    }

    public function index(string $module, ReportFilterRequest $request)
    {
        $definition = $this->resolveDefinition($module);
        $filters = $this->cleanFilters($request->filters(), $definition);

        $scoped = AccessControl::scopeApplications($definition['model']::query());

        $query = ReportDefinitions::applyFilters(clone $scoped, $filters, $module);
        $totalCount = (clone $query)->count();

        $records = $query
            ->orderBy('created_at', $filters['sort'] === 'oldest' ? 'asc' : 'desc')
            ->orderBy('id', $filters['sort'] === 'oldest' ? 'asc' : 'desc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $rows = $records->getCollection()->map($definition['map']);

        // Tab counts follow every filter except the status itself; the trend ignores the date range.
        $statusCounts = ReportDefinitions::statusCounts(
            ReportDefinitions::applyFilters(clone $scoped, $filters, $module, ['status'])
        );
        $trend = ReportDefinitions::monthlyTrend(
            ReportDefinitions::applyFilters(clone $scoped, $filters, $module, ['date_from', 'date_to']),
            6
        );

        $districts = (clone $scoped)->reorder()->whereNotNull('officer_district')->where('officer_district', '!=', '')
            ->distinct()->orderBy('officer_district')->limit(200)->pluck('officer_district');

        return view('reports.index', [
            'module' => $module,
            'moduleLabel' => ReportDefinitions::modules()[$module],
            'meta' => ReportDefinitions::meta($module),
            'definition' => $definition,
            'filters' => $filters,
            'records' => $records,
            'rows' => $rows,
            'totalCount' => $totalCount,
            'statusCounts' => $statusCounts,
            'trend' => $trend,
            'districts' => $districts,
            'switcher' => $this->switcher(),
            'exportQuery' => http_build_query($this->exportParams($filters)),
        ]);
    }

    public function exportPdf(string $module, ReportFilterRequest $request)
    {
        [$doc, $count, $matching] = $this->exportDocument($module, $request);
        $this->audit('PDF', $module, $doc, $count, $matching);

        return $this->download(PdfExport::build($doc), 'application/pdf', $doc->fileName($module . '-report', 'pdf'));
    }

    public function exportXlsx(string $module, ReportFilterRequest $request)
    {
        [$doc, $count, $matching] = $this->exportDocument($module, $request);
        $this->audit('Excel', $module, $doc, $count, $matching);

        return $this->download(
            XlsxExport::build($doc),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $doc->fileName($module . '-report', 'xlsx')
        );
    }

    public function exportCsv(string $module, ReportFilterRequest $request)
    {
        [$doc, $count, $matching] = $this->exportDocument($module, $request);
        $this->audit('CSV', $module, $doc, $count, $matching);

        return $this->download(CsvExport::build($doc), 'text/csv; charset=UTF-8', $doc->fileName($module . '-report', 'csv'));
    }

    /** Same filters, same permission and same data scope for every format. */
    private function exportDocument(string $module, ReportFilterRequest $request): array
    {
        $definition = $this->resolveDefinition($module);
        $filters = $this->cleanFilters($request->filters(), $definition);

        $query = ReportDefinitions::applyFilters(
            AccessControl::scopeApplications($definition['model']::query()),
            $filters,
            $module
        );

        $matching = (clone $query)->count();

        $records = $query
            ->orderBy('created_at', $filters['sort'] === 'oldest' ? 'asc' : 'desc')
            ->orderBy('id', $filters['sort'] === 'oldest' ? 'asc' : 'desc')
            ->limit(self::MAX_EXPORT_ROWS)
            ->get();
        $rows = $records->map($definition['map'])->map(fn ($row) => (array) $row)->all();

        $user = AccessControl::user();
        $roleName = $user?->role_name ?? 'System';
        $jurisdiction = collect([$user?->county, $user?->district])->filter()->implode(', ');
        $generatedBy = trim("Generated by {$roleName}" . ($jurisdiction ? " — {$jurisdiction}" : '') . ($user ? " ({$user->full_name})" : ''));

        $summary = $this->summaryFor($rows, $definition);

        // Never let a truncated file pass for a complete one.
        if ($matching > count($rows)) {
            $summary[] = ['label' => 'Not included', 'value' => number_format($matching - count($rows)) . ' (limit ' . number_format(self::MAX_EXPORT_ROWS) . ')'];
        }

        $doc = new ExportDocument([
            'title' => $definition['title'],
            'subtitle' => $generatedBy,
            'filters' => [
                'Status' => $filters['status'] !== '' ? ($definition['statusOptions'][$filters['status']] ?? ucfirst($filters['status'])) : null,
                'District' => $filters['district'] ?: null,
                'Search' => $filters['q'] ?: null,
                'From' => $filters['date_from'] ?: null,
                'To' => $filters['date_to'] ?: null,
            ],
            'summary' => $summary,
            'columns' => $definition['columns'],
            'rows' => $rows,
            'sheet' => ReportDefinitions::modules()[$module] ?? 'Report',
        ]);

        return [$doc, count($rows), $matching];
    }

    /** Drops a status the module does not have, so a hand-edited URL cannot produce a silently empty report. */
    private function cleanFilters(array $filters, array $definition): array
    {
        if ($filters['status'] !== '' && !array_key_exists($filters['status'], $definition['statusOptions'])) {
            $filters['status'] = '';
        }

        return $filters;
    }

    /** Only non-default filters, so export links stay short and match the screen. */
    private function exportParams(array $filters): array
    {
        return array_filter([
            'status' => $filters['status'],
            'district' => $filters['district'],
            'q' => $filters['q'],
            'date_from' => $filters['date_from'],
            'date_to' => $filters['date_to'],
            'sort' => $filters['sort'] === 'oldest' ? 'oldest' : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** The other reports this officer may open, for the module tabs. */
    private function switcher(): array
    {
        $tabs = [];

        foreach (ReportDefinitions::modules() as $slug => $label) {
            if (AccessControl::can(ReportDefinitions::for($slug)['permission'])) {
                $tabs[] = ['slug' => $slug, 'label' => $label, 'icon' => ReportDefinitions::meta($slug)['icon']];
            }
        }

        return $tabs;
    }

    /** Figure cards: total, plus a count per status when the report has a status column. */
    private function summaryFor(array $rows, array $definition): array
    {
        $cards = [['label' => 'Total records', 'value' => number_format(count($rows))]];

        if (collect($definition['columns'])->contains(fn ($c) => ($c['key'] ?? '') === 'status')) {
            $by = collect($rows)->pluck('status')->filter(fn ($v) => $v !== null && $v !== '' && $v !== '-')
                ->countBy()->sortDesc()->take(4);
            foreach ($by as $status => $n) {
                $cards[] = ['label' => ucfirst((string) $status), 'value' => number_format($n)];
            }
        }

        return $cards;
    }

    private function audit(string $format, string $module, ExportDocument $doc, int $count, int $matching): void
    {
        Helper::auditTrail(
            "Report Exported ({$format})",
            'Report',
            null,
            'success',
            null,
            ['module' => $module, 'rows' => $count, 'matching' => $matching, 'format' => $format, 'filters' => $doc->filters],
            "Exported the {$doc->title} as {$format} ({$count} rows)."
        );
    }

    private function download(string $content, string $type, string $filename)
    {
        return response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length' => strlen($content),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function resolveDefinition(string $module): array
    {
        if (!array_key_exists($module, ReportDefinitions::modules())) {
            abort(404, 'Unknown report.');
        }

        $definition = ReportDefinitions::for($module);

        if (!AccessControl::can($definition['permission'])) {
            abort(403, 'You do not have permission to view this report.');
        }

        return $definition;
    }
}
