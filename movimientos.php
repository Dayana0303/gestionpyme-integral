<?php
// RF005 - Consultar (con filtros) y anular movimientos
require __DIR__ . '/app/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('accion') === 'anular') {
    $m = movimiento_propio((int)post('id'));
    if ($m['anulado']) { flash('El movimiento ya estaba anulado.', 'warning'); redirect('movimientos.php'); }
    if (q_val('SELECT 1 FROM PAGO_SALARIO WHERE id_movimiento = ?', [$m['id_movimiento']])) {
        flash('Este gasto proviene de un pago de planilla y no se anula desde aquí.', 'warning'); redirect('movimientos.php');
    }
    q('UPDATE MOVIMIENTO SET anulado = 1 WHERE id_movimiento = ?', [$m['id_movimiento']]);
    bitacora('MOVIMIENTO', (int)$m['id_movimiento'], 'Anular', $m['tipo'] . ' ' . $m['categoria'] . ' ' . fmt(cents($m['monto'])) . ' del ' . fecha_es($m['fecha']));
    flash('Movimiento anulado. Ya no se suma en el resumen, pero se conserva en el historial.');
    redirect('movimientos.php?' . http_build_query(array_filter(['desde' => get('desde'), 'hasta' => get('hasta')])));
}
$f = ['desde' => get('desde'), 'hasta' => get('hasta'), 'categoria' => get('categoria'), 'forma' => get('forma'), 'frecuencia' => get('frecuencia'), 'estado' => get('estado')];
$where = ['m.id_empresa = ?']; $par = [empresa_id()];
if (valid_date($f['desde'])) { $where[] = 'm.fecha >= ?'; $par[] = $f['desde']; }
if (valid_date($f['hasta'])) { $where[] = 'm.fecha <= ?'; $par[] = $f['hasta']; }
if ($f['categoria'] !== '' && ctype_digit($f['categoria'])) { $where[] = 'm.id_categoria = ?'; $par[] = (int)$f['categoria']; }
if (in_array($f['forma'], FORMAS_PAGO, true)) { $where[] = 'm.forma_pago = ?'; $par[] = $f['forma']; }
if (in_array($f['frecuencia'], FRECUENCIAS, true)) { $where[] = 'm.frecuencia = ?'; $par[] = $f['frecuencia']; }
if ($f['estado'] === 'activos') $where[] = 'm.anulado = 0';
if ($f['estado'] === 'anulados') $where[] = 'm.anulado = 1';
$w = implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) FROM MOVIMIENTO m WHERE $w", $par);
$porPag = 50;
$pag = max(1, (int)get('p'));
$paginas = max(1, (int)ceil($total / $porPag));
$pag = min($pag, $paginas);
$rows = q_all("SELECT m.*, c.nombre AS categoria, c.tipo, u.nombre_completo AS usuario,
    EXISTS(SELECT 1 FROM PAGO_SALARIO p WHERE p.id_movimiento = m.id_movimiento) AS es_pago
    FROM MOVIMIENTO m JOIN CATEGORIA c ON c.id_categoria = m.id_categoria JOIN USUARIO u ON u.id_usuario = m.id_usuario
    WHERE $w ORDER BY m.fecha DESC, m.id_movimiento DESC LIMIT $porPag OFFSET " . (($pag - 1) * $porPag), $par);
$cats = q_all('SELECT id_categoria, nombre, tipo FROM CATEGORIA WHERE id_empresa = ? ORDER BY nombre', [empresa_id()]);
$base = http_build_query(array_filter($f, fn($x) => $x !== ''));
page_header('Movimientos', 'movimientos');
?>
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
  <span class="text-muted"><?= $total ?> movimiento(s)</span>
  <a class="btn btn-primary" href="movimiento_form.php">+ Registrar movimiento</a>
</div>
<form class="card card-body mb-3 no-print" method="get"><div class="row g-2 align-items-end">
  <div class="col-6 col-md-2"><label class="form-label" for="desde">Desde</label><input class="form-control" type="date" id="desde" name="desde" value="<?= e($f['desde']) ?>"></div>
  <div class="col-6 col-md-2"><label class="form-label" for="hasta">Hasta</label><input class="form-control" type="date" id="hasta" name="hasta" value="<?= e($f['hasta']) ?>"></div>
  <div class="col-6 col-md-2"><label class="form-label" for="categoria">Categoría</label><select class="form-select" id="categoria" name="categoria"><option value="">Todas</option>
    <?php foreach ($cats as $c): ?><option value="<?= $c['id_categoria'] ?>"<?= $f['categoria'] === (string)$c['id_categoria'] ? ' selected' : '' ?>><?= e($c['nombre']) ?> (<?= e($c['tipo']) ?>)</option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><label class="form-label" for="forma">Forma de pago</label><select class="form-select" id="forma" name="forma"><option value="">Todas</option><?= select_options(FORMAS_PAGO, $f['forma']) ?></select></div>
  <div class="col-6 col-md-2"><label class="form-label" for="frecuencia">Frecuencia</label><select class="form-select" id="frecuencia" name="frecuencia"><option value="">Todas</option><?= select_options(FRECUENCIAS, $f['frecuencia']) ?></select></div>
  <div class="col-6 col-md-1"><label class="form-label" for="estado">Estado</label><select class="form-select" id="estado" name="estado"><?= select_options(['' => 'Todos', 'activos' => 'Activos', 'anulados' => 'Anulados'], $f['estado']) ?></select></div>
  <div class="col-12 col-md-1"><button class="btn btn-outline-primary w-100" type="submit">Filtrar</button></div>
</div></form>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
<thead><tr><th>Fecha</th><th>Categoría</th><th>Tipo</th><th class="num">Monto</th><th>Forma de pago</th><th>Frecuencia</th><th>Descripción</th><th>Registró</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $m): ?>
<tr class="<?= $m['anulado'] ? 'anulado' : '' ?>">
  <td><?= fecha_es($m['fecha']) ?></td><td><?= e($m['categoria']) ?></td>
  <td><span class="badge bg-<?= $m['tipo'] === 'Ingreso' ? 'success' : 'danger' ?>"><?= e($m['tipo']) ?></span></td>
  <td class="num"><?= fmt(cents($m['monto'])) ?></td><td><?= e($m['forma_pago']) ?></td><td><?= e($m['frecuencia']) ?></td>
  <td><?= e($m['descripcion']) ?><?= $m['referencia'] ? ' <small class="text-muted">(ref. ' . e($m['referencia']) . ')</small>' : '' ?></td>
  <td><?= e($m['usuario']) ?></td>
  <td class="sin-tachar text-nowrap no-print"><?php if ($m['anulado']): ?><span class="badge badge-anulado">Anulado</span>
    <?php elseif ($m['es_pago']): ?><span class="badge bg-info text-dark">Planilla</span>
    <?php else: ?><a class="btn btn-sm btn-outline-primary" href="movimiento_form.php?id=<?= $m['id_movimiento'] ?>">Editar</a>
      <form method="post" class="d-inline" onsubmit="return confirm('¿Anular este movimiento?');"><?= csrf_field() ?><input type="hidden" name="accion" value="anular"><input type="hidden" name="id" value="<?= $m['id_movimiento'] ?>">
      <button class="btn btn-sm btn-outline-danger" type="submit">Anular</button></form><?php endif; ?></td>
</tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="9" class="text-muted">No hay movimientos con esos filtros.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php if ($paginas > 1): ?><nav class="mt-3 no-print"><ul class="pagination pagination-sm">
<?php for ($i = 1; $i <= $paginas; $i++): ?><li class="page-item<?= $i === $pag ? ' active' : '' ?>"><a class="page-link" href="?<?= e($base . ($base ? '&' : '') . 'p=' . $i) ?>"><?= $i ?></a></li><?php endfor; ?>
</ul></nav><?php endif; ?>
<?php page_footer();
