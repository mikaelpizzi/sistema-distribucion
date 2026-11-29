-- ============================================================================
-- SISTEMA INTEGRADO DE CONTROL DE MEDICAMENTOS (SICM) - RED MUNICIPAL
-- Script Consolidado de Instalación Autónoma y Despliegue Portable (3FN / WORM)
--
-- Orden dependiente estricto:
--   1. Esquema relacional 3FN y Tablas Maestras (01_tables.sql)
--   2. Funciones Determinísticas y Procedimientos Almacenados (02_routines.sql)
--   3. Triggers Centinela: Seguridad WORM y Auditoría Delta (03_triggers.sql)
--   4. Vistas Relacionales de Reporting y Abstracción (04_views.sql)
--   5. Seeders Canónicos de Catálogos, Permisos y Datos Iniciales (05_seeders.sql)
--
-- Compatibilidad: phpMyAdmin, DBeaver, HeidiSQL, MySQL Workbench y CLI nativo.
-- ============================================================================

SET NAMES utf8mb4;
SET TIME_ZONE = '-04:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS control_medicamentos_red
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE control_medicamentos_red;


-- ############################################################################
-- ORIGEN: docker/mysql/01_tables.sql
-- ############################################################################

SET NAMES utf8mb4;
SET TIME_ZONE = '-04:00';

CREATE DATABASE IF NOT EXISTS control_medicamentos_red
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE control_medicamentos_red;

-- ============================================================================
-- 1. CATÁLOGOS BASE Y TABLAS MAESTRAS (3FN - Cero datos quemados)
-- ============================================================================

-- 1.0 Identidad Institucional Paramétrica (Cero datos quemados / White-labeling)
CREATE TABLE IF NOT EXISTS configuracion_institucional (
    id INT PRIMARY KEY DEFAULT 1,
    nombre_sistema VARCHAR(120) NOT NULL DEFAULT 'Sistema Integrado de Control de Medicamentos',
    siglas_sistema VARCHAR(20) NOT NULL DEFAULT 'SICM',
    ente_rector VARCHAR(150) NOT NULL DEFAULT 'Red de Salud Municipal',
    municipio VARCHAR(100) NOT NULL DEFAULT 'Municipio Autónomo',
    logotipo_ruta VARCHAR(255) NULL,
    dias_alerta_fefo INT NOT NULL DEFAULT 60 COMMENT 'Días previos a caducidad para semáforo crítico/alerta',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_solo_una_fila CHECK (id = 1)
) ENGINE=InnoDB;

-- 1.1 Catálogo Maestro Parametrizable: Roles de Usuario (RBAC Dinámico)
CREATE TABLE roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE COMMENT 'Ej: rol_admin, rol_farmaceuta, rol_auditor',
    es_personalizado TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0 = Rol base de sistema, 1 = Rol dinámico parametrizable',
    descripcion VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 1.2 Catálogo Maestro: Módulos del Sistema
