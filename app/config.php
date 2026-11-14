<?php
// Configuración de GestiónPyme Integral.
// Con XAMPP por defecto basta con importar sql/schema.sql: el usuario es root y no tiene contraseña.
// Para otro servidor, cambie estos valores (o defina las variables de entorno GP_DB_*).
return [
    'db_host' => getenv('GP_DB_HOST') ?: 'localhost',
    'db_port' => getenv('GP_DB_PORT') ?: '3306',
    'db_name' => getenv('GP_DB_NAME') ?: 'gestionpyme',
    'db_user' => getenv('GP_DB_USER') ?: 'root',
    'db_pass' => getenv('GP_DB_PASS') !== false ? getenv('GP_DB_PASS') : '',
    'db_socket' => getenv('GP_DB_SOCKET') ?: '',
    'timezone' => 'America/Costa_Rica',
    'session_timeout' => 20 * 60,      // 20 minutos de inactividad (RNF003)
    'max_intentos' => 5,               // intentos fallidos antes de bloquear (RNF003)
    'minutos_bloqueo' => 15,
];
