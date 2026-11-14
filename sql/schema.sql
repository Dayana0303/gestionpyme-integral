-- GestiónPyme Integral - Esquema de base de datos (MariaDB / MySQL)
-- Importar desde phpMyAdmin o con: mysql -u root < sql/schema.sql
-- Crea la base de datos "gestionpyme", las 13 tablas del diccionario de datos y los parámetros legales.

CREATE DATABASE IF NOT EXISTS gestionpyme CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gestionpyme;
SET NAMES utf8mb4;   -- necesario para que las tildes (Única, Móvil, Cesantía) se guarden bien

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS BITACORA, PARAMETRO_LEGAL, DETALLE_CALCULO, TERMINACION_LABORAL, CALCULO_LABORAL,
    VACACION, PAGO_SALARIO, HISTORIAL_SALARIAL, EMPLEADO, MOVIMIENTO, CATEGORIA, USUARIO, EMPRESA;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE EMPRESA (
    id_empresa     INT AUTO_INCREMENT PRIMARY KEY,
    nombre         VARCHAR(120) NOT NULL,
    identificacion VARCHAR(20)  NOT NULL,
    telefono       VARCHAR(20)  NULL,
    correo         VARCHAR(120) NULL,
    fecha_registro DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    activa         TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT uk_empresa_identificacion UNIQUE (identificacion)
) ENGINE=InnoDB;

CREATE TABLE USUARIO (
    id_usuario        INT AUTO_INCREMENT PRIMARY KEY,
    id_empresa        INT          NOT NULL,
    nombre_completo   VARCHAR(120) NOT NULL,
    correo            VARCHAR(120) NOT NULL,
    contrasena_hash   VARCHAR(256) NOT NULL,
    rol               VARCHAR(15)  NOT NULL,
    intentos_fallidos INT          NOT NULL DEFAULT 0,
    bloqueado_hasta   DATETIME     NULL,
    activo            TINYINT(1)   NOT NULL DEFAULT 1,
    fecha_creacion    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uk_usuario_correo UNIQUE (correo),
    CONSTRAINT ck_usuario_rol CHECK (rol IN ('Administrador', 'Digitador')),
    CONSTRAINT fk_usuario_empresa FOREIGN KEY (id_empresa) REFERENCES EMPRESA (id_empresa)
) ENGINE=InnoDB;

CREATE TABLE CATEGORIA (
    id_categoria INT AUTO_INCREMENT PRIMARY KEY,
    id_empresa   INT         NOT NULL,
    nombre       VARCHAR(80) NOT NULL,
    tipo         VARCHAR(10) NOT NULL,
    es_sistema   TINYINT(1)  NOT NULL DEFAULT 0,
    activa       TINYINT(1)  NOT NULL DEFAULT 1,
    CONSTRAINT uk_categoria_empresa_nombre UNIQUE (id_empresa, nombre),
    CONSTRAINT ck_categoria_tipo CHECK (tipo IN ('Ingreso', 'Gasto')),
    CONSTRAINT fk_categoria_empresa FOREIGN KEY (id_empresa) REFERENCES EMPRESA (id_empresa)
) ENGINE=InnoDB;

CREATE TABLE MOVIMIENTO (
    id_movimiento  INT AUTO_INCREMENT PRIMARY KEY,
    id_empresa     INT           NOT NULL,
    id_categoria   INT           NOT NULL,
    id_usuario     INT           NOT NULL,
    fecha          DATE          NOT NULL,
    monto          DECIMAL(12,2) NOT NULL,
    forma_pago     VARCHAR(15)   NOT NULL,
    frecuencia     VARCHAR(10)   NOT NULL,
    descripcion    VARCHAR(250)  NULL,
    referencia     VARCHAR(60)   NULL,
    anulado        TINYINT(1)    NOT NULL DEFAULT 0,
    fecha_registro DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ck_movimiento_monto CHECK (monto > 0),
    CONSTRAINT ck_movimiento_forma CHECK (forma_pago IN ('Efectivo', 'Tarjeta', 'SINPE Móvil', 'Transferencia')),
    CONSTRAINT ck_movimiento_frecuencia CHECK (frecuencia IN ('Diaria', 'Semanal', 'Quincenal', 'Mensual', 'Única')),
    CONSTRAINT fk_movimiento_empresa FOREIGN KEY (id_empresa) REFERENCES EMPRESA (id_empresa),
    CONSTRAINT fk_movimiento_categoria FOREIGN KEY (id_categoria) REFERENCES CATEGORIA (id_categoria),
    CONSTRAINT fk_movimiento_usuario FOREIGN KEY (id_usuario) REFERENCES USUARIO (id_usuario),
    INDEX ix_movimiento_empresa_fecha (id_empresa, fecha)
) ENGINE=InnoDB;

