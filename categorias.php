<?php
// RF003 - Gestionar categorías de ingresos y gastos (solo administrador)
require __DIR__ . '/app/bootstrap.php';
require_admin();
$err = [];
$v = ['nombre' => '', 'tipo' => 'Gasto'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = post('accion');
    if ($accion === 'crear') {
        $v['nombre'] = post('nombre'); $v['tipo'] = post('tipo');
        if ($v['nombre'] === '' || mb_strlen($v['nombre']) > 80) $err['nombre'] = 'Indique un nombre de hasta 80 caracteres.';
        if (!in_array($v['tipo'], ['Ingreso', 'Gasto'], true)) $err['tipo'] = 'Elija Ingreso o Gasto.';
        if (!$err && q_val('SELECT 1 FROM CATEGORIA WHERE id_empresa = ? AND nombre = ?', [empresa_id(), $v['nombre']])) $err['nombre'] = 'Ya existe una categoría con ese nombre.';
        if (!$err) {
            q('INSERT INTO CATEGORIA (id_empresa, nombre, tipo) VALUES (?,?,?)', [empresa_id(), $v['nombre'], $v['tipo']]);
            bitacora('CATEGORIA', (int)db()->lastInsertId(), 'Crear', $v['tipo'] . ': ' . $v['nombre']);
            flash('Categoría creada.');
            redirect('categorias.php');
        }
    } elseif ($accion === 'renombrar' || $accion === 'alternar') {
        $c = q_one('SELECT * FROM CATEGORIA WHERE id_categoria = ? AND id_empresa = ?', [(int)post('id'), empresa_id()]);
        if (!$c) abort(404, 'La categoría no existe o no pertenece a su empresa.');
        if ($c['es_sistema']) { flash('La categoría "' . $c['nombre'] . '" es reservada del sistema y no se puede modificar.', 'warning'); redirect('categorias.php'); }
        if ($accion === 'renombrar') {
            $n = post('nombre');
            if ($n === '' || mb_strlen($n) > 80) { flash('Indique un nombre de hasta 80 caracteres.', 'danger'); redirect('categorias.php'); }
            if (q_val('SELECT 1 FROM CATEGORIA WHERE id_empresa = ? AND nombre = ? AND id_categoria <> ?', [empresa_id(), $n, $c['id_categoria']])) { flash('Ya existe una categoría con ese nombre.', 'danger'); redirect('categorias.php'); }
            q('UPDATE CATEGORIA SET nombre = ? WHERE id_categoria = ?', [$n, $c['id_categoria']]);
            bitacora('CATEGORIA', (int)$c['id_categoria'], 'Modificar', $c['nombre'] . ' -> ' . $n);
            flash('Categoría actualizada.');
        } else {
            q('UPDATE CATEGORIA SET activa = 1 - activa WHERE id_categoria = ?', [$c['id_categoria']]);
            bitacora('CATEGORIA', (int)$c['id_categoria'], 'Modificar', ($c['activa'] ? 'Desactivada: ' : 'Activada: ') . $c['nombre']);
            flash($c['activa'] ? 'Categoría desactivada: ya no se ofrece para nuevos movimientos.' : 'Categoría activada.');
        }
        redirect('categorias.php');
    }
}
$cats = q_all('SELECT c.*, (SELECT COUNT(*) FROM MOVIMIENTO m WHERE m.id_categoria = c.id_categoria) AS usos FROM CATEGORIA c WHERE c.id_empresa = ? ORDER BY c.tipo, c.nombre', [empresa_id()]);
page_header('Categorías de ingresos y gastos', 'categorias');
?>
<div class="row g-3">
<div class="col-lg-4"><div class="card"><div class="card-header">Nueva categoría</div><div class="card-body">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="crear">
    <div class="mb-3"><label class="form-label" for="nombre">Nombre</label>
      <input class="form-control<?= isset($err['nombre']) ? ' is-invalid' : '' ?>" id="nombre" name="nombre" maxlength="80" value="<?= e($v['nombre']) ?>" required><?= field_error($err, 'nombre') ?></div>
    <div class="mb-3"><label class="form-label" for="tipo">Tipo</label>
      <select class="form-select" id="tipo" name="tipo"><?= select_options(['Ingreso', 'Gasto'], $v['tipo']) ?></select><?= field_error($err, 'tipo') ?></div>
    <button class="btn btn-primary" type="submit">Crear categoría</button>
  </form></div></div></div>
<div class="col-lg-8"><div class="card"><div class="card-header">Categorías de su empresa</div>
  <div class="table-responsive"><table class="table table-sm mb-0 align-middle"><thead><tr><th>Nombre</th><th>Tipo</th><th class="num">Movimientos</th><th>Estado</th><th></th></tr></thead><tbody>
  <?php foreach ($cats as $c): ?><tr>
    <td><?php if ($c['es_sistema']): ?><?= e($c['nombre']) ?> <span class="badge bg-secondary">del sistema</span><?php else: ?>
      <form method="post" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="accion" value="renombrar"><input type="hidden" name="id" value="<?= $c['id_categoria'] ?>">
        <input class="form-control form-control-sm" name="nombre" value="<?= e($c['nombre']) ?>" maxlength="80" aria-label="Nombre"><button class="btn btn-sm btn-outline-primary" type="submit">Guardar</button></form><?php endif; ?></td>
    <td><?= e($c['tipo']) ?></td><td class="num"><?= (int)$c['usos'] ?></td>
    <td><?= $c['activa'] ? '<span class="badge bg-success">Activa</span>' : '<span class="badge bg-secondary">Inactiva</span>' ?></td>
    <td><?php if (!$c['es_sistema']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="alternar"><input type="hidden" name="id" value="<?= $c['id_categoria'] ?>">
      <button class="btn btn-sm btn-outline-secondary" type="submit"><?= $c['activa'] ? 'Desactivar' : 'Activar' ?></button></form><?php endif; ?></td>
  </tr><?php endforeach; ?></tbody></table></div>
  <div class="card-footer small text-muted">Una categoría con movimientos no se elimina: solo se desactiva. La categoría Salarios se usa automáticamente al registrar pagos de planilla.</div>
</div></div></div>
<?php page_footer();
