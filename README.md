# GestiónPyme Integral

Sistema web para pequeñas y medianas empresas (pymes) de Costa Rica. Permite registrar **ingresos y gastos**
(efectivo, tarjeta, SINPE Móvil y transferencia), ver el **resumen por período** y, en las siguientes etapas,
llevar la **planilla** con aguinaldo, vacaciones, preaviso, cesantía y liquidación siempre actualizados,
y exportar reportes a Excel y PDF.

Proyecto final del curso ISB-32 Programación Avanzada, UISIL. Autora: Dayana Murillo Solano.

## Estado del desarrollo

| Etapa | Contenido | Estado |
|---|---|---|
| 1 | Base de datos (13 tablas), registro de empresa, inicio de sesión con bloqueo, roles, usuarios | Listo |
| 2 | Categorías, movimientos (registrar, filtrar, modificar, anular) y resumen por período | Listo |
| 3 | Planilla: empleados, historial de salarios, pagos y vacaciones | Listo |
| 4 | Cálculos laborales: aguinaldo, vacaciones, preaviso, cesantía y liquidación | Listo |
| 5 | Exportación a Excel y PDF, bitácora de cambios | Listo |
| 6 | Pruebas finales y manual de usuario | Listo |

## Tecnologías

PHP 8.2 o superior (sin framework), MariaDB/MySQL con PDO y consultas preparadas, HTML5, CSS3, JavaScript y
Bootstrap 5.3 (incluido en `assets/vendor`, no necesita internet).

## Instalación con XAMPP (Windows)

1. Instale [XAMPP](https://www.apachefriends.org/) con PHP 8.2 o superior.
2. Copie esta carpeta a `C:\xampp\htdocs\gestionpyme`.
3. En el Panel de Control de XAMPP inicie **Apache** y **MySQL**.
4. Cree la base de datos. Opción A, en el navegador: abra `http://localhost/phpmyadmin`, entre a **Importar**,
   elija `sql/schema.sql` y pulse **Importar**. Opción B, en el **Shell** de XAMPP:
   `mysql -u root` y luego `source C:/xampp/htdocs/gestionpyme/sql/schema.sql`.
5. Abra `http://localhost/gestionpyme/`, pulse **Registre su empresa** y cree el primer administrador.

Con la configuración por defecto de XAMPP (usuario `root` sin contraseña) no hay nada más que cambiar.
Para otro servidor, edite `app/config.php`.

## Solución de problemas

- **"Falta la extensión zip de PHP" al exportar a Excel:** abra `C:\xampp\php\php.ini`, busque `;extension=zip`, quite el punto y coma
  para que quede `extension=zip`, guarde, y en el Panel de XAMPP detenga e inicie Apache de nuevo.
- **Importar `sql/schema.sql`:** hágalo en phpMyAdmin o en el Shell de XAMPP, no en SQL Server Management Studio.
- **Pruebas del motor de cálculo:** `C:\xampp\php\php.exe tests\test_calculos.php` debe terminar con «33 de 33 pruebas correctas».

## Roles

- **Administrador:** todo el sistema (usuarios, categorías, planilla, cálculos, parámetros y bitácora).
- **Digitador:** registra y consulta movimientos y ve el resumen.

Los datos de cada empresa están separados: una empresa nunca ve los registros de otra.

## Seguridad

Contraseñas con `password_hash`; consultas preparadas contra inyección SQL; token CSRF en todos los formularios;
cuenta bloqueada 15 minutos tras 5 intentos fallidos; sesión cerrada tras 20 minutos de inactividad;
salida de datos escapada contra XSS; carpetas internas protegidas con `.htaccess`.

## Aviso

Los cálculos laborales (etapas 3 y 4) son estimaciones de apoyo y no sustituyen la asesoría de un contador
o abogado laboralista.
