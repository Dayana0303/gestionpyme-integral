<?php
// Cálculos laborales (aguinaldo, vacaciones, preaviso, cesantía y liquidación).
// Todo el dinero se maneja en céntimos con aritmética entera y se redondea al céntimo (RNF005).
// Los valores legales se leen de PARAMETRO_LEGAL según la fecha de corte (RF016).
declare(strict_types=1);

/** Parámetros vigentes en una fecha: código => valor (texto decimal). */
function parametros_vigentes(string $fecha): array
{
    $rows = q_all('SELECT codigo, valor FROM PARAMETRO_LEGAL WHERE vigente_desde <= ? AND (vigente_hasta IS NULL OR vigente_hasta >= ?) ORDER BY vigente_desde', [$fecha, $fecha]);
    $p = [];
    foreach ($rows as $r) $p[$r['codigo']] = $r['valor'];   // el de vigencia más reciente gana
    return $p;
}
function par(array $P, string $codigo): string
{
    if (!isset($P[$codigo])) throw new RuntimeException("Falta el parámetro legal $codigo para la fecha de cálculo.");
    return $P[$codigo];
}
/** Valor del parámetro multiplicado por 100 (días con dos decimales). */
function par100(array $P, string $codigo): int { return cents(par($P, $codigo)); }
function par_int(array $P, string $codigo): int { return intdiv(par100($P, $codigo), 100); }

function dias_texto(int $x100): string
{
    return rtrim(rtrim(number_format($x100 / 100, 2, ',', ''), '0'), ',');
}

/** Tiempo de servicio desde el ingreso hasta la fecha de corte (inclusive). */
function tiempo_servicio(string $ingreso, string $corte): array
{
    if ($corte < $ingreso) return ['y' => 0, 'm' => 0, 'd' => 0, 'meses' => 0, 'dias' => 0];
    $a = new DateTimeImmutable($ingreso);
    $b = (new DateTimeImmutable($corte))->modify('+1 day');
    $df = $a->diff($b);
    return ['y' => $df->y, 'm' => $df->m, 'd' => $df->d, 'meses' => $df->y * 12 + $df->m,
        'dias' => (int)$a->diff($b)->days];
}
function texto_servicio(array $t): string
{
    $p = [];
    if ($t['y']) $p[] = $t['y'] . ($t['y'] === 1 ? ' año' : ' años');
    if ($t['m']) $p[] = $t['m'] . ($t['m'] === 1 ? ' mes' : ' meses');
    if ($t['d'] || !$p) $p[] = $t['d'] . ($t['d'] === 1 ? ' día' : ' días');
    return implode(', ', $p);
}

/** Total de salarios (ordinarios + extraordinarios) pagados entre dos fechas, en céntimos. */
function pagado_entre(int $idEmpleado, string $desde, string $hasta): int
{
    $r = q_val('SELECT COALESCE(SUM(monto_ordinario + monto_extraordinario), 0) FROM PAGO_SALARIO WHERE id_empleado = ? AND fecha_pago BETWEEN ? AND ?', [$idEmpleado, $desde, $hasta]);
    return cents($r);
}

/** Promedio mensual de los salarios de los últimos N meses (preaviso y cesantía). */
function salario_promedio_mensual(array $emp, string $corte, array $P): array
{
    $n = par_int($P, 'PROMEDIO_MESES_LIQUIDACION');
    $ini = (new DateTimeImmutable($corte))->modify("-$n months")->modify('+1 day')->format('Y-m-d');
    if ($ini < $emp['fecha_ingreso']) $ini = $emp['fecha_ingreso'];
    $t = tiempo_servicio($ini, $corte);
    $meses30 = $t['meses'] * 30 + $t['d'];            // meses de la ventana expresados en treintavos
    $total = pagado_entre((int)$emp['id_empleado'], $ini, $corte);
    $prom = $meses30 > 0 ? mul_div($total, 30, $meses30) : 0;
    return ['promedio' => $prom, 'total' => $total, 'desde' => $ini, 'hasta' => $corte,
        'texto' => 'Pagado del ' . fecha_es($ini) . ' al ' . fecha_es($corte) . ': ' . fmt($total) . ' en ' . dias_texto((int)round($meses30 / 30 * 100)) . ' meses'];
}