CREATE TABLE modulos_sistema (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL UNIQUE COMMENT 'Ej: CENTROS, MEDICAMENTOS, INVENTARIO, DESPACHOS, USUARIOS, AUDITORIA',
    nombre VARCHAR(80) NOT NULL,
    descripcion VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 1.3 Catálogo Maestro: Permisos Atómicos por Módulo
CREATE TABLE permisos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    modulo_id INT NOT NULL,
    codigo VARCHAR(50) NOT NULL UNIQUE COMMENT 'Ej: CENTROS_CREAR, CENTROS_EDITAR, DESPACHOS_PROCESAR',
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_permisos_modulo FOREIGN KEY (modulo_id) REFERENCES modulos_sistema(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 1.4 Tabla Puente Muchos a Muchos (N:M): Asignación Rol <-> Permisos (Matriz RBAC)
CREATE TABLE rol_permisos (
    rol_id INT NOT NULL,
    permiso_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (rol_id, permiso_id),
    CONSTRAINT fk_rp_rol FOREIGN KEY (rol_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_permiso FOREIGN KEY (permiso_id) REFERENCES permisos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 1.5 Tipos de Documento de Identidad Oficiales
CREATE TABLE tipos_documento (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(10) NOT NULL UNIQUE COMMENT 'V, E, P, DNI, RUT',
    nombre VARCHAR(40) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 1.6 Catálogo de Tipos de Vías de Contacto (1FN Normalización)
CREATE TABLE tipos_contacto (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE COMMENT 'TEL_FIJO, TEL_MOVIL, WHATSAPP, EMAIL_ALTERNO, CONTACTO_EMERGENCIA',
    nombre VARCHAR(60) NOT NULL,
    descripcion VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 1.7 Formas Farmacéuticas
CREATE TABLE formas_farmaceuticas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(60) NOT NULL UNIQUE COMMENT 'Tableta / Comprimido, Cápsula, Jarabe, Suspensión, Ampolla'
) ENGINE=InnoDB;

-- 1.8 Catálogo Maestro Parametrizable: Tipos de Centros de Salud (3FN)
CREATE TABLE tipos_centro_salud (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE COMMENT 'Ej: AMB_URB_1, AMB_URB_2, CLIN_MUN',
    nombre VARCHAR(80) NOT NULL,
    descripcion VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Activo en catálogo, 0 = Inactivo',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 1.9 Catálogo Maestro Parametrizable: Recursos y Capacidades Operativas (N:M)
CREATE TABLE recursos_operativos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE COMMENT 'Ej: CADENA_FRIO, PLANTA_ELEC, AMBULANCIA, ESTERILIZACION',
    nombre VARCHAR(80) NOT NULL,
    descripcion VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Activo en catálogo, 0 = Obsoleto',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 1.10 Catálogo de Clasificaciones de Patología (3FN)
CREATE TABLE clasificaciones_patologia (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE COMMENT 'CRONICA, AGUDA, EPIDEMIOLOGICA',
    nombre VARCHAR(80) NOT NULL,
    descripcion VARCHAR(255) NULL,
    es_recurrente_mensual TINYINT(1) NOT NULL DEFAULT 1,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 1.11 Catálogo Clínico Parametrizable: Patologías y Diagnósticos (3FN)
CREATE TABLE patologias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo_cie10 VARCHAR(10) NULL UNIQUE COMMENT 'Código internacional CIE-10 (ej: I10, E11)',
    nombre VARCHAR(120) NOT NULL UNIQUE COMMENT 'Ej: Hipertensión Arterial Primaria, Diabetes Mellitus Tipo 2',
    clasificacion_id INT NULL,
    cronica TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Enfermedad crónica no transmisible, 0 = Aguda',
    descripcion VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_patologias_clasificacion FOREIGN KEY (clasificacion_id) REFERENCES clasificaciones_patologia(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================================
-- 2. RED ASISTENCIAL Y NORMALIZACIÓN 1FN
-- ============================================================================

-- 2.1 Entidad Principal: Centros de Salud (Ambulatorios de la Red Municipal)
CREATE TABLE centros_salud (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo_sicm VARCHAR(30) NOT NULL UNIQUE COMMENT 'Código sanitario único del ambulatorio',
    nombre VARCHAR(120) NOT NULL,
    tipo_centro_id INT NOT NULL,
    medico_director VARCHAR(120) NULL COMMENT 'Director médico o responsable sanitario',
    horario_atencion VARCHAR(100) NULL COMMENT 'Ej: 24 Horas o Lunes a Viernes 7:00 AM - 5:00 PM',
    direccion VARCHAR(255) NOT NULL,
    telefono_principal VARCHAR(30) NULL COMMENT 'Teléfono de contacto asistencial rápido (sincronizado con telefonos_centro_salud)',
    activo TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Operativo, 0 = Inactivo (Soft Delete)',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_centros_tipo FOREIGN KEY (tipo_centro_id) REFERENCES tipos_centro_salud(id)
) ENGINE=InnoDB;

-- 2.2 Normalización 1FN: Directorio Telefónico y Vías de Contacto de Ambulatorios
CREATE TABLE telefonos_centro_salud (
    id INT AUTO_INCREMENT PRIMARY KEY,
    centro_salud_id INT NOT NULL,
    tipo_contacto_id INT NOT NULL,
    numero VARCHAR(30) NOT NULL,
    es_principal TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Teléfono principal de referencia',
    observaciones VARCHAR(100) NULL COMMENT 'Ej: Sala de parto, Dirección, Emergencia nocturna',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tcs_centro FOREIGN KEY (centro_salud_id) REFERENCES centros_salud(id) ON DELETE CASCADE,
    CONSTRAINT fk_tcs_tipo FOREIGN KEY (tipo_contacto_id) REFERENCES tipos_contacto(id)
) ENGINE=InnoDB;

-- 2.3 Tabla Puente Muchos a Muchos (N:M): Centro de Salud <-> Recursos Operativos
CREATE TABLE centro_recursos (
    centro_salud_id INT NOT NULL,
    recurso_id INT NOT NULL,
    operativo TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = En funcionamiento, 0 = En mantenimiento/averiado',
    detalle_capacidad VARCHAR(100) NULL COMMENT 'Ej: Capacidad 300L 2-8°C, Generador 25kVA diésel',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (centro_salud_id, recurso_id),
    CONSTRAINT fk_cr_centro FOREIGN KEY (centro_salud_id) REFERENCES centros_salud(id) ON DELETE CASCADE,
    CONSTRAINT fk_cr_recurso FOREIGN KEY (recurso_id) REFERENCES recursos_operativos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================================
-- 3. SEGURIDAD, AUTENTICACIÓN, TOKENS Y NOTIFICACIONES
-- ============================================================================

-- 3.1 Usuarios del Sistema (Operadores, Farmaceutas y Administradores)
CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    cedula VARCHAR(20) NULL UNIQUE COMMENT 'Documento oficial de identidad nacional',
    telefono VARCHAR(25) NULL COMMENT 'Móvil institucional o personal directo',
    matricula_sacs VARCHAR(50) NULL COMMENT 'Matrícula sanitaria oficial SACS/MPPS para roles facultativos',
    password_hash VARCHAR(255) NOT NULL COMMENT 'Hash criptográfico Bcrypt o SHA-256',
    rol_id INT NOT NULL,
    centro_salud_id INT NULL COMMENT 'NULL si es Administrador Central',
    activo TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Soft delete',
    session_version INT NOT NULL DEFAULT 1 COMMENT 'Control de versión para invalidación de sesiones remotas',
    estado_cuenta VARCHAR(20) NOT NULL DEFAULT 'ACTIVO' COMMENT 'INVITADO, ACTIVO, SUSPENDIDO',
    intentos_fallidos TINYINT NOT NULL DEFAULT 0 COMMENT 'Contador para progressive throttling anti fuerza bruta',
    bloqueado_hasta DATETIME NULL COMMENT 'Expiración del bloqueo temporal por intentos fallidos',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuarios_rol FOREIGN KEY (rol_id) REFERENCES roles(id),
    CONSTRAINT fk_usuarios_centro FOREIGN KEY (centro_salud_id) REFERENCES centros_salud(id),
    CONSTRAINT chk_usuario_email_formato CHECK (email REGEXP '^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+[.][A-Za-z]{2,}$'),
    CONSTRAINT chk_usuario_cedula_formato CHECK (cedula IS NULL OR cedula REGEXP '^[VE]-[0-9]{5,9}$'),
    CONSTRAINT chk_usuario_telefono_formato CHECK (telefono IS NULL OR telefono REGEXP '^0(2[0-9]{2}|4(12|14|16|24|26))-[0-9]{7}$'),
    CONSTRAINT chk_usuario_estado_cuenta CHECK (estado_cuenta IN ('INVITADO', 'ACTIVO', 'SUSPENDIDO'))
) ENGINE=InnoDB;

-- 3.2 Tokens de Seguridad de Expiración Corta (Sin inflar usuarios)
CREATE TABLE tokens_seguridad (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL UNIQUE,
    tipo_token VARCHAR(30) NOT NULL COMMENT 'ACTIVACION, RECUPERACION_PASS, 2FA_CHALLENGE',
    expiracion DATETIME NOT NULL,
    usado TINYINT(1) NOT NULL DEFAULT 0,
    ip_solicitud VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tokens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    INDEX idx_tokens_hash (token_hash),
    INDEX idx_tokens_expiracion (expiracion, usado)
) ENGINE=InnoDB;

-- 3.3 Sistema de Notificaciones y Alertas Automáticas
CREATE TABLE notificaciones_sistema (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NULL COMMENT 'Destinatario específico o NULL para administradores',
    centro_salud_id INT NULL COMMENT 'Ambulatorio asociado a la alerta',
    tipo VARCHAR(30) NOT NULL COMMENT 'STOCK_MINIMO, CADUCIDAD_PROXIMA, SISTEMA, SEGURIDAD',
    titulo VARCHAR(120) NOT NULL,
    mensaje TEXT NOT NULL,
    leida TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_notif_centro FOREIGN KEY (centro_salud_id) REFERENCES centros_salud(id) ON DELETE CASCADE,
    INDEX idx_notif_leida (leida, created_at)
) ENGINE=InnoDB;

-- ============================================================================
-- 4. CATÁLOGO DE MEDICAMENTOS Y GESTIÓN DE LOTES (FEFO)
-- ============================================================================

CREATE TABLE medicamentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre_generico VARCHAR(120) NOT NULL,
    concentracion VARCHAR(50) NOT NULL COMMENT 'Ej: 500mg, 100UI/ml, 10mg',
    forma_farmaceutica_id INT NOT NULL,
    requiere_cadena_frio TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Requiere refrigeración estricta (2°C - 8°C)',
    stock_minimo_sugerido INT NOT NULL DEFAULT 20 COMMENT 'Umbral de disparo para reposición y alertas',
    activo TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Soft delete si se descontinúa',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_medicamentos_nombre (nombre_generico),
    CONSTRAINT fk_medicamentos_forma FOREIGN KEY (forma_farmaceutica_id) REFERENCES formas_farmaceuticas(id)
) ENGINE=InnoDB;

-- 4.1 Atributos Farmacológicos Normalizados (3FN - N:M)
CREATE TABLE atributos_farmacologicos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(80) NOT NULL,
    descripcion VARCHAR(255) NULL,
    icono VARCHAR(40) NOT NULL DEFAULT 'bi-tag',
    color_badge VARCHAR(30) NOT NULL DEFAULT 'primary',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 4.2 Tabla Intermedia Muchos a Muchos: Medicamentos <-> Atributos Farmacológicos
CREATE TABLE medicamento_atributos (
    medicamento_id INT NOT NULL,
    atributo_id INT NOT NULL,
    PRIMARY KEY (medicamento_id, atributo_id),
    CONSTRAINT fk_med_atr_medicamento FOREIGN KEY (medicamento_id) REFERENCES medicamentos(id) ON DELETE CASCADE,
    CONSTRAINT fk_med_atr_atributo FOREIGN KEY (atributo_id) REFERENCES atributos_farmacologicos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- POLÍTICA APLICADA: Un lote NUNCA se borra físicamente para trazabilidad sanitaria
CREATE TABLE lotes_inventario (
    id INT AUTO_INCREMENT PRIMARY KEY,
    centro_salud_id INT NOT NULL,
    medicamento_id INT NOT NULL,
    numero_lote VARCHAR(30) NOT NULL,
    fecha_vencimiento DATE NOT NULL,
    laboratorio_proveedor VARCHAR(100) NULL COMMENT 'Laboratorio fabricante o proveedor sanitario',
    cantidad_actual INT NOT NULL CHECK (cantidad_actual >= 0),
    usuario_id INT NOT NULL COMMENT 'Trazabilidad: Operador que registró el lote',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_lote_centro_med (centro_salud_id, medicamento_id, numero_lote),
    INDEX idx_inventario_fefo (centro_salud_id, medicamento_id, fecha_vencimiento ASC),
    INDEX idx_lotes_centro_venc_cant (centro_salud_id, fecha_vencimiento, cantidad_actual),
    INDEX idx_lotes_numero (numero_lote),
    CONSTRAINT fk_lotes_centro FOREIGN KEY (centro_salud_id) REFERENCES centros_salud(id),
    CONSTRAINT fk_lotes_medicamento FOREIGN KEY (medicamento_id) REFERENCES medicamentos(id),
    CONSTRAINT fk_lotes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;

-- ============================================================================
-- 5. PACIENTES, RÉCIPES Y DESPACHOS (Bloqueo de Doble Retiro y 1FN)
-- ============================================================================

CREATE TABLE pacientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipo_documento_id INT NOT NULL,
    cedula VARCHAR(20) NOT NULL,
    nombre_completo VARCHAR(120) NOT NULL,
    fecha_nacimiento DATE NULL,
    direccion_residencia VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_paciente_cedula (tipo_documento_id, cedula),
    INDEX idx_pacientes_cedula (cedula),
    INDEX idx_pacientes_nombre (nombre_completo),
    CONSTRAINT fk_pacientes_tipo_doc FOREIGN KEY (tipo_documento_id) REFERENCES tipos_documento(id),
    CONSTRAINT chk_paciente_cedula_valida CHECK (cedula REGEXP '^[0-9]{5,12}$')
) ENGINE=InnoDB;

-- 5.1 Normalización 1FN: Contactos Múltiples de Pacientes
CREATE TABLE paciente_contactos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paciente_id INT NOT NULL,
    tipo_contacto_id INT NOT NULL,
    valor VARCHAR(120) NOT NULL COMMENT 'Teléfono, correo o vía de contacto',
    es_principal TINYINT(1) NOT NULL DEFAULT 0,
    nombre_contacto_emergencia VARCHAR(100) NULL COMMENT 'Nombre del familiar o representante',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pcont_valor (valor),
    INDEX idx_pcont_pac_princ (paciente_id, es_principal, id),
    CONSTRAINT fk_pcont_paciente FOREIGN KEY (paciente_id) REFERENCES pacientes(id) ON DELETE CASCADE,
    CONSTRAINT fk_pcont_tipo FOREIGN KEY (tipo_contacto_id) REFERENCES tipos_contacto(id)
) ENGINE=InnoDB;

-- 5.2 Padrón de Médicos Prescriptores Acreditados (3FN)
CREATE TABLE medicos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombres VARCHAR(100) NOT NULL,
    apellidos VARCHAR(100) NOT NULL,
    matricula_mpps VARCHAR(50) NOT NULL UNIQUE,
    especialidad VARCHAR(100) NOT NULL,
    telefono VARCHAR(50) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 5.3 Tratamientos y Prescripciones Médicas Autorizadas
CREATE TABLE tratamientos_autorizados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paciente_id INT NOT NULL,
    medicamento_id INT NOT NULL,
    patologia_id INT NOT NULL,
    medico_id INT NULL,
    dosis_mensual INT NOT NULL CHECK (dosis_mensual > 0),
    fecha_emision_recipe DATE NOT NULL,
    fecha_vencimiento_recipe DATE NOT NULL,
    medico_prescriptor VARCHAR(120) NULL COMMENT 'Médico tratante y matrícula MPPS',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ta_pac_med_act_venc (paciente_id, medicamento_id, activo, fecha_vencimiento_recipe),
    INDEX idx_ta_act_venc (activo, fecha_vencimiento_recipe),
    CONSTRAINT fk_tratamientos_paciente FOREIGN KEY (paciente_id) REFERENCES pacientes(id),
    CONSTRAINT fk_tratamientos_medicamento FOREIGN KEY (medicamento_id) REFERENCES medicamentos(id),
    CONSTRAINT fk_tratamientos_patologia FOREIGN KEY (patologia_id) REFERENCES patologias(id),
    CONSTRAINT fk_tratamientos_medico FOREIGN KEY (medico_id) REFERENCES medicos(id),
    CONSTRAINT chk_recipe_rango_fechas CHECK (fecha_vencimiento_recipe >= fecha_emision_recipe)
) ENGINE=InnoDB;

-- POLÍTICA APLICADA: Despachos estrictamente inmutables con candado contra doble retiro mensual
CREATE TABLE despachos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tratamiento_id INT NOT NULL,
    centro_salud_id INT NOT NULL,
    usuario_id INT NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    periodo_mes_anio CHAR(7) NOT NULL COMMENT 'Ej: 2026-11',
    observaciones VARCHAR(255) NULL,
    INDEX idx_despacho_trat_periodo (tratamiento_id, periodo_mes_anio),
    INDEX idx_despachos_centro_id (centro_salud_id, id DESC),
    CONSTRAINT fk_despachos_tratamiento FOREIGN KEY (tratamiento_id) REFERENCES tratamientos_autorizados(id),
    CONSTRAINT fk_despachos_centro FOREIGN KEY (centro_salud_id) REFERENCES centros_salud(id),
    CONSTRAINT fk_despachos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
    CONSTRAINT chk_despacho_periodo CHECK (periodo_mes_anio REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$')
) ENGINE=InnoDB;

CREATE TABLE despacho_detalles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    despacho_id INT NOT NULL,
    lote_id INT NOT NULL,
    cantidad_entregada INT NOT NULL CHECK (cantidad_entregada > 0),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_detalles_despacho FOREIGN KEY (despacho_id) REFERENCES despachos(id),
    CONSTRAINT fk_detalles_lote FOREIGN KEY (lote_id) REFERENCES lotes_inventario(id)
) ENGINE=InnoDB;

-- 5.3 Kardex de Inventario y Trazabilidad de Movimientos Físicos
CREATE TABLE IF NOT EXISTS movimientos_inventario (
    id INT AUTO_INCREMENT PRIMARY KEY,
    centro_salud_id INT NOT NULL,
    lote_id INT NOT NULL,
    tipo_movimiento VARCHAR(25) NOT NULL COMMENT 'ENTRADA_LOTE, DISPENSACION_FEFO, AJUSTE_MERMA',
    cantidad INT NOT NULL COMMENT 'Cantidad de unidades movidas',
    saldo_resultante INT NOT NULL COMMENT 'Saldo del lote tras el movimiento',
    despacho_id INT NULL COMMENT 'FK a despachos si es una dispensación',
    usuario_id INT NOT NULL COMMENT 'Operador que realizó la transacción',
    motivo_referencia VARCHAR(255) NULL COMMENT 'Acta, proveedor, paciente o justificación',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mov_centro FOREIGN KEY (centro_salud_id) REFERENCES centros_salud(id),
    CONSTRAINT fk_mov_lote FOREIGN KEY (lote_id) REFERENCES lotes_inventario(id),
    CONSTRAINT fk_mov_despacho FOREIGN KEY (despacho_id) REFERENCES despachos(id) ON DELETE SET NULL,
    CONSTRAINT fk_mov_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
    CONSTRAINT chk_mov_cantidad CHECK (cantidad > 0),
    CONSTRAINT chk_mov_saldo CHECK (saldo_resultante >= 0),
    CONSTRAINT chk_mov_tipo CHECK (tipo_movimiento IN ('ENTRADA_LOTE', 'DISPENSACION_FEFO', 'AJUSTE_MERMA', 'REVERSO_CONTABLE')),
    INDEX idx_mov_centro_fecha (centro_salud_id, created_at DESC),
    INDEX idx_mov_lote (lote_id),
    INDEX idx_mov_despacho_tipo (despacho_id, tipo_movimiento)
) ENGINE=InnoDB;

-- ============================================================================
-- 6. AUDITORÍA FORENSE INMUTABLE (WORM) Y AUDITORÍA DELTA
-- ============================================================================

-- 6.1 Bitácora Forense General (Eventos de alto nivel)
CREATE TABLE logs_auditoria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NULL COMMENT 'Usuario que realizó la acción',
    accion VARCHAR(50) NOT NULL COMMENT 'Ej: CREAR_CENTRO, EDITAR_CENTRO, DESPACHO_FEFO, INICIALIZAR_SISTEMA',
    tabla_afectada VARCHAR(50) NOT NULL COMMENT 'Tabla modificada',
    registro_id INT NULL COMMENT 'ID del registro modificado',
    detalles_json JSON NULL COMMENT 'Valores anteriores y nuevos en JSON estructurado',
    ip_origen VARCHAR(45) NOT NULL COMMENT 'Dirección IP del cliente',
    user_agent VARCHAR(255) NULL COMMENT 'Navegador, cliente o consola',
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_logs_fecha (fecha_hora DESC),
    INDEX idx_logs_accion (accion),
    INDEX idx_logs_tabla_registro (tabla_afectada, registro_id),
    INDEX idx_logs_ip (ip_origen),
    INDEX idx_logs_usr_id (usuario_id, id DESC),
    CONSTRAINT fk_logs_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;

-- 6.2 Auditoría Forense Delta Celda por Celda (Control granular de cambios directos)
CREATE TABLE logs_cambios_campos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tabla_nombre VARCHAR(60) NOT NULL,
    registro_id INT NOT NULL,
    campo_modificado VARCHAR(60) NOT NULL,
    valor_anterior TEXT NULL,
    valor_nuevo TEXT NULL,
    usuario_app_id INT NULL COMMENT 'ID del usuario autenticado en app si está disponible',
    db_user VARCHAR(80) NOT NULL COMMENT 'Usuario del RDBMS (CURRENT_USER())',
    connection_id BIGINT NOT NULL COMMENT 'Identificador de conexión (CONNECTION_ID())',
    ip_origen VARCHAR(45) NOT NULL COMMENT 'IP del cliente web o CONSOLA_DIRECTA',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_delta_tabla_reg (tabla_nombre, registro_id),
    INDEX idx_delta_created (created_at DESC),
    INDEX idx_lcc_campo (campo_modificado),
    INDEX idx_lcc_usr (usuario_app_id),
    INDEX idx_lcc_ip (ip_origen)
) ENGINE=InnoDB;


-- ############################################################################
-- ORIGEN: docker/mysql/02_routines.sql
-- ############################################################################

-- ============================================================================
-- SISTEMA INTEGRADO DE CONTROL DE MEDICAMENTOS (SICM) - AMBULATORIOS MUNICIPALES
-- Archivo: docker/mysql/02_routines.sql
-- Módulo: Funciones Determinísticas y Procedimientos Almacenados Transaccionales
-- ============================================================================

USE control_medicamentos_red;

-- ============================================================================
-- 7. FUNCIONES DETERMINÍSTICAS DEL SISTEMA
-- ============================================================================

DELIMITER $$

-- 7.1 Evaluación Dinámica de Caducidad de Lotes (Priorización FEFO)
DROP FUNCTION IF EXISTS fn_evaluar_caducidad_lote$$
CREATE FUNCTION fn_evaluar_caducidad_lote(p_fecha_vencimiento DATE)
RETURNS VARCHAR(20)
NOT DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_dias_alerta INT DEFAULT 30;

    SELECT COALESCE(MAX(dias_alerta_fefo), 30)
    INTO v_dias_alerta
    FROM configuracion_institucional
    WHERE id = 1;

    IF v_dias_alerta < 1 THEN
        SET v_dias_alerta = 30;
    END IF;

    IF p_fecha_vencimiento IS NULL THEN
        RETURN 'DESCONOCIDO';
    ELSEIF p_fecha_vencimiento < CURDATE() THEN
        RETURN 'VENCIDO';
    ELSEIF p_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL v_dias_alerta DAY) THEN
        RETURN 'CRITICO_FEFO';
    ELSEIF p_fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL GREATEST(v_dias_alerta * 2, 90) DAY) THEN
        RETURN 'PROXIMO';
    ELSE
        RETURN 'OPTIMO';
    END IF;
END$$

-- 7.2 Evaluación Determinística de Nivel de Stock
DROP FUNCTION IF EXISTS fn_evaluar_nivel_stock$$
CREATE FUNCTION fn_evaluar_nivel_stock(p_cantidad INT, p_stock_minimo INT)
RETURNS VARCHAR(20)
DETERMINISTIC
BEGIN
    IF p_cantidad IS NULL OR p_cantidad <= 0 THEN
        RETURN 'AGOTADO';
    ELSEIF p_cantidad <= COALESCE(p_stock_minimo, 10) THEN
        RETURN 'CRITICO';
    ELSEIF p_cantidad <= (COALESCE(p_stock_minimo, 10) * 2) THEN
        RETURN 'BAJO';
    ELSE
        RETURN 'ADECUADO';
    END IF;
END$$

DELIMITER ;


-- ============================================================================
-- 9. PROCEDIMIENTOS ALMACENADOS (TRANSACCIONES ACID CON FOR UPDATE)
-- ============================================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS sp_procesar_despacho_fefo$$
CREATE PROCEDURE sp_procesar_despacho_fefo (
    IN  p_tratamiento_id INT,
    IN  p_centro_salud_id INT,
    IN  p_usuario_id INT,
    IN  p_lote_id INT,
    IN  p_cantidad INT,
    IN  p_periodo_mes_anio VARCHAR(7),
    IN  p_observaciones VARCHAR(255),
    OUT p_despacho_id INT,
    OUT p_codigo_resultado VARCHAR(30),
    OUT p_mensaje VARCHAR(255)
)
proc_label: BEGIN
    DECLARE v_stock_disponible INT DEFAULT NULL;
    DECLARE v_stock_restante INT DEFAULT 0;
    DECLARE v_medicamento_id INT;
    DECLARE v_stock_minimo INT DEFAULT 20;
    DECLARE v_dosis_autorizada INT;

    -- Manejo centralizado de excepciones con Rollback atómico y propagación de causa
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1 
            @sqlstate = RETURNED_SQLSTATE, 
            @errno = MYSQL_ERRNO, 
            @text = MESSAGE_TEXT;
        ROLLBACK;
        SET p_codigo_resultado = 'ERROR';
        SET p_mensaje = COALESCE(@text, 'Falla de integridad transaccional al procesar despacho FEFO');
        RESIGNAL;
    END;

    -- Validación inicial de argumentos
    IF p_cantidad <= 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Cantidad Inválida: La cantidad a despachar debe ser un entero estrictamente positivo (> 0).';
    END IF;

    IF p_periodo_mes_anio IS NULL OR p_periodo_mes_anio NOT REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Periodo Inválido: El formato del periodo mensual debe ser AAAA-MM (ej: 2026-11).';
    END IF;

    -- Validación de Prescripción y Control de Sobredosis
    SELECT dosis_mensual INTO v_dosis_autorizada 
    FROM tratamientos_autorizados 
    WHERE id = p_tratamiento_id;

    IF v_dosis_autorizada IS NULL THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Tratamiento Inexistente: No se localizó el récipe médico.';
    END IF;

    IF p_cantidad > v_dosis_autorizada THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Violación de Prescripción: La cantidad excede la dosis mensual autorizada en el récipe.';
    END IF;

    -- Inicio de Transacción ACID Estricta
    START TRANSACTION;

    -- 1. Bloqueo pesimista del lote (SELECT ... FOR UPDATE) para evitar condiciones de carrera concurrentes
    SELECT cantidad_actual, medicamento_id
    INTO v_stock_disponible, v_medicamento_id
    FROM lotes_inventario
    WHERE id = p_lote_id
    FOR UPDATE;

    IF v_stock_disponible IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Lote Inexistente: El lote de inventario especificado no existe.';
    END IF;

    IF v_stock_disponible < p_cantidad THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Stock Insuficiente: La cantidad requerida supera el inventario disponible en el lote.';
    END IF;

    -- 2. Inserción de cabecera de despacho (Triggers validarán vigencia de récipe y candado de doble retiro mensual)
    INSERT INTO despachos (
        tratamiento_id, 
        centro_salud_id, 
        usuario_id, 
        fecha_hora, 
        periodo_mes_anio, 
        observaciones
    ) VALUES (
        p_tratamiento_id, 
        p_centro_salud_id, 
        p_usuario_id, 
        NOW(), 
        p_periodo_mes_anio, 
        p_observaciones
    );

    SET p_despacho_id = LAST_INSERT_ID();

    -- 3. Inserción de detalle (Trigger validará pertenencia de ambulatorio, medicina correcta, inocuidad y stock)
    INSERT INTO despacho_detalles (
        despacho_id, 
        lote_id, 
        cantidad_entregada
    ) VALUES (
        p_despacho_id, 
        p_lote_id, 
        p_cantidad
    );

    -- 4. Cálculo de existencias remanentes (el descuento físico atómico lo ejecuta trg_despacho_detalles_descontar_stock)
    SET v_stock_restante = v_stock_disponible - p_cantidad;

    -- 5. Registro obligatorio en bitácora de auditoría forense WORM
    INSERT INTO logs_auditoria (
        usuario_id, 
        accion, 
        tabla_afectada, 
        registro_id, 
        detalles_json, 
        ip_origen, 
        user_agent, 
        fecha_hora
    ) VALUES (
        p_usuario_id, 
        'DESPACHO_FEFO', 
        'despachos', 
        p_despacho_id, 
        JSON_OBJECT(
            'despacho_id', p_despacho_id,
            'tratamiento_id', p_tratamiento_id,
            'centro_salud_id', p_centro_salud_id,
            'lote_id', p_lote_id,
            'cantidad_entregada', p_cantidad,
            'stock_anterior', v_stock_disponible,
            'stock_remanente', v_stock_restante,
            'periodo', p_periodo_mes_anio
        ), 
        COALESCE(@app_client_ip, 'CONSOLA_DIRECTA'), 
        'StoredProcedure/sp_procesar_despacho_fefo', 
        NOW()
    );

    -- 6. Disparo de Alerta Automática de Nivel de Stock si cruza el umbral mínimo
    SELECT stock_minimo_sugerido INTO v_stock_minimo
    FROM medicamentos WHERE id = v_medicamento_id;

    IF v_stock_restante <= COALESCE(v_stock_minimo, 20) THEN
        INSERT INTO notificaciones_sistema (
            usuario_id, 
            centro_salud_id, 
            tipo, 
            titulo, 
            mensaje, 
            leida, 
            created_at
        ) VALUES (
            p_usuario_id, 
            p_centro_salud_id, 
            'STOCK_MINIMO', 
            'Alerta de Stock Crítico por Despacho FEFO', 
            CONCAT('El lote ID #', p_lote_id, ' ha alcanzado nivel crítico de inventario con apenas ', v_stock_restante, ' unidades disponibles.'), 
            0, 
            NOW()
        );
    END IF;

    COMMIT;

    SET p_codigo_resultado = 'EXITO';
    SET p_mensaje = 'Despacho FEFO procesado satisfactoriamente con trazabilidad atómica.';
END proc_label$$

-- 9.2 Registro de Auditoría Delta y Detección de Alteraciones Directas ('El Hueco')
DROP PROCEDURE IF EXISTS sp_registrar_cambio_campo$$
CREATE PROCEDURE sp_registrar_cambio_campo(
    IN p_tabla VARCHAR(60),
    IN p_registro_id INT,
    IN p_campo VARCHAR(60),
    IN p_valor_anterior TEXT,
    IN p_valor_nuevo TEXT
)
BEGIN
    DECLARE v_ip VARCHAR(45);
    DECLARE v_ua VARCHAR(255);
    SET v_ip = COALESCE(@app_client_ip, 'CONSOLA_DIRECTA');
    SET v_ua = COALESCE(@app_user_agent, 'RDBMS / CLI');

    -- Registro celda por celda en logs_cambios_campos
    INSERT INTO logs_cambios_campos (
        tabla_nombre, registro_id, campo_modificado,
        valor_anterior, valor_nuevo,
        usuario_app_id, db_user, connection_id, ip_origen, created_at
    ) VALUES (
        p_tabla, p_registro_id, p_campo,
        p_valor_anterior, p_valor_nuevo,
        @app_user_id, CURRENT_USER(), CONNECTION_ID(), v_ip, NOW()
    );

    -- Detección de 'El Hueco' (Modificación directa en base de datos sin sesión web de la app)
    IF @app_user_id IS NULL THEN
        INSERT INTO logs_auditoria (
            usuario_id, accion, tabla_afectada, registro_id,
            detalles_json, ip_origen, user_agent, fecha_hora
        ) VALUES (
            NULL,
            'MODIFICACION_DIRECTA_BD',
            p_tabla,
            p_registro_id,
            JSON_OBJECT(
                'campo', p_campo,
                'valor_anterior', p_valor_anterior,
                'valor_nuevo', p_valor_nuevo,
                'db_user', CURRENT_USER(),
                'connection_id', CONNECTION_ID(),
                'alerta', 'Modificación directa en base de datos fuera de la aplicación web'
            ),
            v_ip,
            v_ua,
            NOW()
        );
    END IF;
END$$

DELIMITER ;


-- ############################################################################
-- ORIGEN: docker/mysql/03_triggers.sql
-- ############################################################################

-- ============================================================================
-- SISTEMA INTEGRADO DE CONTROL DE MEDICAMENTOS (SICM) - AMBULATORIOS MUNICIPALES
-- Archivo: docker/mysql/03_triggers.sql
-- Módulo: Triggers Centinela: Seguridad WORM, Integridad Sanitaria y Auditoría Delta
-- ============================================================================

USE control_medicamentos_red;

-- ============================================================================
-- 8. TRIGGERS CENTINELA: SEGURIDAD WORM, INTEGRIDAD SANITARIA Y AUDITORÍA DELTA
-- ============================================================================

DELIMITER $$

-- 8.1 Inmutabilidad WORM en logs_auditoria
DROP TRIGGER IF EXISTS trg_bloquear_update_logs$$
CREATE TRIGGER trg_bloquear_update_logs
BEFORE UPDATE ON logs_auditoria
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Forense Violada: La tabla logs_auditoria es estrictamente inmutable (WORM). No se permiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_logs$$
CREATE TRIGGER trg_bloquear_delete_logs
BEFORE DELETE ON logs_auditoria
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Forense Violada: La tabla logs_auditoria es estrictamente inmutable (WORM). No se permiten eliminaciones físicas.';
END$$

-- 8.2 Inmutabilidad WORM en logs_cambios_campos
DROP TRIGGER IF EXISTS trg_bloquear_update_delta$$
CREATE TRIGGER trg_bloquear_update_delta
BEFORE UPDATE ON logs_cambios_campos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Forense Violada: La tabla logs_cambios_campos es inmutable (WORM). No se permiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_delta$$
CREATE TRIGGER trg_bloquear_delete_delta
BEFORE DELETE ON logs_cambios_campos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Forense Violada: La tabla logs_cambios_campos es inmutable (WORM). No se permiten eliminaciones físicas.';
END$$

-- 8.3 Inmutabilidad WORM en despachos
DROP TRIGGER IF EXISTS trg_bloquear_update_despachos$$
CREATE TRIGGER trg_bloquear_update_despachos
BEFORE UPDATE ON despachos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Los registros de despachos son inmutables (WORM). Queda prohibida toda modificación.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_despachos$$
CREATE TRIGGER trg_bloquear_delete_despachos
BEFORE DELETE ON despachos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Los registros de despachos son inmutables (WORM). Queda prohibida su eliminación física.';
END$$

-- 8.4 Inmutabilidad WORM en despacho_detalles
DROP TRIGGER IF EXISTS trg_bloquear_update_despacho_detalles$$
CREATE TRIGGER trg_bloquear_update_despacho_detalles
BEFORE UPDATE ON despacho_detalles
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Las líneas de detalle de despacho son inmutables. No se admiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_despacho_detalles$$
CREATE TRIGGER trg_bloquear_delete_despacho_detalles
BEFORE DELETE ON despacho_detalles
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Las líneas de detalle de despacho son inmutables. No se admiten eliminaciones físicas.';
END$$

-- 8.4.1 Inmutabilidad WORM en movimientos_inventario (Kardex)
DROP TRIGGER IF EXISTS trg_bloquear_update_movimientos_inventario$$
CREATE TRIGGER trg_bloquear_update_movimientos_inventario
BEFORE UPDATE ON movimientos_inventario
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Los asientos de kardex e inventario son inmutables (WORM). Queda prohibida su modificación.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_movimientos_inventario$$
CREATE TRIGGER trg_bloquear_delete_movimientos_inventario
BEFORE DELETE ON movimientos_inventario
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Los asientos de kardex e inventario son inmutables (WORM). Queda prohibida su eliminación física.';
END$$

-- 8.5 Centinela de Cadena de Frío en Almacenamiento de Lotes
DROP TRIGGER IF EXISTS trg_lotes_cadena_frio_check$$
CREATE TRIGGER trg_lotes_cadena_frio_check
BEFORE INSERT ON lotes_inventario
FOR EACH ROW
BEGIN
    DECLARE v_req_frio TINYINT(1) DEFAULT 0;
    DECLARE v_med_activo TINYINT(1) DEFAULT NULL;
    DECLARE v_centro_activo TINYINT(1) DEFAULT NULL;
    DECLARE v_tiene_frio INT DEFAULT 0;

    SELECT requiere_cadena_frio, activo INTO v_req_frio, v_med_activo
    FROM medicamentos
    WHERE id = NEW.medicamento_id;

    IF v_med_activo IS NULL OR v_med_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El medicamento especificado no existe o se encuentra inactivo.';
    END IF;

    SELECT activo INTO v_centro_activo
    FROM centros_salud
    WHERE id = NEW.centro_salud_id;

    IF v_centro_activo IS NULL OR v_centro_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El ambulatorio destino no existe o se encuentra inactivo.';
    END IF;

    IF v_req_frio = 1 THEN
        SELECT COUNT(*) INTO v_tiene_frio
        FROM centro_recursos cr
        INNER JOIN recursos_operativos ro ON ro.id = cr.recurso_id
        WHERE cr.centro_salud_id = NEW.centro_salud_id
          AND ro.codigo = 'CADENA_FRIO'
          AND cr.operativo = 1;

        IF v_tiene_frio = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El ambulatorio destino no cuenta con equipo operativo de Cadena de Frío para almacenar este medicamento termolábil.';
        END IF;
    END IF;
END$$

-- 8.5.1 Centinela de Integridad Territorial e Inmutabilidad de Lotes con Historial
DROP TRIGGER IF EXISTS trg_lotes_inventario_before_update$$
CREATE TRIGGER trg_lotes_inventario_before_update
BEFORE UPDATE ON lotes_inventario
FOR EACH ROW
BEGIN
    DECLARE v_centro_act TINYINT(1) DEFAULT NULL;
    DECLARE v_med_act TINYINT(1) DEFAULT NULL;
    DECLARE v_req_frio TINYINT(1) DEFAULT 0;
    DECLARE v_tiene_frio INT DEFAULT 0;
    DECLARE v_tiene_historial INT DEFAULT 0;

    -- Bloquear mutación de centro o medicamento si el lote tiene despachos o movimientos
    IF (OLD.centro_salud_id <> NEW.centro_salud_id) OR (OLD.medicamento_id <> NEW.medicamento_id) THEN
        SELECT (
            (SELECT COUNT(*) FROM despacho_detalles WHERE lote_id = OLD.id) +
            (SELECT COUNT(*) FROM movimientos_inventario WHERE lote_id = OLD.id)
        ) INTO v_tiene_historial;

        IF v_tiene_historial > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Integridad territorial violada: lote con movimientos historicos no puede transferirse de centro o medicamento';
        END IF;
    END IF;

    -- Validar que el centro de salud destino esté activo
    SELECT activo INTO v_centro_act
    FROM centros_salud
    WHERE id = NEW.centro_salud_id;

    IF v_centro_act IS NULL OR v_centro_act = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El ambulatorio destino no existe o se encuentra inactivo.';
    END IF;

    -- Validar que el medicamento especificado esté activo
    SELECT activo, requiere_cadena_frio INTO v_med_act, v_req_frio
    FROM medicamentos
    WHERE id = NEW.medicamento_id;

    IF v_med_act IS NULL OR v_med_act = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El medicamento especificado no existe o se encuentra inactivo.';
    END IF;

    -- Validar soporte operativo de cadena de frío si el fármaco lo requiere
    IF v_req_frio = 1 THEN
        SELECT COUNT(*) INTO v_tiene_frio
        FROM centro_recursos cr
        INNER JOIN recursos_operativos ro ON ro.id = cr.recurso_id
        WHERE cr.centro_salud_id = NEW.centro_salud_id
          AND ro.codigo = 'CADENA_FRIO'
          AND cr.operativo = 1;

        IF v_tiene_frio = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El ambulatorio destino no cuenta con equipo operativo de Cadena de Frío para almacenar este medicamento termolábil.';
        END IF;
    END IF;
END$$

-- 8.5b Centinela de Unicidad y Coherencia Clínica de Récipes Activos
DROP TRIGGER IF EXISTS trg_tratamientos_no_duplicados_activos_ins$$
CREATE TRIGGER trg_tratamientos_no_duplicados_activos_ins
BEFORE INSERT ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    DECLARE v_existentes INT DEFAULT 0;
    IF NEW.activo = 1 THEN
        SELECT COUNT(*) INTO v_existentes
        FROM tratamientos_autorizados
        WHERE paciente_id = NEW.paciente_id
          AND medicamento_id = NEW.medicamento_id
          AND activo = 1
          AND fecha_vencimiento_recipe >= CURDATE();

        IF v_existentes > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Conflicto Clínico: El paciente ya posee un récipe activo y vigente para este mismo medicamento. Desactive o expire el anterior antes de emitir uno nuevo.';
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_tratamientos_no_duplicados_activos_upd$$
CREATE TRIGGER trg_tratamientos_no_duplicados_activos_upd
BEFORE UPDATE ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    DECLARE v_existentes INT DEFAULT 0;
    IF NEW.activo = 1 THEN
        SELECT COUNT(*) INTO v_existentes
        FROM tratamientos_autorizados
        WHERE paciente_id = NEW.paciente_id
          AND medicamento_id = NEW.medicamento_id
          AND activo = 1
          AND fecha_vencimiento_recipe >= CURDATE()
          AND id != NEW.id;

        IF v_existentes > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Conflicto Clínico: El paciente ya posee un récipe activo y vigente para este mismo medicamento. Desactive o expire el anterior antes de emitir uno nuevo.';
        END IF;
    END IF;
END$$

-- 8.5c Centinela de Integridad Clínica en Tratamientos Autorizados
DROP TRIGGER IF EXISTS trg_tratamientos_before_update$$
CREATE TRIGGER trg_tratamientos_before_update
BEFORE UPDATE ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    DECLARE v_despachos_count INT DEFAULT 0;

    -- Bloquear reasignación de paciente o medicamento si el tratamiento tiene despachos históricos
    IF (OLD.paciente_id <> NEW.paciente_id) OR (OLD.medicamento_id <> NEW.medicamento_id) THEN
        SELECT COUNT(*) INTO v_despachos_count
        FROM despachos
        WHERE tratamiento_id = OLD.id;

        IF v_despachos_count > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Integridad clinica violada: tratamiento con despachos historicos no puede reasignar paciente o medicamento';
        END IF;
    END IF;
END$$

-- 8.6 Centinela de Vigencia de Récipe y Cadena de Frío en Despachos
DROP TRIGGER IF EXISTS trg_despachos_vigencia_recipe$$
CREATE TRIGGER trg_despachos_vigencia_recipe
BEFORE INSERT ON despachos
FOR EACH ROW
BEGIN
    DECLARE v_activo TINYINT(1);
    DECLARE v_vencimiento DATE;
    DECLARE v_req_frio TINYINT(1) DEFAULT 0;
    DECLARE v_med_activo TINYINT(1) DEFAULT NULL;
    DECLARE v_centro_activo TINYINT(1) DEFAULT NULL;
    DECLARE v_tiene_frio INT DEFAULT 0;

    SELECT ta.activo, ta.fecha_vencimiento_recipe, m.requiere_cadena_frio, m.activo
    INTO v_activo, v_vencimiento, v_req_frio, v_med_activo
    FROM tratamientos_autorizados ta
    INNER JOIN medicamentos m ON m.id = ta.medicamento_id
    WHERE ta.id = NEW.tratamiento_id;

    IF v_activo IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Incoherencia Prescriptiva: El tratamiento autorizado especificado no existe.';
    ELSEIF v_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Prescripción Inactiva: El récipe médico autorizado se encuentra suspendido o inactivo.';
    ELSEIF v_vencimiento < CURDATE() THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Prescripción Caducada: El récipe médico presentado ha superado su fecha de vigencia y no puede recibir nuevos suministros.';
    ELSEIF v_med_activo IS NULL OR v_med_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: El medicamento prescrito no se encuentra activo en el vademécum.';
    END IF;

    SELECT activo INTO v_centro_activo
    FROM centros_salud
    WHERE id = NEW.centro_salud_id;

    IF v_centro_activo IS NULL OR v_centro_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: El ambulatorio de despacho no existe o se encuentra inactivo.';
    END IF;

    -- Validación Sanitaria de Cadena de Frío en Despacho
    IF v_req_frio = 1 THEN
        SELECT COUNT(*) INTO v_tiene_frio
        FROM centro_recursos cr
        INNER JOIN recursos_operativos ro ON ro.id = cr.recurso_id
        WHERE cr.centro_salud_id = NEW.centro_salud_id
          AND ro.codigo = 'CADENA_FRIO'
          AND cr.operativo = 1;

        IF v_tiene_frio = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Alerta Sanitaria: El ambulatorio no cuenta con refrigeración operativa para dispensar este fármaco.';
        END IF;
    END IF;
END$$

-- 8.6b Centinela de Doble Retiro Mensual compatible con Reversos Contables WORM
DROP TRIGGER IF EXISTS trg_despachos_bloqueo_doble_retiro$$
CREATE TRIGGER trg_despachos_bloqueo_doble_retiro
BEFORE INSERT ON despachos
FOR EACH ROW
BEGIN
    DECLARE v_retiros_activos INT DEFAULT 0;
    SELECT COUNT(*) INTO v_retiros_activos
    FROM despachos d
    WHERE d.tratamiento_id = NEW.tratamiento_id
      AND d.periodo_mes_anio = NEW.periodo_mes_anio
      AND NOT EXISTS (
          SELECT 1 FROM movimientos_inventario m
          WHERE m.despacho_id = d.id
            AND m.tipo_movimiento = 'REVERSO_CONTABLE'
      );
    IF v_retiros_activos > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Doble retiro mensual bloqueado (uk_retiro_mensual): El paciente ya retiró su dotación vigente para este tratamiento en el periodo actual.';
    END IF;
END$$

-- 8.7 Centinela de Coherencia Territorial, Farmacológica, Inocuidad y Sobredosis en Detalle de Despacho
DROP TRIGGER IF EXISTS trg_despacho_detalles_coherencia$$
CREATE TRIGGER trg_despacho_detalles_coherencia
BEFORE INSERT ON despacho_detalles
FOR EACH ROW
BEGIN
    DECLARE v_centro_despacho INT;
    DECLARE v_tratamiento_id INT;
    DECLARE v_med_recipe INT;
    DECLARE v_dosis_autorizada INT;
    DECLARE v_centro_lote INT;
    DECLARE v_med_lote INT;
    DECLARE v_vencimiento_lote DATE;
    DECLARE v_stock_lote INT;

    SELECT centro_salud_id, tratamiento_id
    INTO v_centro_despacho, v_tratamiento_id
    FROM despachos
    WHERE id = NEW.despacho_id;

    SELECT medicamento_id, dosis_mensual
    INTO v_med_recipe, v_dosis_autorizada
    FROM tratamientos_autorizados
    WHERE id = v_tratamiento_id;

    SELECT centro_salud_id, medicamento_id, fecha_vencimiento, cantidad_actual
    INTO v_centro_lote, v_med_lote, v_vencimiento_lote, v_stock_lote
    FROM lotes_inventario
    WHERE id = NEW.lote_id;

    -- 1. Coherencia territorial: El lote debe pertenecer al ambulatorio del despacho
    IF v_centro_lote <> v_centro_despacho THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Incoherencia Territorial: El lote seleccionado no pertenece al ambulatorio donde se realiza el despacho.';
    END IF;

    -- 2. Coherencia farmacológica: El lote debe corresponder al principio activo recetado
    IF v_med_lote <> v_med_recipe THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Incoherencia Farmacológica: El medicamento del lote no coincide con el récipe autorizado.';
    END IF;

    -- 3. Inocuidad: No se puede despachar medicamento vencido
    IF v_vencimiento_lote < CURDATE() THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Inocuidad: El lote seleccionado se encuentra vencido y no puede ser dispensado.';
    END IF;

    -- 4. Control de Sobredespacho / Sobredosis: La cantidad no puede exceder la dosis autorizada en el récipe
    IF v_dosis_autorizada IS NOT NULL AND NEW.cantidad_entregada > v_dosis_autorizada THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Prescripción: La cantidad excede la dosis mensual autorizada en el récipe.';
    END IF;

    -- 5. Control de Disponibilidad: El lote debe poseer saldo suficiente
    IF v_stock_lote IS NOT NULL AND v_stock_lote < NEW.cantidad_entregada THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Stock Insuficiente: La cantidad requerida supera el inventario disponible en el lote.';
    END IF;
END$$

-- 8.8 Descuento Atómico y Único de Stock por Detalle de Despacho y Asiento de Salida en Kardex
DROP TRIGGER IF EXISTS trg_despacho_detalles_descontar_stock$$
CREATE TRIGGER trg_despacho_detalles_descontar_stock
AFTER INSERT ON despacho_detalles
FOR EACH ROW
BEGIN
    DECLARE v_centro_id INT;
    DECLARE v_usuario_id INT;
    DECLARE v_tratamiento_id INT;
    DECLARE v_saldo_res INT;
    DECLARE v_paciente_nom VARCHAR(120);
    DECLARE v_paciente_ced VARCHAR(20);
    DECLARE v_ref VARCHAR(255);

    -- 1. Descuento físico de existencias
    UPDATE lotes_inventario
    SET cantidad_actual = cantidad_actual - NEW.cantidad_entregada
    WHERE id = NEW.lote_id;

    -- 2. Obtención de saldo resultante
    SELECT cantidad_actual INTO v_saldo_res
    FROM lotes_inventario WHERE id = NEW.lote_id;

    -- 3. Obtención de metadatos del despacho y paciente
    SELECT d.centro_salud_id, d.usuario_id, d.tratamiento_id, p.nombre_completo, p.cedula
    INTO v_centro_id, v_usuario_id, v_tratamiento_id, v_paciente_nom, v_paciente_ced
    FROM despachos d
    JOIN tratamientos_autorizados t ON d.tratamiento_id = t.id
    JOIN pacientes p ON t.paciente_id = p.id
    WHERE d.id = NEW.despacho_id;

    SET v_ref = CONCAT('Dispensación Tratamiento #', v_tratamiento_id, ' - Paciente: ', COALESCE(v_paciente_ced, ''), ' ', COALESCE(v_paciente_nom, ''));

    -- 4. Registro inmutable en Kardex (movimientos_inventario)
    INSERT INTO movimientos_inventario (
        centro_salud_id,
        lote_id,
        tipo_movimiento,
        cantidad,
        saldo_resultante,
        despacho_id,
        usuario_id,
        motivo_referencia,
        created_at
    ) VALUES (
        v_centro_id,
        NEW.lote_id,
        'DISPENSACION_FEFO',
        NEW.cantidad_entregada,
        v_saldo_res,
        NEW.despacho_id,
        v_usuario_id,
        LEFT(v_ref, 255),
        NOW()
    );
END$$

-- 8.9 Sincronización Automática 1FN de Teléfono de Ambulatorio (Cero IDs quemados)
DROP TRIGGER IF EXISTS trg_centros_salud_sync_telefono$$
CREATE TRIGGER trg_centros_salud_sync_telefono
AFTER INSERT ON centros_salud
FOR EACH ROW
BEGIN
    DECLARE v_tipo_id INT;

    IF NEW.telefono_principal IS NOT NULL AND TRIM(NEW.telefono_principal) <> '' THEN
        SELECT id INTO v_tipo_id 
        FROM tipos_contacto 
        WHERE codigo IN ('TEL_FIJO', 'TEL_MOVIL') 
        ORDER BY id ASC 
        LIMIT 1;

        IF v_tipo_id IS NOT NULL THEN
            INSERT INTO telefonos_centro_salud (centro_salud_id, tipo_contacto_id, numero, es_principal, observaciones)
            VALUES (NEW.id, v_tipo_id, TRIM(NEW.telefono_principal), 1, 'Teléfono Principal de Contacto');
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_centros_salud_sync_telefono_update$$
CREATE TRIGGER trg_centros_salud_sync_telefono_update
AFTER UPDATE ON centros_salud
FOR EACH ROW
BEGIN
    DECLARE v_tipo_id INT;
    DECLARE v_tel_id INT;

    -- Solo sincronizar si el teléfono principal fue modificado
    IF NOT (OLD.telefono_principal <=> NEW.telefono_principal) THEN
        IF NEW.telefono_principal IS NOT NULL AND TRIM(NEW.telefono_principal) <> '' THEN
            SELECT id INTO v_tel_id
            FROM telefonos_centro_salud
            WHERE centro_salud_id = NEW.id AND es_principal = 1
            LIMIT 1;

            IF v_tel_id IS NOT NULL THEN
                UPDATE telefonos_centro_salud
                SET numero = TRIM(NEW.telefono_principal)
                WHERE id = v_tel_id;
            ELSE
                SELECT id INTO v_tipo_id 
                FROM tipos_contacto 
                WHERE codigo IN ('TEL_FIJO', 'TEL_MOVIL') 
                ORDER BY id ASC 
                LIMIT 1;

                IF v_tipo_id IS NOT NULL THEN
                    INSERT INTO telefonos_centro_salud (centro_salud_id, tipo_contacto_id, numero, es_principal, observaciones)
                    VALUES (NEW.id, v_tipo_id, TRIM(NEW.telefono_principal), 1, 'Teléfono Principal de Contacto');
                END IF;
            END IF;
        ELSE
            DELETE FROM telefonos_centro_salud 
            WHERE centro_salud_id = NEW.id AND es_principal = 1;
        END IF;
    END IF;
END$$

-- 8.10 Protección de Roles Nativos del Sistema (Seguridad RBAC)
DROP TRIGGER IF EXISTS trg_proteger_roles_sistema$$
CREATE TRIGGER trg_proteger_roles_sistema
BEFORE DELETE ON roles
FOR EACH ROW
BEGIN
    IF OLD.es_personalizado = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Seguridad RBAC: No se permite eliminar roles nativos del sistema.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_proteger_roles_sistema_update$$
CREATE TRIGGER trg_proteger_roles_sistema_update
BEFORE UPDATE ON roles
FOR EACH ROW
BEGIN
    IF OLD.es_personalizado = 0 AND NEW.es_personalizado <> 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Seguridad RBAC: No se permite alterar la condición de rol nativo del sistema.';
    END IF;
END$$

-- 8.11 Auditoría Delta Celda por Celda en Catálogo de Medicamentos
DROP TRIGGER IF EXISTS trg_medicamentos_audit_delta$$
CREATE TRIGGER trg_medicamentos_audit_delta
AFTER UPDATE ON medicamentos
FOR EACH ROW
BEGIN
    IF NOT (OLD.nombre_generico <=> NEW.nombre_generico) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'nombre_generico', OLD.nombre_generico, NEW.nombre_generico);
    END IF;

    IF NOT (OLD.concentracion <=> NEW.concentracion) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'concentracion', OLD.concentracion, NEW.concentracion);
    END IF;

    IF NOT (OLD.forma_farmaceutica_id <=> NEW.forma_farmaceutica_id) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'forma_farmaceutica_id', CAST(OLD.forma_farmaceutica_id AS CHAR), CAST(NEW.forma_farmaceutica_id AS CHAR));
    END IF;

    IF NOT (OLD.requiere_cadena_frio <=> NEW.requiere_cadena_frio) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'requiere_cadena_frio', CAST(OLD.requiere_cadena_frio AS CHAR), CAST(NEW.requiere_cadena_frio AS CHAR));
    END IF;

    IF NOT (OLD.stock_minimo_sugerido <=> NEW.stock_minimo_sugerido) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'stock_minimo_sugerido', CAST(OLD.stock_minimo_sugerido AS CHAR), CAST(NEW.stock_minimo_sugerido AS CHAR));
    END IF;

    IF NOT (OLD.activo <=> NEW.activo) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'activo', CAST(OLD.activo AS CHAR), CAST(NEW.activo AS CHAR));
    END IF;