CREATE TABLE EMPLEADO (
    id_empleado     INT AUTO_INCREMENT PRIMARY KEY,
    id_empresa      INT          NOT NULL,
    identificacion  VARCHAR(20)  NOT NULL,
    nombre_completo VARCHAR(120) NOT NULL,
    puesto          VARCHAR(80)  NULL,
    fecha_ingreso   DATE         NOT NULL,
    modalidad_pago  VARCHAR(10)  NOT NULL,
    estado          VARCHAR(10)  NOT NULL DEFAULT 'Activo',
    CONSTRAINT uk_empleado_empresa_identificacion UNIQUE (id_empresa, identificacion),
    CONSTRAINT ck_empleado_modalidad CHECK (modalidad_pago IN ('Diaria', 'Semanal', 'Quincenal', 'Mensual')),
    CONSTRAINT ck_empleado_estado CHECK (estado IN ('Activo', 'Liquidado')),
    CONSTRAINT fk_empleado_empresa FOREIGN KEY (id_empresa) REFERENCES EMPRESA (id_empresa)
) ENGINE=InnoDB;

CREATE TABLE HISTORIAL_SALARIAL (
    id_historial  INT AUTO_INCREMENT PRIMARY KEY,
    id_empleado   INT           NOT NULL,
    monto_base    DECIMAL(12,2) NOT NULL,
    vigente_desde DATE          NOT NULL,
    vigente_hasta DATE          NULL,
    motivo        VARCHAR(120)  NULL,
    CONSTRAINT ck_historial_monto CHECK (monto_base > 0),
    CONSTRAINT fk_historial_empleado FOREIGN KEY (id_empleado) REFERENCES EMPLEADO (id_empleado)
) ENGINE=InnoDB;

CREATE TABLE PAGO_SALARIO (
    id_pago              INT AUTO_INCREMENT PRIMARY KEY,
    id_empleado          INT           NOT NULL,
    id_movimiento        INT           NOT NULL,
    id_usuario           INT           NOT NULL,
    fecha_pago           DATE          NOT NULL,
    periodo_inicio       DATE          NOT NULL,
    periodo_fin          DATE          NOT NULL,
    monto_ordinario      DECIMAL(12,2) NOT NULL,
    monto_extraordinario DECIMAL(12,2) NOT NULL DEFAULT 0,
    observacion          VARCHAR(250)  NULL,
    CONSTRAINT uk_pago_movimiento UNIQUE (id_movimiento),
    CONSTRAINT ck_pago_periodo CHECK (periodo_fin >= periodo_inicio),
    CONSTRAINT ck_pago_ordinario CHECK (monto_ordinario >= 0),
    CONSTRAINT ck_pago_extra CHECK (monto_extraordinario >= 0),
    CONSTRAINT fk_pago_empleado FOREIGN KEY (id_empleado) REFERENCES EMPLEADO (id_empleado),
    CONSTRAINT fk_pago_movimiento FOREIGN KEY (id_movimiento) REFERENCES MOVIMIENTO (id_movimiento),
    CONSTRAINT fk_pago_usuario FOREIGN KEY (id_usuario) REFERENCES USUARIO (id_usuario)
) ENGINE=InnoDB;