/** Aguinaldo acumulado: salarios pagados desde el 1 de diciembre anterior, divididos entre 12. */
function calc_aguinaldo(array $emp, string $corte, array $P): array
{
    $y = (int)substr($corte, 0, 4);
    $m = (int)substr($corte, 5, 2);
    $ini = ($m === 12 ? $y : $y - 1) . '-12-01';
    $fin = ($m === 12 ? $y + 1 : $y) . '-11-30';
    $rows = q_all("SELECT DATE_FORMAT(fecha_pago, '%Y-%m') AS mes, SUM(monto_ordinario) AS ord, SUM(monto_extraordinario) AS ext
                   FROM PAGO_SALARIO WHERE id_empleado = ? AND fecha_pago BETWEEN ? AND ? GROUP BY mes ORDER BY mes",
        [$emp['id_empleado'], $ini, $corte]);
    $desglose = [];
    $total = 0; $acum = 0;
    foreach ($rows as $r) {
        $o = cents($r['ord']); $x = cents($r['ext']);
        $total += $o + $x;
        $desglose[] = ['mes' => $r['mes'], 'ordinario' => $o, 'extraordinario' => $x, 'total' => $o + $x];
    }
    $div = par_int($P, 'AGUINALDO_DIVISOR');
    $monto = mul_div($total, 1, $div);
    return ['monto' => $monto, 'total_pagado' => $total, 'divisor' => $div, 'desde' => $ini, 'fin_periodo' => $fin, 'desglose' => $desglose,
        'base' => 'Salarios pagados del ' . fecha_es($ini) . ' al ' . fecha_es($corte) . ': ' . fmt($total) . ' / ' . $div];
}

/** Vacaciones pendientes y su valor en dinero (arts. 153, 156 y 157 del Código de Trabajo). */
function calc_vacaciones(array $emp, string $corte, array $P): array
{
    $t = tiempo_servicio($emp['fecha_ingreso'], $corte);
    $porMes100 = par100($P, 'VACACIONES_DIAS_POR_MES');
    $ganados100 = $t['meses'] * $porMes100;
    $tomados = (int)q_val('SELECT COALESCE(SUM(dias_tomados), 0) FROM VACACION WHERE id_empleado = ? AND fecha_inicio <= ?', [$emp['id_empleado'], $corte]);
    $pend100 = $ganados100 - $tomados * 100;
    $vent = min(par_int($P, 'PROMEDIO_DIAS_VACACIONES'), max(1, $t['dias']));
    $ini = (new DateTimeImmutable($corte))->modify('-' . ($vent - 1) . ' days')->format('Y-m-d');
    $total = pagado_entre((int)$emp['id_empleado'], $ini, $corte);
    $monto = $pend100 > 0 ? mul_div($total, $pend100, $vent * 100) : 0;
    return ['monto' => $monto, 'ganados100' => $ganados100, 'tomados' => $tomados, 'pendientes100' => $pend100,
        'ventana_dias' => $vent, 'total_ventana' => $total,
        'base' => dias_texto($ganados100) . ' días ganados (' . $t['meses'] . ' meses completos) - ' . $tomados . ' tomados = ' . dias_texto($pend100)
            . ' pendientes; valor del día: ' . fmt($total) . ' pagados en ' . $vent . ' días / ' . $vent];
}

/** Preaviso (art. 28): se paga si el patrono despide con responsabilidad patronal y no lo otorga. */
function calc_preaviso(array $emp, string $corte, string $motivo, bool $otorgado, int $mensual, array $P): array
{
    $t = tiempo_servicio($emp['fecha_ingreso'], $corte);
    $m = $t['meses'];
    $dias100 = $m < 3 ? 0 : ($m < 6 ? par100($P, 'PREAVISO_DIAS_3_A_6_MESES') : ($m < 12 ? par100($P, 'PREAVISO_DIAS_6_A_12_MESES') : par100($P, 'PREAVISO_DIAS_MAS_DE_1_ANIO')));
    $paga = $motivo === 'Despido con responsabilidad patronal' && !$otorgado && $dias100 > 0;
    if ($motivo === 'Renuncia') $nota = 'No se paga: en la renuncia el preaviso es una obligación del trabajador (plazo que debe otorgar: ' . dias_texto($dias100) . ' días).';
    elseif ($motivo === 'Despido sin responsabilidad patronal') $nota = 'No se paga en un despido sin responsabilidad patronal.';
    elseif ($otorgado) $nota = 'No se paga porque el patrono lo otorgó a tiempo.';
    elseif ($dias100 === 0) $nota = 'No se paga: menos de tres meses de servicio.';
    else $nota = dias_texto($dias100) . ' días x (' . fmt($mensual) . ' / ' . par_int($P, 'DIAS_MES') . ')';
    $monto = $paga ? mul_div($mensual, $dias100, par_int($P, 'DIAS_MES') * 100) : 0;
    return ['monto' => $monto, 'dias100' => $dias100, 'base' => $nota];
}

