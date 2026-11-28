<?php
// RF013 y RF018 - Obligaciones laborales de los empleados activos y total a reservar (solo administrador)
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/calc.php';
require_admin();
$corte = valid_date(get('fecha')) ? get('fecha') : date('Y-m-d');
$o = obligaciones_empresa($corte);
page_header('Obligaciones laborales de la empresa', 'obligaciones');
?>
<form class="card card-body mb-3 no-print" method="get"><div class="row g-2 align-items-end">
  <div class="col-md-3"><label class="form-label" for="fecha">Fecha de cálculo</label><input class="form-control" type="date" id="fecha" name="fecha" value="<?= e($corte) ?>"></div>
  <div class="col-md-2"><button class="btn btn-primary" type="submit">Calcular</button></div></div></form>
<div class="card"><div class="table-responsive"><table class="table table-sm mb-0 align-middle">
<thead><tr><th>Empleado</th><th>Tiempo de servicio</th><th class="num">Aguinaldo</th><th class="num">Vacaciones (días)</th><th class="num">Vacaciones</th><th class="num">Preaviso</th><th class="num">Cesantía</th><th class="num">Total</th></tr></thead><tbody>
<?php foreach ($o['filas'] as $f): ?><tr><td><a href="empleado.php?id=<?= $f['emp']['id_empleado'] ?>"><?= e($f['emp']['nombre_completo']) ?></a></td><td><?= e($f['servicio']) ?></td>
<td class="num"><?= fmt($f['aguinaldo']) ?></td><td class="num"><?= dias_texto($f['vac_dias100']) ?></td><td class="num"><?= fmt($f['vacaciones']) ?></td><td class="num"><?= fmt($f['preaviso']) ?></td><td class="num"><?= fmt($f['cesantia']) ?></td><td class="num fw-semibold"><?= fmt($f['total']) ?></td></tr>
<?php endforeach; if (!$o['filas']): ?><tr><td colspan="8" class="text-muted">No hay empleados activos.</td></tr><?php endif; ?>
</tbody><tfoot><tr class="fw-bold"><td colspan="2">Total a reservar</td><td class="num"><?= fmt($o['totales']['aguinaldo']) ?></td><td></td><td class="num"><?= fmt($o['totales']['vacaciones']) ?></td><td class="num"><?= fmt($o['totales']['preaviso']) ?></td><td class="num"><?= fmt($o['totales']['cesantia']) ?></td><td class="num" id="total-reservar"><?= fmt($o['totales']['total']) ?></td></tr></tfoot></table></div></div>
<p class="small text-muted mt-2">Preaviso y cesantía se estiman como si cada empleado fuera despedido en la fecha indicada con responsabilidad patronal y sin preaviso. Es el escenario de mayor costo: sirve para decidir cuánto conviene reservar.</p>
<div class="mt-2 no-print"><a class="btn btn-outline-success" href="exportar.php?tipo=obligaciones&amp;formato=xlsx&amp;fecha=<?= e($corte) ?>">Exportar a Excel</a>
  <a class="btn btn-outline-danger" href="exportar.php?tipo=obligaciones&amp;formato=pdf&amp;fecha=<?= e($corte) ?>">Exportar a PDF</a></div>
<?php page_footer();