END$$

-- 8.12 Auditoría Delta Celda por Celda en Centros de Salud
DROP TRIGGER IF EXISTS trg_centros_salud_audit_delta$$
CREATE TRIGGER trg_centros_salud_audit_delta
AFTER UPDATE ON centros_salud
FOR EACH ROW
BEGIN
    IF NOT (OLD.codigo_sicm <=> NEW.codigo_sicm) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'codigo_sicm', OLD.codigo_sicm, NEW.codigo_sicm);
    END IF;

    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'nombre', OLD.nombre, NEW.nombre);
    END IF;

    IF NOT (OLD.tipo_centro_id <=> NEW.tipo_centro_id) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'tipo_centro_id', CAST(OLD.tipo_centro_id AS CHAR), CAST(NEW.tipo_centro_id AS CHAR));
    END IF;

    IF NOT (OLD.medico_director <=> NEW.medico_director) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'medico_director', OLD.medico_director, NEW.medico_director);
    END IF;

    IF NOT (OLD.horario_atencion <=> NEW.horario_atencion) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'horario_atencion', OLD.horario_atencion, NEW.horario_atencion);
    END IF;

    IF NOT (OLD.direccion <=> NEW.direccion) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'direccion', OLD.direccion, NEW.direccion);
    END IF;

    IF NOT (OLD.telefono_principal <=> NEW.telefono_principal) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'telefono_principal', OLD.telefono_principal, NEW.telefono_principal);
    END IF;

    IF NOT (OLD.activo <=> NEW.activo) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'activo', CAST(OLD.activo AS CHAR), CAST(NEW.activo AS CHAR));
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_pacientes_audit_delta$$
CREATE TRIGGER trg_pacientes_audit_delta
AFTER UPDATE ON pacientes
FOR EACH ROW
BEGIN
    IF NOT (OLD.tipo_documento_id <=> NEW.tipo_documento_id) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'tipo_documento_id', CAST(OLD.tipo_documento_id AS CHAR), CAST(NEW.tipo_documento_id AS CHAR));
    END IF;

    IF NOT (OLD.cedula <=> NEW.cedula) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'cedula', OLD.cedula, NEW.cedula);
    END IF;

    IF NOT (OLD.nombre_completo <=> NEW.nombre_completo) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'nombre_completo', OLD.nombre_completo, NEW.nombre_completo);
    END IF;

    IF NOT (OLD.fecha_nacimiento <=> NEW.fecha_nacimiento) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'fecha_nacimiento', CAST(OLD.fecha_nacimiento AS CHAR), CAST(NEW.fecha_nacimiento AS CHAR));
    END IF;

    IF NOT (OLD.direccion_residencia <=> NEW.direccion_residencia) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'direccion_residencia', OLD.direccion_residencia, NEW.direccion_residencia);
    END IF;
