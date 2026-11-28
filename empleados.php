<?php
// RF007 - Registrar empleado y ver la planilla (solo administrador)
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/calc.php';
require_admin();
$err = [];
$v = ['identificacion' => '', 'nombre' => '', 'puesto' => '', 'ingreso' => date('Y-m-d'), 'modalidad' => 'Mensual', 'salario' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) $v[$k] = post($k);
    if ($v['identificacion'] === '' || mb_strlen($v['identificacion']) > 20) $err['identificacion'] = 'Indique la identificación (máximo 20 caracteres).';
    if ($v['nombre'] === '' || mb_strlen($v['nombre']) > 120) $err['nombre'] = 'Indique el nombre completo.';
    if (mb_strlen($v['puesto']) > 80) $err['puesto'] = 'Máximo 80 caracteres.';
    if (!valid_date($v['ingreso'])) $err['ingreso'] = 'Indique una fecha de ingreso válida.';
    if (!in_array($v['modalidad'], MODALIDADES, true)) $err['modalidad'] = 'Elija la modalidad de pago.';
    $sal = parse_monto($v['salario']);
    if ($sal === null || $sal <= 0) $err['salario'] = 'El salario base debe ser un número mayor que cero.';
    if (!isset($err['identificacion']) && q_val('SELECT 1 FROM EMPLEADO WHERE id_empresa = ? AND identificacion = ?', [empresa_id(), $v['identificacion']]))
        $err['identificacion'] = 'Ya existe un empleado con esa identificación en su empresa.';
    if (!$err) {
        $pdo = db(); $pdo->beginTransaction();
        try {
            q('INSERT INTO EMPLEADO (id_empresa, identificacion, nombre_completo, puesto, fecha_ingreso, modalidad_pago) VALUES (?,?,?,?,?,?)',
                [empresa_id(), $v['identificacion'], $v['nombre'], $v['puesto'] ?: null, $v['ingreso'], $v['modalidad']]);
            $id = (int)$pdo->lastInsertId();
            q('INSERT INTO HISTORIAL_SALARIAL (id_empleado, monto_base, vigente_desde, motivo) VALUES (?,?,?,?)', [$id, dec($sal), $v['ingreso'], 'Salario inicial']);
            bitacora('EMPLEADO', $id, 'Crear', $v['nombre'] . ' (' . $v['identificacion'] . '), ' . $v['modalidad'] . ', salario ' . fmt($sal));
            $pdo->commit();
            flash('Empleado registrado.');
            redirect('empleado.php?id=' . $id);
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
    }
}
$emps = q_all('SELECT * FROM EMPLEADO WHERE id_empresa = ? ORDER BY estado, nombre_completo', [empresa_id()]);
page_header('Planilla de empleados', 'empleados');
?>
<div class="row g-3">
<div class="col-lg-8"><div class="card"><div class="card-header">Empleados</div><div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
<thead><tr><th>Nombre</th><th>Identificación</th><th>Puesto</th><th>Ingreso</th><th>Modalidad</th><th class="num">Salario base vigente</th><th>Estado</th></tr></thead><tbody>
<?php foreach ($emps as $e): $s = salario_vigente((int)$e['id_empleado']); ?>
<tr><td><a href="empleado.php?id=<?= $e['id_empleado'] ?>"><?= e($e['nombre_completo']) ?></a></td><td><?= e($e['identificacion']) ?></td><td><?= e($e['puesto']) ?></td>
<td><?= fecha_es($e['fecha_ingreso']) ?></td><td><?= e($e['modalidad_pago']) ?></td><td class="num"><?= $s ? fmt(cents($s['monto_base'])) : '-' ?></td>
<td><?= $e['estado'] === 'Activo' ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Liquidado</span>' ?></td></tr>
<?php endforeach; if (!$emps): ?><tr><td colspan="7" class="text-muted">Aún no hay empleados registrados.</td></tr><?php endif; ?>
</tbody></table></div></div></div>
<div class="col-lg-4"><div class="card"><div class="card-header">Registrar empleado</div><div class="card-body">
<form method="post" novalidate><?= csrf_field() ?>
<?php foreach ([['identificacion', 'Identificación (cédula)', 'text'], ['nombre', 'Nombre completo', 'text'], ['puesto', 'Puesto (opcional)', 'text'], ['ingreso', 'Fecha de ingreso', 'date']] as [$k, $l, $t]): ?>
  <div class="mb-2"><label class="form-label" for="e_<?= $k ?>"><?= e($l) ?></label><input class="form-control<?= isset($err[$k]) ? ' is-invalid' : '' ?>" type="<?= $t ?>" id="e_<?= $k ?>" name="<?= $k ?>" value="<?= e($v[$k]) ?>"><?= field_error($err, $k) ?></div>
<?php endforeach; ?>
  <div class="mb-2"><label class="form-label" for="e_modalidad">Modalidad de pago</label><select class="form-select" id="e_modalidad" name="modalidad"><?= select_options(MODALIDADES, $v['modalidad']) ?></select><?= field_error($err, 'modalidad') ?></div>
  <div class="mb-3"><label class="form-label" for="e_salario">Salario base por período de pago (₡)</label><input class="form-control<?= isset($err['salario']) ? ' is-invalid' : '' ?>" id="e_salario" name="salario" inputmode="decimal" value="<?= e($v['salario']) ?>"><?= field_error($err, 'salario') ?>
    <div class="form-text">Es el monto de cada pago según la modalidad (por día, semana, quincena o mes).</div></div>
  <button class="btn btn-primary" type="submit">Registrar empleado</button></form></div></div></div>
</div>
<?php page_footer();
