<?php
// Reportes PDF con la biblioteca FPDF (incluida en lib/fpdf.php).
declare(strict_types=1);
require_once __DIR__ . '/fpdf.php';

function pdf_txt(string $s): string
{
    $s = str_replace("\u{20A1}", 'CRC ', $s);
    $r = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
    return $r === false ? $s : $r;
}
function pdf_money(int $c): string { return 'CRC ' . number_format($c / 100, 2, ',', ' '); }

class GP_PDF extends FPDF
{
    public string $titulo = '';
    public string $empresa = '';
    public string $subtitulo = '';

    function Header(): void
    {
        $this->SetFont('Helvetica', 'B', 14);
        $this->Cell(0, 7, pdf_txt($this->empresa), 0, 1);
        $this->SetFont('Helvetica', 'B', 12);
        $this->Cell(0, 6, pdf_txt($this->titulo), 0, 1);
        $this->SetFont('Helvetica', '', 9);
        $this->Cell(0, 5, pdf_txt($this->subtitulo), 0, 1);
        $this->Cell(0, 5, pdf_txt('Generado el ' . date('d/m/Y H:i')), 0, 1);
        $this->Ln(3);
    }
    function Footer(): void
    {
        $this->SetY(-12);
        $this->SetFont('Helvetica', 'I', 8);
        $this->Cell(0, 5, pdf_txt('GestiónPyme Integral - Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'C');
    }
    /** Divide un texto en líneas que caben en $w mm (sin recortar nada). */
    private function envolver(string $txt, float $w): array
    {
        $out = [];
        foreach (explode("\n", $txt) as $parr) {
            $linea = '';
            foreach (preg_split('/ +/', $parr) as $pal) {
                // palabra más larga que la celda: se parte por caracteres
                while ($this->GetStringWidth($pal) > $w - 2 && strlen($pal) > 1) {
                    $n = strlen($pal);
                    while ($n > 1 && $this->GetStringWidth(substr($pal, 0, $n)) > $w - 2) $n--;
                    if ($linea !== '') { $out[] = $linea; $linea = ''; }
                    $out[] = substr($pal, 0, $n);
                    $pal = substr($pal, $n);
                }
                $prueba = $linea === '' ? $pal : $linea . ' ' . $pal;
                if ($linea !== '' && $this->GetStringWidth($prueba) > $w - 2) { $out[] = $linea; $linea = $pal; }
                else $linea = $prueba;
            }
            $out[] = $linea;
        }
        return $out;
    }
    private function encabezadoTabla(array $cols): void
    {
        $this->SetFont('Helvetica', 'B', 9);
        $this->SetFillColor(220, 230, 241);
        foreach ($cols as [$t, $w, $a]) $this->Cell($w, 7, pdf_txt($t), 1, 0, 'C', true);
        $this->Ln();
    }
    /** $cols: [[titulo, ancho, alineación L/R/C]]; $filas: arreglos de textos; las filas con clave 'b' => true van en negrita.
     *  El texto largo se ajusta en varias líneas (no se recorta). */
    function Tabla(array $cols, array $filas): void
    {
        $this->encabezadoTabla($cols);
        foreach ($filas as $f) {
            $bold = !empty($f['b']);
            unset($f['b']);
            $this->SetFont('Helvetica', $bold ? 'B' : '', 9);
            $celdas = [];
            $max = 1;
            foreach (array_values($f) as $i => $v) {
                $celdas[$i] = $this->envolver(pdf_txt((string)$v), $cols[$i][1]);
                $max = max($max, count($celdas[$i]));
            }
            $h = 5 * $max + 1;
            if ($this->GetY() + $h > $this->PageBreakTrigger) {
                $this->AddPage($this->CurOrientation);
                $this->encabezadoTabla($cols);
                $this->SetFont('Helvetica', $bold ? 'B' : '', 9);
            }
            $x = $this->GetX(); $y = $this->GetY();
            foreach ($celdas as $i => $lineas) {
                [$t, $w, $a] = $cols[$i];
                $this->Rect($x, $y, $w, $h);
                foreach ($lineas as $k => $ln) {
                    $this->SetXY($x, $y + 0.5 + 5 * $k);
                    $this->Cell($w, 5, $ln, 0, 0, $a);
                }
                $x += $w;
            }
            $this->SetXY($this->lMargin, $y + $h);
        }
        $this->Ln(2);
    }
    function Parrafo(string $t, int $size = 9): void
    {
        $this->SetFont('Helvetica', '', $size);
        $this->MultiCell(0, 5, pdf_txt($t));
        $this->Ln(1);
    }
}
function pdf_nuevo(string $titulo, string $subtitulo, string $orient = 'P'): GP_PDF
{
    $p = new GP_PDF($orient, 'mm', 'A4');
    $p->empresa = user()['empresa_nombre'];
    $p->titulo = $titulo;
    $p->subtitulo = $subtitulo;
    $p->AliasNbPages();
    $p->SetAutoPageBreak(true, 15);
    $p->AddPage();
    return $p;
}
function pdf_descargar(GP_PDF $p, string $nombre): never
{
    $p->Output('D', preg_replace('/[^A-Za-z0-9_.-]/', '_', $nombre) . '.pdf');
    exit;
}