END$$

-- 8.14 Auditoría Delta Celda por Celda en Lotes de Inventario
DROP TRIGGER IF EXISTS trg_lotes_audit_delta$$
CREATE TRIGGER trg_lotes_audit_delta
AFTER UPDATE ON lotes_inventario
FOR EACH ROW
BEGIN
    IF NOT (OLD.centro_salud_id <=> NEW.centro_salud_id) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'centro_salud_id', CAST(OLD.centro_salud_id AS CHAR), CAST(NEW.centro_salud_id AS CHAR));
    END IF;

    IF NOT (OLD.medicamento_id <=> NEW.medicamento_id) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'medicamento_id', CAST(OLD.medicamento_id AS CHAR), CAST(NEW.medicamento_id AS CHAR));
    END IF;

    IF NOT (OLD.numero_lote <=> NEW.numero_lote) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'numero_lote', OLD.numero_lote, NEW.numero_lote);
    END IF;

    IF NOT (OLD.fecha_vencimiento <=> NEW.fecha_vencimiento) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'fecha_vencimiento', CAST(OLD.fecha_vencimiento AS CHAR), CAST(NEW.fecha_vencimiento AS CHAR));
    END IF;

    IF NOT (OLD.cantidad_actual <=> NEW.cantidad_actual) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'cantidad_actual', CAST(OLD.cantidad_actual AS CHAR), CAST(NEW.cantidad_actual AS CHAR));
    END IF;

    IF NOT (OLD.laboratorio_proveedor <=> NEW.laboratorio_proveedor) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'laboratorio_proveedor', OLD.laboratorio_proveedor, NEW.laboratorio_proveedor);
    END IF;
