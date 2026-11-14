<?php
// Resumen financiero por período (RF006).
declare(strict_types=1);

const PERIODOS = ['dia' => 'Día', 'semana' => 'Semana', 'quincena' => 'Quincena', 'mes' => 'Mes', 'rango' => 'Rango de fechas'];

/** Devuelve [desde, hasta] para un tipo de período y una fecha de referencia. */
function periodo_rango(string $tipo, string $ref, string $desde = '', string $hasta = ''): array
{
    $d = new DateTimeImmutable($ref);
    switch ($tipo) {
        case 'dia': return [$d->format('Y-m-d'), $d->format('Y-m-d')];
        case 'semana':
            $ini = $d->modify('monday this week');
            if ($d->format('N') === '7') $ini = $d->modify('-6 days');
            return [$ini->format('Y-m-d'), $ini->modify('+6 days')->format('Y-m-d')];
        case 'quincena':
            return (int)$d->format('j') <= 15
                ? [$d->format('Y-m-01'), $d->format('Y-m-15')]
                : [$d->format('Y-m-16'), $d->format('Y-m-t')];
        case 'mes': return [$d->format('Y-m-01'), $d->format('Y-m-t')];
        default: return [$desde, $hasta];
    }
}

/** Totales de ingresos, gastos y saldo; desglose por categoría y forma de pago. Excluye anulados. */
function resumen_periodo(string $desde, string $hasta): array
{
    $emp = empresa_id();
    $base = 'FROM MOVIMIENTO m JOIN CATEGORIA c ON c.id_categoria = m.id_categoria WHERE m.id_empresa = ? AND m.anulado = 0 AND m.fecha BETWEEN ? AND ?';
    $porCat = q_all("SELECT c.nombre, c.tipo, COUNT(*) AS n, SUM(m.monto) AS total $base GROUP BY c.id_categoria, c.nombre, c.tipo ORDER BY c.tipo, c.nombre", [$emp, $desde, $hasta]);
    $porForma = q_all("SELECT m.forma_pago, c.tipo, SUM(m.monto) AS total $base GROUP BY m.forma_pago, c.tipo", [$emp, $desde, $hasta]);
    $ing = 0; $gas = 0;
    $cats = [];
    foreach ($porCat as $r) {
        $t = cents($r['total']);
        if ($r['tipo'] === 'Ingreso') $ing += $t; else $gas += $t;
        $cats[] = ['nombre' => $r['nombre'], 'tipo' => $r['tipo'], 'n' => (int)$r['n'], 'total' => $t];
    }
    $formas = [];
    foreach (FORMAS_PAGO as $f) $formas[$f] = ['ingresos' => 0, 'gastos' => 0];
    foreach ($porForma as $r) {
        $k = $r['tipo'] === 'Ingreso' ? 'ingresos' : 'gastos';
        $formas[$r['forma_pago']][$k] += cents($r['total']);
    }
    $anulados = (int)q_val('SELECT COUNT(*) FROM MOVIMIENTO WHERE id_empresa = ? AND anulado = 1 AND fecha BETWEEN ? AND ?', [$emp, $desde, $hasta]);
    return ['desde' => $desde, 'hasta' => $hasta, 'ingresos' => $ing, 'gastos' => $gas, 'saldo' => $ing - $gas,
        'categorias' => $cats, 'formas' => $formas, 'anulados' => $anulados];
}

/** Lee y valida los parámetros del período desde $_GET. Devuelve [tipo, ref, desde, hasta, error]. */
function leer_periodo(): array
{
    $tipo = get('periodo') ?: 'mes';
    if (!isset(PERIODOS[$tipo])) $tipo = 'mes';
    $ref = get('ref');
    if (!valid_date($ref)) $ref = date('Y-m-d');
    $d = get('desde'); $h = get('hasta');
    $error = '';
    if ($tipo === 'rango') {
        if (!valid_date($d) || !valid_date($h)) { $error = 'Indique una fecha inicial y una final válidas.'; $d = $h = $ref; }
        elseif ($h < $d) { $error = 'La fecha final no puede ser anterior a la inicial.'; $h = $d; }
    }
    [$desde, $hasta] = periodo_rango($tipo, $ref, $d, $h);
    return [$tipo, $ref, $desde, $hasta, $error, $d, $h];
}
