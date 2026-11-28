<?php

namespace App\Services\Export;

use App\Services\Pdf\SimplePdf;

/**
 * Branded PDF report: full-bleed green banner with gold rule, title block, optional figure
 * cards, a table with a dark-green header row that repeats on every page, zebra rows and a
 * footer with page numbers. Landscape automatically when the table has many columns.
 */
class PdfExport
{
    private const MARGIN = 36;
    private const ROW_H = 20;
    private const HEAD_H = 24;
    private const FOOT_H = 34;
    private const BAND_H = 64;
    private const SLIM_H = 30;
    private const CARD_H = 48;

    private const GREEN = [10, 51, 32];        // #0A3320
    private const GREEN_MID = [19, 106, 59];
    private const GOLD = [201, 162, 39];
    private const GOLD_SOFT = [243, 216, 107];
    private const TINT = [242, 247, 243];
    private const ZEBRA = [247, 250, 248];
    private const INK = [33, 37, 41];
    private const MUTED = [108, 117, 125];
    private const LINE = [221, 227, 223];
    private const WHITE = [255, 255, 255];

    public static function build(ExportDocument $doc): string
    {
        $pdf = new SimplePdf($doc->isLandscape() ? SimplePdf::A4_LANDSCAPE : SimplePdf::A4_PORTRAIT);
        $W = $pdf->pageWidth();
        $H = $pdf->pageHeight();
        $m = self::MARGIN;
        $cw = $W - 2 * $m;
        $size = count($doc->columns) > 8 ? 8 : 8.5;

        $cardRows = $doc->summary ? array_chunk($doc->summary, 5) : [];
        $filterLine = $doc->filterLine();

        // vertical space used above the table on the first page / on later pages
        $first = self::BAND_H + 18 + 20 + ($doc->subtitle !== '' ? 14 : 0) + ($filterLine !== '' ? 14 : 0) + 14
            + count($cardRows) * (self::CARD_H + 10) + self::HEAD_H;
        $later = self::SLIM_H + 14 + self::HEAD_H;
        $cap1 = max(1, (int) floor(($H - $first - self::FOOT_H - 10) / self::ROW_H));
        $capN = max(1, (int) floor(($H - $later - self::FOOT_H - 10) / self::ROW_H));

        $chunks = [];
        $rows = $doc->rows;
        $chunks[] = array_splice($rows, 0, $cap1);
        while ($rows) {
            $chunks[] = array_splice($rows, 0, $capN);
        }
        $pages = count($chunks);

        $widths = self::widths($doc->columns, $cw);

        foreach ($chunks as $pi => $chunk) {
            $pdf->addPage();
            if ($pi === 0) {
                $y = self::banner($pdf, $W, $H, $m, $cw, $doc, count($doc->rows), $filterLine, $cardRows);
            } else {
                $y = self::slim($pdf, $W, $H, $m, $doc);
            }

            $y = self::tableHead($pdf, $m, $y, $doc->columns, $widths, $size);
            foreach ($chunk as $i => $row) {
                $y = self::tableRow($pdf, $m, $y, $doc, $row, $widths, $i % 2 === 1, $size);
            }
            if (!$chunk) {
                $pdf->text($m + 6, $y - 16, 'No records match these filters.', 9, false, self::MUTED);
            }

            self::footer($pdf, $m, $W, $pi + 1, $pages);
        }

        return $pdf->output();
    }