END$$


-- 8.15 Auditoría Delta Celda por Celda en Tratamientos Autorizados
DROP TRIGGER IF EXISTS trg_tratamientos_audit_delta$$
CREATE TRIGGER trg_tratamientos_audit_delta
AFTER UPDATE ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    IF NOT (OLD.paciente_id <=> NEW.paciente_id) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'paciente_id', CAST(OLD.paciente_id AS CHAR), CAST(NEW.paciente_id AS CHAR));
    END IF;

    IF NOT (OLD.medicamento_id <=> NEW.medicamento_id) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'medicamento_id', CAST(OLD.medicamento_id AS CHAR), CAST(NEW.medicamento_id AS CHAR));
    END IF;

    IF NOT (OLD.patologia_id <=> NEW.patologia_id) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'patologia_id', CAST(OLD.patologia_id AS CHAR), CAST(NEW.patologia_id AS CHAR));
    END IF;

    IF NOT (OLD.medico_id <=> NEW.medico_id) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'medico_id', CAST(OLD.medico_id AS CHAR), CAST(NEW.medico_id AS CHAR));
    END IF;

    IF NOT (OLD.dosis_mensual <=> NEW.dosis_mensual) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'dosis_mensual', CAST(OLD.dosis_mensual AS CHAR), CAST(NEW.dosis_mensual AS CHAR));
    END IF;

    IF NOT (OLD.fecha_emision_recipe <=> NEW.fecha_emision_recipe) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'fecha_emision_recipe', CAST(OLD.fecha_emision_recipe AS CHAR), CAST(NEW.fecha_emision_recipe AS CHAR));
    END IF;

    IF NOT (OLD.fecha_vencimiento_recipe <=> NEW.fecha_vencimiento_recipe) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'fecha_vencimiento_recipe', CAST(OLD.fecha_vencimiento_recipe AS CHAR), CAST(NEW.fecha_vencimiento_recipe AS CHAR));
    END IF;

    IF NOT (OLD.medico_prescriptor <=> NEW.medico_prescriptor) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'medico_prescriptor', OLD.medico_prescriptor, NEW.medico_prescriptor);
    END IF;

    IF NOT (OLD.activo <=> NEW.activo) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'activo', CAST(OLD.activo AS CHAR), CAST(NEW.activo AS CHAR));
    END IF;
END$$

-- 8.16 Centinela Anti-Lockout en Cuentas Administrativas (Protección de Superadministrador)
DROP TRIGGER IF EXISTS trg_usuarios_anti_lockout_update$$
CREATE TRIGGER trg_usuarios_anti_lockout_update
BEFORE UPDATE ON usuarios
FOR EACH ROW
BEGIN
    DECLARE v_admins_activos INT DEFAULT 0;

    -- Si se intenta desactivar, suspender o degradar a un Administrador que estaba activo
    IF OLD.rol_id = 1 AND OLD.activo = 1 AND OLD.estado_cuenta = 'ACTIVO' THEN
        IF NEW.activo = 0 OR NEW.estado_cuenta = 'SUSPENDIDO' OR NEW.rol_id <> 1 THEN
            SELECT COUNT(*) INTO v_admins_activos
            FROM usuarios
            WHERE rol_id = 1 AND activo = 1 AND estado_cuenta = 'ACTIVO' AND id <> OLD.id;

            IF v_admins_activos = 0 THEN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Integridad de Seguridad Violada: No es posible desactivar, suspender ni degradar al único Administrador activo del sistema.';
            END IF;
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_usuarios_anti_lockout_delete$$
DROP TRIGGER IF EXISTS trg_usuarios_before_delete$$
CREATE TRIGGER trg_usuarios_before_delete
BEFORE DELETE ON usuarios
FOR EACH ROW
BEGIN
    DECLARE v_admins_activos INT DEFAULT 0;
    DECLARE v_user_historial INT DEFAULT 0;

    -- 1. Anti-lockout: No es posible eliminar al único Administrador activo del sistema
    IF OLD.rol_id = 1 AND OLD.activo = 1 AND OLD.estado_cuenta = 'ACTIVO' THEN
        SELECT COUNT(*) INTO v_admins_activos
        FROM usuarios
        WHERE rol_id = 1 AND activo = 1 AND estado_cuenta = 'ACTIVO' AND id <> OLD.id;

        IF v_admins_activos = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Integridad de Seguridad Violada: No es posible eliminar al único Administrador activo del sistema.';
        END IF;
    END IF;

    -- 2. Trazabilidad: Bloquear eliminación física si el usuario posee registros en logs_auditoria o despachos
    SELECT (
        (SELECT COUNT(*) FROM logs_auditoria WHERE usuario_id = OLD.id) +
        (SELECT COUNT(*) FROM despachos WHERE usuario_id = OLD.id)
    ) INTO v_user_historial;

    IF v_user_historial > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Forense Violada: El usuario posee actividad forense o despachos firmados y no puede eliminarse físicamente (utilice soft-delete con activo = 0).';
    END IF;
END$$

-- 8.16.2 Validación Centinela de Datos Críticos y Estándar Sanitario en Usuarios
DROP TRIGGER IF EXISTS trg_usuarios_validar_datos_insert$$
CREATE TRIGGER trg_usuarios_validar_datos_insert
BEFORE INSERT ON usuarios
FOR EACH ROW
BEGIN
    -- Validar formato de cédula de identidad nacional (V- o E- seguido de 5 a 9 dígitos)
    IF NEW.cedula IS NOT NULL AND TRIM(NEW.cedula) <> '' AND NEW.cedula NOT REGEXP '^[VE]-[0-9]{5,9}$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Formato de cédula de identidad inválido (debe iniciar con V- o E- seguido de 5 a 9 dígitos).';
    END IF;

    -- Validar formato estricto de número telefónico nacional venezolano
    IF NEW.telefono IS NOT NULL AND TRIM(NEW.telefono) <> '' AND NEW.telefono NOT REGEXP '^0(2[0-9]{2}|4(12|14|16|24|26))-[0-9]{7}$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Formato de número telefónico no interoperable con telecomunicaciones nacionales (debe ser 04XX-XXXXXXX o 02XX-XXXXXXX).';
    END IF;

    -- Validar estado de cuenta admitido
    IF NEW.estado_cuenta NOT IN ('INVITADO', 'ACTIVO', 'SUSPENDIDO') THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Estado de cuenta inválido. Valores admitidos: INVITADO, ACTIVO, SUSPENDIDO.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_usuarios_validar_datos_update$$
CREATE TRIGGER trg_usuarios_validar_datos_update
BEFORE UPDATE ON usuarios
FOR EACH ROW
BEGIN
    -- Validar formato de cédula de identidad nacional
    IF NEW.cedula IS NOT NULL AND TRIM(NEW.cedula) <> '' AND NEW.cedula NOT REGEXP '^[VE]-[0-9]{5,9}$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Formato de cédula de identidad inválido (debe iniciar con V- o E- seguido de 5 a 9 dígitos).';
    END IF;

    -- Validar formato estricto de número telefónico nacional venezolano
    IF NEW.telefono IS NOT NULL AND TRIM(NEW.telefono) <> '' AND NEW.telefono NOT REGEXP '^0(2[0-9]{2}|4(12|14|16|24|26))-[0-9]{7}$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Formato de número telefónico no interoperable con telecomunicaciones nacionales (debe ser 04XX-XXXXXXX o 02XX-XXXXXXX).';
    END IF;

    -- Validar estado de cuenta admitido
    IF NEW.estado_cuenta NOT IN ('INVITADO', 'ACTIVO', 'SUSPENDIDO') THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Estado de cuenta inválido. Valores admitidos: INVITADO, ACTIVO, SUSPENDIDO.';
    END IF;
END$$

-- 8.17 Auditoría Delta Celda por Celda en Usuarios (Protección Criptográfica y RBAC)
DROP TRIGGER IF EXISTS trg_usuarios_audit_delta$$
CREATE TRIGGER trg_usuarios_audit_delta
AFTER UPDATE ON usuarios
FOR EACH ROW
BEGIN
    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'nombre', OLD.nombre, NEW.nombre);
    END IF;

    IF NOT (OLD.email <=> NEW.email) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'email', OLD.email, NEW.email);
    END IF;

    IF NOT (OLD.cedula <=> NEW.cedula) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'cedula', OLD.cedula, NEW.cedula);
    END IF;

    IF NOT (OLD.telefono <=> NEW.telefono) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'telefono', OLD.telefono, NEW.telefono);
    END IF;

    IF NOT (OLD.matricula_sacs <=> NEW.matricula_sacs) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'matricula_sacs', OLD.matricula_sacs, NEW.matricula_sacs);
    END IF;

    IF NOT (OLD.rol_id <=> NEW.rol_id) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'rol_id', CAST(OLD.rol_id AS CHAR), CAST(NEW.rol_id AS CHAR));
    END IF;

    IF NOT (OLD.centro_salud_id <=> NEW.centro_salud_id) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'centro_salud_id', CAST(OLD.centro_salud_id AS CHAR), CAST(NEW.centro_salud_id AS CHAR));
    END IF;

    IF NOT (OLD.activo <=> NEW.activo) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'activo', CAST(OLD.activo AS CHAR), CAST(NEW.activo AS CHAR));
    END IF;

    IF NOT (OLD.estado_cuenta <=> NEW.estado_cuenta) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'estado_cuenta', OLD.estado_cuenta, NEW.estado_cuenta);
    END IF;

    -- Auditoría segura de credenciales: registrar cambio sin exponer el hash sensible
    IF NOT (OLD.password_hash <=> NEW.password_hash) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'password_hash', '[REDACTED]', '[CREDENCIAL_ACTUALIZADA]');
    END IF;
