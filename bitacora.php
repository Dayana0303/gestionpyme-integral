<?php
// RF021 - Bitácora de cambios, con filtros por fecha y usuario (solo administrador)
require __DIR__ . '/app/bootstrap.php';
require_admin();
$f = ['desde' => get('desde'), 'hasta' => get('hasta'), 'usuario' => get('usuario')];
$where = ['b.id_empresa = ?']; $par = [empresa_id()];
if (valid_date($f['desde'])) { $where[] = 'b.fecha_hora >= ?'; $par[] = $f['desde'] . ' 00:00:00'; }
if (valid_date($f['hasta'])) { $where[] = 'b.fecha_hora <= ?'; $par[] = $f['hasta'] . ' 23:59:59'; }
if (ctype_digit($f['usuario']) && $f['usuario'] !== '') { $where[] = 'b.id_usuario = ?'; $par[] = (int)$f['usuario']; }
$rows = q_all('SELECT b.*, u.nombre_completo AS usuario FROM BITACORA b JOIN USUARIO u ON u.id_usuario = b.id_usuario WHERE ' . implode(' AND ', $where) . ' ORDER BY b.fecha_hora DESC, b.id_bitacora DESC LIMIT 500', $par);
$us = q_all('SELECT id_usuario, nombre_completo FROM USUARIO WHERE id_empresa = ? ORDER BY nombre_completo', [empresa_id()]);
page_header('Bitácora de cambios', 'bitacora');
?>
<form class="card card-body mb-3 no-print" method="get"><div class="row g-2 align-items-end">
  <div class="col-md-3"><label class="form-label" for="desde">Desde</label><input class="form-control" type="date" id="desde" name="desde" value="<?= e($f['desde']) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="hasta">Hasta</label><input class="form-control" type="date" id="hasta" name="hasta" value="<?= e($f['hasta']) ?>"></div>
  <div class="col-md-4"><label class="form-label" for="usuario">Usuario</label><select class="form-select" id="usuario" name="usuario"><option value="">Todos</option>
    <?php foreach ($us as $u): ?><option value="<?= $u['id_usuario'] ?>"<?= $f['usuario'] === (string)$u['id_usuario'] ? ' selected' : '' ?>><?= e($u['nombre_completo']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Filtrar</button></div></div></form>
<div class="card"><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Acción</th><th>Registro afectado</th><th>Detalle</th></tr></thead><tbody>
<?php foreach ($rows as $b): ?><tr><td class="text-nowrap"><?= fechahora_es($b['fecha_hora']) ?></td><td><?= e($b['usuario']) ?></td>
<td><span class="badge bg-<?= ['Crear' => 'success', 'Modificar' => 'primary', 'Anular' => 'danger'][$b['accion']] ?? 'secondary' ?>"><?= e($b['accion']) ?></span></td>
<td><?= e($b['entidad']) ?> #<?= (int)$b['id_registro'] ?></td><td class="small"><?= e($b['detalle']) ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="5" class="text-muted">No hay registros con esos filtros.</td></tr><?php endif; ?>
</tbody></table></div></div><p class="small text-muted mt-2">Se muestran los 500 cambios más recientes.</p>
<?php page_footer();
