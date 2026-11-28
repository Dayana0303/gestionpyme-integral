<?php
// RF016 - Parámetros legales vigentes, con fecha de vigencia y fuente (solo administrador)
require __DIR__ . '/app/bootstrap.php';
require_admin();
$rows = q_all('SELECT * FROM PARAMETRO_LEGAL ORDER BY codigo, vigente_desde DESC');
$hoy = date('Y-m-d');
page_header('Parámetros legales', 'parametros');
?>
<p class="text-muted">Valores que usan los cálculos de aguinaldo, vacaciones, preaviso y cesantía. Cada cálculo usa los parámetros vigentes en su fecha de corte. Si cambia la ley, se agrega una fila nueva con su fecha de vigencia desde phpMyAdmin (tabla PARAMETRO_LEGAL).</p>
<div class="card"><div class="table-responsive"><table class="table table-sm mb-0">
<thead><tr><th>Código</th><th>Descripción</th><th class="num">Valor</th><th>Vigente desde</th><th>Vigente hasta</th><th>Fuente</th><th>Hoy</th></tr></thead><tbody>
<?php foreach ($rows as $r): $vig = $r['vigente_desde'] <= $hoy && ($r['vigente_hasta'] === null || $r['vigente_hasta'] >= $hoy); ?>
<tr><td><code><?= e($r['codigo']) ?></code></td><td><?= e($r['descripcion']) ?></td><td class="num"><?= e(rtrim(rtrim($r['valor'], '0'), '.')) ?></td><td><?= fecha_es($r['vigente_desde']) ?></td><td><?= $r['vigente_hasta'] ? fecha_es($r['vigente_hasta']) : 'Sin fin' ?></td><td class="small"><?= e($r['fuente']) ?></td><td><?= $vig ? '<span class="badge bg-success">Vigente</span>' : '<span class="badge bg-secondary">No</span>' ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php page_footer();
