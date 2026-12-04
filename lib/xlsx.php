<?php
// Escritor mínimo de archivos .xlsx (sin dependencias externas; requiere la extensión zip de PHP, incluida en XAMPP).
// Celdas: texto -> string; número -> int/float; dinero -> ['m' => céntimos]; encabezado -> ['h' => texto]; negrita -> ['b' => texto].
declare(strict_types=1);

function xlsx_col(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
    return $s;
}
function xlsx_x(string $s): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
function xlsx_sheet_xml(array $rows, array $anchos): string
{
    $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    if ($anchos) {
        $x .= '<cols>';
        foreach ($anchos as $i => $w) $x .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
        $x .= '</cols>';
    }
    $x .= '<sheetData>';
    foreach ($rows as $r => $row) {
        $x .= '<row r="' . ($r + 1) . '">';
        foreach ($row as $c => $v) {
            if ($v === null || $v === '') continue;
            $ref = xlsx_col($c) . ($r + 1);
            if (is_array($v) && isset($v['m'])) {
                $x .= '<c r="' . $ref . '" s="2"><v>' . dec((int)$v['m']) . '</v></c>';
            } elseif (is_array($v) && isset($v['h'])) {
                $x .= '<c r="' . $ref . '" s="1" t="inlineStr"><is><t>' . xlsx_x((string)$v['h']) . '</t></is></c>';
            } elseif (is_array($v) && isset($v['b'])) {
                $x .= '<c r="' . $ref . '" s="3" t="inlineStr"><is><t>' . xlsx_x((string)$v['b']) . '</t></is></c>';
            } elseif (is_array($v) && isset($v['mb'])) {
                $x .= '<c r="' . $ref . '" s="4"><v>' . dec((int)$v['mb']) . '</v></c>';
            } elseif (is_int($v) || is_float($v)) {
                $x .= '<c r="' . $ref . '"><v>' . $v . '</v></c>';
            } else {
                $x .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . xlsx_x((string)$v) . '</t></is></c>';
            }
        }
        $x .= '</row>';
    }
    return $x . '</sheetData></worksheet>';
}
/** $hojas: ['Nombre' => ['filas' => [[...]], 'anchos' => [20, 12]]] */
function xlsx_descargar(string $nombre, array $hojas): never
{
    if (!class_exists('ZipArchive')) { http_response_code(500); exit('Falta la extensión zip de PHP (actívela en php.ini: extension=zip).'); }
    $tmp = tempnam(sys_get_temp_dir(), 'gpx');
    $z = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);
    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    $rel = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $i = 0;
    foreach ($hojas as $n => $h) {
        $i++;
        $n = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $n), 0, 31);
        $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wb .= '<sheet name="' . xlsx_x($n) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        $rel .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        $z->addFromString('xl/worksheets/sheet' . $i . '.xml', xlsx_sheet_xml($h['filas'], $h['anchos'] ?? []));
    }
    $rel .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $z->addFromString('[Content_Types].xml', $ct . '</Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', $wb . '</sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', $rel);
    $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;₡&quot;#,##0.00"/></numFmts>'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFDCE6F1"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/></cellXfs>'
        . '</styleSheet>');
    $z->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $nombre) . '.xlsx"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}
