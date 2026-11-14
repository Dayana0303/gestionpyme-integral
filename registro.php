<?php
// Alta de una empresa nueva con su primer administrador (los datos de cada empresa quedan separados).
require __DIR__ . '/app/bootstrap.php';
start_session();
security_headers();
if (!empty($_SESSION['uid'])) redirect('resumen.php');
$v = ['empresa' => '', 'identificacion' => '', 'nombre' => '', 'correo' => ''];
$err = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = post($k);
    $v['correo'] = mb_strtolower($v['correo']);
    $pass = (string)($_POST['contrasena'] ?? '');
    if ($v['empresa'] === '' || mb_strlen($v['empresa']) > 120) $err['empresa'] = 'Indique el nombre de la empresa (máximo 120 caracteres).';
    if ($v['identificacion'] === '' || mb_strlen($v['identificacion']) > 20) $err['identificacion'] = 'Indique la cédula jurídica o identificación (máximo 20 caracteres).';
    if ($v['nombre'] === '' || mb_strlen($v['nombre']) > 120) $err['nombre'] = 'Indique su nombre completo.';
    if (!filter_var($v['correo'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['correo']) > 120) $err['correo'] = 'Indique un correo válido.';
    if ($m = validar_contrasena($pass)) $err['contrasena'] = $m;
    if ($pass !== (string)($_POST['contrasena2'] ?? '')) $err['contrasena2'] = 'Las contraseñas no coinciden.';
    if (!$err) {
        if (q_val('SELECT 1 FROM EMPRESA WHERE identificacion = ?', [$v['identificacion']])) $err['identificacion'] = 'Ya existe una empresa con esa identificación.';
        if (q_val('SELECT 1 FROM USUARIO WHERE correo = ?', [$v['correo']])) $err['correo'] = 'Ese correo ya está registrado.';
    }
    if (!$err) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            q('INSERT INTO EMPRESA (nombre, identificacion, correo) VALUES (?,?,?)', [$v['empresa'], $v['identificacion'], $v['correo']]);
            $idE = (int)$pdo->lastInsertId();
            q('INSERT INTO USUARIO (id_empresa, nombre_completo, correo, contrasena_hash, rol) VALUES (?,?,?,?,?)',
                [$idE, $v['nombre'], $v['correo'], password_hash($pass, PASSWORD_DEFAULT), 'Administrador']);
            $idU = (int)$pdo->lastInsertId();
            crear_categorias_base($idE);
            q("INSERT INTO BITACORA (id_empresa, id_usuario, entidad, id_registro, accion, detalle) VALUES (?,?,?,?,?,?)",
                [$idE, $idU, 'EMPRESA', $idE, 'Crear', 'Alta de la empresa y de su primer administrador']);
            $pdo->commit();
            flash('Empresa registrada. Ya puede iniciar sesión.');
            redirect('index.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($ex instanceof PDOException) { $err['empresa'] = 'No se pudo registrar la empresa. Intente de nuevo.'; } else { throw $ex; }
        }
    }
}
page_header('Registrar empresa');
?>
<div class="row justify-content-center"><div class="col-md-8 col-lg-6">
  <h1 class="h3 mb-3">Registrar su empresa</h1>
  <div class="card shadow-sm"><div class="card-body">
  <form method="post" autocomplete="off" novalidate><?= csrf_field() ?>
    <?php
    $campos = [['empresa', 'Nombre de la empresa', 'text'], ['identificacion', 'Cédula jurídica o identificación', 'text'],
        ['nombre', 'Su nombre completo (administrador)', 'text'], ['correo', 'Correo electrónico (para iniciar sesión)', 'email'],
        ['contrasena', 'Contraseña (mínimo 8 caracteres, con letras y números)', 'password'], ['contrasena2', 'Repita la contraseña', 'password']];
    foreach ($campos as [$k, $l, $t]): ?>
      <div class="mb-3"><label class="form-label" for="<?= $k ?>"><?= e($l) ?></label>
        <input class="form-control<?= isset($err[$k]) ? ' is-invalid' : '' ?>" type="<?= $t ?>" id="<?= $k ?>" name="<?= $k ?>" value="<?= $t === 'password' ? '' : e($v[$k] ?? '') ?>" required>
        <?= field_error($err, $k) ?></div>
    <?php endforeach; ?>
    <button class="btn btn-primary" type="submit">Crear empresa</button> <a class="btn btn-link" href="index.php">Volver</a>
  </form></div></div>
</div></div>
<?php page_footer();
