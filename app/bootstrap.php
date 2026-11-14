<?php
// Núcleo de GestiónPyme Integral: conexión, sesión, seguridad, utilidades y diseño de página.
declare(strict_types=1);

$GLOBALS['CFG'] = require __DIR__ . '/config.php';
date_default_timezone_set($GLOBALS['CFG']['timezone']);
mb_internal_encoding('UTF-8');
// Los errores inesperados se registran y no se muestran al usuario (evita revelar rutas o consultas).
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $e): void {
    error_log('GestionPyme: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Error</title><p>Ocurrió un error inesperado. Intente de nuevo; si continúa, avise al administrador del sistema.</p>';
});

const FORMAS_PAGO = ['Efectivo', 'Tarjeta', 'SINPE Móvil', 'Transferencia'];
const FRECUENCIAS = ['Diaria', 'Semanal', 'Quincenal', 'Mensual', 'Única'];
const MODALIDADES = ['Diaria', 'Semanal', 'Quincenal', 'Mensual'];
const MOTIVOS = ['Renuncia', 'Despido con responsabilidad patronal', 'Despido sin responsabilidad patronal'];

// ------------------------------------------------------------------ base de datos
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = $GLOBALS['CFG'];
        $dsn = $c['db_socket'] !== ''
            ? "mysql:unix_socket={$c['db_socket']};dbname={$c['db_name']};charset=utf8mb4"
            : "mysql:host={$c['db_host']};port={$c['db_port']};dbname={$c['db_name']};charset=utf8mb4";
        try {
            $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone = '-06:00'");
        } catch (PDOException $e) {
            http_response_code(500);
            exit('No se pudo conectar con la base de datos. Revise app/config.php y que se haya importado sql/schema.sql.');
        }
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function q_all(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function q_one(string $sql, array $params = []): ?array { $r = q($sql, $params)->fetch(); return $r === false ? null : $r; }
function q_val(string $sql, array $params = [])
{
    $r = q($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

// ------------------------------------------------------------------ dinero (en céntimos, aritmética entera)
/** "1234.50" (DECIMAL de la base de datos) -> 123450 */
function cents($s): int
{
    $s = trim((string)$s);
    if ($s === '') return 0;
    $neg = $s[0] === '-';
    $s = ltrim($s, '+-');
    [$i, $d] = array_pad(explode('.', $s, 2), 2, '0');
    $d = substr(str_pad($d, 2, '0'), 0, 2);
    $v = (int)$i * 100 + (int)$d;
    return $neg ? -$v : $v;
}
/** 123450 -> "1234.50" para guardar en DECIMAL */
function dec(int $c): string
{
    $sign = $c < 0 ? '-' : '';
    $c = abs($c);
    return sprintf('%s%d.%02d', $sign, intdiv($c, 100), $c % 100);
}
/** Texto escrito por la persona -> céntimos o null si no es un monto válido. Acepta 50000, 50 000, 50000,50, 50.000,50 */
function parse_monto(string $t): ?int
{
    $t = trim(str_replace(["\u{20A1}", ' ', "\u{00A0}", "\u{202F}"], '', $t));
    if ($t === '' || !preg_match('/^[0-9.,]+$/', $t)) return null;
    $c = strrpos($t, ','); $p = strrpos($t, '.');
    if ($c !== false && $p !== false) {              // 50.000,50  o  50,000.50
        [$mil, $dec] = $c > $p ? ['.', ','] : [',', '.'];
        $dp = $c > $p ? $c : $p;
        $ent = substr($t, 0, $dp); $fr = substr($t, $dp + 1);
        if (!preg_match('/^\d{1,3}(' . preg_quote($mil, '/') . '\d{3})*$/', $ent) || !preg_match('/^\d{1,2}$/', $fr)) return null;
        $t = str_replace($mil, '', $ent) . '.' . $fr;
    } elseif ($c !== false || $p !== false) {        // un solo tipo de separador
        $sep = $c !== false ? ',' : '.';
        $q = preg_quote($sep, '/');
        if (preg_match('/^\d{1,3}(' . $q . '\d{3})+$/', $t)) $t = str_replace($sep, '', $t);          // 30.000 o 1,234,567
        elseif (preg_match('/^\d+' . $q . '\d{1,2}$/', $t)) $t = str_replace($sep, '.', $t);        // 25,5 o 25.50
        else return null;
    }
    if (!preg_match('/^[0-9]+(\.[0-9]{1,2})?$/', $t)) return null;
    $v = cents($t);
    return $v > 99999999999 ? null : $v;   // tope del campo DECIMAL(12,2)
}
function fmt(int $c): string { return "\u{20A1}" . number_format($c / 100, 2, ',', ' '); }
/** (a * b) / c redondeado al céntimo (mitad hacia arriba), con enteros. */
function mul_div(int $a, int $b, int $c): int
{
    if ($c === 0) return 0;
    $num = $a * $b;
    $neg = ($num < 0) xor ($c < 0);
    $num = abs($num); $c = abs($c);
    $r = intdiv(2 * $num + $c, 2 * $c);
    return $neg ? -$r : $r;
}

// ------------------------------------------------------------------ utilidades
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function fecha_es(?string $f): string { return $f ? date('d/m/Y', strtotime($f)) : ''; }
function fechahora_es(?string $f): string { return $f ? date('d/m/Y H:i', strtotime($f)) : ''; }
function valid_date(string $d): bool
{
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d && $d >= '1990-01-01' && $d <= '2100-12-31';
}
function post(string $k): string { return trim((string)($_POST[$k] ?? '')); }
function get(string $k): string { return trim((string)($_GET[$k] ?? '')); }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function flash(string $msg, string $tipo = 'success'): void { $_SESSION['flash'][] = [$tipo, $msg]; }

// ------------------------------------------------------------------ sesión y seguridad
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_name('GPSESSID');
    session_start();
}
function security_headers(): void
{
    if (headers_sent()) return;
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'");
}
function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void
{
    start_session();
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
    if (!$ok) abort(419, 'La sesión del formulario expiró. Regrese e intente de nuevo.');
}
function abort(int $code, string $msg): never
{
    http_response_code($code);
    $titulo = [403 => 'Acceso denegado', 404 => 'Registro no encontrado', 419 => 'Solicitud no válida'][$code] ?? 'Error';
    if (function_exists('page_header') && isset($GLOBALS['U'])) {
        page_header($titulo);
        echo '<div class="alert alert-danger">' . e($msg) . '</div>';
        page_footer();
    } else {
        security_headers();
        echo '<!doctype html><meta charset="utf-8"><title>' . e($titulo) . '</title><p>' . e($msg) . '</p>';
    }
    exit;
}

/** Exige sesión iniciada; carga el usuario desde la base de datos en cada solicitud. */
function require_login(): array
{
    start_session();
    security_headers();
    $cfg = $GLOBALS['CFG'];
    if (empty($_SESSION['uid'])) redirect('index.php');
    if (time() - ($_SESSION['last'] ?? 0) > $cfg['session_timeout']) {
        $_SESSION = [];
        session_destroy();
        start_session();
        $_SESSION['flash'][] = ['warning', 'La sesión se cerró por inactividad (20 minutos).'];
        redirect('index.php');
    }
    $_SESSION['last'] = time();
    $u = q_one('SELECT u.*, e.nombre AS empresa_nombre, e.activa AS empresa_activa FROM USUARIO u JOIN EMPRESA e ON e.id_empresa = u.id_empresa WHERE u.id_usuario = ?', [$_SESSION['uid']]);
    if (!$u || !$u['activo'] || !$u['empresa_activa']) {
        $_SESSION = [];
        session_destroy();
        redirect('index.php');
    }
    $GLOBALS['U'] = $u;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();
    return $u;
}
function user(): array { return $GLOBALS['U']; }
function empresa_id(): int { return (int)$GLOBALS['U']['id_empresa']; }
function es_admin(): bool { return ($GLOBALS['U']['rol'] ?? '') === 'Administrador'; }
function require_admin(): array
{
    $u = require_login();
    if ($u['rol'] !== 'Administrador') abort(403, 'Su rol no tiene permiso para usar esta pantalla.');
    return $u;
}

function bitacora(string $entidad, int $id, string $accion, string $detalle = ''): void
{
    q('INSERT INTO BITACORA (id_empresa, id_usuario, entidad, id_registro, accion, detalle) VALUES (?,?,?,?,?,?)',
        [empresa_id(), user()['id_usuario'], $entidad, $id, $accion, mb_substr($detalle, 0, 500)]);
}

// ------------------------------------------------------------------ acceso a registros de la propia empresa (RNF002)
function empleado_propio(int $id): array
{
    $r = q_one('SELECT * FROM EMPLEADO WHERE id_empleado = ? AND id_empresa = ?', [$id, empresa_id()]);
    if (!$r) abort(404, 'El empleado no existe o no pertenece a su empresa.');
    return $r;
}
function movimiento_propio(int $id): array
{
    $r = q_one('SELECT m.*, c.nombre AS categoria, c.tipo FROM MOVIMIENTO m JOIN CATEGORIA c ON c.id_categoria = m.id_categoria WHERE m.id_movimiento = ? AND m.id_empresa = ?', [$id, empresa_id()]);
    if (!$r) abort(404, 'El movimiento no existe o no pertenece a su empresa.');
    return $r;
}
function calculo_propio(int $id): array
{
    $r = q_one('SELECT c.*, e.nombre_completo, e.identificacion, e.fecha_ingreso, e.id_empresa, u.nombre_completo AS usuario FROM CALCULO_LABORAL c JOIN EMPLEADO e ON e.id_empleado = c.id_empleado JOIN USUARIO u ON u.id_usuario = c.id_usuario WHERE c.id_calculo = ? AND e.id_empresa = ?', [$id, empresa_id()]);
    if (!$r) abort(404, 'El cálculo no existe o no pertenece a su empresa.');
    return $r;
}

/** Categorías iniciales de una empresa nueva. */
function crear_categorias_base(int $idEmpresa): void
{
    $base = [['Ventas', 'Ingreso', 0], ['Otros ingresos', 'Ingreso', 0], ['Alquiler', 'Gasto', 0],
        ['Servicios públicos', 'Gasto', 0], ['Proveedores', 'Gasto', 0], ['Salarios', 'Gasto', 1]];
    foreach ($base as [$n, $t, $s]) {
        q('INSERT INTO CATEGORIA (id_empresa, nombre, tipo, es_sistema) VALUES (?,?,?,?)', [$idEmpresa, $n, $t, $s]);
    }
}
function categoria_salarios(): int
{
    $id = q_val("SELECT id_categoria FROM CATEGORIA WHERE id_empresa = ? AND nombre = 'Salarios'", [empresa_id()]);
    if ($id) return (int)$id;
    q("INSERT INTO CATEGORIA (id_empresa, nombre, tipo, es_sistema) VALUES (?, 'Salarios', 'Gasto', 1)", [empresa_id()]);
    return (int)db()->lastInsertId();
}

// ------------------------------------------------------------------ diseño de página
function page_header(string $titulo, string $activo = ''): void
{
    security_headers();
    start_session();
    $u = $GLOBALS['U'] ?? null;
    $items = [];
    if ($u) {
        $items['resumen.php'] = ['Resumen', 'resumen'];
        $items['movimientos.php'] = ['Movimientos', 'movimientos'];
        if ($u['rol'] === 'Administrador') {
            $items['categorias.php'] = ['Categorías', 'categorias'];
            $items['empleados.php'] = ['Planilla', 'empleados'];
            $items['obligaciones.php'] = ['Obligaciones', 'obligaciones'];
            $items['calculos.php'] = ['Cálculos', 'calculos'];
            $items['parametros.php'] = ['Parámetros', 'parametros'];
            $items['usuarios.php'] = ['Usuarios', 'usuarios'];
            $items['bitacora.php'] = ['Bitácora', 'bitacora'];
        }
    }
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($titulo) . ' - GestiónPyme Integral</title>';
    echo '<link rel="stylesheet" href="assets/vendor/bootstrap.min.css"><link rel="stylesheet" href="assets/style.css"></head><body>';
    if ($u) {
        echo '<nav class="navbar navbar-expand-lg navbar-dark gp-nav"><div class="container-fluid">';
        echo '<a class="navbar-brand" href="resumen.php">GestiónPyme <span class="fw-light">Integral</span></a>';
        echo '<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-label="Menú"><span class="navbar-toggler-icon"></span></button>';
        echo '<div class="collapse navbar-collapse" id="nav"><ul class="navbar-nav me-auto">';
        foreach ($items as $href => [$txt, $key]) {
            if (!is_file(__DIR__ . '/../' . $href)) continue;   // etapas aún no instaladas
            echo '<li class="nav-item"><a class="nav-link' . ($activo === $key ? ' active' : '') . '" href="' . $href . '">' . e($txt) . '</a></li>';
        }
        echo '</ul><span class="navbar-text me-3 small">' . e($u['empresa_nombre']) . ' &middot; ' . e($u['nombre_completo']) . ' (' . e($u['rol']) . ')</span>';
        echo '<a class="btn btn-outline-light btn-sm" href="logout.php">Cerrar sesión</a></div></div></nav>';
    }
    echo '<main class="container py-4">';
    foreach ($_SESSION['flash'] ?? [] as [$tipo, $msg]) {
        echo '<div class="alert alert-' . e($tipo) . ' alert-dismissible fade show" role="alert">' . e($msg) . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button></div>';
    }
    $_SESSION['flash'] = [];
    if ($titulo !== '' && $u) echo '<h1 class="h3 mb-3">' . e($titulo) . '</h1>';
}
function page_footer(): void
{
    echo '</main><footer class="text-center text-muted small py-3">GestiónPyme Integral &middot; Proyecto final ISB-32, UISIL &middot; Los cálculos laborales son estimaciones de apoyo.</footer>';
    echo '<script src="assets/vendor/bootstrap.bundle.min.js"></script></body></html>';
}
function select_options(array $opts, string $sel = ''): string
{
    $h = '';
    foreach ($opts as $v => $t) {
        if (is_int($v)) $v = $t;
        $h .= '<option value="' . e($v) . '"' . ((string)$v === $sel ? ' selected' : '') . '>' . e($t) . '</option>';
    }
    return $h;
}
function field_error(array $errs, string $k): string
{
    return isset($errs[$k]) ? '<div class="invalid-feedback d-block">' . e($errs[$k]) . '</div>' : '';
}

function validar_contrasena(string $p): ?string
{
    if (mb_strlen($p) < 8) return 'La contraseña debe tener al menos 8 caracteres.';
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/[0-9]/', $p)) return 'La contraseña debe combinar letras y números.';
    return null;
}