    private static function banner(SimplePdf $pdf, float $W, float $H, float $m, float $cw, ExportDocument $doc, int $count, string $filterLine, array $cardRows): float
    {
        $pdf->rect(0, $H - self::BAND_H, $W, self::BAND_H, null, self::GREEN);
        $pdf->rect(0, $H - self::BAND_H - 2.5, $W, 2.5, null, self::GOLD);

        $pdf->text($m, $H - 30, 'UMSC', 22, true, self::WHITE);
        $pdf->text($m + 80, $H - 24, 'DIRECTORATE OF SHARIA', 10, true, self::GOLD_SOFT);
        $pdf->text($m + 80, $H - 38, 'Uganda Muslim Supreme Council', 8.5, false, [200, 220, 205]);

        $gen = 'Generated ' . $doc->generatedAt;
        $pdf->text($m + $cw - $pdf->textWidth($gen, 8.5), $H - 30, $gen, 8.5, false, [200, 220, 205]);

        $y = $H - self::BAND_H - 28;
        $pdf->text($m, $y, $doc->title, 15, true, self::GREEN);
        $cnt = number_format($count) . ' record' . ($count === 1 ? '' : 's');
        $pdf->text($m + $cw - $pdf->textWidth($cnt, 10), $y, $cnt, 10, true, self::GREEN_MID);

        if ($doc->subtitle !== '') {
            $y -= 15;
            $pdf->text($m, $y, $pdf->fitText($doc->subtitle, $cw, 8.5), 8.5, false, self::MUTED);
        }
        if ($filterLine !== '') {
            $y -= 14;
            $pdf->text($m, $y, $pdf->fitText('Filters:  ' . $filterLine, $cw, 8.5), 8.5, false, self::MUTED);
        }
        $y -= 14;

        foreach ($cardRows as $row) {
            $gap = 10;
            $k = count($row);
            $w = ($cw - $gap * ($k - 1)) / $k;
            foreach ($row as $i => $s) {
                $x = $m + $i * ($w + $gap);
                $pdf->rect($x, $y - self::CARD_H, $w, self::CARD_H, self::LINE, self::TINT, 0.6);
                $pdf->rect($x, $y - self::CARD_H, 3.5, self::CARD_H, null, self::GOLD);
                $pdf->text($x + 12, $y - 16, $pdf->fitText(strtoupper((string) $s['label']), $w - 20, 7), 7, true, self::MUTED);
                $pdf->text($x + 12, $y - 36, $pdf->fitText((string) $s['value'], $w - 20, 16), 16, true, self::GREEN);
            }
            $y -= self::CARD_H + 10;
        }

        return $y;
    }

    private static function slim(SimplePdf $pdf, float $W, float $H, float $m, ExportDocument $doc): float
    {
        $pdf->rect(0, $H - self::SLIM_H, $W, self::SLIM_H, null, self::GREEN);
        $pdf->rect(0, $H - self::SLIM_H - 1.5, $W, 1.5, null, self::GOLD);
        $pdf->text($m, $H - 20, 'UMSC  |  DIRECTORATE OF SHARIA', 8.5, true, self::GOLD_SOFT);
        $t = $doc->title;
        $pdf->text($W - $m - $pdf->textWidth($t, 8.5), $H - 20, $t, 8.5, false, self::WHITE);

        return $H - self::SLIM_H - 14;
    }

    private static function tableHead(SimplePdf $pdf, float $m, float $y, array $cols, array $widths, float $size): float
    {
        $pdf->rect($m, $y - self::HEAD_H, array_sum($widths), self::HEAD_H, null, self::GREEN);
        $x = $m;
        foreach ($cols as $i => $c) {
            $label = $pdf->fitText((string) $c['label'], $widths[$i] - 10, $size);
            $isNum = ($c['type'] ?? 'text') === 'number';
            $tx = $isNum ? $x + $widths[$i] - 5 - $pdf->textWidth($label, $size) : $x + 5;
            $pdf->text($tx, $y - 16, $label, $size, true, self::WHITE);
            $x += $widths[$i];
        }

        return $y - self::HEAD_H;
    }

    private static function tableRow(SimplePdf $pdf, float $m, float $y, ExportDocument $doc, array $row, array $widths, bool $alt, float $size): float
    {
        $w = array_sum($widths);
        $bottom = $y - self::ROW_H;
        if ($alt) {
            $pdf->rect($m, $bottom, $w, self::ROW_H, null, self::ZEBRA);
        }
        $x = $m;
        foreach ($doc->columns as $i => $c) {
            $isNum = ($c['type'] ?? 'text') === 'number';
            $raw = $doc->cell($row, $c);
            $v = $pdf->fitText($isNum && is_numeric($raw) ? number_format((float) $raw, floor((float) $raw) == (float) $raw ? 0 : 1) : $raw, $widths[$i] - 10, $size);
            $tx = $isNum ? $x + $widths[$i] - 5 - $pdf->textWidth($v, $size) : $x + 5;
            $pdf->text($tx, $y - 14, $v, $size, false, self::INK);
            $x += $widths[$i];
        }
        $pdf->line($m, $bottom, $m + $w, $bottom, self::LINE, 0.5);

        return $bottom;
    }

    private static function footer(SimplePdf $pdf, float $m, float $W, int $n, int $total): void
    {
        $pdf->line($m, 30, $W - $m, 30, self::LINE, 0.6);
        $pdf->text($m, 18, 'UMSC Sharia Case Management System  |  Confidential', 7.5, false, self::MUTED);
        $label = "Page {$n} of {$total}";
        $pdf->text($W - $m - $pdf->textWidth($label, 7.5), 18, $label, 7.5, true, self::MUTED);
    }

    private static function widths(array $cols, float $cw): array
    {
        $total = array_sum(array_map(fn ($c) => $c['weight'] ?? 1, $cols)) ?: 1;

        return array_map(fn ($c) => $cw * (($c['weight'] ?? 1) / $total), $cols);
    }
}
