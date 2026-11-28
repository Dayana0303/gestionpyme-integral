<?php
// RF017 - Un cálculo guardado se muestra sin cambios; RF015 - la liquidación final no se modifica (solo lectura)
require __DIR__ . '/app/bootstrap.php';
require_admin();
$c = calculo_propio((int)get('id'));
$det = q_all('SELECT * FROM DETALLE_CALCULO WHERE id_calculo = ? ORDER BY id_detalle', [$c['id_calculo']]);
$term = q_one('SELECT * FROM TERMINACION_LABORAL WHERE id_calculo = ?', [$c['id_calculo']]);
page_header($c['tipo'] . ' de ' . $c['nombre_completo'], 'calculos');
?>
<p><a href="calculos.php">&larr; Historial de cálculos</a> &middot; <a href="empleado.php?id=<?= (int)$c['id_empleado'] ?>">Ficha del empleado</a></p>
<div class="card mb-3"><div class="card-body">
  <div class="row small">
    <div class="col-md-3"><strong>Generado:</strong> <?= fechahora_es($c['fecha_calculo']) ?></div>
    <div class="col-md-3"><strong>Por:</strong> <?= e($c['usuario']) ?></div>
    <div class="col-md-3"><strong>Fecha de corte:</strong> <?= fecha_es($c['fecha_corte']) ?></div>
    <div class="col-md-3"><strong>Parámetros vigentes al:</strong> <?= fecha_es($c['fecha_vigencia_parametros']) ?></div>
    <?php if ($c['salario_promedio'] !== null): ?><div class="col-md-3 mt-2"><strong>Salario promedio mensual:</strong> <?= fmt(cents($c['salario_promedio'])) ?></div><?php endif; ?>
    <?php if ($term): ?><div class="col-md-6 mt-2"><strong>Terminación:</strong> <?= e($term['motivo']) ?> el <?= fecha_es($term['fecha_terminacion']) ?><?= $term['preaviso_otorgado'] ? ' (preaviso otorgado)' : '' ?></div><?php endif; ?>
  </div></div></div>
<div class="card"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Concepto</th><th>Base del cálculo</th><th class="num">Monto</th></tr></thead><tbody>
<?php foreach ($det as $d): ?><tr><td><?= e($d['concepto']) ?></td><td class="small"><?= e($d['base_calculo']) ?></td><td class="num"><?= fmt(cents($d['monto'])) ?></td></tr><?php endforeach; ?>
</tbody><tfoot><tr class="fw-bold"><td colspan="2">Total</td><td class="num"><?= fmt(cents($c['total'])) ?></td></tr></tfoot></table></div></div>
<div class="mt-3 no-print">
  <?php if ($c['tipo'] !== 'Aguinaldo'): ?><a class="btn btn-outline-danger" href="exportar.php?tipo=liquidacion&amp;formato=pdf&amp;id=<?= (int)$c['id_calculo'] ?>">Exportar a PDF</a><?php endif; ?>
  <a class="btn btn-outline-success" href="exportar.php?tipo=liquidacion&amp;formato=xlsx&amp;id=<?= (int)$c['id_calculo'] ?>">Exportar a Excel</a>
</div>
<p class="small text-muted mt-3">Este cálculo se guardó con los valores de ese día y no cambia aunque después varíen los salarios o los parámetros legales. Es una estimación de apoyo.</p>
<?php page_footer();