/** Cesantía (art. 29): solo con responsabilidad patronal; tabla por año, últimos 8 años. */
function calc_cesantia(array $emp, string $corte, string $motivo, int $mensual, array $P): array
{
    $t = tiempo_servicio($emp['fecha_ingreso'], $corte);
    $m = $t['meses'];
    $paga = $motivo === 'Despido con responsabilidad patronal';
    $dias100 = 0;
    $nota = '';
    if ($m < 3) {
        $nota = 'Sin derecho: menos de tres meses de servicio.';
    } elseif ($m < 6) {
        $dias100 = par100($P, 'CESANTIA_DIAS_3_A_6_MESES'); $nota = dias_texto($dias100) . ' días (3 a 6 meses de servicio)';
    } elseif ($m < 12) {
        $dias100 = par100($P, 'CESANTIA_DIAS_6_A_12_MESES'); $nota = dias_texto($dias100) . ' días (6 meses a un año de servicio)';
    } else {
        $anios = $t['y'] + (($t['m'] > 6 || ($t['m'] === 6 && $t['d'] > 0)) ? 1 : 0);
        $tope = par_int($P, 'CESANTIA_TOPE_ANIOS');
        $desde = max(1, $anios - $tope + 1);
        $partes = [];
        for ($i = $desde; $i <= $anios; $i++) {
            $d = par100($P, sprintf('CESANTIA_DIAS_ANIO_%02d', min($i, 13)));
            $dias100 += $d; $partes[] = dias_texto($d);
        }
        $nota = $anios . ' años contados; últimos ' . ($anios - $desde + 1) . ': ' . implode(' + ', $partes) . ' = ' . dias_texto($dias100) . ' días';
    }
    if (!$paga) {
        $nota = ($motivo === 'Renuncia' ? 'No se paga en la renuncia.' : 'No se paga en un despido sin responsabilidad patronal.');
        return ['monto' => 0, 'dias100' => 0, 'base' => $nota];
    }
    $monto = mul_div($mensual, $dias100, par_int($P, 'DIAS_MES') * 100);
    return ['monto' => $monto, 'dias100' => $dias100, 'base' => $nota . ' x (' . fmt($mensual) . ' / ' . par_int($P, 'DIAS_MES') . ')'];
}

/** Desglose completo para una fecha y un motivo (RF014, RF015, RF013). */
function calc_liquidacion(array $emp, string $corte, string $motivo, bool $preavisoOtorgado): array
{
    $P = parametros_vigentes($corte);
    $sp = salario_promedio_mensual($emp, $corte, $P);
    $mensual = $sp['promedio'];
    $ag = calc_aguinaldo($emp, $corte, $P);
    $va = calc_vacaciones($emp, $corte, $P);
    $pr = calc_preaviso($emp, $corte, $motivo, $preavisoOtorgado, $mensual, $P);
    $ce = calc_cesantia($emp, $corte, $motivo, $mensual, $P);
    $t = tiempo_servicio($emp['fecha_ingreso'], $corte);
    $adv = [];
    if ($sp['total'] === 0) $adv[] = 'El empleado no tiene pagos registrados en los últimos meses: el promedio es cero.';
    if ($t['meses'] < 3) $adv[] = 'Menos de tres meses de servicio: puede aplicar período de prueba; revise el caso con un profesional.';
    if ($motivo === 'Despido sin responsabilidad patronal') $adv[] = 'El despido sin responsabilidad patronal requiere una causa justa comprobada; revise el caso con un profesional.';
    $adv[] = 'Resultado estimado con las reglas de la sección "Parámetros"; no sustituye la asesoría de un contador o abogado laboralista. No considera contratos a plazo fijo o por obra ni incapacidades o licencias que alteren el promedio.';
    $items = [
        ['concepto' => 'Aguinaldo', 'base' => $ag['base'], 'monto' => $ag['monto']],
        ['concepto' => 'Vacaciones', 'base' => $va['base'], 'monto' => $va['monto']],
        ['concepto' => 'Preaviso', 'base' => $pr['base'], 'monto' => $pr['monto']],
        ['concepto' => 'Cesantía', 'base' => $ce['base'], 'monto' => $ce['monto']],
    ];
    $total = array_sum(array_column($items, 'monto'));
    return ['items' => $items, 'total' => $total, 'salario_promedio' => $mensual, 'promedio_texto' => $sp['texto'], 'servicio' => texto_servicio($t),
        'corte' => $corte, 'motivo' => $motivo, 'preaviso_otorgado' => $preavisoOtorgado, 'advertencias' => $adv,
        'vacaciones' => $va, 'aguinaldo' => $ag];
}