END$$

-- ============================================================================
-- 8.18 Centinelas de Integridad Referencial y Bloqueo de Eliminación Física (CLI Tampering Protection)
-- ============================================================================

DROP TRIGGER IF EXISTS trg_lotes_inventario_before_delete$$
CREATE TRIGGER trg_lotes_inventario_before_delete
BEFORE DELETE ON lotes_inventario
FOR EACH ROW
BEGIN
    DECLARE v_mov_count INT DEFAULT 0;
    SELECT (
        (SELECT COUNT(*) FROM despacho_detalles WHERE lote_id = OLD.id) +
        (SELECT COUNT(*) FROM movimientos_inventario WHERE lote_id = OLD.id)
    ) INTO v_mov_count;

    IF v_mov_count > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: El lote posee despachos o movimientos de inventario históricos y no puede eliminarse físicamente.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_pacientes_before_delete$$
CREATE TRIGGER trg_pacientes_before_delete
BEFORE DELETE ON pacientes
FOR EACH ROW
BEGIN
    DECLARE v_historial_count INT DEFAULT 0;
    SELECT (
        (SELECT COUNT(*) FROM tratamientos_autorizados WHERE paciente_id = OLD.id) +
        (SELECT COUNT(*) FROM despachos d JOIN tratamientos_autorizados t ON d.tratamiento_id = t.id WHERE t.paciente_id = OLD.id)
    ) INTO v_historial_count;

    IF v_historial_count > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Clínica Violada: El paciente posee tratamientos autorizados o despachos registrados y no puede eliminarse físicamente.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_tratamientos_before_delete$$
CREATE TRIGGER trg_tratamientos_before_delete
BEFORE DELETE ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    DECLARE v_despachos_count INT DEFAULT 0;
    SELECT COUNT(*) INTO v_despachos_count
    FROM despachos
    WHERE tratamiento_id = OLD.id;

    IF v_despachos_count > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Clínica Violada: El tratamiento posee despachos históricos asociados y no puede eliminarse físicamente (utilice desactivación activo = 0).';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_medicamentos_before_delete$$
CREATE TRIGGER trg_medicamentos_before_delete
BEFORE DELETE ON medicamentos
FOR EACH ROW
BEGIN
    DECLARE v_med_historial INT DEFAULT 0;
    SELECT (
        (SELECT COUNT(*) FROM lotes_inventario WHERE medicamento_id = OLD.id) +
        (SELECT COUNT(*) FROM tratamientos_autorizados WHERE medicamento_id = OLD.id)
    ) INTO v_med_historial;

    IF v_med_historial > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Farmacológica Violada: El medicamento posee lotes en almacén o prescripciones activas y no puede eliminarse físicamente (utilice soft-delete con activo = 0).';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_centros_salud_before_delete$$
CREATE TRIGGER trg_centros_salud_before_delete
BEFORE DELETE ON centros_salud
FOR EACH ROW
BEGIN
    DECLARE v_centro_historial INT DEFAULT 0;
    SELECT (
        (SELECT COUNT(*) FROM lotes_inventario WHERE centro_salud_id = OLD.id) +
        (SELECT COUNT(*) FROM despachos WHERE centro_salud_id = OLD.id)
    ) INTO v_centro_historial;

    IF v_centro_historial > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Territorial Violada: El centro de salud posee inventario o despachos registrados y no puede eliminarse físicamente (utilice soft-delete con activo = 0).';
    END IF;
END$$

-- ============================================================================
-- 8.19 Centinelas de Auditoría en Eliminación Física Directa (paciente_contactos y centro_recursos)
-- ============================================================================

DROP TRIGGER IF EXISTS trg_paciente_contactos_audit_delete$$
CREATE TRIGGER trg_paciente_contactos_audit_delete
AFTER DELETE ON paciente_contactos
FOR EACH ROW
BEGIN
    INSERT INTO logs_auditoria (
        usuario_id, accion, tabla_afectada, registro_id,
        detalles_json, ip_origen, user_agent, fecha_hora
    ) VALUES (
        @app_user_id,
        'ELIMINAR_CONTACTO_PACIENTE',
        'paciente_contactos',
        OLD.id,
        JSON_OBJECT(
            'paciente_id', OLD.paciente_id,
            'tipo_contacto_id', OLD.tipo_contacto_id,
            'valor', OLD.valor,
            'es_principal', OLD.es_principal,
            'nombre_contacto_emergencia', OLD.nombre_contacto_emergencia,
            'db_user', CURRENT_USER(),
            'connection_id', CONNECTION_ID()
        ),
        COALESCE(@app_client_ip, 'CONSOLA_DIRECTA'),
        COALESCE(@app_user_agent, 'RDBMS / CLI'),
        NOW()
    );
END$$

DROP TRIGGER IF EXISTS trg_centro_recursos_audit_delete$$
CREATE TRIGGER trg_centro_recursos_audit_delete
AFTER DELETE ON centro_recursos
FOR EACH ROW
BEGIN
    INSERT INTO logs_auditoria (
        usuario_id, accion, tabla_afectada, registro_id,
        detalles_json, ip_origen, user_agent, fecha_hora
    ) VALUES (
        @app_user_id,
        'ELIMINAR_RECURSO_CENTRO',
        'centro_recursos',
        OLD.centro_salud_id,
        JSON_OBJECT(
            'centro_salud_id', OLD.centro_salud_id,
            'recurso_id', OLD.recurso_id,
            'operativo', OLD.operativo,
            'detalle_capacidad', OLD.detalle_capacidad,
            'db_user', CURRENT_USER(),
            'connection_id', CONNECTION_ID()
        ),
        COALESCE(@app_client_ip, 'CONSOLA_DIRECTA'),
        COALESCE(@app_user_agent, 'RDBMS / CLI'),
        NOW()
    );
END$$

DELIMITER ;


-- ############################################################################
-- ORIGEN: docker/mysql/04_views.sql
-- ############################################################################

-- ============================================================================
-- SISTEMA INTEGRADO DE CONTROL DE MEDICAMENTOS (SICM) - AMBULATORIOS MUNICIPALES
-- Archivo: docker/mysql/04_views.sql
-- Módulo: Vistas Relacionales (Capa de Abstracción y Reporting)
-- ============================================================================

USE control_medicamentos_red;

-- ============================================================================
-- 10. VISTAS SQL (Capa de Abstracción y Reporting)
-- ============================================================================

-- Vista 1: Ambulatorios de la Red Municipal con datos resueltos y compatibilidad 1FN
CREATE OR REPLACE VIEW vw_centros_salud AS
SELECT 
    c.id,
    c.codigo_sicm,
    c.nombre,
    c.tipo_centro_id,
    t.codigo AS tipo_codigo,
    t.nombre AS tipo_nombre,
    c.medico_director,
    c.horario_atencion,
    c.direccion,
    COALESCE(
        (SELECT tcs.numero FROM telefonos_centro_salud tcs WHERE tcs.centro_salud_id = c.id AND tcs.es_principal = 1 LIMIT 1),
        c.telefono_principal
    ) AS telefono_principal,
    c.activo,
    c.created_at,
    c.updated_at
FROM centros_salud c
INNER JOIN tipos_centro_salud t ON t.id = c.tipo_centro_id;

-- Vista 2: Bitácora de Auditoría Forense con operador y rol resueltos
CREATE OR REPLACE VIEW vw_logs_auditoria AS
SELECT 
    l.id AS log_id,
    l.fecha_hora,
    l.usuario_id,
    COALESCE(u.nombre, 'Sistema / Consola') AS operador,
    COALESCE(r.nombre, 'Sin Rol') AS rol_operador,
    u.email AS email_operador,
    l.accion,
    l.tabla_afectada,
    l.registro_id,
    l.ip_origen,
    l.user_agent,
    l.detalles_json
FROM logs_auditoria l
LEFT JOIN usuarios u ON u.id = l.usuario_id
LEFT JOIN roles r ON r.id = u.rol_id;

-- Vista 3: Inventario Activo Ordenado Estrictamente por Vencimiento FEFO
CREATE OR REPLACE VIEW vw_inventario_fefo_activo AS
SELECT 
    l.id AS lote_id,
    l.numero_lote,
    l.centro_salud_id,
    cs.codigo_sicm AS centro_codigo,
    cs.nombre AS centro_nombre,
    l.medicamento_id,
    m.nombre_generico,
    m.concentracion,
    ff.nombre AS forma_farmaceutica,
    m.requiere_cadena_frio,
    l.fecha_vencimiento,
    DATEDIFF(l.fecha_vencimiento, CURDATE()) AS dias_para_vencer,
    fn_evaluar_caducidad_lote(l.fecha_vencimiento) AS estado_caducidad,
    l.cantidad_actual,
    m.stock_minimo_sugerido,
    fn_evaluar_nivel_stock(l.cantidad_actual, m.stock_minimo_sugerido) AS estado_stock,
    l.usuario_id AS registrado_por_usuario_id,
    u.nombre AS registrado_por_nombre,
    l.created_at
FROM lotes_inventario l
INNER JOIN centros_salud cs ON cs.id = l.centro_salud_id
INNER JOIN medicamentos m ON m.id = l.medicamento_id
INNER JOIN formas_farmaceuticas ff ON ff.id = m.forma_farmaceutica_id
LEFT JOIN usuarios u ON u.id = l.usuario_id
WHERE l.cantidad_actual > 0 AND cs.activo = 1 AND m.activo = 1
ORDER BY l.centro_salud_id ASC, l.medicamento_id ASC, l.fecha_vencimiento ASC;


-- ############################################################################
-- ORIGEN: docker/mysql/05_seeders.sql
-- ############################################################################

-- ============================================================================
-- SISTEMA INTEGRADO DE CONTROL DE MEDICAMENTOS (SICM) - AMBULATORIOS MUNICIPALES
-- Archivo: docker/mysql/05_seeders.sql
-- Módulo: Carga Canónica de Datos Maestros, Roles, Permisos y Cuentas Iniciales
-- ============================================================================

USE control_medicamentos_red;

-- ============================================================================
-- 1. CATÁLOGOS BASE Y SEGURIDAD RBAC (3FN)
-- ============================================================================

-- 1.0 Identidad Institucional Parametrizable (White-labeling)
INSERT INTO configuracion_institucional (id, nombre_sistema, siglas_sistema, ente_rector, municipio, logotipo_ruta, dias_alerta_fefo)
VALUES (1, 'Sistema Integrado de Control de Medicamentos', 'SICM', 'Dirección de Salud Municipal - Alcaldía del Municipio Libertador', 'Municipio Libertador · Estado Mérida', NULL, 60)
ON DUPLICATE KEY UPDATE id=1;

-- 1.1 Roles de Usuario
INSERT INTO roles (id, nombre, es_personalizado, descripcion) VALUES 
(1, 'rol_admin', 0, 'Administrador Central de la Red Asistencial Municipal'),
(2, 'rol_farmaceuta', 0, 'Operador Farmacéutico Sectorial y Dispensación FEFO'),
(3, 'rol_auditor', 0, 'Auditor Sanitario y Supervisor de Control Forense')
ON DUPLICATE KEY UPDATE 
    nombre = VALUES(nombre), 
    es_personalizado = VALUES(es_personalizado), 
    descripcion = VALUES(descripcion);

-- 1.2 Módulos del Sistema
INSERT INTO modulos_sistema (id, codigo, nombre, descripcion, activo) VALUES
(1, 'CENTROS', 'Red de Ambulatorios y Centros de Salud', 'Gestión de infraestructura física, directores y capacidades asistenciales', 1),
(2, 'MEDICAMENTOS', 'Catálogo Maestro de Fármacos', 'Gestión de principios activos, concentraciones y requerimientos de cadena de frío', 1),
(3, 'INVENTARIO', 'Gestión de Lotes y Almacenamiento', 'Control de stock físico, fechas de caducidad e inspección FEFO', 1),
(4, 'DESPACHOS', 'Dispensación y Prescripciones Médicas', 'Validación médica de recetas y registro atómico de entregas a pacientes', 1),
(5, 'USUARIOS', 'Seguridad, Credenciales y RBAC', 'Administración de cuentas de usuario, roles y matriz de permisos dinámicos', 1),
(6, 'AUDITORIA', 'Bitácora Forense WORM y Auditoría Delta', 'Inspección de trazabilidad forense inmutable y cambios celda por celda', 1)
ON DUPLICATE KEY UPDATE 
    codigo = VALUES(codigo), 
    nombre = VALUES(nombre), 
    descripcion = VALUES(descripcion);

-- 1.3 Catálogo de Permisos Atómicos
INSERT INTO permisos (id, modulo_id, codigo, nombre, descripcion) VALUES
(1,  1, 'CENTROS_VER', 'Consultar ambulatorios', 'Permite visualizar el listado y detalle de los ambulatorios'),
(2,  1, 'CENTROS_CREAR', 'Registrar nuevo ambulatorio', 'Permite incorporar nuevos centros de salud a la red'),
(3,  1, 'CENTROS_EDITAR', 'Modificar datos de ambulatorio', 'Permite actualizar información operativa de centros'),
(4,  1, 'CENTROS_ESTADO', 'Desactivar/Reactivar ambulatorio', 'Permite dar de baja lógica o reactivar un ambulatorio'),
(5,  2, 'MED_VER', 'Consultar catálogo de medicamentos', 'Visualización de vademécum municipal'),
(6,  2, 'MED_CREAR', 'Registrar nuevo fármaco', 'Incorporación de nuevos medicamentos al vademécum'),
(7,  2, 'MED_EDITAR', 'Editar características de fármacos', 'Modificar forma, concentración o cadena de frío'),
(8,  3, 'INV_VER', 'Consultar existencias y lotes', 'Inspección de stock por ambulatorio y vencimientos'),
(9,  3, 'INV_REGISTRAR_LOTE', 'Ingresar nuevo lote al inventario', 'Recepción formal de lotes farmacéuticos'),
(10, 3, 'INV_AJUSTAR', 'Ajustar mermas de inventario', 'Reporte justificado de deterioros o averías'),
(11, 4, 'DESP_VER', 'Consultar despachos realizados', 'Histórico de suministros entregados por periodo'),
(12, 4, 'DESP_PROCESAR', 'Procesar dispensación', 'Ejecución de despachos mediante transacción atómica'),
(13, 5, 'USR_VER', 'Consultar usuarios y perfiles', 'Visualización de nómina de operadores del sistema'),
(14, 5, 'USR_GESTIONAR', 'Administrar usuarios y permisos', 'Creación, edición y asignación de roles RBAC'),
(15, 6, 'AUDIT_VER', 'Consultar bitácoras forenses', 'Acceso a la auditoría general y auditoría delta celda por celda'),
(16, 6, 'AUDIT_EXPORTAR', 'Exportar reportes de trazabilidad', 'Descarga de evidencias forenses sanitarias'),
(17, 4, 'PACIENTES_VER', 'Consultar padrón de pacientes', 'Visualización de datos de beneficiarios y vías de contacto'),
(18, 4, 'PACIENTES_GESTIONAR', 'Registrar y editar pacientes', 'Alta y actualización de datos de pacientes y contactos 1FN'),
(19, 4, 'RECIPES_VER', 'Consultar prescripciones médicas', 'Visualización de tratamientos autorizados y vigencias'),
(20, 4, 'RECIPES_GESTIONAR', 'Emitir y desactivar récipes', 'Registro de nuevas prescripciones y desactivación'),
(21, 1, 'MAESTRAS_GESTIONAR', 'Administrar catálogos maestros', 'Gestión de formas farmacéuticas, patologías CIE-10, tipos y recursos'),
(22, 5, 'CONFIG_SISTEMA', 'Configuración institucional', 'Ajuste de ente rector, siglas, logotipo y umbrales de alerta'),
(23, 5, 'SISTEMA_RESPALDO', 'Descargar respaldos de base de datos', 'Generación y exportación de snapshots calientes'),
(24, 1, 'CENTROS_VER_GLOBAL', 'Supervisión municipal intercentros', 'Capacidad de conmutar y supervisar todos los ambulatorios de la red')
ON DUPLICATE KEY UPDATE 
    modulo_id = VALUES(modulo_id),
    codigo = VALUES(codigo), 
    nombre = VALUES(nombre), 
    descripcion = VALUES(descripcion);

