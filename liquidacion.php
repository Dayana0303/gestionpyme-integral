<?php
// RF014 - Estimar liquidación; RF015 - Registrar terminación y generar la liquidación final (solo administrador)
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/calc.php';
require_admin();
$id = (int)(get('id') ?: post('id'));
$emp = empleado_propio($id);
if ($emp['estado'] !== 'Activo') {
    $t = q_one('SELECT id_calculo FROM TERMINACION_LABORAL WHERE id_empleado = ?', [$id]);
    flash('El empleado ya fue liquidado.', 'warning');
    redirect($t ? 'calculo.php?id=' . (int)$t['id_calculo'] : 'empleado.php?id=' . $id);
}
$v = ['corte' => date('Y-m-d'), 'motivo' => 'Despido con responsabilidad patronal', 'otorgado' => ''];
$err = [];
$res = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = ['corte' => post('corte'), 'motivo' => post('motivo'), 'otorgado' => post('otorgado')];
    if (!valid_date($v['corte'])) $err['corte'] = 'Indique una fecha válida.';
    elseif ($v['corte'] < $emp['fecha_ingreso']) $err['corte'] = 'La fecha no puede ser anterior al ingreso (' . fecha_es($emp['fecha_ingreso']) . ').';
    if (!in_array($v['motivo'], MOTIVOS, true)) $err['motivo'] = 'Elija el motivo de la terminación.';
    if (!$err) {
        $otorgado = $v['otorgado'] === '1';
        $res = calc_liquidacion($emp, $v['corte'], $v['motivo'], $otorgado);
        $accion = post('accion');
        if ($accion === 'guardar') {
            $idc = guardar_calculo($id, 'Estimación de liquidación', $res);
            flash('Estimación guardada. El empleado sigue activo.');
            redirect('calculo.php?id=' . $idc);
        } elseif ($accion === 'confirmar') {
            $pdo = db(); $pdo->beginTransaction();
            try {
                $idc = guardar_calculo($id, 'Liquidación final', $res);
                q('INSERT INTO TERMINACION_LABORAL (id_empleado, id_usuario, id_calculo, fecha_terminacion, motivo, preaviso_otorgado) VALUES (?,?,?,?,?,?)',
                    [$id, user()['id_usuario'], $idc, $v['corte'], $v['motivo'], $otorgado ? 1 : 0]);
                $idt = (int)$pdo->lastInsertId();
                q("UPDATE EMPLEADO SET estado = 'Liquidado' WHERE id_empleado = ? AND id_empresa = ?", [$id, empresa_id()]);
                bitacora('TERMINACION_LABORAL', $idt, 'Crear', $emp['nombre_completo'] . ': ' . $v['motivo'] . ' el ' . fecha_es($v['corte']) . ', liquidación de ' . fmt($res['total']));
                $pdo->commit();
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
            flash('Terminación registrada. El empleado quedó como Liquidado y la liquidación final no se puede modificar.');
            redirect('calculo.php?id=' . $idc);
        }
    }
}
page_header('Liquidación de ' . $emp['nombre_completo'], 'empleados');
?>
<p><a href="empleado.php?id=<?= $id ?>">&larr; Volver a la ficha del empleado</a></p>
<div class="card mb-3"><div class="card-body"><form method="post" novalidate id="form-liq"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row g-3 align-items-end">
    <div class="col-md-3"><label class="form-label" for="corte">Fecha de terminación</label><input class="form-control<?= isset($err['corte']) ? ' is-invalid' : '' ?>" type="date" id="corte" name="corte" value="<?= e($v['corte']) ?>"><?= field_error($err, 'corte') ?></div>
    <div class="col-md-5"><label class="form-label" for="motivo">Motivo</label><select class="form-select<?= isset($err['motivo']) ? ' is-invalid' : '' ?>" id="motivo" name="motivo"><?= select_options(MOTIVOS, $v['motivo']) ?></select><?= field_error($err, 'motivo') ?></div>
    <div class="col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" id="otorgado" name="otorgado" value="1"<?= $v['otorgado'] === '1' ? ' checked' : '' ?>><label class="form-check-label" for="otorgado">El patrono otorgó el preaviso a tiempo</label></div></div>
  </div>
  <div class="mt-3 d-flex gap-2 flex-wrap">
    <button class="btn btn-primary" type="submit" name="accion" value="calcular">Calcular desglose</button>
    <?php if ($res): ?>
    <button class="btn btn-outline-primary" type="submit" name="accion" value="guardar">Guardar esta estimación</button>
    <button class="btn btn-danger" type="submit" name="accion" value="confirmar" onclick="return confirm('Esto registra la terminación, genera la liquidación final y deja al empleado como Liquidado. No se puede deshacer. ¿Continuar?');">Registrar terminación y generar liquidación final</button>
    <?php endif; ?>
  </div></form></div></div>
<?php if ($res): ?>
<div class="card"><div class="card-header">Desglose al <?= fecha_es($res['corte']) ?> &middot; <?= e($res['motivo']) ?></div>
  <div class="card-body pb-0 small text-muted">Tiempo de servicio: <?= e($res['servicio']) ?>. Salario promedio mensual (últimos 6 meses): <strong><?= fmt($res['salario_promedio']) ?></strong>. <?= e($res['promedio_texto']) ?>.</div>
  <div class="table-responsive"><table class="table mb-0"><thead><tr><th>Concepto</th><th>Base del cálculo</th><th class="num">Monto</th></tr></thead><tbody>
  <?php foreach ($res['items'] as $i): ?><tr><td><?= e($i['concepto']) ?></td><td class="small"><?= e($i['base']) ?></td><td class="num" data-concepto="<?= e($i['concepto']) ?>"><?= fmt($i['monto']) ?></td></tr><?php endforeach; ?>
  </tbody><tfoot><tr class="fw-bold"><td colspan="2">Total de la liquidación</td><td class="num" id="liq-total"><?= fmt($res['total']) ?></td></tr></tfoot></table></div>
  <div class="card-body border-top"><?php foreach ($res['advertencias'] as $a): ?><div class="alert alert-warning py-2 mb-2 small"><?= e($a) ?></div><?php endforeach; ?></div></div>
<?php endif; ?>
<?php page_footer();
