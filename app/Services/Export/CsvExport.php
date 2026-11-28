<?php

namespace App\Services\Export;

/**
 * UTF-8 CSV with a BOM (so Excel shows Arabic / accented names correctly), a short
 * heading block, then the table. Cells that start with = + - @ are neutralised so a
 * name typed into the system can never run as a spreadsheet formula.
 */
class CsvExport
{
    public static function build(ExportDocument $doc): string
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");

        fputcsv($h, ['UMSC Directorate of Sharia']);
        fputcsv($h, [$doc->title]);
        if ($doc->subtitle !== '') {
            fputcsv($h, [$doc->subtitle]);
        }
        fputcsv($h, ['Generated', $doc->generatedAt]);
        foreach ($doc->filters as $label => $value) {
            fputcsv($h, [$label, self::safe((string) $value)]);
        }
        foreach ($doc->summary as $s) {
            fputcsv($h, [$s['label'], self::safe((string) $s['value'])]);
        }
        fputcsv($h, []);

        fputcsv($h, array_map(fn ($c) => $c['label'], $doc->columns));
        foreach ($doc->rows as $row) {
            fputcsv($h, array_map(fn ($c) => self::safe($doc->cell($row, $c)), $doc->columns));
        }

        rewind($h);
        $out = stream_get_contents($h);
        fclose($h);

        return $out;
    }

    private static function safe(string $v): string
    {
        return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v) ? "'" . $v : $v;
    }
}