-- 1.4 Matriz de Permisos por Rol (rol_permisos)
INSERT INTO rol_permisos (rol_id, permiso_id) VALUES
-- Administrador: Acceso total a los 24 permisos
(1, 1), (1, 2), (1, 3), (1, 4), (1, 5), (1, 6), (1, 7), (1, 8),
(1, 9), (1, 10), (1, 11), (1, 12), (1, 13), (1, 14), (1, 15), (1, 16),
(1, 17), (1, 18), (1, 19), (1, 20), (1, 21), (1, 22), (1, 23), (1, 24),
-- Farmaceuta: Consultas asistenciales, pacientes, récipes, ingreso de lotes y dispensación FEFO
(2, 1), (2, 5), (2, 8), (2, 9), (2, 11), (2, 12), (2, 17), (2, 18), (2, 19), (2, 20),
-- Auditor Sanitario: Supervisión global y consulta exhaustiva de auditoría
(3, 1), (3, 24), (3, 5), (3, 8), (3, 11), (3, 17), (3, 19), (3, 13), (3, 15), (3, 16)
ON DUPLICATE KEY UPDATE rol_id = VALUES(rol_id);

-- 1.5 Tipos de Documento Oficiales
INSERT INTO tipos_documento (id, codigo, nombre) VALUES 
(1, 'V', 'Venezolano'),
(2, 'E', 'Extranjero'),
(3, 'P', 'Pasaporte')
ON DUPLICATE KEY UPDATE codigo = VALUES(codigo), nombre = VALUES(nombre);

-- 1.6 Catálogo de Vías de Contacto (1FN)
INSERT INTO tipos_contacto (id, codigo, nombre, descripcion) VALUES
(1, 'TEL_FIJO', 'Teléfono de Habitación / Fijo', 'Línea de telefonía fija de habitación o residencia'),
(2, 'TEL_MOVIL', 'Teléfono Celular / Personal', 'Línea móvil o celular personal'),
(3, 'WHATSAPP', 'WhatsApp Personal', 'Canal de mensajería instantánea'),
(4, 'EMAIL_ALTERNO', 'Correo Electrónico', 'Buzón de correo electrónico'),
(5, 'CONTACTO_EMERGENCIA', 'Contacto de Emergencia / Familiar', 'Teléfono de contacto de familiar o representante')
ON DUPLICATE KEY UPDATE codigo = VALUES(codigo), nombre = VALUES(nombre), descripcion = VALUES(descripcion);

-- 1.7 Formas Farmacéuticas
INSERT INTO formas_farmaceuticas (id, nombre) VALUES 
(1, 'Tableta / Comprimido'),
(2, 'Cápsula'),
(3, 'Jarabe / Solución Oral'),
(4, 'Suspensión'),
(5, 'Ampolla Inyectable')
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);

-- 1.8 Tipos de Centros de Salud (3FN)
INSERT INTO tipos_centro_salud (id, codigo, nombre, descripcion) VALUES
(1, 'AMB_URB_1', 'Ambulatorio Urbano I', 'Atención médica general y preventiva sectorial'),
(2, 'AMB_URB_2', 'Ambulatorio Urbano II', 'Medicina general y farmacia sectorial'),
(3, 'AMB_URB_3', 'Ambulatorio Urbano III', 'Centro de salud cabecera de red y distribución'),
(4, 'AMB_RUR', 'Ambulatorio Rural', 'Dispensario foráneo en parroquias rurales'),
(5, 'CLIN_MUN', 'Clínica Popular Municipal', 'Centro de atención especializada y resolución')
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), descripcion = VALUES(descripcion);

-- 1.9 Recursos y Capacidades Operativas (N:M)
INSERT INTO recursos_operativos (id, codigo, nombre, descripcion, activo) VALUES
(1, 'CADENA_FRIO', 'Refrigeración / Cadena de Frío', 'Neveras grado médico certificadas para vacunas e insulinas (2°C - 8°C)', 1),
(2, 'PLANTA_ELEC', 'Planta Eléctrica de Emergencia', 'Generador diésel auxiliar para contingencias eléctricas y soporte de frío', 1),
(3, 'AMBULANCIA', 'Ambulancia de Soporte Vital', 'Unidad de traslado asistencial y atención médica prehospitalaria', 1),
(4, 'ESTERILIZACION', 'Central de Esterilización', 'Autoclave hospitalario para instrumental quirúrgico y odontológico', 1),
(5, 'FARMACIA_24H', 'Farmacia Nocturna / 24 Horas', 'Ventanilla de despacho continuo durante turnos nocturnos y festivos', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), descripcion = VALUES(descripcion), activo = VALUES(activo);

-- 1.10 Catálogo de Clasificaciones de Patología (3FN)
INSERT INTO clasificaciones_patologia (id, codigo, nombre, descripcion, es_recurrente_mensual, activo) VALUES
(1, 'CRONICA', 'Enfermedad Crónica No Transmisible', 'Patología de curso prolongado elegible para dotación mensual continua de récipe', 1, 1),
(2, 'AGUDA', 'Patología Aguda / Estacional', 'Afección transitoria o estacional con tratamiento prescrito acotado', 0, 1),
(3, 'EPIDEMIOLOGICA', 'Monitoreo Epidemiológico Especial', 'Patología bajo vigilancia sanitaria municipal y cerco epidemiológico', 0, 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), descripcion = VALUES(descripcion), es_recurrente_mensual = VALUES(es_recurrente_mensual), activo = VALUES(activo);

