<?php
// RF001 - Iniciar sesión
require __DIR__ . '/app/bootstrap.php';
start_session();
security_headers();
if (!empty($_SESSION['uid'])) redirect('resumen.php');
$cfg = $GLOBALS['CFG'];
$error = '';
$correo = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $correo = mb_strtolower(post('correo'));
    $pass = (string)($_POST['contrasena'] ?? '');
    $genérico = 'Correo o contraseña incorrectos, o la cuenta está bloqueada temporalmente.';
    $u = $correo !== '' ? q_one('SELECT u.*, e.activa AS empresa_activa FROM USUARIO u JOIN EMPRESA e ON e.id_empresa = u.id_empresa WHERE u.correo = ?', [$correo]) : null;
    if (!$u) {
        password_verify($pass, '$2y$10$usesomesillystringforsalt.oBqXq8m8Kq0Tq0Tq0Tq0Tq0Tq0Tq0'); // tiempo parecido
        $error = $genérico;
    } elseif ($u['bloqueado_hasta'] && strtotime($u['bloqueado_hasta']) > time()) {
        $error = $genérico;
    } elseif (!$u['activo'] || !$u['empresa_activa'] || !password_verify($pass, $u['contrasena_hash'])) {
        if ($u['activo']) {
            $n = (int)$u['intentos_fallidos'] + 1;
            if ($n >= $cfg['max_intentos']) {
                q('UPDATE USUARIO SET intentos_fallidos = 0, bloqueado_hasta = ? WHERE id_usuario = ?',
                    [date('Y-m-d H:i:s', time() + $cfg['minutos_bloqueo'] * 60), $u['id_usuario']]);
            } else {
                q('UPDATE USUARIO SET intentos_fallidos = ? WHERE id_usuario = ?', [$n, $u['id_usuario']]);
            }
        }
        $error = $genérico;
    } else {
        if (password_needs_rehash($u['contrasena_hash'], PASSWORD_DEFAULT)) {
            q('UPDATE USUARIO SET contrasena_hash = ? WHERE id_usuario = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id_usuario']]);
        }
        q('UPDATE USUARIO SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id_usuario = ?', [$u['id_usuario']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id_usuario'];
        $_SESSION['last'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        redirect('resumen.php');
    }
}
page_header('Iniciar sesión');
?>
<div class="row justify-content-center"><div class="col-md-6 col-lg-4">
  <div class="text-center mb-4"><h1 class="h3 gp-title">GestiónPyme <span class="fw-light">Integral</span></h1>
    <p class="text-muted">Ingresos, gastos y planilla de su pequeña empresa</p></div>
  <div class="card shadow-sm"><div class="card-body">
    <?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="alert alert-' . e($t) . '">' . e($m) . '</div>'; $_SESSION['flash'] = []; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="mb-3"><label class="form-label" for="correo">Correo electrónico</label>
        <input class="form-control" type="email" id="correo" name="correo" value="<?= e($correo) ?>" required autofocus maxlength="120"></div>
      <div class="mb-3"><label class="form-label" for="contrasena">Contraseña</label>
        <input class="form-control" type="password" id="contrasena" name="contrasena" required></div>
      <button class="btn btn-primary w-100" type="submit">Ingresar</button>
    </form>
  </div></div>
  <p class="text-center mt-3 small">¿Su empresa aún no usa el sistema? <a href="registro.php">Registre su empresa</a></p>
</div></div>
<?php page_footer();
