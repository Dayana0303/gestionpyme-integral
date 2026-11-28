<?php
// RF017 - Historial de cálculos guardados (solo administrador)
require __DIR__ . '/app/bootstrap.php';
require_admin();
$rows = q_all('SELECT c.*, e.nombre_completo AS empleado, u.nombre_completo AS usuario FROM CALCULO_LABORAL c JOIN EMPLEADO e ON e.id_empleado = c.id_empleado JOIN USUARIO u ON u.id_usuario = c.id_usuario WHERE e.id_empresa = ? ORDER BY c.fecha_calculo DESC, c.id_calculo DESC LIMIT 300', [empresa_id()]);
page_header('Historial de cálculos', 'calculos');
?>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
<thead><tr><th>Fecha y hora</th><th>Empleado</th><th>Tipo</th><th>Fecha de corte</th><th class="num">Total</th><th>Generó</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $c): ?><tr><td><?= fechahora_es($c['fecha_calculo']) ?></td><td><?= e($c['empleado']) ?></td><td><?= e($c['tipo']) ?></td><td><?= fecha_es($c['fecha_corte']) ?></td><td class="num"><?= fmt(cents($c['total'])) ?></td><td><?= e($c['usuario']) ?></td><td><a class="btn btn-sm btn-outline-primary" href="calculo.php?id=<?= $c['id_calculo'] ?>">Abrir</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-muted">Aún no hay cálculos guardados. Se guardan desde la ficha del empleado o al estimar una liquidación.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php page_footer();