-- 1.11 Catálogo Clínico Parametrizable: Patologías Crónicas (3FN)
INSERT INTO patologias (id, codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
(1, 'I10', 'Hipertensión Arterial Primaria', 1, 1, 'Presión arterial sistólica >= 140 mmHg y/o diastólica >= 90 mmHg de etiología primaria', 1),
(2, 'E11', 'Diabetes Mellitus Tipo 2', 1, 1, 'Alteración metabólica de hiperglucemia crónica no dependiente primariamente de insulina', 1),
(3, 'E10', 'Diabetes Mellitus Tipo 1', 1, 1, 'Destrucción autoinmune de células beta pancreáticas con requerimiento estricto de insulina', 1),
(4, 'J45', 'Asma Bronquial Crónica', 1, 1, 'Inflamación crónica de vías respiratorias con episodios recurrentes de broncoespasmo', 1),
(5, 'E03', 'Hipotiroidismo Primario', 1, 1, 'Déficit en la producción de hormonas tiroideas por afectación glandular', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), codigo_cie10 = VALUES(codigo_cie10), clasificacion_id = VALUES(clasificacion_id);

-- ============================================================================
-- 2. CENTROS DE SALUD DE LA RED MUNICIPAL
-- ============================================================================
INSERT INTO centros_salud (id, codigo_sicm, nombre, tipo_centro_id, medico_director, horario_atencion, direccion, telefono_principal, activo) VALUES
(1, 'AMB-MER-001', 'Ambulatorio Urbano III El Llano', 3, 'Dr. Carlos Mendoza (MPPS 45.120)', '24 Horas / Emergencia Continua', 'Av. 3 Independencia, Sector El Llano, Mérida', '0274-2521100', 1),
(2, 'AMB-MER-002', 'Ambulatorio Urbano II Santa Rosa', 2, 'Dra. Elena Rivas (MPPS 52.880)', 'Lunes a Viernes 7:00 AM - 7:00 PM', 'Sector La Hechicera / Santa Rosa, Mérida', '0274-2443210', 1),
(3, 'AMB-MER-003', 'Ambulatorio Urbano III Belén', 3, 'Dr. Roberto Briceño (MPPS 39.410)', '24 Horas / Guardias Rotativas', 'Calle 16 entre Av. 7 y 8, Sector Belén, Mérida', '0274-2510988', 1)
ON DUPLICATE KEY UPDATE 
    nombre = VALUES(nombre), 
    tipo_centro_id = VALUES(tipo_centro_id),
    medico_director = VALUES(medico_director),
    horario_atencion = VALUES(horario_atencion),
    direccion = VALUES(direccion),
    telefono_principal = VALUES(telefono_principal);

-- 2.1 Normalización 1FN: Directorio Telefónico de los Centros de Salud
INSERT INTO telefonos_centro_salud (id, centro_salud_id, tipo_contacto_id, numero, es_principal, observaciones) VALUES
(1, 1, 1, '0274-2521100', 1, 'Centralita Principal Asistencial'),
(2, 1, 2, '0414-7501122', 0, 'Línea de Guardia Médica Nocturna'),
(3, 2, 1, '0274-2443210', 1, 'Recepción y Farmacia Sectorial'),
(4, 3, 1, '0274-2510988', 1, 'Dirección y Sala de Emergencia')
ON DUPLICATE KEY UPDATE numero = VALUES(numero), es_principal = VALUES(es_principal);

-- 2.2 Asignación N:M de Recursos y Capacidades Operativas a Centros
INSERT INTO centro_recursos (centro_salud_id, recurso_id, operativo, detalle_capacidad) VALUES
-- El Llano: Cadena de Frío certificada, Planta Eléctrica y Ambulancia
(1, 1, 1, 'Refrigerador médico Haier Biomedical 350L (2°C - 8°C)'),
(1, 2, 1, 'Generador Cummins 30 kVA Diésel con conmutación ATS'),
(1, 3, 1, 'Unidad de Rescate Soporte Avanzado Toyota Land Cruiser'),

-- Santa Rosa: Cadena de Frío y Farmacia 24 Horas
(2, 1, 1, 'Refrigerador vertical 180L con monitoreo digital'),
(2, 5, 1, 'Dispensación ambulatoria continua'),

-- Belén: Cadena de Frío, Planta Eléctrica y Central Esterilización
(3, 1, 1, 'Nevera horizontal grado farmacéutico 300L'),
(3, 2, 1, 'Generador auxiliar 25 kVA'),
(3, 4, 1, 'Autoclave digital a vapor 50L')
ON DUPLICATE KEY UPDATE operativo = VALUES(operativo), detalle_capacidad = VALUES(detalle_capacidad);

-- ============================================================================
-- 3. USUARIOS INICIALES (RBAC)
-- ============================================================================
INSERT INTO usuarios (id, nombre, email, cedula, telefono, matricula_sacs, password_hash, rol_id, centro_salud_id, activo, estado_cuenta) VALUES 
(1, 'Administrador Municipal', 'admin@salud.prueba.ve', 'V-10234567', '0414-7501100', NULL, SHA2('prueba123', 256), 1, NULL, 1, 'ACTIVO'),
(2, 'Lcda. Elena Farmaceuta', 'farmacia.llano@salud.prueba.ve', 'V-15890123', '0424-7123456', 'SACS-FAR-09412', SHA2('prueba123', 256), 2, 1, 1, 'ACTIVO'),
(3, 'Dr. Andrés Auditor', 'auditor@salud.prueba.ve', 'V-12456789', '0412-5558899', 'MPPS-AUD-45120', SHA2('prueba123', 256), 3, NULL, 1, 'ACTIVO')
ON DUPLICATE KEY UPDATE 
    nombre = VALUES(nombre), 
    email = VALUES(email), 
    cedula = VALUES(cedula),
    telefono = VALUES(telefono),
    matricula_sacs = VALUES(matricula_sacs),
    password_hash = VALUES(password_hash),
    rol_id = VALUES(rol_id),
    estado_cuenta = VALUES(estado_cuenta);

-- ============================================================================
-- 4. CATÁLOGO DE MEDICAMENTOS (VADEMÉCUM CANÓNICO)
-- ============================================================================
INSERT INTO medicamentos (id, nombre_generico, concentracion, forma_farmaceutica_id, requiere_cadena_frio, stock_minimo_sugerido, activo) VALUES
(1, 'Losartán Potásico', '50mg', 1, 0, 30, 1),
(2, 'Metformina Clorhidrato', '850mg', 1, 0, 40, 1),
(3, 'Insulina NPH Humana', '100UI/ml', 5, 1, 15, 1), -- Requiere Cadena de Frío Estricta
(4, 'Amlodipino Besilato', '10mg', 1, 0, 25, 1),
(5, 'Salbutamol Sulfato', '100mcg/dosis', 4, 0, 20, 1)
ON DUPLICATE KEY UPDATE 
    nombre_generico = VALUES(nombre_generico), 
    concentracion = VALUES(concentracion), 
    requiere_cadena_frio = VALUES(requiere_cadena_frio),
    stock_minimo_sugerido = VALUES(stock_minimo_sugerido);

-- 4.1 Atributos Farmacológicos Normalizados (3FN - N:M)
INSERT INTO atributos_farmacologicos (id, codigo, nombre, descripcion, icono, color_badge, activo) VALUES
(1, 'CADENA_FRIO', 'Requiere Cadena de Frío', 'Refrigeración obligatoria continua entre 2°C y 8°C', 'bi-snow2', 'info', 1),
(2, 'FOTOSENSIBLE', 'Fotosensible / Proteger de Luz', 'Sensible a radiación lumínica solar o ambiental directa', 'bi-sun', 'warning', 1),
(3, 'PSICOTROPICO', 'Sujeto a Fiscalización', 'Fármaco controlado bajo estricta normativa de estupefacientes', 'bi-shield-exclamation', 'danger', 1),
(4, 'ANTIBIOTICO', 'Reserva Antimicrobiana', 'Uso vigilado para prevención de resistencia bacteriana', 'bi-capsule', 'dark', 1),
(5, 'TERMOLABIL', 'Sensible a Temperatura Ambiente', 'Requiere almacenaje en áreas climatizadas bajo 25°C', 'bi-thermometer-half', 'secondary', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), descripcion = VALUES(descripcion), icono = VALUES(icono), color_badge = VALUES(color_badge), activo = VALUES(activo);

-- 4.2 Relación Fármacos con Atributos (N:M)
INSERT INTO medicamento_atributos (medicamento_id, atributo_id) VALUES
(3, 1) -- Insulina NPH Humana requiere Cadena de Frío
ON DUPLICATE KEY UPDATE atributo_id = VALUES(atributo_id);

-- ============================================================================
-- 5. PACIENTES Y NORMALIZACIÓN 1FN DE CONTACTOS
-- ============================================================================
INSERT INTO pacientes (id, tipo_documento_id, cedula, nombre_completo, fecha_nacimiento, direccion_residencia) VALUES
(1, 1, '14285714', 'Juan Carlos Morales Dávila', '1980-05-14', 'Av. 4 con Calle 22, El Llano, Mérida'),
(2, 1, '18952301', 'María Auxiliadora Peña Rangel', '1988-11-20', 'Sector La Vuelta de Lola, Santa Rosa, Mérida'),
(3, 1, '11400219', 'Pedro José Albarrán Contreras', '1975-02-03', 'Sector Hoyada de Milla, Belén, Mérida')
ON DUPLICATE KEY UPDATE nombre_completo = VALUES(nombre_completo);

-- 5.1 Directorio 1FN de Contactos de Pacientes
INSERT INTO paciente_contactos (id, paciente_id, tipo_contacto_id, valor, es_principal, nombre_contacto_emergencia) VALUES
(1, 1, 2, '0414-7223344', 1, 'Paciente Directo'),
(2, 2, 2, '0424-7119988', 1, 'Paciente Directo'),
(3, 3, 1, '0274-2661020', 1, 'Residencia Familiar'),
(4, 3, 5, '0412-5509911', 0, 'Rosa Albarrán (Hija / Contacto de Emergencia)')
ON DUPLICATE KEY UPDATE valor = VALUES(valor), es_principal = VALUES(es_principal);

-- ============================================================================
-- 5.9 PADRÓN DE MÉDICOS PRESCRIPTORES ACREDITADOS (3FN)
-- ============================================================================
INSERT INTO medicos (id, nombres, apellidos, matricula_mpps, especialidad, telefono, activo) VALUES
(1, 'Carlos', 'Mendoza Albornoz', 'MPPS-78412', 'Medicina Interna', '0414-7841201', 1),
(2, 'Elena', 'Rivas Briceño', 'MPPS-65239', 'Cardiología', '0424-6523902', 1),
(3, 'Marcos', 'Paredes Uzcátegui', 'MPPS-91044', 'Medicina General', '0412-9104403', 1),
(4, 'Sofía', 'Valero Márquez', 'MPPS-84310', 'Endocrinología', '0416-8431004', 1)
ON DUPLICATE KEY UPDATE 
    nombres = VALUES(nombres),
    apellidos = VALUES(apellidos),
    especialidad = VALUES(especialidad),
    telefono = VALUES(telefono),
    activo = VALUES(activo);

-- ============================================================================
-- 6. TRATAMIENTOS AUTORIZADOS (RÉCIPES VIGENTES)
-- ============================================================================
INSERT INTO tratamientos_autorizados (id, paciente_id, medicamento_id, patologia_id, medico_id, dosis_mensual, fecha_emision_recipe, fecha_vencimiento_recipe, medico_prescriptor, activo) VALUES
-- Paciente 1 (Juan Morales): Hipertensión -> Losartán 50mg (30 comp/mes)
(1, 1, 1, 1, 1, 30, '2026-09-01', '2027-09-01', 'Dr(a). Carlos Mendoza Albornoz — Matrícula MPPS: MPPS-78412 (Medicina Interna)', 1),
-- Paciente 2 (María Peña): Diabetes Tipo 2 -> Metformina 850mg (60 comp/mes)
(2, 2, 2, 2, 2, 60, '2026-08-15', '2027-08-15', 'Dr(a). Elena Rivas Briceño — Matrícula MPPS: MPPS-65239 (Cardiología)', 1),
-- Paciente 3 (Pedro Albarrán): Diabetes Tipo 1 -> Insulina NPH (2 frascos/mes)
(3, 3, 3, 3, 4, 2, '2026-10-01', '2027-10-01', 'Dr(a). Sofía Valero Márquez — Matrícula MPPS: MPPS-84310 (Endocrinología)', 1)
ON DUPLICATE KEY UPDATE 
    medico_id = VALUES(medico_id),
    medico_prescriptor = VALUES(medico_prescriptor),
    dosis_mensual = VALUES(dosis_mensual), 
    fecha_vencimiento_recipe = VALUES(fecha_vencimiento_recipe),
    activo = VALUES(activo);

-- ============================================================================
-- 7. LOTES DE INVENTARIO (APROVISIONAMIENTO INICIAL FEFO)
-- ============================================================================
INSERT INTO lotes_inventario (id, centro_salud_id, medicamento_id, numero_lote, fecha_vencimiento, cantidad_actual, usuario_id) VALUES
-- Ambulatorio El Llano (Centro 1)
(1, 1, 1, 'LT-LOS-2026-A', '2027-12-31', 500, 2),
(2, 1, 2, 'LT-MET-2026-B', '2027-08-15', 300, 2),
(3, 1, 3, 'LT-INS-2026-C', '2027-05-30', 80,  2), -- Insulina validada por trigger contra recurso CADENA_FRIO

-- Ambulatorio Santa Rosa (Centro 2)
(4, 2, 1, 'LT-LOS-SR-01', '2027-10-20', 250, 2),
(5, 2, 2, 'LT-MET-SR-02', '2027-11-10', 180, 2),

-- Ambulatorio Belén (Centro 3)
(6, 3, 1, 'LT-LOS-BL-01', '2027-09-15', 400, 2)
ON DUPLICATE KEY UPDATE cantidad_actual = VALUES(cantidad_actual);

-- Asientos iniciales en Kardex (movimientos_inventario) para lotes fundacionales
INSERT INTO movimientos_inventario (id, centro_salud_id, lote_id, tipo_movimiento, cantidad, saldo_resultante, despacho_id, usuario_id, motivo_referencia, created_at) VALUES
(1, 1, 1, 'ENTRADA_LOTE', 500, 500, NULL, 2, 'Aprovisionamiento inicial de red municipal - Losartán Potásico', NOW()),
(2, 1, 2, 'ENTRADA_LOTE', 300, 300, NULL, 2, 'Aprovisionamiento inicial de red municipal - Metformina Clorhidrato', NOW()),
(3, 1, 3, 'ENTRADA_LOTE', 80,  80,  NULL, 2, 'Aprovisionamiento inicial de red municipal - Insulina NPH Humana (Cadena de Frío)', NOW()),
(4, 2, 4, 'ENTRADA_LOTE', 250, 250, NULL, 2, 'Aprovisionamiento inicial Santa Rosa - Losartán Potásico', NOW()),
(5, 2, 5, 'ENTRADA_LOTE', 180, 180, NULL, 2, 'Aprovisionamiento inicial Santa Rosa - Metformina Clorhidrato', NOW()),
(6, 3, 6, 'ENTRADA_LOTE', 400, 400, NULL, 2, 'Aprovisionamiento inicial Belén - Losartán Potásico', NOW())
ON DUPLICATE KEY UPDATE motivo_referencia = VALUES(motivo_referencia);

-- ============================================================================
-- 8. NOTIFICACIONES DEL SISTEMA Y ALERTAS PREVENTIVAS
-- ============================================================================
INSERT INTO notificaciones_sistema (id, usuario_id, centro_salud_id, tipo, titulo, mensaje, leida, created_at) VALUES
(1, 1, 1, 'SISTEMA', 'Despliegue Exitoso de Red SICM', 'La base de datos municipal y el motor de blindaje sanitario se encuentran operativos en estado de máxima integridad.', 0, NOW()),
(2, 2, 1, 'SISTEMA', 'Vademécum Inicial Habilitado', 'Se han aprovisionado los lotes iniciales de Losartán, Metformina e Insulina con soporte de cadena de frío.', 0, NOW())
ON DUPLICATE KEY UPDATE titulo = VALUES(titulo);

-- ============================================================================
-- 9. LOG INICIAL DE AUDITORÍA FORENSE WORM
-- ============================================================================
INSERT INTO logs_auditoria (usuario_id, accion, tabla_afectada, registro_id, detalles_json, ip_origen, user_agent, fecha_hora) VALUES
(1, 'INICIALIZAR_SISTEMA', 'sistema', 1, 
 JSON_OBJECT(
     'evento', 'Despliegue integral de red asistencial municipal',
     'centros_iniciales', 3,
     'recursos_maestros', 5,
     'modulos_rbac', 6,
     'permisos_totales', 16,
     'patologias_3fn', 5,
     'version_esquema', '2.0.0-3FN-WORM',
     'estado', 'OPERATIVO'
 ), 
 '127.0.0.1', 'DatabaseSeeder/05_seeders.sql', NOW());


-- ############################################################################
-- 6. PRIVILEGIOS DE MENOR ACCESO PARA USUARIO DE APLICACIÓN (SIN DOCKER)
-- ############################################################################

SET FOREIGN_KEY_CHECKS = 1;

CREATE USER IF NOT EXISTS 'app_salud_user'@'%' IDENTIFIED BY 'app_password_seguro_2026';
CREATE USER IF NOT EXISTS 'app_salud_user'@'localhost' IDENTIFIED BY 'app_password_seguro_2026';

REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'app_salud_user'@'%';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'app_salud_user'@'localhost';

GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.configuracion_institucional TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON control_medicamentos_red.roles TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.centros_salud TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.medicamentos TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.atributos_farmacologicos TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.patologias TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.clasificaciones_patologia TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.formas_farmaceuticas TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.tipos_centro_salud TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.recursos_operativos TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.lotes_inventario TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.tipos_documento TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.pacientes TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON control_medicamentos_red.paciente_contactos TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.telefonos_centro_salud TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.medicos TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.tratamientos_autorizados TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.notificaciones_sistema TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.tokens_seguridad TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.usuarios TO 'app_salud_user'@'%';

GRANT SELECT, INSERT ON control_medicamentos_red.despachos TO 'app_salud_user'@'%';
GRANT SELECT, INSERT ON control_medicamentos_red.despacho_detalles TO 'app_salud_user'@'%';
GRANT SELECT, INSERT ON control_medicamentos_red.movimientos_inventario TO 'app_salud_user'@'%';
GRANT SELECT, INSERT ON control_medicamentos_red.logs_auditoria TO 'app_salud_user'@'%';
GRANT SELECT, INSERT ON control_medicamentos_red.logs_cambios_campos TO 'app_salud_user'@'%';

GRANT SELECT ON control_medicamentos_red.modulos_sistema TO 'app_salud_user'@'%';
GRANT SELECT ON control_medicamentos_red.permisos TO 'app_salud_user'@'%';
GRANT SELECT ON control_medicamentos_red.tipos_contacto TO 'app_salud_user'@'%';

GRANT SELECT, INSERT, DELETE ON control_medicamentos_red.rol_permisos TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON control_medicamentos_red.centro_recursos TO 'app_salud_user'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON control_medicamentos_red.medicamento_atributos TO 'app_salud_user'@'%';

GRANT SELECT ON control_medicamentos_red.vw_centros_salud TO 'app_salud_user'@'%';
GRANT SELECT ON control_medicamentos_red.vw_logs_auditoria TO 'app_salud_user'@'%';
GRANT SELECT ON control_medicamentos_red.vw_inventario_fefo_activo TO 'app_salud_user'@'%';

GRANT EXECUTE ON PROCEDURE control_medicamentos_red.sp_procesar_despacho_fefo TO 'app_salud_user'@'%';
GRANT EXECUTE ON PROCEDURE control_medicamentos_red.sp_registrar_cambio_campo TO 'app_salud_user'@'%';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_caducidad_lote TO 'app_salud_user'@'%';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_nivel_stock TO 'app_salud_user'@'%';

GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.configuracion_institucional TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON control_medicamentos_red.roles TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.centros_salud TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.medicamentos TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.atributos_farmacologicos TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.patologias TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.clasificaciones_patologia TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.formas_farmaceuticas TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.tipos_centro_salud TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.recursos_operativos TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.lotes_inventario TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.tipos_documento TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.pacientes TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON control_medicamentos_red.paciente_contactos TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.telefonos_centro_salud TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.medicos TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.tratamientos_autorizados TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.notificaciones_sistema TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.tokens_seguridad TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE ON control_medicamentos_red.usuarios TO 'app_salud_user'@'localhost';

GRANT SELECT, INSERT ON control_medicamentos_red.despachos TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT ON control_medicamentos_red.despacho_detalles TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT ON control_medicamentos_red.movimientos_inventario TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT ON control_medicamentos_red.logs_auditoria TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT ON control_medicamentos_red.logs_cambios_campos TO 'app_salud_user'@'localhost';

GRANT SELECT ON control_medicamentos_red.modulos_sistema TO 'app_salud_user'@'localhost';
GRANT SELECT ON control_medicamentos_red.permisos TO 'app_salud_user'@'localhost';
GRANT SELECT ON control_medicamentos_red.tipos_contacto TO 'app_salud_user'@'localhost';

GRANT SELECT, INSERT, DELETE ON control_medicamentos_red.rol_permisos TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON control_medicamentos_red.centro_recursos TO 'app_salud_user'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON control_medicamentos_red.medicamento_atributos TO 'app_salud_user'@'localhost';

GRANT SELECT ON control_medicamentos_red.vw_centros_salud TO 'app_salud_user'@'localhost';
GRANT SELECT ON control_medicamentos_red.vw_logs_auditoria TO 'app_salud_user'@'localhost';
GRANT SELECT ON control_medicamentos_red.vw_inventario_fefo_activo TO 'app_salud_user'@'localhost';

GRANT EXECUTE ON PROCEDURE control_medicamentos_red.sp_procesar_despacho_fefo TO 'app_salud_user'@'localhost';
GRANT EXECUTE ON PROCEDURE control_medicamentos_red.sp_registrar_cambio_campo TO 'app_salud_user'@'localhost';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_caducidad_lote TO 'app_salud_user'@'localhost';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_nivel_stock TO 'app_salud_user'@'localhost';

FLUSH PRIVILEGES;
