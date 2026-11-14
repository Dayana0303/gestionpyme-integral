<?php
// RF006 - Resumen financiero del período (día, semana, quincena, mes o rango)
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/reports.php';
require_login();
[$tipo, $ref, $desde, $hasta, $error, $d, $h] = leer_periodo();
$r = resumen_periodo($desde, $hasta);
$qs = http_build_query(['periodo' => $tipo, 'ref' => $ref, 'desde' => $desde, 'hasta' => $hasta]);
page_header('Resumen financiero', 'resumen');
?>
<form class="card card-body mb-3 no-print" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-3"><label class="form-label" for="periodo">Período</label>
      <select class="form-select" id="periodo" name="periodo"><?= select_options(PERIODOS, $tipo) ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label" for="ref">Fecha de referencia</label>
      <input class="form-control" type="date" id="ref" name="ref" value="<?= e($ref) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label" for="desde">Desde (rango)</label>
      <input class="form-control" type="date" id="desde" name="desde" value="<?= e($tipo === 'rango' ? $desde : '') ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label" for="hasta">Hasta (rango)</label>
      <input class="form-control" type="date" id="hasta" name="hasta" value="<?= e($tipo === 'rango' ? $hasta : '') ?>"></div>
    <div class="col-12 col-md-2"><button class="btn btn-primary w-100" type="submit">Ver resumen</button></div>
  </div>
  <div class="form-text">Semana: de lunes a domingo. Quincena: del 1 al 15 o del 16 al fin de mes. Para "Rango de fechas" use Desde y Hasta.</div>
</form>
<?php if ($error): ?><div class="alert alert-warning"><?= e($error) ?></div><?php endif; ?>
<p class="text-muted">Período: <strong><?= fecha_es($desde) ?></strong> al <strong><?= fecha_es($hasta) ?></strong>
  <?php if ($r['anulados']): ?>&middot; <?= $r['anulados'] ?> movimiento(s) anulado(s) no se incluyen<?php endif; ?></p>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card text-center"><div class="card-body"><div class="text-muted">Ingresos</div><div class="kpi kpi-ingreso" id="tot-ingresos"><?= fmt($r['ingresos']) ?></div></div></div></div>
  <div class="col-md-4"><div class="card text-center"><div class="card-body"><div class="text-muted">Gastos</div><div class="kpi kpi-gasto" id="tot-gastos"><?= fmt($r['gastos']) ?></div></div></div></div>
  <div class="col-md-4"><div class="card text-center"><div class="card-body"><div class="text-muted">Saldo</div><div class="kpi kpi-saldo" id="tot-saldo"><?= fmt($r['saldo']) ?></div></div></div></div>
</div>
<div class="row g-3">
  <div class="col-lg-7"><div class="card"><div class="card-header">Por categoría</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Categoría</th><th>Tipo</th><th class="num">Movimientos</th><th class="num">Total</th></tr></thead><tbody>
    <?php foreach ($r['categorias'] as $c): ?><tr><td><?= e($c['nombre']) ?></td><td><?= e($c['tipo']) ?></td><td class="num"><?= $c['n'] ?></td><td class="num"><?= fmt($c['total']) ?></td></tr><?php endforeach; ?>
    <?php if (!$r['categorias']): ?><tr><td colspan="4" class="text-muted">No hay movimientos en el período.</td></tr><?php endif; ?>
    </tbody></table></div></div></div>
  <div class="col-lg-5"><div class="card"><div class="card-header">Por forma de pago</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Forma de pago</th><th class="num">Ingresos</th><th class="num">Gastos</th></tr></thead><tbody>
    <?php foreach ($r['formas'] as $f => $v): ?><tr><td><?= e($f) ?></td><td class="num"><?= fmt($v['ingresos']) ?></td><td class="num"><?= fmt($v['gastos']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div></div>
</div>
<?php if (es_admin() && is_file(__DIR__ . '/exportar.php')): ?>
<div class="mt-3 no-print">
  <a class="btn btn-outline-success" href="exportar.php?tipo=resumen&amp;formato=xlsx&amp;<?= e($qs) ?>">Exportar a Excel</a>
  <a class="btn btn-outline-danger" href="exportar.php?tipo=resumen&amp;formato=pdf&amp;<?= e($qs) ?>">Exportar a PDF</a>
</div>
<?php endif; ?>
<?php page_footer();
