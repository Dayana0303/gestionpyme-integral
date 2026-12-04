<?php
// RF019 - Exportar a Excel; RF020 - Exportar a PDF (solo administrador)
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/calc.php';
require __DIR__ . '/app/reports.php';
require __DIR__ . '/lib/xlsx.php';
require __DIR__ . '/lib/pdf.php';
require_admin();
$tipo = get('tipo'); $fmt = get('formato');
if (!in_array($fmt, ['xlsx', 'pdf'], true)) abort(404, 'Formato no disponible.');
$empresa = user()['empresa_nombre'];
$hoy = date('Y-m-d');
$nomArchivo = fn(string $s) => preg_replace('/[^A-Za-z0-9]+/', '_', $s) . '_' . $hoy;

if ($tipo === 'resumen') {
    [$ptipo, $ref, $desde, $hasta] = leer_periodo();
    $r = resumen_periodo($desde, $hasta);
    $sub = 'Período: ' . fecha_es($desde) . ' al ' . fecha_es($hasta) . ' (' . PERIODOS[$ptipo] . ')';
    if ($fmt === 'xlsx') {
        $filas = [[['b' => $empresa]], [['b' => 'Resumen financiero']], [$sub], [],
            [['h' => 'Concepto'], ['h' => 'Monto']],
            ['Ingresos', ['m' => $r['ingresos']]], ['Gastos', ['m' => $r['gastos']]], [['b' => 'Saldo'], ['mb' => $r['saldo']]], [],
            [['h' => 'Categoría'], ['h' => 'Tipo'], ['h' => 'Movimientos'], ['h' => 'Total']]];
        foreach ($r['categorias'] as $c) $filas[] = [$c['nombre'], $c['tipo'], $c['n'], ['m' => $c['total']]];
        $filas[] = [];
        $filas[] = [['h' => 'Forma de pago'], ['h' => 'Ingresos'], ['h' => 'Gastos']];
        foreach ($r['formas'] as $f => $v) $filas[] = [$f, ['m' => $v['ingresos']], ['m' => $v['gastos']]];
        xlsx_descargar($nomArchivo('Resumen'), ['Resumen' => ['filas' => $filas, 'anchos' => [28, 16, 14, 18]]]);
    }
    $p = pdf_nuevo('Resumen financiero', $sub);
    $p->Tabla([['Concepto', 70, 'L'], ['Monto', 50, 'R']], [['Ingresos', pdf_money($r['ingresos'])], ['Gastos', pdf_money($r['gastos'])], ['b' => true, 'Saldo', pdf_money($r['saldo'])]]);
    $filas = [];
    foreach ($r['categorias'] as $c) $filas[] = [$c['nombre'], $c['tipo'], (string)$c['n'], pdf_money($c['total'])];
    $p->Parrafo('Por categoría', 10);
    $p->Tabla([['Categoría', 70, 'L'], ['Tipo', 25, 'L'], ['Movimientos', 30, 'R'], ['Total', 50, 'R']], $filas ?: [['Sin movimientos', '', '', '']]);
    $filas = [];
    foreach ($r['formas'] as $f => $v) $filas[] = [$f, pdf_money($v['ingresos']), pdf_money($v['gastos'])];
    $p->Parrafo('Por forma de pago', 10);
    $p->Tabla([['Forma de pago', 60, 'L'], ['Ingresos', 55, 'R'], ['Gastos', 55, 'R']], $filas);
    pdf_descargar($p, $nomArchivo('Resumen'));
}