CREATE TABLE VACACION (
    id_vacacion  INT AUTO_INCREMENT PRIMARY KEY,
    id_empleado  INT          NOT NULL,
    fecha_inicio DATE         NOT NULL,
    fecha_fin    DATE         NOT NULL,
    dias_tomados INT          NOT NULL,
    observacion  VARCHAR(250) NULL,
    CONSTRAINT ck_vacacion_fechas CHECK (fecha_fin >= fecha_inicio),
    CONSTRAINT ck_vacacion_dias CHECK (dias_tomados > 0),
    CONSTRAINT fk_vacacion_empleado FOREIGN KEY (id_empleado) REFERENCES EMPLEADO (id_empleado)
) ENGINE=InnoDB;

CREATE TABLE CALCULO_LABORAL (
    id_calculo                  INT AUTO_INCREMENT PRIMARY KEY,
    id_empleado                 INT           NOT NULL,
    id_usuario                  INT           NOT NULL,
    tipo                        VARCHAR(30)   NOT NULL,
    fecha_calculo               DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_corte                 DATE          NOT NULL,
    salario_promedio            DECIMAL(12,2) NULL,
    total                       DECIMAL(12,2) NOT NULL,
    fecha_vigencia_parametros   DATE          NOT NULL,
    CONSTRAINT ck_calculo_tipo CHECK (tipo IN ('Aguinaldo', 'Estimación de liquidación', 'Liquidación final')),
    CONSTRAINT fk_calculo_empleado FOREIGN KEY (id_empleado) REFERENCES EMPLEADO (id_empleado),
    CONSTRAINT fk_calculo_usuario FOREIGN KEY (id_usuario) REFERENCES USUARIO (id_usuario)
) ENGINE=InnoDB;

CREATE TABLE DETALLE_CALCULO (
    id_detalle   INT AUTO_INCREMENT PRIMARY KEY,
    id_calculo   INT           NOT NULL,
    concepto     VARCHAR(20)   NOT NULL,
    base_calculo VARCHAR(250)  NOT NULL,
    monto        DECIMAL(12,2) NOT NULL,
    CONSTRAINT ck_detalle_concepto CHECK (concepto IN ('Aguinaldo', 'Vacaciones', 'Preaviso', 'Cesantía')),
    CONSTRAINT fk_detalle_calculo FOREIGN KEY (id_calculo) REFERENCES CALCULO_LABORAL (id_calculo)
) ENGINE=InnoDB;

CREATE TABLE TERMINACION_LABORAL (
    id_terminacion    INT AUTO_INCREMENT PRIMARY KEY,
    id_empleado       INT         NOT NULL,
    id_usuario        INT         NOT NULL,
    id_calculo        INT         NOT NULL,
    fecha_terminacion DATE        NOT NULL,
    motivo            VARCHAR(40) NOT NULL,
    preaviso_otorgado TINYINT(1)  NOT NULL DEFAULT 0,
    fecha_registro    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uk_terminacion_empleado UNIQUE (id_empleado),
    CONSTRAINT uk_terminacion_calculo UNIQUE (id_calculo),
    CONSTRAINT ck_terminacion_motivo CHECK (motivo IN ('Renuncia', 'Despido con responsabilidad patronal', 'Despido sin responsabilidad patronal')),
    CONSTRAINT fk_terminacion_empleado FOREIGN KEY (id_empleado) REFERENCES EMPLEADO (id_empleado),
    CONSTRAINT fk_terminacion_usuario FOREIGN KEY (id_usuario) REFERENCES USUARIO (id_usuario),
    CONSTRAINT fk_terminacion_calculo FOREIGN KEY (id_calculo) REFERENCES CALCULO_LABORAL (id_calculo)
) ENGINE=InnoDB;

CREATE TABLE PARAMETRO_LEGAL (
    id_parametro  INT AUTO_INCREMENT PRIMARY KEY,
    codigo        VARCHAR(50)   NOT NULL,
    descripcion   VARCHAR(200)  NOT NULL,
    valor         DECIMAL(12,4) NOT NULL,
    vigente_desde DATE          NOT NULL,
    vigente_hasta DATE          NULL,
    fuente        VARCHAR(250)  NOT NULL,
    CONSTRAINT uk_parametro_codigo_vigencia UNIQUE (codigo, vigente_desde)
) ENGINE=InnoDB;

