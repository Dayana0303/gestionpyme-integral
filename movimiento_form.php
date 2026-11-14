<?php
// RF004 - Registrar movimiento financiero; RF005 - modificarlo
require __DIR__ . '/app/bootstrap.php';
require_login();
$id = (int)get('id');
$m = null;
if ($id) {
    $m = movimiento_propio($id);
    if ($m['anulado'] || q_val('SELECT 1 FROM PAGO_SALARIO WHERE id_movimiento = ?', [$id])) {
        flash('Este movimiento no se puede modificar (está anulado o proviene de un pago de planilla).', 'warning');
        redirect('movimientos.php');
    }
}
$v = $m ? ['fecha' => $m['fecha'], 'categoria' => (string)$m['id_categoria'], 'monto' => number_format(cents($m['monto']) / 100, 2, ',', ''), 'forma' => $m['forma_pago'],
    'frecuencia' => $m['frecuencia'], 'descripcion' => (string)$m['descripcion'], 'referencia' => (string)$m['referencia']]
    : ['fecha' => date('Y-m-d'), 'categoria' => '', 'monto' => '', 'forma' => 'Efectivo', 'frecuencia' => 'Única', 'descripcion' => '', 'referencia' => ''];
$err = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) $v[$k] = post($k);
    if (!valid_date($v['fecha'])) $err['fecha'] = 'Indique una fecha válida.';
    $cat = ctype_digit($v['categoria']) ? q_one('SELECT * FROM CATEGORIA WHERE id_categoria = ? AND id_empresa = ?', [(int)$v['categoria'], empresa_id()]) : null;
    if (!$cat) $err['categoria'] = 'Elija una categoría.';
    elseif ((!$cat['activa'] && (!$m || (int)$m['id_categoria'] !== (int)$cat['id_categoria'])) ) $err['categoria'] = 'La categoría está desactivada.';
    elseif ($cat['es_sistema']) $err['categoria'] = 'La categoría Salarios se usa solo desde la planilla.';
    $monto = parse_monto($v['monto']);
    if ($monto === null || $monto <= 0) $err['monto'] = 'El monto debe ser un número mayor que cero (por ejemplo 25000 o 25 000,50).';
    if (!in_array($v['forma'], FORMAS_PAGO, true)) $err['forma'] = 'Elija la forma de pago.';
    if (!in_array($v['frecuencia'], FRECUENCIAS, true)) $err['frecuencia'] = 'Elija la frecuencia.';
    if (mb_strlen($v['descripcion']) > 250) $err['descripcion'] = 'Máximo 250 caracteres.';
    if (mb_strlen($v['referencia']) > 60) $err['referencia'] = 'Máximo 60 caracteres.';
    if (!$err) {
        $desc = $v['descripcion'] === '' ? null : $v['descripcion'];
        $ref = $v['referencia'] === '' ? null : $v['referencia'];
        if ($m) {
            q('UPDATE MOVIMIENTO SET id_categoria=?, fecha=?, monto=?, forma_pago=?, frecuencia=?, descripcion=?, referencia=? WHERE id_movimiento=? AND id_empresa=?',
                [$cat['id_categoria'], $v['fecha'], dec($monto), $v['forma'], $v['frecuencia'], $desc, $ref, $id, empresa_id()]);
            bitacora('MOVIMIENTO', $id, 'Modificar', $cat['tipo'] . ' ' . $cat['nombre'] . ' ' . fmt($monto) . ' del ' . fecha_es($v['fecha']));
            flash('Movimiento actualizado.');
        } else {
            q('INSERT INTO MOVIMIENTO (id_empresa, id_categoria, id_usuario, fecha, monto, forma_pago, frecuencia, descripcion, referencia) VALUES (?,?,?,?,?,?,?,?,?)',
                [empresa_id(), $cat['id_categoria'], user()['id_usuario'], $v['fecha'], dec($monto), $v['forma'], $v['frecuencia'], $desc, $ref]);
            bitacora('MOVIMIENTO', (int)db()->lastInsertId(), 'Crear', $cat['tipo'] . ' ' . $cat['nombre'] . ' ' . fmt($monto) . ' del ' . fecha_es($v['fecha']));
            flash('Movimiento registrado.');
        }
        redirect('movimientos.php');
    }
}
$cats = q_all('SELECT id_categoria, nombre, tipo, activa FROM CATEGORIA WHERE id_empresa = ? AND es_sistema = 0 AND (activa = 1 OR id_categoria = ?) ORDER BY tipo, nombre', [empresa_id(), (int)($m['id_categoria'] ?? 0)]);
page_header($m ? 'Modificar movimiento' : 'Registrar movimiento', 'movimientos');
?>
<div class="row"><div class="col-lg-7"><div class="card"><div class="card-body">
<form method="post" novalidate><?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label" for="categoria">Categoría</label>
      <select class="form-select<?= isset($err['categoria']) ? ' is-invalid' : '' ?>" id="categoria" name="categoria" required><option value="">Elija...</option>
        <?php foreach ($cats as $c): ?><option value="<?= $c['id_categoria'] ?>"<?= $v['categoria'] === (string)$c['id_categoria'] ? ' selected' : '' ?>><?= e($c['nombre']) ?> (<?= e($c['tipo']) ?>)</option><?php endforeach; ?></select>
      <?= field_error($err, 'categoria') ?><div class="form-text">La categoría define si es un ingreso o un gasto.</div></div>
    <div class="col-md-6"><label class="form-label" for="fecha">Fecha</label>
      <input class="form-control<?= isset($err['fecha']) ? ' is-invalid' : '' ?>" type="date" id="fecha" name="fecha" value="<?= e($v['fecha']) ?>" required><?= field_error($err, 'fecha') ?></div>
    <div class="col-md-6"><label class="form-label" for="monto">Monto (₡)</label>
      <input class="form-control<?= isset($err['monto']) ? ' is-invalid' : '' ?>" id="monto" name="monto" inputmode="decimal" value="<?= e($v['monto']) ?>" placeholder="Ejemplo: 25000" required><?= field_error($err, 'monto') ?></div>
    <div class="col-md-6"><label class="form-label" for="forma">Forma de pago</label>
      <select class="form-select<?= isset($err['forma']) ? ' is-invalid' : '' ?>" id="forma" name="forma"><?= select_options(FORMAS_PAGO, $v['forma']) ?></select><?= field_error($err, 'forma') ?></div>
    <div class="col-md-6"><label class="form-label" for="frecuencia">Frecuencia</label>
      <select class="form-select<?= isset($err['frecuencia']) ? ' is-invalid' : '' ?>" id="frecuencia" name="frecuencia"><?= select_options(FRECUENCIAS, $v['frecuencia']) ?></select>
      <?= field_error($err, 'frecuencia') ?><div class="form-text">Sirve para clasificar y filtrar (diaria, semanal, quincenal, mensual o única).</div></div>
    <div class="col-md-6"><label class="form-label" for="referencia">Referencia (opcional)</label>
      <input class="form-control<?= isset($err['referencia']) ? ' is-invalid' : '' ?>" id="referencia" name="referencia" maxlength="60" value="<?= e($v['referencia']) ?>" placeholder="N.º de comprobante o SINPE"><?= field_error($err, 'referencia') ?></div>
    <div class="col-12"><label class="form-label" for="descripcion">Descripción (opcional)</label>
      <input class="form-control<?= isset($err['descripcion']) ? ' is-invalid' : '' ?>" id="descripcion" name="descripcion" maxlength="250" value="<?= e($v['descripcion']) ?>"><?= field_error($err, 'descripcion') ?></div>
  </div>
  <div class="mt-4"><button class="btn btn-primary" type="submit">Guardar</button> <a class="btn btn-link" href="movimientos.php">Cancelar</a></div>
</form></div></div></div></div>
<?php page_footer();