if ($tipo === 'obligaciones') {
    $corte = valid_date(get('fecha')) ? get('fecha') : $hoy;
    $o = obligaciones_empresa($corte);
    $sub = 'Obligaciones laborales de los empleados activos al ' . fecha_es($corte);
    if ($fmt === 'xlsx') {
        $filas = [[['b' => $empresa]], [['b' => 'Obligaciones laborales']], [$sub], [],
            [['h' => 'Empleado'], ['h' => 'Identificación'], ['h' => 'Tiempo de servicio'], ['h' => 'Aguinaldo'], ['h' => 'Vacaciones (días)'], ['h' => 'Vacaciones'], ['h' => 'Preaviso'], ['h' => 'Cesantía'], ['h' => 'Total']]];
        foreach ($o['filas'] as $f) $filas[] = [$f['emp']['nombre_completo'], $f['emp']['identificacion'], $f['servicio'], ['m' => $f['aguinaldo']], $f['vac_dias100'] / 100, ['m' => $f['vacaciones']], ['m' => $f['preaviso']], ['m' => $f['cesantia']], ['m' => $f['total']]];
        $t = $o['totales'];
        $filas[] = [['b' => 'Total a reservar'], '', '', ['mb' => $t['aguinaldo']], '', ['mb' => $t['vacaciones']], ['mb' => $t['preaviso']], ['mb' => $t['cesantia']], ['mb' => $t['total']]];
        xlsx_descargar($nomArchivo('Obligaciones'), ['Obligaciones' => ['filas' => $filas, 'anchos' => [30, 16, 24, 16, 16, 16, 16, 16, 18]]]);
    }
    $p = pdf_nuevo('Obligaciones laborales', $sub, 'L');
    $filas = [];
    foreach ($o['filas'] as $f) $filas[] = [$f['emp']['nombre_completo'], $f['servicio'], pdf_money($f['aguinaldo']), dias_texto($f['vac_dias100']), pdf_money($f['vacaciones']), pdf_money($f['preaviso']), pdf_money($f['cesantia']), pdf_money($f['total'])];
    $t = $o['totales'];
    $filas[] = ['b' => true, 'Total a reservar', '', pdf_money($t['aguinaldo']), '', pdf_money($t['vacaciones']), pdf_money($t['preaviso']), pdf_money($t['cesantia']), pdf_money($t['total'])];
    $p->Tabla([['Empleado', 52, 'L'], ['Servicio', 38, 'L'], ['Aguinaldo', 30, 'R'], ['Vac. (días)', 20, 'R'], ['Vacaciones', 30, 'R'], ['Preaviso', 30, 'R'], ['Cesantía', 30, 'R'], ['Total', 32, 'R']], $filas);
    $p->Parrafo('Preaviso y cesantía se estiman como si cada empleado fuera despedido con responsabilidad patronal y sin preaviso. Son estimaciones de apoyo, no sustituyen la asesoría de un contador o abogado laboralista.', 8);
    pdf_descargar($p, $nomArchivo('Obligaciones'));
}

if ($tipo === 'historial_salarios') {
    $emp = empleado_propio((int)get('id'));
    $sal = q_all('SELECT * FROM HISTORIAL_SALARIAL WHERE id_empleado = ? ORDER BY vigente_desde', [$emp['id_empleado']]);
    $pagos = q_all('SELECT * FROM PAGO_SALARIO WHERE id_empleado = ? ORDER BY fecha_pago, id_pago', [$emp['id_empleado']]);
    $mens = q_all("SELECT DATE_FORMAT(fecha_pago, '%Y-%m') AS mes, SUM(monto_ordinario) AS ord, SUM(monto_extraordinario) AS ext FROM PAGO_SALARIO WHERE id_empleado = ? GROUP BY mes ORDER BY mes", [$emp['id_empleado']]);
    $sub = 'Empleado: ' . $emp['nombre_completo'] . ' (' . $emp['identificacion'] . ') - Ingreso: ' . fecha_es($emp['fecha_ingreso']) . ' - Pago ' . mb_strtolower($emp['modalidad_pago']);
    if ($fmt === 'xlsx') abort(404, 'Este reporte se exporta solo en PDF.');
    $p = pdf_nuevo('Historial de salarios', $sub);
    $f = [];
    foreach ($sal as $s) $f[] = [fecha_es($s['vigente_desde']), $s['vigente_hasta'] ? fecha_es($s['vigente_hasta']) : 'Vigente', pdf_money(cents($s['monto_base'])), (string)$s['motivo']];
    $p->Parrafo('Salario base', 10);
    $p->Tabla([['Desde', 30, 'L'], ['Hasta', 30, 'L'], ['Salario base', 45, 'R'], ['Motivo', 75, 'L']], $f);
    $f = []; $ac = 0;
    foreach ($mens as $m) { $o = cents($m['ord']); $x = cents($m['ext']); $ac += $o + $x; $f[] = [$m['mes'], pdf_money($o), pdf_money($x), pdf_money($o + $x), pdf_money($ac)]; }
    $p->Parrafo('Historial mensual', 10);
    $p->Tabla([['Mes', 25, 'L'], ['Ordinario', 35, 'R'], ['Extraordinario', 35, 'R'], ['Total del mes', 40, 'R'], ['Acumulado', 45, 'R']], $f ?: [['Sin pagos', '', '', '', '']]);
    $f = [];
    foreach ($pagos as $g) { $o = cents($g['monto_ordinario']); $x = cents($g['monto_extraordinario']); $f[] = [fecha_es($g['fecha_pago']), fecha_es($g['periodo_inicio']) . ' al ' . fecha_es($g['periodo_fin']), pdf_money($o), pdf_money($x), pdf_money($o + $x)]; }
    $p->Parrafo('Pagos registrados', 10);
    $p->Tabla([['Fecha de pago', 28, 'L'], ['Período', 52, 'L'], ['Ordinario', 33, 'R'], ['Extraordinario', 35, 'R'], ['Total', 32, 'R']], $f ?: [['Sin pagos', '', '', '', '']]);
    pdf_descargar($p, $nomArchivo('Historial_' . $emp['nombre_completo']));
}

