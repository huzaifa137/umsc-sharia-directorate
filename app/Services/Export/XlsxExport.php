<?php

namespace App\Services\Export;

use RuntimeException;
use ZipArchive;

/**
 * Writes a real, styled .xlsx (Office Open XML) with PHP's built-in ZipArchive, so no
 * Composer package is needed. Layout: organisation line, title, subtitle, filters, optional
 * summary figures, then the table with a dark-green header row, zebra rows, frozen header,
 * filter buttons, sensible column widths and print setup (landscape, repeat header, page numbers).
 */
class XlsxExport
{
    // cellXfs indexes (see styles())
    private const S_DEFAULT = 0, S_ORG = 1, S_TITLE = 2, S_SUB = 3, S_LABEL = 4, S_FIGURE = 5, S_HEAD = 6,
        S_BODY = 7, S_BODY_ALT = 8, S_NUM = 9, S_NUM_ALT = 10;

    public static function build(ExportDocument $doc): string
    {
        $cols = $doc->columns;
        $n = max(1, count($cols));
        $last = self::col($n);

        $rows = [];      // rowNumber => xml
        $merges = [];
        $r = 1;

        $line = function (string $text, int $style, float $height = 0) use (&$rows, &$merges, &$r, $n, $last) {
            $h = $height ? ' ht="' . $height . '" customHeight="1"' : '';
            $rows[$r] = '<row r="' . $r . '"' . $h . '>' . self::str('A' . $r, $text, $style) . '</row>';
            if ($n > 1) {
                $merges[] = "A{$r}:{$last}{$r}";
            }
            $r++;
        };

        $line('UMSC  ·  DIRECTORATE OF SHARIA', self::S_ORG, 18);
        $line($doc->title, self::S_TITLE, 28);
        if ($doc->subtitle !== '') {
            $line($doc->subtitle, self::S_SUB);
        }
        $line('Generated ' . $doc->generatedAt . '   |   ' . count($doc->rows) . ' record' . (count($doc->rows) === 1 ? '' : 's'), self::S_SUB);
        if ($doc->filters) {
            $line('Filters:  ' . $doc->filterLine(), self::S_SUB);
        }

        if ($doc->summary) {
            $r++;
            foreach (array_chunk($doc->summary, $n) as $chunk) {
                $lab = '<row r="' . $r . '">';
                $val = '<row r="' . ($r + 1) . '" ht="26" customHeight="1">';
                foreach ($chunk as $i => $s) {
                    $lab .= self::str(self::col($i + 1) . $r, (string) $s['label'], self::S_LABEL);
                    $val .= self::str(self::col($i + 1) . ($r + 1), (string) $s['value'], self::S_FIGURE);
                }
                $rows[$r] = $lab . '</row>';
                $rows[$r + 1] = $val . '</row>';
                $r += 2;
            }
        }

        $r++;
        $headRow = $r;
        $head = '<row r="' . $r . '" ht="24" customHeight="1">';
        foreach ($cols as $i => $c) {
            $head .= self::str(self::col($i + 1) . $r, (string) $c['label'], self::S_HEAD);
        }
        $rows[$r++] = $head . '</row>';

        $widths = [];
        foreach ($cols as $i => $c) {
            $widths[$i] = mb_strlen((string) $c['label']) + 4;
        }

        foreach ($doc->rows as $k => $row) {
            $alt = $k % 2 === 1;
            $x = '<row r="' . $r . '">';
            foreach ($cols as $i => $c) {
                $ref = self::col($i + 1) . $r;
                $v = $doc->cell($row, $c);
                if (($c['type'] ?? 'text') === 'number' && $v !== '' && is_numeric(str_replace(',', '', $v))) {
                    $x .= '<c r="' . $ref . '" s="' . ($alt ? self::S_NUM_ALT : self::S_NUM) . '"><v>' . (0 + str_replace(',', '', $v)) . '</v></c>';
                } else {
                    $x .= self::str($ref, $v, $alt ? self::S_BODY_ALT : self::S_BODY);
                }
                if ($k < 300) {
                    $widths[$i] = max($widths[$i], min(mb_strlen($v) + 3, 48));
                }
            }
            $rows[$r++] = $x . '</row>';
        }
        $lastRow = $r - 1;

        $colsXml = '<cols>';
        foreach ($widths as $i => $w) {
            $colsXml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . min(52, max(10, $w)) . '" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<sheetViews><sheetView showGridLines="0" workbookViewId="0" tabSelected="1"><pane ySplit="' . $headRow . '" topLeftCell="A' . ($headRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="16"/>'
            . $colsXml
            . '<sheetData>' . implode('', $rows) . '</sheetData>'
            . ($doc->rows ? '<autoFilter ref="A' . $headRow . ':' . $last . $lastRow . '"/>' : '')
            . ($merges ? '<mergeCells count="' . count($merges) . '">' . implode('', array_map(fn ($m) => '<mergeCell ref="' . $m . '"/>', $merges)) . '</mergeCells>' : '')
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.7" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="' . ($doc->isLandscape() ? 'landscape' : 'portrait') . '" fitToWidth="1" fitToHeight="0"/>'
            . '<headerFooter><oddFooter>&amp;L&amp;8UMSC Sharia Case Management System&amp;R&amp;8Page &amp;P of &amp;N</oddFooter></headerFooter>'
            . '</worksheet>';

        $name = self::sheetName($doc->sheet);
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView/></bookViews>'
            . '<sheets><sheet name="' . self::esc($name) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '<definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">\'' . str_replace("'", "''", $name) . '\'!$' . $headRow . ':$' . $headRow . '</definedName></definedNames>'
            . '</workbook>';

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $workbook,
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => self::styles(),
            'xl/worksheets/sheet1.xml' => $sheet,
        ];

        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required for Excel exports.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'umsc');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the Excel file.');
        }
        foreach ($files as $path => $xml) {
            $zip->addFromString($path, $xml);
        }
        $zip->close();
        $bin = file_get_contents($tmp);
        @unlink($tmp);

        return $bin;
    }

    private static function styles(): string
    {
        $b = '<border><left style="thin"><color rgb="FFDDE3DF"/></left><right style="thin"><color rgb="FFDDE3DF"/></right><top style="thin"><color rgb="FFDDE3DF"/></top><bottom style="thin"><color rgb="FFDDE3DF"/></bottom><diagonal/></border>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="0"/>'
            . '<fonts count="7">'
            . '<font><sz val="10"/><color rgb="FF212529"/><name val="Arial"/></font>'                                   // 0 body
            . '<font><b/><sz val="9"/><color rgb="FFB08D1A"/><name val="Arial"/></font>'                                 // 1 org (gold)
            . '<font><b/><sz val="18"/><color rgb="FF0A3320"/><name val="Arial"/></font>'                                // 2 title
            . '<font><sz val="9"/><color rgb="FF6C757D"/><name val="Arial"/></font>'                                     // 3 subtitle
            . '<font><b/><sz val="9"/><color rgb="FF6C757D"/><name val="Arial"/></font>'                                 // 4 label
            . '<font><b/><sz val="14"/><color rgb="FF0A3320"/><name val="Arial"/></font>'                                // 5 figure
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>'                                // 6 header
            . '</fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0A3320"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF2F7F3"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $b . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="11">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="5" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="6" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="3" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function str(string $ref, string $text, int $style): string
    {
        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc($text) . '</t></is></c>';
    }

    private static function esc(string $s): string
    {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function col(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m) . $s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }

    private static function sheetName(string $n): string
    {
        $n = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $n));

        return mb_substr($n !== '' ? $n : 'Report', 0, 31);
    }
}
