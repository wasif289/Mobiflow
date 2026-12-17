<?php
declare(strict_types=1);

namespace App\Shared\Http;

/**
 * Minimal .xlsx writer with no dependencies (an .xlsx is a zip of a few XML files).
 * One sheet, bold frozen header row, text stays text (IMEIs, phone numbers keep their digits), plain amounts become numbers.
 */
final class Xlsx
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * @param list<string>       $head
     * @param iterable<list<scalar|null>> $rows
     */
    public static function build(array $head, iterable $rows, string $sheet = 'Sheet1'): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/><cols><col min="1" max="' . max(1, count($head)) . '" width="18" customWidth="1"/></cols><sheetData>';

        $xml .= self::row(1, $head, true);
        $n = 1;
        foreach ($rows as $r) {
            $xml .= self::row(++$n, array_values($r), false);
        }
        $xml .= '</sheetData></worksheet>';

        $ns = 'xmlns="http://schemas.openxmlformats.org/package/2006/relationships"';
        $doc = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        return self::zip([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><Relationships {$ns}><Relationship Id=\"rId1\" Type=\"{$doc}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"{$doc}\">"
                . '<sheets><sheet name="' . self::esc(mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', $sheet) ?: 'Sheet1', 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><Relationships {$ns}>"
                . "<Relationship Id=\"rId1\" Type=\"{$doc}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$doc}/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => $xml,
        ]);
    }

    /** @param list<scalar|null> $cells */
    private static function row(int $n, array $cells, bool $bold): string
    {
        $out = "<row r=\"{$n}\">";
        foreach ($cells as $i => $v) {
            $ref = self::col($i) . $n;
            $s = $v === null ? '' : (string) $v;
            if ($s === '') {
                continue;
            }
            // numbers only when they are plain amounts / small counts: never IMEIs, phones or codes with leading zeros
            if (! $bold && preg_match('/^-?(0|[1-9]\d{0,11})(\.\d{1,2})?$/', $s) && strlen(ltrim($s, '-')) <= 13) {
                $out .= "<c r=\"{$ref}\"><v>{$s}</v></c>";
            } else {
                $out .= "<c r=\"{$ref}\" t=\"inlineStr\"" . ($bold ? ' s="1"' : '') . '><is><t xml:space="preserve">' . self::esc($s) . '</t></is></c>';
            }
        }
        return $out . '</row>';
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    private static function esc(string $s): string
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '';
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param array<string,string> $files name => content */
    private static function zip(array $files): string
    {
        $t = getdate();
        $time = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
        $date = (max(1980, $t['year']) - 1980) << 9 | ($t['mon'] << 5) | $t['mday'];
        $body = $central = '';
        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $packed = function_exists('gzdeflate') ? gzdeflate($data, 6) : false;
            [$method, $blob] = $packed !== false && strlen($packed) < strlen($data) ? [8, $packed] : [0, $data];
            $head = pack('vvvvv', 20, 0, $method, $time, $date) . pack('VVV', $crc, strlen($blob), strlen($data)) . pack('vv', strlen($name), 0);
            $central .= "PK\x01\x02" . pack('vv', 20, 20) . substr($head, 2 + 0) . pack('vvvVV', 0, 0, 0, 0, strlen($body)) . $name;
            $body .= "PK\x03\x04" . $head . $name . $blob;
        }
        return $body . $central . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($central), strlen($body), 0);
    }
}