/** Guarda un cálculo con su detalle (RF012, RF014, RF015). Devuelve el id del cálculo. */
function guardar_calculo(int $idEmpleado, string $tipo, array $res): int
{
    $pdo = db();
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        q('INSERT INTO CALCULO_LABORAL (id_empleado, id_usuario, tipo, fecha_corte, salario_promedio, total, fecha_vigencia_parametros) VALUES (?,?,?,?,?,?,?)',
            [$idEmpleado, user()['id_usuario'], $tipo, $res['corte'], $tipo === 'Aguinaldo' ? null : dec($res['salario_promedio']), dec($res['total']), $res['corte']]);
        $id = (int)$pdo->lastInsertId();
        foreach ($res['items'] as $it) {
            q('INSERT INTO DETALLE_CALCULO (id_calculo, concepto, base_calculo, monto) VALUES (?,?,?,?)', [$id, $it['concepto'], mb_substr($it['base'], 0, 250), dec($it['monto'])]);
        }
        bitacora('CALCULO_LABORAL', $id, 'Crear', $tipo . ' de ' . fmt($res['total']) . ' al ' . fecha_es($res['corte']));
        if ($propia) $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Obligaciones laborales de todos los empleados activos a una fecha (RF013, RF018). */
function obligaciones_empresa(string $corte): array
{
    $emps = q_all("SELECT * FROM EMPLEADO WHERE id_empresa = ? AND estado = 'Activo' ORDER BY nombre_completo", [empresa_id()]);
    $filas = [];
    $tot = ['aguinaldo' => 0, 'vacaciones' => 0, 'preaviso' => 0, 'cesantia' => 0, 'total' => 0];
    foreach ($emps as $e) {
        $r = calc_liquidacion($e, $corte, 'Despido con responsabilidad patronal', false);
        $i = array_column($r['items'], 'monto', 'concepto');
        $fila = ['emp' => $e, 'servicio' => $r['servicio'], 'aguinaldo' => $i['Aguinaldo'], 'vac_dias100' => $r['vacaciones']['pendientes100'],
            'vacaciones' => $i['Vacaciones'], 'preaviso' => $i['Preaviso'], 'cesantia' => $i['Cesantía'], 'total' => $r['total']];
        foreach (['aguinaldo', 'vacaciones', 'preaviso', 'cesantia', 'total'] as $k) $tot[$k] += $fila[$k];
        $filas[] = $fila;
    }
    return ['filas' => $filas, 'totales' => $tot];
}

/** Salario base vigente de un empleado en una fecha (en céntimos) o null. */
function salario_vigente(int $idEmpleado, ?string $fecha = null): ?array
{
    $fecha = $fecha ?? date('Y-m-d');
    $r = q_one('SELECT * FROM HISTORIAL_SALARIAL WHERE id_empleado = ? AND vigente_desde <= ? AND (vigente_hasta IS NULL OR vigente_hasta >= ?) ORDER BY vigente_desde DESC LIMIT 1', [$idEmpleado, $fecha, $fecha]);
    return $r;
}
