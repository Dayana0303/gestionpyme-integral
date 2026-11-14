<?php
// RF002 - Gestionar usuarios de la empresa (solo administrador)
require __DIR__ . '/app/bootstrap.php';
require_admin();
$ROLES = ['Administrador', 'Digitador'];
$err = []; $v = ['nombre' => '', 'correo' => '', 'rol' => 'Digitador'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = post('accion');
    if ($accion === 'crear') {
        $v = ['nombre' => post('nombre'), 'correo' => mb_strtolower(post('correo')), 'rol' => post('rol')];
        $pass = (string)($_POST['contrasena'] ?? '');
        if ($v['nombre'] === '' || mb_strlen($v['nombre']) > 120) $err['nombre'] = 'Indique el nombre completo.';
        if (!filter_var($v['correo'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['correo']) > 120) $err['correo'] = 'Indique un correo válido.';
        elseif (q_val('SELECT 1 FROM USUARIO WHERE correo = ?', [$v['correo']])) $err['correo'] = 'Ese correo ya está registrado.';
        if (!in_array($v['rol'], $ROLES, true)) $err['rol'] = 'Elija un rol.';
        if ($m = validar_contrasena($pass)) $err['contrasena'] = $m;
        if (!$err) {
            q('INSERT INTO USUARIO (id_empresa, nombre_completo, correo, contrasena_hash, rol) VALUES (?,?,?,?,?)',
                [empresa_id(), $v['nombre'], $v['correo'], password_hash($pass, PASSWORD_DEFAULT), $v['rol']]);
            bitacora('USUARIO', (int)db()->lastInsertId(), 'Crear', $v['rol'] . ': ' . $v['correo']);
            flash('Usuario creado.');
            redirect('usuarios.php');
        }
    } else {
        $u = q_one('SELECT * FROM USUARIO WHERE id_usuario = ? AND id_empresa = ?', [(int)post('id'), empresa_id()]);
        if (!$u) abort(404, 'El usuario no existe o no pertenece a su empresa.');
        $propio = (int)$u['id_usuario'] === (int)user()['id_usuario'];
        if ($accion === 'editar') {
            $nombre = post('nombre'); $rol = post('rol'); $pass = (string)($_POST['contrasena'] ?? '');
            if ($nombre === '' || mb_strlen($nombre) > 120 || !in_array($rol, $ROLES, true)) { flash('Revise el nombre y el rol.', 'danger'); redirect('usuarios.php'); }
            if ($propio && $rol !== 'Administrador') { flash('No puede quitarse a sí mismo el rol de administrador.', 'warning'); redirect('usuarios.php'); }
            if ($pass !== '' && ($m = validar_contrasena($pass))) { flash($m, 'danger'); redirect('usuarios.php'); }
            q('UPDATE USUARIO SET nombre_completo = ?, rol = ? WHERE id_usuario = ?', [$nombre, $rol, $u['id_usuario']]);
            if ($pass !== '') q('UPDATE USUARIO SET contrasena_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id_usuario = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id_usuario']]);
            bitacora('USUARIO', (int)$u['id_usuario'], 'Modificar', $u['correo'] . ' -> ' . $rol . ($pass !== '' ? ' (contraseña restablecida)' : ''));
            flash('Usuario actualizado.');
        } elseif ($accion === 'alternar') {
            if ($propio) { flash('No puede desactivar su propia cuenta.', 'warning'); redirect('usuarios.php'); }
            q('UPDATE USUARIO SET activo = 1 - activo WHERE id_usuario = ?', [$u['id_usuario']]);
            bitacora('USUARIO', (int)$u['id_usuario'], 'Modificar', ($u['activo'] ? 'Desactivado: ' : 'Activado: ') . $u['correo']);
            flash($u['activo'] ? 'Usuario desactivado: ya no puede iniciar sesión.' : 'Usuario activado.');
        }
        redirect('usuarios.php');
    }
}
$us = q_all('SELECT * FROM USUARIO WHERE id_empresa = ? ORDER BY activo DESC, nombre_completo', [empresa_id()]);
page_header('Usuarios de la empresa', 'usuarios');
?>
<div class="row g-3">
<div class="col-lg-4"><div class="card"><div class="card-header">Nuevo usuario</div><div class="card-body">
  <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="accion" value="crear">
  <?php foreach ([['nombre', 'Nombre completo', 'text'], ['correo', 'Correo electrónico', 'email'], ['contrasena', 'Contraseña inicial (8+ caracteres, letras y números)', 'password']] as [$k, $l, $t]): ?>
    <div class="mb-3"><label class="form-label" for="n_<?= $k ?>"><?= e($l) ?></label><input class="form-control<?= isset($err[$k]) ? ' is-invalid' : '' ?>" type="<?= $t ?>" id="n_<?= $k ?>" name="<?= $k ?>" value="<?= $t === 'password' ? '' : e($v[$k]) ?>" required><?= field_error($err, $k) ?></div>
  <?php endforeach; ?>
    <div class="mb-3"><label class="form-label" for="n_rol">Rol</label><select class="form-select" id="n_rol" name="rol"><?= select_options($ROLES, $v['rol']) ?></select>
      <div class="form-text">El digitador solo registra movimientos y ve el resumen; no accede a la planilla.</div></div>
    <button class="btn btn-primary" type="submit">Crear usuario</button></form></div></div></div>
<div class="col-lg-8"><div class="card"><div class="card-header">Usuarios</div><div class="table-responsive"><table class="table table-sm mb-0 align-middle">
<thead><tr><th>Nombre y rol</th><th>Correo</th><th>Estado</th><th></th></tr></thead><tbody>
<?php foreach ($us as $u): ?><tr><td>
  <form method="post" class="row g-1" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="accion" value="editar"><input type="hidden" name="id" value="<?= $u['id_usuario'] ?>">
    <div class="col-12 col-md-5"><input class="form-control form-control-sm" name="nombre" value="<?= e($u['nombre_completo']) ?>" aria-label="Nombre" maxlength="120"></div>
    <div class="col-6 col-md-3"><select class="form-select form-select-sm" name="rol" aria-label="Rol"><?= select_options($ROLES, $u['rol']) ?></select></div>
    <div class="col-6 col-md-4"><input class="form-control form-control-sm" type="password" name="contrasena" placeholder="Nueva contraseña (opcional)" aria-label="Nueva contraseña"></div>
    <div class="col-12"><button class="btn btn-sm btn-outline-primary" type="submit">Guardar cambios</button></div></form></td>
  <td><?= e($u['correo']) ?></td>
  <td><?= $u['activo'] ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Desactivado</span>' ?></td>
  <td><?php if ((int)$u['id_usuario'] !== (int)user()['id_usuario']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="alternar"><input type="hidden" name="id" value="<?= $u['id_usuario'] ?>">
    <button class="btn btn-sm btn-outline-secondary" type="submit"><?= $u['activo'] ? 'Desactivar' : 'Activar' ?></button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div></div></div></div>
<?php page_footer();