CREATE TABLE BITACORA (
    id_bitacora INT AUTO_INCREMENT PRIMARY KEY,
    id_empresa  INT          NOT NULL,
    id_usuario  INT          NOT NULL,
    fecha_hora  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    entidad     VARCHAR(40)  NOT NULL,
    id_registro INT          NOT NULL,
    accion      VARCHAR(10)  NOT NULL,
    detalle     VARCHAR(500) NULL,
    CONSTRAINT ck_bitacora_accion CHECK (accion IN ('Crear', 'Modificar', 'Anular')),
    CONSTRAINT fk_bitacora_empresa FOREIGN KEY (id_empresa) REFERENCES EMPRESA (id_empresa),
    CONSTRAINT fk_bitacora_usuario FOREIGN KEY (id_usuario) REFERENCES USUARIO (id_usuario),
    INDEX ix_bitacora_empresa_fecha (id_empresa, fecha_hora)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- Parámetros legales (sector privado, Costa Rica). Se pueden cambiar o agregar
-- nuevas filas con otra fecha de vigencia sin modificar el programa.
-- ---------------------------------------------------------------------------
INSERT INTO PARAMETRO_LEGAL (codigo, descripcion, valor, vigente_desde, fuente) VALUES
('AGUINALDO_DIVISOR', 'Divisor del total de salarios del período para obtener el aguinaldo', 12, '1970-01-01', 'Ley 2412 y comunicados del MTSS (2022, 2025)'),
('DIAS_MES', 'Días que se usan para obtener el valor de un día a partir del salario mensual', 30, '1970-01-01', 'Código de Trabajo y MTSS (supuesto del sistema)'),
('PROMEDIO_MESES_LIQUIDACION', 'Meses cuyo promedio de salarios se usa para preaviso y cesantía', 6, '1970-01-01', 'Código de Trabajo, arts. 28 y 29, y MTSS (s. f.)'),
('PROMEDIO_DIAS_VACACIONES', 'Días (50 semanas) cuyo promedio de remuneraciones se usa para las vacaciones', 350, '1970-01-01', 'Código de Trabajo, art. 157'),
('VACACIONES_DIAS_POR_MES', 'Días de vacaciones que se acumulan por cada mes trabajado', 1, '1970-01-01', 'Código de Trabajo, art. 153'),
('PREAVISO_DIAS_3_A_6_MESES', 'Días de preaviso con 3 a menos de 6 meses de servicio', 7, '1970-01-01', 'Código de Trabajo, art. 28'),
('PREAVISO_DIAS_6_A_12_MESES', 'Días de preaviso con 6 meses a menos de un año de servicio', 15, '1970-01-01', 'Código de Trabajo, art. 28'),
('PREAVISO_DIAS_MAS_DE_1_ANIO', 'Días de preaviso con un año o más de servicio (un mes)', 30, '1970-01-01', 'Código de Trabajo, art. 28'),
('CESANTIA_DIAS_3_A_6_MESES', 'Días de cesantía con 3 a menos de 6 meses de servicio', 7, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_6_A_12_MESES', 'Días de cesantía con 6 meses a menos de un año de servicio', 14, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_TOPE_ANIOS', 'Máximo de años que se pagan de cesantía', 8, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_01', 'Días de cesantía del año 1 de servicio', 19.5, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_02', 'Días de cesantía del año 2 de servicio', 20, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_03', 'Días de cesantía del año 3 de servicio', 20.5, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_04', 'Días de cesantía del año 4 de servicio', 21, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_05', 'Días de cesantía del año 5 de servicio', 21.24, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_06', 'Días de cesantía del año 6 de servicio', 21.5, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_07', 'Días de cesantía del año 7 de servicio', 22, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_08', 'Días de cesantía del año 8 de servicio', 22, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_09', 'Días de cesantía del año 9 de servicio', 22, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_10', 'Días de cesantía del año 10 de servicio', 21.5, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_11', 'Días de cesantía del año 11 de servicio', 21, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_12', 'Días de cesantía del año 12 de servicio', 20.5, '1970-01-01', 'Código de Trabajo, art. 29'),
('CESANTIA_DIAS_ANIO_13', 'Días de cesantía del año 13 de servicio en adelante', 20, '1970-01-01', 'Código de Trabajo, art. 29');
