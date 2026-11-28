<?php
// Pruebas de los cálculos laborales (CP008, CP009 y CP010 del documento) contra valores calculados a mano.
// Uso:  php tests/test_calculos.php      (en XAMPP:  C:\xampp\php\php.exe tests\test_calculos.php)
// Los datos de prueba se crean dentro de una transacción que se deshace al final: la base queda igual que antes.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/calc.php';

$fallas = 0; $total = 0;
function chk(string $nombre, $esperado, $real): void
{
    global $fallas, $total;
    $total++;
    $ok = $esperado === $real;
    if (!$ok) $fallas++;
    echo ($ok ? 'OK    ' : 'FALLA ') . $nombre . ($ok ? '' : "  (esperado: $esperado, real: $real)") . "\n";
}

$pdo = db();
$pdo->beginTransaction();
try {
    q("INSERT INTO EMPRESA (nombre, identificacion) VALUES ('Empresa de prueba', 'PRUEBA-CALC')");
    $idE = (int)$pdo->lastInsertId();
    q("INSERT INTO USUARIO (id_empresa, nombre_completo, correo, contrasena_hash, rol) VALUES (?, 'Prueba', 'prueba-calc@test.local', 'x', 'Administrador')", [$idE]);
    $idU = (int)$pdo->lastInsertId();
    q("INSERT INTO CATEGORIA (id_empresa, nombre, tipo, es_sistema) VALUES (?, 'Salarios', 'Gasto', 1)", [$idE]);
    $idC = (int)$pdo->lastInsertId();

    /** Crea un empleado con pagos mensuales de $monto (día 15 de cada mes) entre $desde y $hasta (formato Y-m). */
    function empleado(int $idE, int $idU, int $idC, string $ingreso, string $desde, string $hasta, int $monto = 40000000): array
    {
        static $n = 0; $n++;
        q("INSERT INTO EMPLEADO (id_empresa, identificacion, nombre_completo, fecha_ingreso, modalidad_pago) VALUES (?, ?, ?, ?, 'Mensual')", [$idE, "T$n", "Empleado $n", $ingreso]);
        $id = (int)db()->lastInsertId();
        q('INSERT INTO HISTORIAL_SALARIAL (id_empleado, monto_base, vigente_desde) VALUES (?,?,?)', [$id, dec($monto), $ingreso]);
        for ($m = new DateTimeImmutable($desde . '-01'); $m->format('Y-m') <= $hasta; $m = $m->modify('+1 month')) {
            q('INSERT INTO MOVIMIENTO (id_empresa, id_categoria, id_usuario, fecha, monto, forma_pago, frecuencia) VALUES (?,?,?,?,?,?,?)',
                [$idE, $idC, $idU, $m->format('Y-m-15'), dec($monto), 'Transferencia', 'Mensual']);
            q('INSERT INTO PAGO_SALARIO (id_empleado, id_movimiento, id_usuario, fecha_pago, periodo_inicio, periodo_fin, monto_ordinario) VALUES (?,?,?,?,?,?,?)',
                [$id, db()->lastInsertId(), $idU, $m->format('Y-m-15'), $m->format('Y-m-01'), $m->format('Y-m-t'), dec($monto)]);
        }
        return q_one('SELECT * FROM EMPLEADO WHERE id_empleado = ?', [$id]);
    }
    $items = fn(array $r) => array_column($r['items'], 'monto', 'concepto');
    $D = 'Despido con responsabilidad patronal';

    // CP008: doce pagos mensuales de ₡400 000 -> aguinaldo ₡400 000
    $e = empleado($idE, $idU, $idC, '2023-11-24', '2025-12', '2026-11');
    $r = calc_liquidacion($e, '2026-11-30', $D, false);
    $i = $items($r);
    chk('CP008 aguinaldo de 12 pagos de 400 000 = 400 000,00', 40000000, $i['Aguinaldo']);

    // CP010: tres años de servicio, despido con responsabilidad patronal, sin preaviso otorgado
    chk('CP010 salario promedio de 6 meses = 400 000,00', 40000000, $r['salario_promedio']);
    chk('CP010 preaviso (30 días) = 400 000,00', 40000000, $i['Preaviso']);
    chk('CP010 cesantía 3 años (19,5 + 20 + 20,5 = 60 días) = 800 000,00', 80000000, $i['Cesantía']);
    chk('CP010 vacaciones: 36 días x (4 400 000 / 350) = 452 571,43', 45257143, $i['Vacaciones']);
    chk('CP010 total de la liquidación = 2 052 571,43', 205257143, $r['total']);
    chk('CP010 tiempo de servicio (del 24/11/2023 al 30/11/2026, inclusive)', '3 años, 7 días', $r['servicio']);

    // Variaciones por motivo
    $r2 = calc_liquidacion($e, '2026-11-30', 'Renuncia', false);  $i2 = $items($r2);
    chk('Renuncia: no se paga preaviso ni cesantía', [0, 0], [$i2['Preaviso'], $i2['Cesantía']]);
    chk('Renuncia: sí se pagan aguinaldo y vacaciones', [40000000, 45257143], [$i2['Aguinaldo'], $i2['Vacaciones']]);
    $r3 = calc_liquidacion($e, '2026-11-30', 'Despido sin responsabilidad patronal', false); $i3 = $items($r3);
    chk('Despido sin responsabilidad: sin preaviso ni cesantía', [0, 0], [$i3['Preaviso'], $i3['Cesantía']]);
    $r4 = calc_liquidacion($e, '2026-11-30', $D, true); $i4 = $items($r4);
    chk('Preaviso otorgado: no se paga preaviso, sí cesantía', [0, 80000000], [$i4['Preaviso'], $i4['Cesantía']]);

    // Vacaciones tomadas se descuentan
    q('INSERT INTO VACACION (id_empleado, fecha_inicio, fecha_fin, dias_tomados) VALUES (?,?,?,?)', [$e['id_empleado'], '2026-03-02', '2026-03-13', 10]);
    $r5 = calc_liquidacion($e, '2026-11-30', $D, false);
    chk('Vacaciones con 10 días tomados: 26 días pendientes', 2600, $r5['vacaciones']['pendientes100']);
    chk('Vacaciones con 10 días tomados: 26 x (4 400 000 / 350) = 326 857,14', 32685714, $items($r5)['Vacaciones']);

    // CP009: un pago nuevo actualiza aguinaldo y total sin procesos manuales
    $antes = $r['total'];
    q('INSERT INTO MOVIMIENTO (id_empresa, id_categoria, id_usuario, fecha, monto, forma_pago, frecuencia) VALUES (?,?,?,?,?,?,?)', [$idE, $idC, $idU, '2026-11-25', '120000.00', 'Efectivo', 'Mensual']);
    q('INSERT INTO PAGO_SALARIO (id_empleado, id_movimiento, id_usuario, fecha_pago, periodo_inicio, periodo_fin, monto_ordinario) VALUES (?,?,?,?,?,?,?)',
        [$e['id_empleado'], db()->lastInsertId(), $idU, '2026-11-25', '2026-12-01', '2026-12-31', '120000.00']);
    $r6 = calc_liquidacion($e, '2026-11-30', $D, false);
    chk('CP009 aguinaldo sube 120 000 / 12 = 10 000 (410 000,00)', 41000000, $items($r6)['Aguinaldo']);
    chk('CP009 el total cambia solo', true, $r6['total'] > $antes - 100000000 && $r6['total'] !== $antes);

    // Escalas de cesantía y preaviso por tiempo de servicio (corte 2026-11-30)
    $casos = [
        ['ingreso' => '2026-10-01', 'desc' => '2 meses: sin preaviso ni cesantía', 'pre' => 0, 'ces' => 0],
        ['ingreso' => '2026-07-15', 'desc' => '4 meses 15 días: 7 días de preaviso y de cesantía', 'pre' => 7, 'ces' => 7],
        ['ingreso' => '2026-03-01', 'desc' => '9 meses: 15 días de preaviso y 14 de cesantía', 'pre' => 15, 'ces' => 14],
        ['ingreso' => '2025-03-01', 'desc' => '1 año 9 meses: 30 días de preaviso; cesantía 19,5 + 20 = 39,5 días', 'pre' => 30, 'ces' => 39.5],
        ['ingreso' => '2025-05-31', 'desc' => '1 año 6 meses 0 días: cuenta como 1 año (la fracción no supera 6 meses)', 'pre' => 30, 'ces' => 19.5],
        ['ingreso' => '2016-11-30', 'desc' => '10 años: últimos 8 (años 3 a 10) = 171,74 días', 'pre' => 30, 'ces' => 171.74],
        ['ingreso' => '2011-11-30', 'desc' => '15 años: últimos 8 (años 8 a 15) = 167 días', 'pre' => 30, 'ces' => 167],
    ];
    foreach ($casos as $c) {
        $x = empleado($idE, $idU, $idC, $c['ingreso'], '2026-06', '2026-11');
        $rr = calc_liquidacion($x, '2026-11-30', $D, false); $ii = $items($rr);
        $mensual = $rr['salario_promedio'];
        chk('Escala - ' . $c['desc'] . ' (preaviso)', mul_div($mensual, (int)round($c['pre'] * 100), 3000), $ii['Preaviso']);
        chk('Escala - ' . $c['desc'] . ' (cesantía)', mul_div($mensual, (int)round($c['ces'] * 100), 3000), $ii['Cesantía']);
    }

    // Empleado sin pagos: todo en cero y con advertencia
    q("INSERT INTO EMPLEADO (id_empresa, identificacion, nombre_completo, fecha_ingreso, modalidad_pago) VALUES (?, 'SIN-PAGOS', 'Sin pagos', '2024-01-01', 'Mensual')", [$idE]);
    $s = q_one("SELECT * FROM EMPLEADO WHERE identificacion = 'SIN-PAGOS' AND id_empresa = ?", [$idE]);
    $rs = calc_liquidacion($s, '2026-11-30', $D, false);
    chk('Sin pagos: total 0 y advertencia', [0, true], [$rs['total'], str_contains(implode(' ', $rs['advertencias']), 'no tiene pagos')]);

    // Parámetros con vigencia: un parámetro nuevo solo aplica desde su fecha
    q("INSERT INTO PARAMETRO_LEGAL (codigo, descripcion, valor, vigente_desde, fuente) VALUES ('PREAVISO_DIAS_MAS_DE_1_ANIO', 'prueba', 45, '2027-01-01', 'prueba')");
    $a = calc_liquidacion($e, '2026-11-30', $D, false); $b = calc_liquidacion($e, '2027-01-15', $D, false);
    chk('Vigencia: antes de 2027 el preaviso sigue en 30 días (= un mes de salario promedio)', $a['salario_promedio'], $items($a)['Preaviso']);
    chk('Vigencia: desde 2027 el preaviso usa 45 días (= 1,5 meses)', mul_div($b['salario_promedio'], 4500, 3000), $items($b)['Preaviso']);
    chk('Vigencia: el salario promedio de 2027 no es cero', true, $b['salario_promedio'] > 0);
} finally {
    $pdo->rollBack();
}
echo "\n" . ($total - $fallas) . " de $total pruebas correctas.\n";
exit($fallas ? 1 : 0);
