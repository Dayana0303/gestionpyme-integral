<?php
// Ficha del empleado: RF008 historial salarial, RF009 pagos, RF010 historial mensual, RF011 vacaciones,
// RF012 aguinaldo acumulado y RF013 obligaciones laborales (solo administrador).
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/calc.php';
require_admin();
$id = (int)(get('id') ?: post('id'));
$emp = empleado_propio($id);
$activo = $emp['estado'] === 'Activo';
$self = 'empleado.php?id=' . $id;
$errs = ['salario' => [], 'pago' => [], 'vac' => []];
$vs = ['monto' => '', 'desde' => date('Y-m-d'), 'motivo' => ''];
$vp = ['fecha_pago' => date('Y-m-d'), 'inicio' => '', 'fin' => '', 'ordinario' => '', 'extra' => '', 'forma' => 'Transferencia', 'obs' => ''];
$vv = ['inicio' => '', 'fin' => '', 'dias' => '', 'obs' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = post('accion');
    if (!$activo && in_array($accion, ['salario', 'pago', 'vacacion'], true)) {
        flash('El empleado está liquidado y no admite nuevos pagos ni cambios.', 'warning');
        redirect($self);
    }
    if ($accion === 'salario') {                                   // RF008
        $vs = ['monto' => post('monto'), 'desde' => post('desde'), 'motivo' => post('motivo')];
        $m = parse_monto($vs['monto']);
        if ($m === null || $m <= 0) $errs['salario']['monto'] = 'El salario debe ser mayor que cero.';
        if (!valid_date($vs['desde'])) $errs['salario']['desde'] = 'Indique una fecha de vigencia válida.';
        if (mb_strlen($vs['motivo']) > 120) $errs['salario']['motivo'] = 'Máximo 120 caracteres.';
        $ult = q_one('SELECT * FROM HISTORIAL_SALARIAL WHERE id_empleado = ? ORDER BY vigente_desde DESC LIMIT 1', [$id]);
        if (!$errs['salario'] && $ult && $vs['desde'] <= $ult['vigente_desde']) $errs['salario']['desde'] = 'La fecha debe ser posterior al inicio del salario actual (' . fecha_es($ult['vigente_desde']) . ').';
        if (!$errs['salario']) {
            $pdo = db(); $pdo->beginTransaction();
            try {
                q('UPDATE HISTORIAL_SALARIAL SET vigente_hasta = ? WHERE id_empleado = ? AND vigente_hasta IS NULL', [date('Y-m-d', strtotime($vs['desde'] . ' -1 day')), $id]);
                q('INSERT INTO HISTORIAL_SALARIAL (id_empleado, monto_base, vigente_desde, motivo) VALUES (?,?,?,?)', [$id, dec($m), $vs['desde'], $vs['motivo'] ?: null]);
                bitacora('EMPLEADO', $id, 'Modificar', 'Nuevo salario base ' . fmt($m) . ' desde ' . fecha_es($vs['desde']));
                $pdo->commit();
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
            flash('Nuevo salario registrado. El salario anterior se conserva en el historial.');
            redirect($self);
        }
    } elseif ($accion === 'pago') {                                // RF009
        $vp = ['fecha_pago' => post('fecha_pago'), 'inicio' => post('inicio'), 'fin' => post('fin'), 'ordinario' => post('ordinario'), 'extra' => post('extra'), 'forma' => post('forma'), 'obs' => post('obs')];
        $e = &$errs['pago'];
        if (!valid_date($vp['fecha_pago'])) $e['fecha_pago'] = 'Indique una fecha de pago válida.';
        if (!valid_date($vp['inicio'])) $e['inicio'] = 'Indique el primer día del período.';
        if (!valid_date($vp['fin'])) $e['fin'] = 'Indique el último día del período.';
        if (!$e && $vp['fin'] < $vp['inicio']) $e['fin'] = 'El período no puede terminar antes de empezar.';
        if (!$e && $vp['inicio'] < $emp['fecha_ingreso']) $e['inicio'] = 'El período no puede empezar antes del ingreso del empleado (' . fecha_es($emp['fecha_ingreso']) . ').';
        $o = parse_monto($vp['ordinario'] === '' ? '0' : $vp['ordinario']);
        $x = parse_monto($vp['extra'] === '' ? '0' : $vp['extra']);
        if ($o === null) $e['ordinario'] = 'Monto ordinario no válido.';
        if ($x === null) $e['extra'] = 'Monto extraordinario no válido.';
        if ($o !== null && $x !== null && $o + $x <= 0) $e['ordinario'] = 'El total pagado debe ser mayor que cero.';
        if (!in_array($vp['forma'], FORMAS_PAGO, true)) $e['forma'] = 'Elija la forma de pago.';
        if (mb_strlen($vp['obs']) > 250) $e['obs'] = 'Máximo 250 caracteres.';
        if (!$e) {
            $tras = q_one('SELECT periodo_inicio, periodo_fin FROM PAGO_SALARIO WHERE id_empleado = ? AND periodo_inicio <= ? AND periodo_fin >= ? LIMIT 1', [$id, $vp['fin'], $vp['inicio']]);
            if ($tras) $e['inicio'] = 'El período se traslapa con un pago ya registrado (' . fecha_es($tras['periodo_inicio']) . ' al ' . fecha_es($tras['periodo_fin']) . ').';
        }
        if (!$e) {
            $pdo = db(); $pdo->beginTransaction();
            try {
                $tot = $o + $x;
                q('INSERT INTO MOVIMIENTO (id_empresa, id_categoria, id_usuario, fecha, monto, forma_pago, frecuencia, descripcion) VALUES (?,?,?,?,?,?,?,?)',
                    [empresa_id(), categoria_salarios(), user()['id_usuario'], $vp['fecha_pago'], dec($tot), $vp['forma'], $emp['modalidad_pago'],
                     mb_substr('Pago de salario: ' . $emp['nombre_completo'] . ' (' . fecha_es($vp['inicio']) . ' al ' . fecha_es($vp['fin']) . ')', 0, 250)]);
                $idMov = (int)$pdo->lastInsertId();
                q('INSERT INTO PAGO_SALARIO (id_empleado, id_movimiento, id_usuario, fecha_pago, periodo_inicio, periodo_fin, monto_ordinario, monto_extraordinario, observacion) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$id, $idMov, user()['id_usuario'], $vp['fecha_pago'], $vp['inicio'], $vp['fin'], dec($o), dec($x), $vp['obs'] ?: null]);
                $idPago = (int)$pdo->lastInsertId();
                bitacora('PAGO_SALARIO', $idPago, 'Crear', $emp['nombre_completo'] . ': ' . fmt($tot) . ' por el período ' . fecha_es($vp['inicio']) . ' al ' . fecha_es($vp['fin']));
                $pdo->commit();
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
            flash('Pago registrado y gasto creado en la categoría Salarios.');
            redirect($self);
        }
        unset($e);
    } elseif ($accion === 'vacacion') {                            // RF011
        $vv = ['inicio' => post('inicio'), 'fin' => post('fin'), 'dias' => post('dias'), 'obs' => post('obs')];
        $e = &$errs['vac'];
        if (!valid_date($vv['inicio'])) $e['inicio'] = 'Indique la fecha de inicio.';
        if (!valid_date($vv['fin'])) $e['fin'] = 'Indique la fecha final.';
        if (!$e && $vv['fin'] < $vv['inicio']) $e['fin'] = 'La fecha final no puede ser anterior a la de inicio.';
        if (!ctype_digit($vv['dias']) || (int)$vv['dias'] < 1 || (int)$vv['dias'] > 365) $e['dias'] = 'Indique la cantidad de días (número entero mayor que cero).';
        if (!$e && (int)$vv['dias'] > (int)((strtotime($vv['fin']) - strtotime($vv['inicio'])) / 86400) + 1) $e['dias'] = 'Los días tomados no pueden superar los días del período.';
        if (mb_strlen($vv['obs']) > 250) $e['obs'] = 'Máximo 250 caracteres.';
        if (!$e) {
            q('INSERT INTO VACACION (id_empleado, fecha_inicio, fecha_fin, dias_tomados, observacion) VALUES (?,?,?,?,?)', [$id, $vv['inicio'], $vv['fin'], (int)$vv['dias'], $vv['obs'] ?: null]);
            bitacora('VACACION', (int)db()->lastInsertId(), 'Crear', $emp['nombre_completo'] . ': ' . $vv['dias'] . ' día(s) del ' . fecha_es($vv['inicio']) . ' al ' . fecha_es($vv['fin']));
            flash('Vacaciones registradas.');
            redirect($self);
        }
        unset($e);
    } elseif ($accion === 'guardar_aguinaldo') {                   // RF012 / RF017
        $hoy = date('Y-m-d');
        $P = parametros_vigentes($hoy);
        $ag = calc_aguinaldo($emp, $hoy, $P);
        $res = ['items' => [['concepto' => 'Aguinaldo', 'base' => $ag['base'], 'monto' => $ag['monto']]], 'total' => $ag['monto'], 'salario_promedio' => 0, 'corte' => $hoy];
        $idc = guardar_calculo($id, 'Aguinaldo', $res);
        flash('Cálculo de aguinaldo guardado en el historial de cálculos.');
        redirect('calculo.php?id=' . $idc);
    }
}

// ----------------------------------------------------------------- datos para mostrar
$hoy = date('Y-m-d');
$salarios = q_all('SELECT * FROM HISTORIAL_SALARIAL WHERE id_empleado = ? ORDER BY vigente_desde', [$id]);
$sv = salario_vigente($id);
$pagos = q_all('SELECT p.*, u.nombre_completo AS usuario, m.forma_pago FROM PAGO_SALARIO p JOIN USUARIO u ON u.id_usuario = p.id_usuario JOIN MOVIMIENTO m ON m.id_movimiento = p.id_movimiento WHERE p.id_empleado = ? ORDER BY p.fecha_pago DESC, p.id_pago DESC LIMIT 60', [$id]);
$mensual = q_all("SELECT DATE_FORMAT(fecha_pago, '%Y-%m') AS mes, SUM(monto_ordinario) AS ord, SUM(monto_extraordinario) AS ext FROM PAGO_SALARIO WHERE id_empleado = ? GROUP BY mes ORDER BY mes", [$id]);
$vacs = q_all('SELECT * FROM VACACION WHERE id_empleado = ? ORDER BY fecha_inicio DESC', [$id]);
$P = parametros_vigentes($hoy);
$ag = calc_aguinaldo($emp, $hoy, $P);
$liq = calc_liquidacion($emp, $hoy, 'Despido con responsabilidad patronal', false);
$it = array_column($liq['items'], 'monto', 'concepto');
$va = $liq['vacaciones'];
$term = q_one('SELECT * FROM TERMINACION_LABORAL WHERE id_empleado = ?', [$id]);
$meses = ['01' => 'enero', '02' => 'febrero', '03' => 'marzo', '04' => 'abril', '05' => 'mayo', '06' => 'junio', '07' => 'julio', '08' => 'agosto', '09' => 'septiembre', '10' => 'octubre', '11' => 'noviembre', '12' => 'diciembre'];
$mesTxt = fn(string $ym) => $meses[substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4);
// Partes de etapas posteriores: se muestran solo si esas pantallas ya están instaladas.
$etapa4 = is_file(__DIR__ . '/liquidacion.php');
$etapa5 = is_file(__DIR__ . '/exportar.php');
$inputE = fn(array $e, string $k) => isset($e[$k]) ? ' is-invalid' : '';
page_header($emp['nombre_completo'], 'empleados');
?>
<p class="text-muted">Identificación <?= e($emp['identificacion']) ?> &middot; <?= e($emp['puesto'] ?: 'Sin puesto') ?> &middot; Ingreso <?= fecha_es($emp['fecha_ingreso']) ?> (<?= e($liq['servicio']) ?>) &middot; Pago <?= e(mb_strtolower($emp['modalidad_pago'])) ?> &middot;
  <?= $activo ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Liquidado</span>' ?></p>
<div class="mb-3 no-print">
  <?php if ($activo && $etapa4): ?><a class="btn btn-outline-primary btn-sm" href="liquidacion.php?id=<?= $id ?>">Estimar o registrar liquidación</a><?php endif; ?>
  <?php if ($term && $etapa4): ?><a class="btn btn-outline-primary btn-sm" href="calculo.php?id=<?= (int)$term['id_calculo'] ?>">Ver liquidación final</a><?php endif; ?>
  <?php if ($etapa5): ?><a class="btn btn-outline-danger btn-sm" href="exportar.php?tipo=historial_salarios&amp;formato=pdf&amp;id=<?= $id ?>">Historial de salarios (PDF)</a><?php endif; ?>
</div>

<?php if ($etapa4): ?>
<div class="card mb-3"><div class="card-header">Obligaciones laborales a hoy (<?= fecha_es($hoy) ?>) <?= $activo ? '' : '<span class="badge bg-secondary">empleado liquidado: valores informativos</span>' ?></div><div class="card-body">
  <div class="row g-3 text-center">
    <div class="col-6 col-lg"><div class="text-muted small">Aguinaldo acumulado</div><div class="fs-5 fw-semibold" id="ob-aguinaldo"><?= fmt($it['Aguinaldo']) ?></div></div>
    <div class="col-6 col-lg"><div class="text-muted small">Vacaciones pendientes</div><div class="fs-5 fw-semibold" id="ob-vacaciones"><?= fmt($it['Vacaciones']) ?></div><div class="small text-muted"><?= dias_texto($va['pendientes100']) ?> días</div></div>
    <div class="col-6 col-lg"><div class="text-muted small">Preaviso estimado</div><div class="fs-5 fw-semibold" id="ob-preaviso"><?= fmt($it['Preaviso']) ?></div></div>
    <div class="col-6 col-lg"><div class="text-muted small">Cesantía estimada</div><div class="fs-5 fw-semibold" id="ob-cesantia"><?= fmt($it['Cesantía']) ?></div></div>
    <div class="col-12 col-lg"><div class="text-muted small">Total a reservar</div><div class="fs-5 fw-bold kpi-saldo" id="ob-total"><?= fmt($liq['total']) ?></div></div>
  </div>
  <div class="small text-muted mt-2">Preaviso y cesantía se estiman como si el patrono despidiera hoy con responsabilidad patronal y sin dar preaviso. Salario promedio usado: <?= fmt($liq['salario_promedio']) ?> por mes. <?= e($liq['promedio_texto']) ?>.</div>
</div></div>
<?php endif; ?>

<div class="row g-3">
<div class="col-lg-6">
  <div class="card mb-3"><div class="card-header">Historial salarial (salario base por período de pago)</div><div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr><th>Desde</th><th>Hasta</th><th class="num">Salario base</th><th>Motivo</th></tr></thead><tbody>
    <?php foreach ($salarios as $s): ?><tr><td><?= fecha_es($s['vigente_desde']) ?></td><td><?= $s['vigente_hasta'] ? fecha_es($s['vigente_hasta']) : '<span class="badge bg-success">Vigente</span>' ?></td><td class="num"><?= fmt(cents($s['monto_base'])) ?></td><td><?= e($s['motivo']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php if ($activo): ?><div class="card-body border-top"><form method="post" class="row g-2" novalidate><?= csrf_field() ?><input type="hidden" name="accion" value="salario"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="col-6"><label class="form-label small" for="s_monto">Nuevo salario base (₡)</label><input class="form-control form-control-sm<?= $inputE($errs['salario'], 'monto') ?>" id="s_monto" name="monto" value="<?= e($vs['monto']) ?>"><?= field_error($errs['salario'], 'monto') ?></div>
      <div class="col-6"><label class="form-label small" for="s_desde">Vigente desde</label><input class="form-control form-control-sm<?= $inputE($errs['salario'], 'desde') ?>" type="date" id="s_desde" name="desde" value="<?= e($vs['desde']) ?>"><?= field_error($errs['salario'], 'desde') ?></div>
      <div class="col-12"><label class="form-label small" for="s_motivo">Motivo (opcional)</label><input class="form-control form-control-sm" id="s_motivo" name="motivo" maxlength="120" value="<?= e($vs['motivo']) ?>" placeholder="Aumento, ajuste..."><?= field_error($errs['salario'], 'motivo') ?></div>
      <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Registrar cambio de salario</button></div></form></div><?php endif; ?>
  </div>

  <div class="card mb-3"><div class="card-header">Vacaciones</div>
    <div class="card-body pb-0 small">Ganados: <strong><?= dias_texto($va['ganados100']) ?></strong> días &middot; Tomados: <strong><?= $va['tomados'] ?></strong> &middot; Pendientes: <strong><?= dias_texto($va['pendientes100']) ?></strong> días (<?= fmt($va['monto']) ?>)</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Inicio</th><th>Fin</th><th class="num">Días</th><th>Observación</th></tr></thead><tbody>
    <?php foreach ($vacs as $x): ?><tr><td><?= fecha_es($x['fecha_inicio']) ?></td><td><?= fecha_es($x['fecha_fin']) ?></td><td class="num"><?= (int)$x['dias_tomados'] ?></td><td><?= e($x['observacion']) ?></td></tr><?php endforeach; ?>
    <?php if (!$vacs): ?><tr><td colspan="4" class="text-muted">Sin vacaciones registradas.</td></tr><?php endif; ?></tbody></table></div>
    <?php if ($activo): ?><div class="card-body border-top"><form method="post" class="row g-2" novalidate><?= csrf_field() ?><input type="hidden" name="accion" value="vacacion"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="col-6"><label class="form-label small" for="v_inicio">Inicio</label><input class="form-control form-control-sm<?= $inputE($errs['vac'], 'inicio') ?>" type="date" id="v_inicio" name="inicio" value="<?= e($vv['inicio']) ?>"><?= field_error($errs['vac'], 'inicio') ?></div>
      <div class="col-6"><label class="form-label small" for="v_fin">Fin</label><input class="form-control form-control-sm<?= $inputE($errs['vac'], 'fin') ?>" type="date" id="v_fin" name="fin" value="<?= e($vv['fin']) ?>"><?= field_error($errs['vac'], 'fin') ?></div>
      <div class="col-4"><label class="form-label small" for="v_dias">Días tomados</label><input class="form-control form-control-sm<?= $inputE($errs['vac'], 'dias') ?>" id="v_dias" name="dias" inputmode="numeric" value="<?= e($vv['dias']) ?>"><?= field_error($errs['vac'], 'dias') ?></div>
      <div class="col-8"><label class="form-label small" for="v_obs">Observación</label><input class="form-control form-control-sm" id="v_obs" name="obs" maxlength="250" value="<?= e($vv['obs']) ?>"></div>
      <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Registrar vacaciones</button></div></form></div><?php endif; ?>
  </div>
</div>

<div class="col-lg-6">
  <?php if ($activo): ?><div class="card mb-3"><div class="card-header">Registrar pago de salario</div><div class="card-body">
    <form method="post" class="row g-2" novalidate id="form-pago"><?= csrf_field() ?><input type="hidden" name="accion" value="pago"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="col-6"><label class="form-label small" for="p_inicio">Período: primer día</label><input class="form-control form-control-sm<?= $inputE($errs['pago'], 'inicio') ?>" type="date" id="p_inicio" name="inicio" value="<?= e($vp['inicio']) ?>" data-modalidad="<?= e($emp['modalidad_pago']) ?>"><?= field_error($errs['pago'], 'inicio') ?></div>
      <div class="col-6"><label class="form-label small" for="p_fin">Período: último día</label><input class="form-control form-control-sm<?= $inputE($errs['pago'], 'fin') ?>" type="date" id="p_fin" name="fin" value="<?= e($vp['fin']) ?>"><?= field_error($errs['pago'], 'fin') ?></div>
      <div class="col-6"><label class="form-label small" for="p_ord">Monto ordinario (₡)</label><input class="form-control form-control-sm<?= $inputE($errs['pago'], 'ordinario') ?>" id="p_ord" name="ordinario" inputmode="decimal" value="<?= e($vp['ordinario'] !== '' ? $vp['ordinario'] : ($sv ? number_format(cents($sv['monto_base']) / 100, 2, ',', '') : '')) ?>"><?= field_error($errs['pago'], 'ordinario') ?></div>
      <div class="col-6"><label class="form-label small" for="p_ext">Monto extraordinario (₡)</label><input class="form-control form-control-sm<?= $inputE($errs['pago'], 'extra') ?>" id="p_ext" name="extra" inputmode="decimal" value="<?= e($vp['extra']) ?>" placeholder="0"><?= field_error($errs['pago'], 'extra') ?></div>
      <div class="col-6"><label class="form-label small" for="p_fecha">Fecha de pago</label><input class="form-control form-control-sm<?= $inputE($errs['pago'], 'fecha_pago') ?>" type="date" id="p_fecha" name="fecha_pago" value="<?= e($vp['fecha_pago']) ?>"><?= field_error($errs['pago'], 'fecha_pago') ?></div>
      <div class="col-6"><label class="form-label small" for="p_forma">Forma de pago</label><select class="form-select form-select-sm" id="p_forma" name="forma"><?= select_options(FORMAS_PAGO, $vp['forma']) ?></select><?= field_error($errs['pago'], 'forma') ?></div>
      <div class="col-12"><label class="form-label small" for="p_obs">Observación (opcional)</label><input class="form-control form-control-sm" id="p_obs" name="obs" maxlength="250" value="<?= e($vp['obs']) ?>"><?= field_error($errs['pago'], 'obs') ?></div>
      <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Registrar pago</button> <span class="small text-muted">Se crea el gasto en la categoría Salarios.</span></div></form>
  </div></div><?php endif; ?>

  <div class="card mb-3"><div class="card-header">Historial mensual de salarios</div><div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr><th>Mes</th><th class="num">Ordinario</th><th class="num">Extraordinario</th><th class="num">Total del mes</th><th class="num">Acumulado</th></tr></thead><tbody>
    <?php $ac = 0; foreach ($mensual as $r): $o = cents($r['ord']); $x = cents($r['ext']); $ac += $o + $x; ?>
      <tr><td><?= e($mesTxt($r['mes'])) ?></td><td class="num"><?= fmt($o) ?></td><td class="num"><?= fmt($x) ?></td><td class="num"><?= fmt($o + $x) ?></td><td class="num"><?= fmt($ac) ?></td></tr>
    <?php endforeach; if (!$mensual): ?><tr><td colspan="5" class="text-muted">Sin pagos registrados.</td></tr><?php endif; ?></tbody></table></div></div>
</div>
</div>

<?php if ($etapa4): ?>
<div class="card mb-3"><div class="card-header d-flex justify-content-between"><span>Aguinaldo acumulado del <?= fecha_es($ag['desde']) ?> al <?= fecha_es($hoy) ?></span>
  <?php if ($activo): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="accion" value="guardar_aguinaldo"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-sm btn-outline-primary" type="submit">Guardar este cálculo</button></form><?php endif; ?></div>
  <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Mes de pago</th><th class="num">Ordinario</th><th class="num">Extraordinario</th><th class="num">Total</th></tr></thead><tbody>
  <?php foreach ($ag['desglose'] as $r): ?><tr><td><?= e($mesTxt($r['mes'])) ?></td><td class="num"><?= fmt($r['ordinario']) ?></td><td class="num"><?= fmt($r['extraordinario']) ?></td><td class="num"><?= fmt($r['total']) ?></td></tr><?php endforeach; ?>
  <?php if (!$ag['desglose']): ?><tr><td colspan="4" class="text-muted">Sin pagos en el período: el aguinaldo es cero.</td></tr><?php endif; ?>
  </tbody><tfoot><tr class="fw-semibold"><td>Total pagado</td><td></td><td></td><td class="num"><?= fmt($ag['total_pagado']) ?></td></tr>
  <tr class="fw-bold"><td colspan="3">Aguinaldo acumulado (total pagado / <?= $ag['divisor'] ?>)</td><td class="num" id="aguinaldo-monto"><?= fmt($ag['monto']) ?></td></tr></tfoot></table></div></div>
<?php endif; ?>

<div class="card"><div class="card-header">Pagos registrados (últimos 60)</div><div class="table-responsive"><table class="table table-sm mb-0">
  <thead><tr><th>Fecha de pago</th><th>Período</th><th class="num">Ordinario</th><th class="num">Extraordinario</th><th class="num">Total</th><th>Forma</th><th>Registró</th></tr></thead><tbody>
  <?php foreach ($pagos as $p): $o = cents($p['monto_ordinario']); $x = cents($p['monto_extraordinario']); ?>
    <tr><td><?= fecha_es($p['fecha_pago']) ?></td><td><?= fecha_es($p['periodo_inicio']) ?> al <?= fecha_es($p['periodo_fin']) ?></td><td class="num"><?= fmt($o) ?></td><td class="num"><?= fmt($x) ?></td><td class="num"><?= fmt($o + $x) ?></td><td><?= e($p['forma_pago']) ?></td><td><?= e($p['usuario']) ?></td></tr>
  <?php endforeach; if (!$pagos): ?><tr><td colspan="7" class="text-muted">Sin pagos registrados.</td></tr><?php endif; ?></tbody></table></div></div>
<script>
// Ayuda: al elegir el primer día del período se propone el último día según la modalidad de pago.
(function () {
  var ini = document.getElementById('p_inicio'), fin = document.getElementById('p_fin');
  if (!ini || !fin) return;
  ini.addEventListener('change', function () {
    if (!ini.value) return;
    var p = ini.value.split('-').map(Number), d = new Date(p[0], p[1] - 1, p[2]), m = ini.dataset.modalidad, f = new Date(d);
    if (m === 'Semanal') f.setDate(d.getDate() + 6);
    else if (m === 'Quincenal') f = d.getDate() <= 15 ? new Date(p[0], p[1] - 1, 15) : new Date(p[0], p[1], 0);
    else if (m === 'Mensual') f = new Date(p[0], p[1], 0);
    var z = function (n) { return (n < 10 ? '0' : '') + n; };
    fin.value = f.getFullYear() + '-' + z(f.getMonth() + 1) + '-' + z(f.getDate());
  });
})();
</script>
<?php page_footer();