if ($tipo === 'liquidacion') {
    $c = calculo_propio((int)get('id'));
    $det = q_all('SELECT * FROM DETALLE_CALCULO WHERE id_calculo = ? ORDER BY id_detalle', [$c['id_calculo']]);
    $term = q_one('SELECT * FROM TERMINACION_LABORAL WHERE id_calculo = ?', [$c['id_calculo']]);
    $sub = $c['tipo'] . ' - ' . $c['nombre_completo'] . ' (' . $c['identificacion'] . ') - Corte: ' . fecha_es($c['fecha_corte']);
    if ($fmt === 'xlsx') {
        $filas = [[['b' => $empresa]], [['b' => $c['tipo']]], [$sub], [],
            [['h' => 'Concepto'], ['h' => 'Base del cálculo'], ['h' => 'Monto']]];
        foreach ($det as $d) $filas[] = [$d['concepto'], $d['base_calculo'], ['m' => cents($d['monto'])]];
        $filas[] = [['b' => 'Total'], '', ['mb' => cents($c['total'])]];
        xlsx_descargar($nomArchivo($c['tipo'] . '_' . $c['nombre_completo']), ['Liquidación' => ['filas' => $filas, 'anchos' => [16, 90, 18]]]);
    }
    $p = pdf_nuevo($c['tipo'], $sub);
    if ($term) $p->Parrafo('Terminación: ' . $term['motivo'] . ' el ' . fecha_es($term['fecha_terminacion']) . ($term['preaviso_otorgado'] ? ' (preaviso otorgado).' : '.'));
    $p->Parrafo('Generado el ' . fechahora_es($c['fecha_calculo']) . ' por ' . $c['usuario'] . '. Parámetros legales vigentes al ' . fecha_es($c['fecha_vigencia_parametros']) . '.' . ($c['salario_promedio'] !== null ? ' Salario promedio mensual: ' . pdf_money(cents($c['salario_promedio'])) . '.' : ''));
    $f = [];
    foreach ($det as $d) $f[] = [$d['concepto'], $d['base_calculo'], pdf_money(cents($d['monto']))];
    $f[] = ['b' => true, 'Total', '', pdf_money(cents($c['total']))];
    $p->Tabla([['Concepto', 25, 'L'], ['Base del cálculo', 110, 'L'], ['Monto', 40, 'R']], $f);
    $p->Parrafo('Cálculo estimado con los parámetros legales del sistema (Código de Trabajo, arts. 28, 29, 153, 156 y 157; Ley 2412). No sustituye la asesoría de un contador o abogado laboralista.', 8);
    pdf_descargar($p, $nomArchivo($c['tipo'] . '_' . $c['nombre_completo']));
}
abort(404, 'Reporte no disponible.');
