<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A small Excel (.xlsx) writer with no extra packages: one or more sheets of rows.
 * Numbers stay numbers (so Excel can add them up); the first row of each sheet is bold.
 */
class Xlsx
{
    /** @param  array<string, list<list<mixed>>>  $sheets  sheet name => rows */
    public static function download(string $filename, array $sheets): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'gkx');
        self::write($path, $sheets);

        return response()->download($path, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
    }

    public static function write(string $path, array $sheets): void
    {
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $names = [];
        $i = 0;
        foreach ($sheets as $name => $rows) {
            $i++;
            $clean = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', (string) $name), 0, 31) ?: "Sheet$i";
            while (in_array($clean, $names, true)) $clean = mb_substr($clean, 0, 28).' '.$i;
            $names[$i] = $clean;
            $zip->addFromString("xl/worksheets/sheet$i.xml", self::sheet($rows));
        }
        $ct = '';
        $wb = '';
        $rel = '';
        foreach ($names as $n => $name) {
            $ct .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wb .= '<sheet name="'.self::e($name).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $rel .= '<Relationship Id="rId'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
        }
        $s = count($names) + 1;
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$ct.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$wb.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rel.'<Relationship Id="rId'.$s.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        // Styles: 0 normal, 1 bold, 2 number with thousands separator, 3 bold number.
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="4"><xf/><xf fontId="1" applyFont="1"/><xf numFmtId="4" applyNumberFormat="1"/><xf numFmtId="4" fontId="1" applyNumberFormat="1" applyFont="1"/></cellXfs></styleSheet>');
        $zip->close();
    }

    private static function sheet(array $rows): string
    {
        $x = '';
        $widths = [];
        foreach (array_values($rows) as $r => $row) {
            $x .= '<row r="'.($r + 1).'">';
            $bold = $r === 0 || (is_array($row) && isset($row['_bold']));
            $row = array_filter((array) $row, 'is_int', ARRAY_FILTER_USE_KEY);
            foreach (array_values((array) $row) as $c => $v) {
                $ref = self::col($c).($r + 1);
                $widths[$c] = max($widths[$c] ?? 8, min(60, mb_strlen((string) (is_float($v) ? number_format($v, 2) : $v)) + 2));
                if ($v === null || $v === '') continue;
                if (is_int($v) || is_float($v)) {
                    $x .= '<c r="'.$ref.'" s="'.($bold ? 3 : 2).'"><v>'.(is_float($v) ? round($v, 2) : $v).'</v></c>';
                } else {
                    $x .= '<c r="'.$ref.'" t="inlineStr"'.($bold ? ' s="1"' : '').'><is><t xml:space="preserve">'.self::e((string) $v).'</t></is></c>';
                }
            }
            $x .= '</row>';
        }
        $cols = '';
        foreach ($widths as $c => $w) $cols .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.$w.'" customWidth="1"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .($cols ? "<cols>$cols</cols>" : '').'<sheetData>'.$x.'</sheetData></worksheet>';
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26).$s;

        return $s;
    }

    private static function e(string $s): string
    {
        return htmlspecialchars(preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
