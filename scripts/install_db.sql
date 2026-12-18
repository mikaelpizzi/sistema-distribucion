-- ============================================================================
-- SISTEMA INTEGRADO DE CONTROL DE MEDICAMENTOS (SICM) - RED MUNICIPAL
-- Script Consolidado de Instalación Autónoma y Despliegue Portable
--
-- Orden dependiente:
--   1. Esquema relacional y Tablas Maestras (01_tables.sql)
--   2. Funciones Determinísticas y Procedimientos Almacenados (02_routines.sql)
--   3. Triggers de Integridad Operativa y Auditoría Delta (03_triggers.sql)
--   4. Vistas Relacionales de Reporting y Abstracción (04_views.sql)
--   5. Seeders Iniciales de Catálogos, Permisos y Datos Iniciales (05_seeders.sql)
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
-- 1. CATÁLOGOS BASE Y TABLAS MAESTRAS
-- ============================================================================

-- 1.0 Identidad Institucional Paramétrica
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

-- 1.3 Catálogo Maestro: Permisos del sistema por Módulo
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

-- 1.6 Catálogo de Tipos de Vías de Contacto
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

-- 1.8 Catálogo Maestro Parametrizable: Tipos de Centros de Salud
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

-- 1.10 Catálogo de Clasificaciones de Patología
CREATE TABLE clasificaciones_patologia (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE COMMENT 'CRONICA, AGUDA, EPIDEMIOLOGICA',
    nombre VARCHAR(80) NOT NULL,
    descripcion VARCHAR(255) NULL,
    es_recurrente_mensual TINYINT(1) NOT NULL DEFAULT 1,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 1.11 Catálogo Clínico Parametrizable: Patologías y Diagnósticos
CREATE TABLE patologias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo_cie10 VARCHAR(10) NULL UNIQUE COMMENT 'Código internacional CIE-10 (ej: I10, E11)',
    nombre VARCHAR(255) NOT NULL UNIQUE COMMENT 'Ej: Hipertensión Arterial Primaria, Diabetes Mellitus Tipo 2',
    clasificacion_id INT NULL,
    cronica TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Enfermedad crónica no transmisible, 0 = Aguda',
    descripcion VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_patologias_clasificacion FOREIGN KEY (clasificacion_id) REFERENCES clasificaciones_patologia(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================================
-- 2. RED ASISTENCIAL Y CONTACTOS DE CENTROS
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

-- 2.2 Directorio Telefónico y Vías de Contacto de Ambulatorios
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
    intentos_fallidos TINYINT NOT NULL DEFAULT 0 COMMENT 'Contador para bloqueo progresivo de intentos fallidos',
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
    tipo_token VARCHAR(30) NOT NULL COMMENT 'ACTIVACION, RECUPERACION_PASS',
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

-- 4.1 Atributos Farmacológicos Normalizados (N:M)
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
-- 5. PACIENTES, RÉCIPES Y DESPACHOS (Control de Doble Retiro)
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

-- 5.1 Contactos Múltiples de Pacientes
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

-- 5.2 Padrón de Médicos Prescriptores Acreditados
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
    codigo_recipe VARCHAR(24) NULL COMMENT 'Folio de agrupacion de receta multiple',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ta_pac_med_act_venc (paciente_id, medicamento_id, activo, fecha_vencimiento_recipe),
    INDEX idx_ta_act_venc (activo, fecha_vencimiento_recipe),
    INDEX idx_ta_codigo_recipe (codigo_recipe),
    CONSTRAINT fk_tratamientos_paciente FOREIGN KEY (paciente_id) REFERENCES pacientes(id),
    CONSTRAINT fk_tratamientos_medicamento FOREIGN KEY (medicamento_id) REFERENCES medicamentos(id),
    CONSTRAINT fk_tratamientos_patologia FOREIGN KEY (patologia_id) REFERENCES patologias(id),
    CONSTRAINT fk_tratamientos_medico FOREIGN KEY (medico_id) REFERENCES medicos(id),
    CONSTRAINT chk_recipe_rango_fechas CHECK (fecha_vencimiento_recipe >= fecha_emision_recipe)
) ENGINE=InnoDB;

-- POLÍTICA APLICADA: Despachos de solo lectura con control contra doble retiro mensual
CREATE TABLE despachos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tratamiento_id INT NOT NULL,
    centro_salud_id INT NOT NULL,
    usuario_id INT NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    periodo_mes_anio CHAR(7) NOT NULL COMMENT 'Ej: 2026-11',
    observaciones VARCHAR(255) NULL,
    receptor_cedula VARCHAR(20) NULL,
    receptor_nombre VARCHAR(120) NULL,
    codigo_acta VARCHAR(24) NULL,
    INDEX idx_despacho_trat_periodo (tratamiento_id, periodo_mes_anio),
    INDEX idx_despachos_centro_id (centro_salud_id, id DESC),
    INDEX idx_despachos_codigo_acta (codigo_acta),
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
-- 6. AUDITORÍA DEL SISTEMA Y AUDITORÍA DELTA
-- ============================================================================

-- 6.1 Bitácora General de Auditoría (Eventos de alto nivel)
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

-- 6.2 Registro de cambios por campo (Control granular de cambios directos)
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

DROP PROCEDURE IF EXISTS sp_procesar_despacho_fefo_linea$$
CREATE PROCEDURE sp_procesar_despacho_fefo_linea (
    IN  p_tratamiento_id INT,
    IN  p_centro_salud_id INT,
    IN  p_usuario_id INT,
    IN  p_lote_id INT,
    IN  p_cantidad INT,
    IN  p_periodo_mes_anio VARCHAR(7),
    IN  p_observaciones VARCHAR(255),
    IN  p_receptor_cedula VARCHAR(20),
    IN  p_receptor_nombre VARCHAR(120),
    IN  p_codigo_acta VARCHAR(24),
    OUT p_despacho_id INT,
    OUT p_codigo_resultado VARCHAR(30),
    OUT p_mensaje VARCHAR(255)
)
proc_linea_label: BEGIN
    DECLARE v_stock_disponible INT DEFAULT NULL;
    DECLARE v_stock_restante INT DEFAULT 0;
    DECLARE v_medicamento_id INT;
    DECLARE v_stock_minimo INT DEFAULT 20;
    DECLARE v_dosis_autorizada INT;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1
            @sqlstate = RETURNED_SQLSTATE,
            @errno = MYSQL_ERRNO,
            @text = MESSAGE_TEXT;
        SET p_codigo_resultado = 'ERROR';
        SET p_mensaje = COALESCE(@text, 'Falla de integridad transaccional al procesar despacho FEFO');
        RESIGNAL;
    END;

    IF p_cantidad <= 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Cantidad Inválida: La cantidad a despachar debe ser un entero estrictamente positivo (> 0).';
    END IF;

    IF p_periodo_mes_anio IS NULL OR p_periodo_mes_anio NOT REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Periodo Inválido: El formato del periodo mensual debe ser AAAA-MM (ej: 2026-11).';
    END IF;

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

    INSERT INTO despachos (
        tratamiento_id,
        centro_salud_id,
        usuario_id,
        fecha_hora,
        periodo_mes_anio,
        observaciones,
        receptor_cedula,
        receptor_nombre,
        codigo_acta
    ) VALUES (
        p_tratamiento_id,
        p_centro_salud_id,
        p_usuario_id,
        NOW(),
        p_periodo_mes_anio,
        p_observaciones,
        NULLIF(TRIM(COALESCE(p_receptor_cedula, '')), ''),
        NULLIF(TRIM(COALESCE(p_receptor_nombre, '')), ''),
        NULLIF(TRIM(COALESCE(p_codigo_acta, '')), '')
    );

    SET p_despacho_id = LAST_INSERT_ID();

    INSERT INTO despacho_detalles (
        despacho_id,
        lote_id,
        cantidad_entregada
    ) VALUES (
        p_despacho_id,
        p_lote_id,
        p_cantidad
    );

    SET v_stock_restante = v_stock_disponible - p_cantidad;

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
            'periodo', p_periodo_mes_anio,
            'codigo_acta', NULLIF(TRIM(COALESCE(p_codigo_acta, '')), ''),
            'receptor_cedula', NULLIF(TRIM(COALESCE(p_receptor_cedula, '')), ''),
            'receptor_nombre', NULLIF(TRIM(COALESCE(p_receptor_nombre, '')), '')
        ),
        COALESCE(@app_client_ip, 'CONSOLA_DIRECTA'),
        'StoredProcedure/sp_procesar_despacho_fefo_linea',
        NOW()
    );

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

    SET p_codigo_resultado = 'EXITO';
    SET p_mensaje = 'Despacho FEFO procesado correctamente.';
END proc_linea_label$$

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

    START TRANSACTION;

    CALL sp_procesar_despacho_fefo_linea(
        p_tratamiento_id,
        p_centro_salud_id,
        p_usuario_id,
        p_lote_id,
        p_cantidad,
        p_periodo_mes_anio,
        p_observaciones,
        NULL,
        NULL,
        NULL,
        p_despacho_id,
        p_codigo_resultado,
        p_mensaje
    );

    COMMIT;
END proc_label$$

-- 9.2 Registro de cambios por campo y detección de modificaciones directas en base de datos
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

    -- Detección de modificación directa en base de datos sin sesión web de la aplicación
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
-- Módulo: Triggers de Integridad Operativa, Validación Sanitaria y Auditoría Delta
-- ============================================================================

USE control_medicamentos_red;

-- ============================================================================
-- 8. TRIGGERS DE INTEGRIDAD OPERATIVA, VALIDACIÓN SANITARIA Y AUDITORÍA DELTA
-- ============================================================================

DELIMITER $$

-- 8.1 Protección de solo lectura en logs_auditoria
DROP TRIGGER IF EXISTS trg_bloquear_update_logs$$
CREATE TRIGGER trg_bloquear_update_logs
BEFORE UPDATE ON logs_auditoria
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: los registros de auditoría son de solo lectura y no admiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_logs$$
CREATE TRIGGER trg_bloquear_delete_logs
BEFORE DELETE ON logs_auditoria
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: los registros de auditoría son de solo lectura y no admiten eliminaciones.';
END$$

-- 8.2 Protección de solo lectura en logs_cambios_campos
DROP TRIGGER IF EXISTS trg_bloquear_update_delta$$
CREATE TRIGGER trg_bloquear_update_delta
BEFORE UPDATE ON logs_cambios_campos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: los registros de cambios por campo son de solo lectura y no admiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_delta$$
CREATE TRIGGER trg_bloquear_delete_delta
BEFORE DELETE ON logs_cambios_campos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: los registros de cambios por campo son de solo lectura y no admiten eliminaciones.';
END$$

-- 8.3 Protección de solo lectura en despachos
DROP TRIGGER IF EXISTS trg_bloquear_update_despachos$$
CREATE TRIGGER trg_bloquear_update_despachos
BEFORE UPDATE ON despachos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: los registros de despachos son de solo lectura y no admiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_despachos$$
CREATE TRIGGER trg_bloquear_delete_despachos
BEFORE DELETE ON despachos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: los registros de despachos son de solo lectura y no admiten eliminaciones.';
END$$

-- 8.4 Protección de solo lectura en despacho_detalles
DROP TRIGGER IF EXISTS trg_bloquear_update_despacho_detalles$$
CREATE TRIGGER trg_bloquear_update_despacho_detalles
BEFORE UPDATE ON despacho_detalles
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: las líneas de detalle de despacho son de solo lectura y no admiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_despacho_detalles$$
CREATE TRIGGER trg_bloquear_delete_despacho_detalles
BEFORE DELETE ON despacho_detalles
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: las líneas de detalle de despacho son de solo lectura y no admiten eliminaciones.';
END$$

-- 8.4.1 Protección de solo lectura en movimientos_inventario (Kardex)
DROP TRIGGER IF EXISTS trg_bloquear_update_movimientos_inventario$$
CREATE TRIGGER trg_bloquear_update_movimientos_inventario
BEFORE UPDATE ON movimientos_inventario
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: los asientos de inventario son de solo lectura y no admiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_movimientos_inventario$$
CREATE TRIGGER trg_bloquear_delete_movimientos_inventario
BEFORE DELETE ON movimientos_inventario
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Operación denegada: los asientos de inventario son de solo lectura y no admiten eliminaciones.';
END$$

-- 8.5 Validación de Cadena de Frío en Almacenamiento de Lotes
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

-- 8.5.1 Validación Territorial e Integridad de Lotes con Historial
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

-- 8.5b Validación de Unicidad y Coherencia Clínica de Récipes Activos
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

-- 8.5c Validación de Integridad Clínica en Tratamientos Autorizados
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

-- 8.6 Validación de Vigencia de Récipe y Cadena de Frío en Despachos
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

-- 8.6b Control de Doble Retiro Mensual compatible con Reversos Contables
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

-- 8.7 Validación de Coherencia Territorial, Farmacológica, Inocuidad y Sobredosis en Detalle de Despacho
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

    -- 4. Registro protegido en Kardex (movimientos_inventario)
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

-- 8.9 Sincronización Automática de Teléfono de Ambulatorio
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

-- 8.11 Registro de cambios por campo en Catálogo de Medicamentos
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

-- 8.12 Registro de cambios por campo en Centros de Salud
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

-- 8.14 Registro de cambios por campo en Lotes de Inventario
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


-- 8.15 Registro de cambios por campo en Tratamientos Autorizados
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

    IF NOT (OLD.codigo_recipe <=> NEW.codigo_recipe) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'codigo_recipe', OLD.codigo_recipe, NEW.codigo_recipe);
    END IF;

    IF NOT (OLD.activo <=> NEW.activo) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'activo', CAST(OLD.activo AS CHAR), CAST(NEW.activo AS CHAR));
    END IF;
END$$

-- 8.16 Protección Anti-Lockout en Cuentas Administrativas (Protección de Superadministrador)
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
        SET MESSAGE_TEXT = 'Operación denegada: el usuario posee actividad histórica o despachos registrados y no puede eliminarse físicamente (utilice desactivación con activo = 0).';
    END IF;
END$$

-- 8.16.2 Validación de Datos Críticos y Estándar Sanitario en Usuarios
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

    -- Validar formato de número telefónico nacional venezolano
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

    -- Validar formato de número telefónico nacional venezolano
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

-- 8.17 Registro de cambios por campo en Usuarios (Protección Criptográfica y RBAC)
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
-- 8.18 Validación de Integridad Referencial y Bloqueo de Eliminación Física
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
-- 8.19 Auditoría en Eliminación Física Directa (paciente_contactos y centro_recursos)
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

-- Vista 1: Ambulatorios de la Red Municipal con datos resueltos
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

-- Vista 2: Bitácora de Auditoría con operador y rol resueltos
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

-- Vista 3: Inventario Activo Ordenado por Vencimiento FEFO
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
-- Módulo: Carga Inicial de Datos Maestros, Roles, Permisos y Cuentas Iniciales
-- ============================================================================

USE control_medicamentos_red;

-- ============================================================================
-- 1. CATÁLOGOS BASE Y SEGURIDAD RBAC
-- ============================================================================

-- 1.0 Identidad Institucional Parametrizable
INSERT INTO configuracion_institucional (id, nombre_sistema, siglas_sistema, ente_rector, municipio, logotipo_ruta, dias_alerta_fefo)
VALUES (1, 'Sistema Integrado de Control de Medicamentos', 'SICM', 'Dirección de Salud Municipal', 'Municipio Libertador · Estado Mérida', NULL, 60)
ON DUPLICATE KEY UPDATE id=1;

-- 1.1 Roles de Usuario
INSERT INTO roles (id, nombre, es_personalizado, descripcion) VALUES 
(1, 'rol_admin', 0, 'Administrador Central de la Red Asistencial Municipal'),
(2, 'rol_farmaceuta', 0, 'Operador Farmacéutico Sectorial y Dispensación FEFO'),
(3, 'rol_auditor', 0, 'Auditor Sanitario y Supervisor de Registros')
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
(6, 'AUDITORIA', 'Bitácora de Auditoría y Registro de Cambios', 'Consulta de bitácora de eventos y cambios por campo', 1)
ON DUPLICATE KEY UPDATE 
    codigo = VALUES(codigo), 
    nombre = VALUES(nombre), 
    descripcion = VALUES(descripcion);

-- 1.3 Catálogo de Permisos del sistema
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
(15, 6, 'AUDIT_VER', 'Consultar bitácoras de auditoría', 'Acceso a la auditoría general y auditoría de cambios por campo'),
(16, 6, 'AUDIT_EXPORTAR', 'Exportar reportes de trazabilidad', 'Exportación de registros de auditoría'),
(17, 4, 'PACIENTES_VER', 'Consultar padrón de pacientes', 'Visualización de datos de beneficiarios y vías de contacto'),
(18, 4, 'PACIENTES_GESTIONAR', 'Registrar y editar pacientes', 'Alta y actualización de pacientes y vías de contacto'),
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
-- Auditor Sanitario: Supervisión global y consulta de auditoría
(3, 1), (3, 24), (3, 5), (3, 8), (3, 11), (3, 17), (3, 19), (3, 13), (3, 15), (3, 16)
ON DUPLICATE KEY UPDATE rol_id = VALUES(rol_id);

-- 1.5 Tipos de Documento Oficiales
INSERT INTO tipos_documento (id, codigo, nombre) VALUES 
(1, 'V', 'Venezolano'),
(2, 'E', 'Extranjero'),
(3, 'P', 'Pasaporte')
ON DUPLICATE KEY UPDATE codigo = VALUES(codigo), nombre = VALUES(nombre);

-- 1.6 Catálogo de Vías de Contacto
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

-- 1.8 Tipos de Centros de Salud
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

-- 1.10 Catálogo de Clasificaciones de Patología
INSERT INTO clasificaciones_patologia (id, codigo, nombre, descripcion, es_recurrente_mensual, activo) VALUES
(1, 'CRONICA', 'Enfermedad Crónica No Transmisible', 'Patología de curso prolongado elegible para dotación mensual continua de récipe', 1, 1),
(2, 'AGUDA', 'Patología Aguda / Estacional', 'Afección transitoria o estacional con tratamiento prescrito acotado', 0, 1),
(3, 'EPIDEMIOLOGICA', 'Monitoreo Epidemiológico Especial', 'Patología bajo vigilancia sanitaria municipal y cerco epidemiológico', 0, 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), descripcion = VALUES(descripcion), es_recurrente_mensual = VALUES(es_recurrente_mensual), activo = VALUES(activo);

-- 1.11 Catálogo Clínico Parametrizable: Patologías Crónicas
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

-- 2.1 Directorio Telefónico de los Centros de Salud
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
-- 4. CATÁLOGO DE MEDICAMENTOS (VADEMÉCUM BASE)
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

-- 4.1 Atributos Farmacológicos Normalizados (N:M)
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
-- 5. PACIENTES Y VÍAS DE CONTACTO
-- ============================================================================
INSERT INTO pacientes (id, tipo_documento_id, cedula, nombre_completo, fecha_nacimiento, direccion_residencia) VALUES
(1, 1, '14285714', 'Juan Carlos Morales Dávila', '1980-05-14', 'Av. 4 con Calle 22, El Llano, Mérida'),
(2, 1, '18952301', 'María Auxiliadora Peña Rangel', '1988-11-20', 'Sector La Vuelta de Lola, Santa Rosa, Mérida'),
(3, 1, '11400219', 'Pedro José Albarrán Contreras', '1975-02-03', 'Sector Hoyada de Milla, Belén, Mérida')
ON DUPLICATE KEY UPDATE nombre_completo = VALUES(nombre_completo);

-- 5.1 Directorio de Contactos de Pacientes
INSERT INTO paciente_contactos (id, paciente_id, tipo_contacto_id, valor, es_principal, nombre_contacto_emergencia) VALUES
(1, 1, 2, '0414-7223344', 1, 'Paciente Directo'),
(2, 2, 2, '0424-7119988', 1, 'Paciente Directo'),
(3, 3, 1, '0274-2661020', 1, 'Residencia Familiar'),
(4, 3, 5, '0412-5509911', 0, 'Rosa Albarrán (Hija / Contacto de Emergencia)')
ON DUPLICATE KEY UPDATE valor = VALUES(valor), es_principal = VALUES(es_principal);

-- ============================================================================
-- 5.9 PADRÓN DE MÉDICOS PRESCRIPTORES ACREDITADOS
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
(1, 1, 1, 'SISTEMA', 'Despliegue Exitoso de Red SICM', 'La base de datos municipal y las reglas de integridad sanitaria se encuentran operativas.', 0, NOW()),
(2, 2, 1, 'SISTEMA', 'Vademécum Inicial Habilitado', 'Se han aprovisionado los lotes iniciales de Losartán, Metformina e Insulina con soporte de cadena de frío.', 0, NOW())
ON DUPLICATE KEY UPDATE titulo = VALUES(titulo);

-- ============================================================================
-- 9. LOG INICIAL DE AUDITORÍA DEL SISTEMA
-- ============================================================================
INSERT INTO logs_auditoria (usuario_id, accion, tabla_afectada, registro_id, detalles_json, ip_origen, user_agent, fecha_hora) VALUES
(1, 'INICIALIZAR_SISTEMA', 'sistema', 1, 
 JSON_OBJECT(
     'evento', 'Despliegue integral de red asistencial municipal',
     'centros_iniciales', 3,
     'recursos_maestros', 5,
     'modulos_rbac', 6,
     'permisos_totales', 16,
     'patologias', 5,
     'version_esquema', '2.0.0',
     'estado', 'OPERATIVO'
 ), 
 '127.0.0.1', 'DatabaseSeeder/05_seeders.sql', NOW());


-- ############################################################################
-- ORIGEN: docker/mysql/05b_seed_cie10.sql
-- ############################################################################

-- ============================================================================
-- SISTEMA INTEGRADO DE CONTROL DE MEDICAMENTOS (SICM) - AMBULATORIOS MUNICIPALES
-- Archivo: docker/mysql/05b_seed_cie10.sql
-- Módulo: Catálogo Completo CIE-10 (Categorías Clínicas de 3 Caracteres)
-- Generado automáticamente por scripts/build_cie10_seed.php
-- ============================================================================

USE control_medicamentos_red;

SET @id_cronica = (SELECT id FROM clasificaciones_patologia WHERE codigo = 'CRONICA' LIMIT 1);
SET @id_aguda   = (SELECT id FROM clasificaciones_patologia WHERE codigo = 'AGUDA' LIMIT 1);
SET @id_epidem  = (SELECT id FROM clasificaciones_patologia WHERE codigo = 'EPIDEMIOLOGICA' LIMIT 1);

INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
('F99', 'Trastorno mental, no especificado', @id_cronica, 1, 'Categoría CIE-10 F99: Trastorno mental, no especificado', 1),
('H90', 'Hipoacusia conductiva y neurosensorial', @id_aguda, 0, 'Categoría CIE-10 H90: Hipoacusia conductiva y neurosensorial', 1),
('H91', 'Otras hipoacusias', @id_aguda, 0, 'Categoría CIE-10 H91: Otras hipoacusias', 1),
('H92', 'Otalgia y secreción del oído', @id_aguda, 0, 'Categoría CIE-10 H92: Otalgia y secreción del oído', 1),
('H80', 'Otosclerosis', @id_aguda, 0, 'Categoría CIE-10 H80: Otosclerosis', 1),
('H81', 'Trastornos de la función vestibular', @id_aguda, 0, 'Categoría CIE-10 H81: Trastornos de la función vestibular', 1),
('H82', 'Síndromes vertiginosos en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 H82: Síndromes vertiginosos en enfermedades clasificadas en otra parte', 1),
('H83', 'Otros trastornos del oído interno', @id_aguda, 0, 'Categoría CIE-10 H83: Otros trastornos del oído interno', 1),
('H65', 'Otitis media no supurativa', @id_aguda, 0, 'Categoría CIE-10 H65: Otitis media no supurativa', 1),
('H66', 'Otitis media supurativa y la no especificada', @id_aguda, 0, 'Categoría CIE-10 H66: Otitis media supurativa y la no especificada', 1),
('H67', 'Otitis media en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 H67: Otitis media en enfermedades clasificadas en otra parte', 1),
('H60', 'Otitis externa', @id_aguda, 0, 'Categoría CIE-10 H60: Otitis externa', 1),
('H61', 'Otros trastornos del oído externo', @id_aguda, 0, 'Categoría CIE-10 H61: Otros trastornos del oído externo', 1),
('H62', 'Trastornos del oído externo en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 H62: Trastornos del oído externo en enfermedades clasificadas en otra parte', 1),
('H15', 'Trastornos de la esclerótica', @id_cronica, 1, 'Categoría CIE-10 H15: Trastornos de la esclerótica', 1),
('H16', 'Queratitis', @id_cronica, 1, 'Categoría CIE-10 H16: Queratitis', 1),
('H17', 'Opacidades y cicatrices corneales', @id_cronica, 1, 'Categoría CIE-10 H17: Opacidades y cicatrices corneales', 1),
('H18', 'Otros trastornos de la córnea', @id_cronica, 1, 'Categoría CIE-10 H18: Otros trastornos de la córnea', 1),
('H19', 'Trastornos de la esclerótica y de la córnea en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H19: Trastornos de la esclerótica y de la córnea en enfermedades clasificadas en otra parte', 1),
('H20', 'Iridociclitis', @id_cronica, 1, 'Categoría CIE-10 H20: Iridociclitis', 1),
('H21', 'Otros trastornos del iris y del cuerpo ciliar', @id_cronica, 1, 'Categoría CIE-10 H21: Otros trastornos del iris y del cuerpo ciliar', 1),
('H22', 'Trastornos del iris y del cuerpo ciliar en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H22: Trastornos del iris y del cuerpo ciliar en enfermedades clasificadas en otra parte', 1),
('H10', 'Conjuntivitis', @id_cronica, 1, 'Categoría CIE-10 H10: Conjuntivitis', 1),
('H11', 'Otros trastornos de la conjuntiva', @id_cronica, 1, 'Categoría CIE-10 H11: Otros trastornos de la conjuntiva', 1),
('H13', 'Trastornos de la conjuntiva en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H13: Trastornos de la conjuntiva en enfermedades clasificadas en otra parte', 1),
('H00', 'Orzuelo y calacio', @id_cronica, 1, 'Categoría CIE-10 H00: Orzuelo y calacio', 1),
('H01', 'Otras inflamaciones del párpado', @id_cronica, 1, 'Categoría CIE-10 H01: Otras inflamaciones del párpado', 1),
('H02', 'Otros trastornos de los párpados', @id_cronica, 1, 'Categoría CIE-10 H02: Otros trastornos de los párpados', 1),
('H03', 'Trastornos del párpado en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H03: Trastornos del párpado en enfermedades clasificadas en otra parte', 1),
('H04', 'Trastornos del aparato lagrimal', @id_cronica, 1, 'Categoría CIE-10 H04: Trastornos del aparato lagrimal', 1),
('H05', 'Trastornos de la órbita', @id_cronica, 1, 'Categoría CIE-10 H05: Trastornos de la órbita', 1),
('H06', 'Trastornos del aparato lagrimal y de la órbita en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H06: Trastornos del aparato lagrimal y de la órbita en enfermedades clasificadas en otra parte', 1),
('F40', 'Trastornos fóbicos de ansiedad', @id_cronica, 1, 'Categoría CIE-10 F40: Trastornos fóbicos de ansiedad', 1),
('F41', 'Otros trastornos de ansiedad', @id_cronica, 1, 'Categoría CIE-10 F41: Otros trastornos de ansiedad', 1),
('F42', 'Trastorno obsesivo-compulsivo', @id_cronica, 1, 'Categoría CIE-10 F42: Trastorno obsesivo-compulsivo', 1),
('F43', 'Reacción al estrés grave y trastornos de adaptación', @id_cronica, 1, 'Categoría CIE-10 F43: Reacción al estrés grave y trastornos de adaptación', 1),
('F44', 'Trastornos disociativos [de conversión]', @id_cronica, 1, 'Categoría CIE-10 F44: Trastornos disociativos [de conversión]', 1),
('F45', 'Trastornos somatomorfos', @id_cronica, 1, 'Categoría CIE-10 F45: Trastornos somatomorfos', 1),
('F48', 'Otros trastornos neuróticos', @id_cronica, 1, 'Categoría CIE-10 F48: Otros trastornos neuróticos', 1),
('N99', 'Trastornos del sistema genitourinario consecutivos a procedimientos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 N99: Trastornos del sistema genitourinario consecutivos a procedimientos, no clasificados en otra parte', 1),
('F30', 'Episodio maníaco', @id_cronica, 1, 'Categoría CIE-10 F30: Episodio maníaco', 1),
('F31', 'Trastorno afectivo bipolar', @id_cronica, 1, 'Categoría CIE-10 F31: Trastorno afectivo bipolar', 1),
('F32', 'Episodio depresivo', @id_cronica, 1, 'Categoría CIE-10 F32: Episodio depresivo', 1),
('F33', 'Trastorno depresivo recurrente', @id_cronica, 1, 'Categoría CIE-10 F33: Trastorno depresivo recurrente', 1),
('F34', 'Trastornos del humor [afectivos] persistentes', @id_cronica, 1, 'Categoría CIE-10 F34: Trastornos del humor [afectivos] persistentes', 1),
('F38', 'Otros trastornos del humor [afectivos]', @id_cronica, 1, 'Categoría CIE-10 F38: Otros trastornos del humor [afectivos]', 1),
('F39', 'Trastorno del humor [afectivo], no especificado', @id_cronica, 1, 'Categoría CIE-10 F39: Trastorno del humor [afectivo], no especificado', 1),
('F20', 'Esquizofrenia', @id_cronica, 1, 'Categoría CIE-10 F20: Esquizofrenia', 1),
('F21', 'Trastorno esquizotípico', @id_cronica, 1, 'Categoría CIE-10 F21: Trastorno esquizotípico', 1),
('F22', 'Trastornos delirantes persistentes', @id_cronica, 1, 'Categoría CIE-10 F22: Trastornos delirantes persistentes', 1),
('F23', 'Trastornos psicóticos agudos y transitorios', @id_cronica, 1, 'Categoría CIE-10 F23: Trastornos psicóticos agudos y transitorios', 1),
('F24', 'Trastorno delirante inducido', @id_cronica, 1, 'Categoría CIE-10 F24: Trastorno delirante inducido', 1),
('B99', 'Otras enfermedades infecciosas y las no especificadas', @id_epidem, 0, 'Categoría CIE-10 B99: Otras enfermedades infecciosas y las no especificadas', 1),
('F10', 'Trastornos mentales y del comportamiento debidos al uso de alcohol', @id_cronica, 1, 'Categoría CIE-10 F10: Trastornos mentales y del comportamiento debidos al uso de alcohol', 1),
('F11', 'Trastornos mentales y del comportamiento debidos al uso de opiáceos', @id_cronica, 1, 'Categoría CIE-10 F11: Trastornos mentales y del comportamiento debidos al uso de opiáceos', 1),
('F12', 'Trastornos mentales y del comportamiento debidos al uso de cannabinoides', @id_cronica, 1, 'Categoría CIE-10 F12: Trastornos mentales y del comportamiento debidos al uso de cannabinoides', 1),
('F13', 'Trastornos mentales y del comportamiento debidos al uso de sedantes o hipnóticos', @id_cronica, 1, 'Categoría CIE-10 F13: Trastornos mentales y del comportamiento debidos al uso de sedantes o hipnóticos', 1),
('F14', 'Trastornos mentales y del comportamiento debidos al uso de cocaína', @id_cronica, 1, 'Categoría CIE-10 F14: Trastornos mentales y del comportamiento debidos al uso de cocaína', 1),
('F15', 'Trastornos mentales y del comportamiento debidos al uso de otros estimulantes, incluida la cafeína', @id_cronica, 1, 'Categoría CIE-10 F15: Trastornos mentales y del comportamiento debidos al uso de otros estimulantes, incluida la cafeína', 1),
('F00', 'Demencia en la enfermedad de Alzheimer (G30.–)', @id_cronica, 1, 'Categoría CIE-10 F00: Demencia en la enfermedad de Alzheimer (G30.–)', 1),
('F01', 'Demencia vascular', @id_cronica, 1, 'Categoría CIE-10 F01: Demencia vascular', 1),
('F02', 'Demencia en otras enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 F02: Demencia en otras enfermedades clasificadas en otra parte', 1),
('H53', 'Alteraciones de la visión', @id_cronica, 1, 'Categoría CIE-10 H53: Alteraciones de la visión', 1),
('H54', 'Ceguera y disminución de la agudeza visual', @id_cronica, 1, 'Categoría CIE-10 H54: Ceguera y disminución de la agudeza visual', 1),
('H49', 'Estrabismo paralítico', @id_cronica, 1, 'Categoría CIE-10 H49: Estrabismo paralítico', 1),
('H50', 'Otros estrabismos', @id_cronica, 1, 'Categoría CIE-10 H50: Otros estrabismos', 1),
('H51', 'Otros trastornos de los movimientos binoculares', @id_cronica, 1, 'Categoría CIE-10 H51: Otros trastornos de los movimientos binoculares', 1),
('H52', 'Trastornos de la acomodación y de la refracción', @id_cronica, 1, 'Categoría CIE-10 H52: Trastornos de la acomodación y de la refracción', 1),
('H46', 'Neuritis óptica', @id_cronica, 1, 'Categoría CIE-10 H46: Neuritis óptica', 1),
('H47', 'Otros trastornos del nervio óptico [II par] y de las vías ópticas', @id_cronica, 1, 'Categoría CIE-10 H47: Otros trastornos del nervio óptico [II par] y de las vías ópticas', 1),
('H48', 'Trastornos del nervio óptico [II par] y de las vías ópticas en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H48: Trastornos del nervio óptico [II par] y de las vías ópticas en enfermedades clasificadas en otra parte', 1),
('H43', 'Trastornos del cuerpo vítreo', @id_cronica, 1, 'Categoría CIE-10 H43: Trastornos del cuerpo vítreo', 1),
('H44', 'Trastornos del globo ocular', @id_cronica, 1, 'Categoría CIE-10 H44: Trastornos del globo ocular', 1),
('H45', 'Trastornos del cuerpo vítreo y del globo ocular en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H45: Trastornos del cuerpo vítreo y del globo ocular en enfermedades clasificadas en otra parte', 1),
('H40', 'Glaucoma', @id_cronica, 1, 'Categoría CIE-10 H40: Glaucoma', 1),
('H42', 'Glaucoma en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H42: Glaucoma en enfermedades clasificadas en otra parte', 1),
('H30', 'Inflamación coriorretiniana', @id_cronica, 1, 'Categoría CIE-10 H30: Inflamación coriorretiniana', 1),
('H31', 'Otros trastornos de la coroides', @id_cronica, 1, 'Categoría CIE-10 H31: Otros trastornos de la coroides', 1),
('H32', 'Trastornos coriorretinianos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H32: Trastornos coriorretinianos en enfermedades clasificadas en otra parte', 1),
('T79', 'Algunas complicaciones precoces de traumatismos, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 T79: Algunas complicaciones precoces de traumatismos, no clasificadas en otra parte', 1),
('H25', 'Catarata senil', @id_cronica, 1, 'Categoría CIE-10 H25: Catarata senil', 1),
('H26', 'Otras cataratas', @id_cronica, 1, 'Categoría CIE-10 H26: Otras cataratas', 1),
('H27', 'Otros trastornos del cristalino', @id_cronica, 1, 'Categoría CIE-10 H27: Otros trastornos del cristalino', 1),
('H28', 'Catarata y otros trastornos del cristalino en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H28: Catarata y otros trastornos del cristalino en enfermedades clasificadas en otra parte', 1),
('G20', 'Enfermedad de Parkinson', @id_cronica, 1, 'Categoría CIE-10 G20: Enfermedad de Parkinson', 1),
('G21', 'Parkinsonismo secundario', @id_cronica, 1, 'Categoría CIE-10 G21: Parkinsonismo secundario', 1),
('G22', 'Parkinsonismo en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G22: Parkinsonismo en enfermedades clasificadas en otra parte', 1),
('G23', 'Otras enfermedades degenerativas de los núcleos de la base', @id_cronica, 1, 'Categoría CIE-10 G23: Otras enfermedades degenerativas de los núcleos de la base', 1),
('G24', 'Distonía', @id_cronica, 1, 'Categoría CIE-10 G24: Distonía', 1),
('G25', 'Otros trastornos extrapiramidales y del movimiento', @id_cronica, 1, 'Categoría CIE-10 G25: Otros trastornos extrapiramidales y del movimiento', 1),
('G10', 'Enfermedad de Huntington', @id_cronica, 1, 'Categoría CIE-10 G10: Enfermedad de Huntington', 1),
('G11', 'Ataxia hereditaria', @id_cronica, 1, 'Categoría CIE-10 G11: Ataxia hereditaria', 1),
('G12', 'Atrofia muscular espinal y síndromes afines', @id_cronica, 1, 'Categoría CIE-10 G12: Atrofia muscular espinal y síndromes afines', 1),
('G13', 'Atrofias sistémicas que afectan primariamente el sistema nervioso central en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G13: Atrofias sistémicas que afectan primariamente el sistema nervioso central en enfermedades clasificadas en otra parte', 1),
('G00', 'Meningitis bacteriana, no clasificada en otra parte', @id_cronica, 1, 'Categoría CIE-10 G00: Meningitis bacteriana, no clasificada en otra parte', 1),
('G01', 'Meningitis en enfermedades bacterianas clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G01: Meningitis en enfermedades bacterianas clasificadas en otra parte', 1),
('G02', 'Meningitis en otras enfermedades infecciosas y parasitarias clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G02: Meningitis en otras enfermedades infecciosas y parasitarias clasificadas en otra parte', 1),
('G03', 'Meningitis debida a otras causas y a las no especificadas', @id_cronica, 1, 'Categoría CIE-10 G03: Meningitis debida a otras causas y a las no especificadas', 1),
('G04', 'Encefalitis, mielitis y encefalomielitis', @id_cronica, 1, 'Categoría CIE-10 G04: Encefalitis, mielitis y encefalomielitis', 1),
('G05', 'Encefalitis, mielitis y encefalomielitis en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G05: Encefalitis, mielitis y encefalomielitis en enfermedades clasificadas en otra parte', 1),
('S30', 'Traumatismo superficial del abdomen, de la región lumbosacra y de la pelvis', @id_aguda, 0, 'Categoría CIE-10 S30: Traumatismo superficial del abdomen, de la región lumbosacra y de la pelvis', 1),
('S31', 'Herida del abdomen, de la región lumbosacra y de la pelvis', @id_aguda, 0, 'Categoría CIE-10 S31: Herida del abdomen, de la región lumbosacra y de la pelvis', 1),
('S20', 'Traumatismo superficial del tórax', @id_aguda, 0, 'Categoría CIE-10 S20: Traumatismo superficial del tórax', 1),
('S21', 'Herida del tórax', @id_aguda, 0, 'Categoría CIE-10 S21: Herida del tórax', 1),
('S22', 'Fractura de las costillas, del esternón y de la columna torácica [dorsal]', @id_aguda, 0, 'Categoría CIE-10 S22: Fractura de las costillas, del esternón y de la columna torácica [dorsal]', 1),
('S23', 'Luxación, esguince y torcedura de articulaciones y ligamentos del tórax', @id_aguda, 0, 'Categoría CIE-10 S23: Luxación, esguince y torcedura de articulaciones y ligamentos del tórax', 1),
('S24', 'Traumatismo de nervios y de la médula espinal a nivel del tórax', @id_aguda, 0, 'Categoría CIE-10 S24: Traumatismo de nervios y de la médula espinal a nivel del tórax', 1),
('S10', 'Traumatismo superficial del cuello', @id_aguda, 0, 'Categoría CIE-10 S10: Traumatismo superficial del cuello', 1),
('S11', 'Herida del cuello', @id_aguda, 0, 'Categoría CIE-10 S11: Herida del cuello', 1),
('S12', 'Fractura del cuello', @id_aguda, 0, 'Categoría CIE-10 S12: Fractura del cuello', 1),
('S00', 'Traumatismo superficial de la cabeza', @id_aguda, 0, 'Categoría CIE-10 S00: Traumatismo superficial de la cabeza', 1),
('S01', 'Herida de la cabeza', @id_aguda, 0, 'Categoría CIE-10 S01: Herida de la cabeza', 1),
('S02', 'Fractura de huesos del cráneo y de la cara', @id_aguda, 0, 'Categoría CIE-10 S02: Fractura de huesos del cráneo y de la cara', 1),
('S03', 'Luxación, esguince y torcedura de articulaciones y de ligamentos de la cabeza', @id_aguda, 0, 'Categoría CIE-10 S03: Luxación, esguince y torcedura de articulaciones y de ligamentos de la cabeza', 1),
('S04', 'Traumatismo de nervios craneales', @id_aguda, 0, 'Categoría CIE-10 S04: Traumatismo de nervios craneales', 1),
('F90', 'Trastornos hipercinéticos', @id_cronica, 1, 'Categoría CIE-10 F90: Trastornos hipercinéticos', 1),
('F91', 'Trastornos de la conducta', @id_cronica, 1, 'Categoría CIE-10 F91: Trastornos de la conducta', 1),
('F92', 'Trastornos mixtos de la conducta y de las emociones', @id_cronica, 1, 'Categoría CIE-10 F92: Trastornos mixtos de la conducta y de las emociones', 1),
('F93', 'Trastornos emocionales de comienzo específico en la niñez', @id_cronica, 1, 'Categoría CIE-10 F93: Trastornos emocionales de comienzo específico en la niñez', 1),
('F94', 'Trastornos del comportamiento social de comienzo específico en la niñez y en la adolescencia', @id_cronica, 1, 'Categoría CIE-10 F94: Trastornos del comportamiento social de comienzo específico en la niñez y en la adolescencia', 1),
('F95', 'Trastornos por tics', @id_cronica, 1, 'Categoría CIE-10 F95: Trastornos por tics', 1),
('F98', 'Otros trastornos emocionales y del comportamiento que aparecen habitualmente en la niñez y en la adolescencia', @id_cronica, 1, 'Categoría CIE-10 F98: Otros trastornos emocionales y del comportamiento que aparecen habitualmente en la niñez y en la adolescencia', 1),
('F80', 'Trastornos específicos del desarrollo del habla y del lenguaje', @id_cronica, 1, 'Categoría CIE-10 F80: Trastornos específicos del desarrollo del habla y del lenguaje', 1),
('F81', 'Trastornos específicos del desarrollo de las habilidades escolares', @id_cronica, 1, 'Categoría CIE-10 F81: Trastornos específicos del desarrollo de las habilidades escolares', 1),
('F82', 'Trastorno específico del desarrollo de la función motriz', @id_cronica, 1, 'Categoría CIE-10 F82: Trastorno específico del desarrollo de la función motriz', 1),
('F83', 'Trastornos específicos mixtos del desarrollo', @id_cronica, 1, 'Categoría CIE-10 F83: Trastornos específicos mixtos del desarrollo', 1),
('F84', 'Trastornos generalizados del desarrollo', @id_cronica, 1, 'Categoría CIE-10 F84: Trastornos generalizados del desarrollo', 1),
('H93', 'Otros trastornos del oído, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 H93: Otros trastornos del oído, no clasificados en otra parte', 1),
('H94', 'Otros trastornos del oído en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 H94: Otros trastornos del oído en enfermedades clasificadas en otra parte', 1),
('H95', 'Trastornos del oído y de la apófisis mastoides consecutivos a procedimientos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 H95: Trastornos del oído y de la apófisis mastoides consecutivos a procedimientos, no clasificados en otra parte', 1),
('F70', 'Retraso mental leve', @id_cronica, 1, 'Categoría CIE-10 F70: Retraso mental leve', 1),
('F71', 'Retraso mental moderado', @id_cronica, 1, 'Categoría CIE-10 F71: Retraso mental moderado', 1),
('F72', 'Retraso mental grave', @id_cronica, 1, 'Categoría CIE-10 F72: Retraso mental grave', 1),
('F73', 'Retraso mental profundo', @id_cronica, 1, 'Categoría CIE-10 F73: Retraso mental profundo', 1),
('F78', 'Otros tipos de retraso mental', @id_cronica, 1, 'Categoría CIE-10 F78: Otros tipos de retraso mental', 1),
('F60', 'Trastornos específicos de la personalidad', @id_cronica, 1, 'Categoría CIE-10 F60: Trastornos específicos de la personalidad', 1),
('F61', 'Trastornos mixtos y otros trastornos de la personalidad', @id_cronica, 1, 'Categoría CIE-10 F61: Trastornos mixtos y otros trastornos de la personalidad', 1),
('F62', 'Cambios perdurables de la personalidad, no atribuibles a lesión o a enfermedad cerebral', @id_cronica, 1, 'Categoría CIE-10 F62: Cambios perdurables de la personalidad, no atribuibles a lesión o a enfermedad cerebral', 1),
('F50', 'Trastornos de la ingestión de alimentos', @id_cronica, 1, 'Categoría CIE-10 F50: Trastornos de la ingestión de alimentos', 1),
('F51', 'Trastornos no orgánicos del sueño', @id_cronica, 1, 'Categoría CIE-10 F51: Trastornos no orgánicos del sueño', 1),
('F52', 'Disfunción sexual no ocasionada por trastorno ni enfermedad orgánicos', @id_cronica, 1, 'Categoría CIE-10 F52: Disfunción sexual no ocasionada por trastorno ni enfermedad orgánicos', 1),
('F53', 'Trastornos mentales y del comportamiento asociados con el puerperio, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 F53: Trastornos mentales y del comportamiento asociados con el puerperio, no clasificados en otra parte', 1),
('F54', 'Factores psicológicos y del comportamiento asociados con trastornos o enfermedades clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 F54: Factores psicológicos y del comportamiento asociados con trastornos o enfermedades clasificados en otra parte', 1),
('F55', 'Abuso de sustancias que no producen dependencia', @id_cronica, 1, 'Categoría CIE-10 F55: Abuso de sustancias que no producen dependencia', 1),
('H55', 'Nistagmo y otros movimientos oculares irregulares', @id_cronica, 1, 'Categoría CIE-10 H55: Nistagmo y otros movimientos oculares irregulares', 1),
('H57', 'Otros trastornos del ojo y sus anexos', @id_cronica, 1, 'Categoría CIE-10 H57: Otros trastornos del ojo y sus anexos', 1),
('H58', 'Otros trastornos del ojo y sus anexos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H58: Otros trastornos del ojo y sus anexos en enfermedades clasificadas en otra parte', 1),
('H59', 'Trastornos del ojo y sus anexos consecutivos a procedimientos, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 H59: Trastornos del ojo y sus anexos consecutivos a procedimientos, no clasificados en otra parte', 1),
('A00', 'Cólera', @id_epidem, 0, 'Categoría CIE-10 A00: Cólera', 1),
('A01', 'Fiebres tifoidea y paratifoidea', @id_epidem, 0, 'Categoría CIE-10 A01: Fiebres tifoidea y paratifoidea', 1),
('A02', 'Otras infecciones debidas a Salmonella', @id_epidem, 0, 'Categoría CIE-10 A02: Otras infecciones debidas a Salmonella', 1),
('A03', 'Shigelosis', @id_epidem, 0, 'Categoría CIE-10 A03: Shigelosis', 1),
('A04', 'Otras infecciones intestinales bacterianas', @id_epidem, 0, 'Categoría CIE-10 A04: Otras infecciones intestinales bacterianas', 1),
('A05', 'Otras intoxicaciones alimentarias bacterianas, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 A05: Otras intoxicaciones alimentarias bacterianas, no clasificadas en otra parte', 1),
('A06', 'Amebiasis', @id_epidem, 0, 'Categoría CIE-10 A06: Amebiasis', 1),
('G90', 'Trastornos del sistema nervioso autónomo', @id_cronica, 1, 'Categoría CIE-10 G90: Trastornos del sistema nervioso autónomo', 1),
('G91', 'Hidrocéfalo', @id_cronica, 1, 'Categoría CIE-10 G91: Hidrocéfalo', 1),
('G92', 'Encefalopatía tóxica', @id_cronica, 1, 'Categoría CIE-10 G92: Encefalopatía tóxica', 1),
('G93', 'Otros trastornos del encéfalo', @id_cronica, 1, 'Categoría CIE-10 G93: Otros trastornos del encéfalo', 1),
('G94', 'Otros trastornos del encéfalo en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G94: Otros trastornos del encéfalo en enfermedades clasificadas en otra parte', 1),
('G95', 'Otras enfermedades de la médula espinal', @id_cronica, 1, 'Categoría CIE-10 G95: Otras enfermedades de la médula espinal', 1),
('G96', 'Otros trastornos del sistema nervioso central', @id_cronica, 1, 'Categoría CIE-10 G96: Otros trastornos del sistema nervioso central', 1),
('G80', 'Parálisis cerebral', @id_cronica, 1, 'Categoría CIE-10 G80: Parálisis cerebral', 1),
('G81', 'Hemiplejía', @id_cronica, 1, 'Categoría CIE-10 G81: Hemiplejía', 1),
('G82', 'Paraplejía y cuadriplejía', @id_cronica, 1, 'Categoría CIE-10 G82: Paraplejía y cuadriplejía', 1),
('G83', 'Otros síndromes paralíticos', @id_cronica, 1, 'Categoría CIE-10 G83: Otros síndromes paralíticos', 1),
('G70', 'Miastenia gravis y otros trastornos neuromusculares', @id_cronica, 1, 'Categoría CIE-10 G70: Miastenia gravis y otros trastornos neuromusculares', 1),
('G71', 'Trastornos musculares primarios', @id_cronica, 1, 'Categoría CIE-10 G71: Trastornos musculares primarios', 1),
('G72', 'Otras miopatías', @id_cronica, 1, 'Categoría CIE-10 G72: Otras miopatías', 1),
('G60', 'Neuropatía hereditaria e idiopática', @id_cronica, 1, 'Categoría CIE-10 G60: Neuropatía hereditaria e idiopática', 1),
('G61', 'Polineuropatía inflamatoria', @id_cronica, 1, 'Categoría CIE-10 G61: Polineuropatía inflamatoria', 1),
('G62', 'Otras polineuropatías', @id_cronica, 1, 'Categoría CIE-10 G62: Otras polineuropatías', 1),
('G63', 'Polineuropatías en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G63: Polineuropatías en enfermedades clasificadas en otra parte', 1),
('G64', 'Otros trastornos del sistema nervioso periférico', @id_cronica, 1, 'Categoría CIE-10 G64: Otros trastornos del sistema nervioso periférico', 1),
('G50', 'Trastornos del nervio trigémino', @id_cronica, 1, 'Categoría CIE-10 G50: Trastornos del nervio trigémino', 1),
('G51', 'Trastornos del nervio facial', @id_cronica, 1, 'Categoría CIE-10 G51: Trastornos del nervio facial', 1),
('G52', 'Trastornos de otros nervios craneales', @id_cronica, 1, 'Categoría CIE-10 G52: Trastornos de otros nervios craneales', 1),
('G53', 'Trastornos de los nervios craneales en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G53: Trastornos de los nervios craneales en enfermedades clasificadas en otra parte', 1),
('G40', 'Epilepsia', @id_cronica, 1, 'Categoría CIE-10 G40: Epilepsia', 1),
('G41', 'Estado de mal epiléptico', @id_cronica, 1, 'Categoría CIE-10 G41: Estado de mal epiléptico', 1),
('G43', 'Migraña', @id_cronica, 1, 'Categoría CIE-10 G43: Migraña', 1),
('H68', 'Inflamación y obstrucción de la trompa de Eustaquio', @id_aguda, 0, 'Categoría CIE-10 H68: Inflamación y obstrucción de la trompa de Eustaquio', 1),
('H69', 'Otros trastornos de la trompa de Eustaquio', @id_aguda, 0, 'Categoría CIE-10 H69: Otros trastornos de la trompa de Eustaquio', 1),
('H70', 'Mastoiditis y afecciones relacionadas', @id_aguda, 0, 'Categoría CIE-10 H70: Mastoiditis y afecciones relacionadas', 1),
('H71', 'Colesteatoma del oído medio', @id_aguda, 0, 'Categoría CIE-10 H71: Colesteatoma del oído medio', 1),
('H72', 'Perforación de la membrana timpánica', @id_aguda, 0, 'Categoría CIE-10 H72: Perforación de la membrana timpánica', 1),
('H73', 'Otros trastornos de la membrana timpánica', @id_aguda, 0, 'Categoría CIE-10 H73: Otros trastornos de la membrana timpánica', 1),
('H74', 'Otros trastornos del oído medio y de la apófisis mastoides', @id_aguda, 0, 'Categoría CIE-10 H74: Otros trastornos del oído medio y de la apófisis mastoides', 1),
('H75', 'Otros trastornos del oído medio y de la apófisis mastoides en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 H75: Otros trastornos del oído medio y de la apófisis mastoides en enfermedades clasificadas en otra parte', 1),
('G35', 'Esclerosis múltiple', @id_cronica, 1, 'Categoría CIE-10 G35: Esclerosis múltiple', 1),
('G36', 'Otras desmielinizaciones diseminadas agudas', @id_cronica, 1, 'Categoría CIE-10 G36: Otras desmielinizaciones diseminadas agudas', 1),
('G37', 'Otras enfermedades desmielinizantes del sistema nervioso central', @id_cronica, 1, 'Categoría CIE-10 G37: Otras enfermedades desmielinizantes del sistema nervioso central', 1),
('G30', 'Enfermedad de Alzheimer', @id_cronica, 1, 'Categoría CIE-10 G30: Enfermedad de Alzheimer', 1),
('G31', 'Otras enfermedades degenerativas del sistema nervioso, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G31: Otras enfermedades degenerativas del sistema nervioso, no clasificadas en otra parte', 1),
('G32', 'Otros trastornos degenerativos del sistema nervioso en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G32: Otros trastornos degenerativos del sistema nervioso en enfermedades clasificadas en otra parte', 1),
('D37', 'Tumor de comportamiento incierto o desconocido de la cavidad bucal y de los órganos digestivos', @id_cronica, 1, 'Categoría CIE-10 D37: Tumor de comportamiento incierto o desconocido de la cavidad bucal y de los órganos digestivos', 1),
('D38', 'Tumor de comportamiento incierto o desconocido del oído medio y de los órganos respiratorios e intratorácicos', @id_cronica, 1, 'Categoría CIE-10 D38: Tumor de comportamiento incierto o desconocido del oído medio y de los órganos respiratorios e intratorácicos', 1),
('D39', 'Tumor de comportamiento incierto o desconocido de los órganos genitales femeninos', @id_cronica, 1, 'Categoría CIE-10 D39: Tumor de comportamiento incierto o desconocido de los órganos genitales femeninos', 1),
('D40', 'Tumor de comportamiento incierto o desconocido de los órganos genitales masculinos', @id_cronica, 1, 'Categoría CIE-10 D40: Tumor de comportamiento incierto o desconocido de los órganos genitales masculinos', 1),
('D41', 'Tumor de comportamiento incierto o desconocido de los órganos urinarios', @id_cronica, 1, 'Categoría CIE-10 D41: Tumor de comportamiento incierto o desconocido de los órganos urinarios', 1),
('D42', 'Tumor de comportamiento incierto o desconocido de las meninges', @id_cronica, 1, 'Categoría CIE-10 D42: Tumor de comportamiento incierto o desconocido de las meninges', 1),
('D43', 'Tumor de comportamiento incierto o desconocido del encéfalo y del sistema nervioso central', @id_cronica, 1, 'Categoría CIE-10 D43: Tumor de comportamiento incierto o desconocido del encéfalo y del sistema nervioso central', 1),
('D10', 'Tumor benigno de la boca y de la faringe', @id_cronica, 1, 'Categoría CIE-10 D10: Tumor benigno de la boca y de la faringe', 1),
('D11', 'Tumor benigno de las glándulas salivales mayores', @id_cronica, 1, 'Categoría CIE-10 D11: Tumor benigno de las glándulas salivales mayores', 1),
('D12', 'Tumor benigno del colon, del recto, del conducto anal y del ano', @id_cronica, 1, 'Categoría CIE-10 D12: Tumor benigno del colon, del recto, del conducto anal y del ano', 1),
('D00', 'Carcinoma in situ de la cavidad bucal, del esófago y del estómago', @id_cronica, 1, 'Categoría CIE-10 D00: Carcinoma in situ de la cavidad bucal, del esófago y del estómago', 1),
('D01', 'Carcinoma in situ de otros órganos digestivos y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 D01: Carcinoma in situ de otros órganos digestivos y de los no especificados', 1),
('D02', 'Carcinoma in situ del sistema respiratorio y del oído medio', @id_cronica, 1, 'Categoría CIE-10 D02: Carcinoma in situ del sistema respiratorio y del oído medio', 1),
('D03', 'Melanoma in situ', @id_cronica, 1, 'Categoría CIE-10 D03: Melanoma in situ', 1),
('D04', 'Carcinoma in situ de la piel', @id_cronica, 1, 'Categoría CIE-10 D04: Carcinoma in situ de la piel', 1),
('D05', 'Carcinoma in situ de la mama', @id_cronica, 1, 'Categoría CIE-10 D05: Carcinoma in situ de la mama', 1),
('D06', 'Carcinoma in situ del cuello del útero', @id_cronica, 1, 'Categoría CIE-10 D06: Carcinoma in situ del cuello del útero', 1),
('C97', 'Tumores malignos (primarios) de sitios múltiples independientes', @id_cronica, 1, 'Categoría CIE-10 C97: Tumores malignos (primarios) de sitios múltiples independientes', 1),
('D70', 'Agranulocitosis', @id_cronica, 1, 'Categoría CIE-10 D70: Agranulocitosis', 1),
('D71', 'Trastornos funcionales de los polimorfonucleares neutrófilos', @id_cronica, 1, 'Categoría CIE-10 D71: Trastornos funcionales de los polimorfonucleares neutrófilos', 1),
('D72', 'Otros trastornos de los leucocitos', @id_cronica, 1, 'Categoría CIE-10 D72: Otros trastornos de los leucocitos', 1),
('D73', 'Enfermedades del bazo', @id_cronica, 1, 'Categoría CIE-10 D73: Enfermedades del bazo', 1),
('D74', 'Metahemoglobinemia', @id_cronica, 1, 'Categoría CIE-10 D74: Metahemoglobinemia', 1),
('D65', 'Coagulación intravascular diseminada [síndrome de desfibrinación]', @id_cronica, 1, 'Categoría CIE-10 D65: Coagulación intravascular diseminada [síndrome de desfibrinación]', 1),
('D66', 'Deficiencia hereditaria del factor VIII', @id_cronica, 1, 'Categoría CIE-10 D66: Deficiencia hereditaria del factor VIII', 1),
('D67', 'Deficiencia hereditaria del factor IX', @id_cronica, 1, 'Categoría CIE-10 D67: Deficiencia hereditaria del factor IX', 1),
('D68', 'Otros defectos de la coagulación', @id_cronica, 1, 'Categoría CIE-10 D68: Otros defectos de la coagulación', 1),
('D69', 'Púrpura y otras afecciones hemorrágicas', @id_cronica, 1, 'Categoría CIE-10 D69: Púrpura y otras afecciones hemorrágicas', 1),
('D60', 'Aplasia adquirida, exclusiva de la serie roja [eritroblastopenia]', @id_cronica, 1, 'Categoría CIE-10 D60: Aplasia adquirida, exclusiva de la serie roja [eritroblastopenia]', 1),
('D61', 'Otras anemias aplásticas', @id_cronica, 1, 'Categoría CIE-10 D61: Otras anemias aplásticas', 1),
('D62', 'Anemia posthemorrágica aguda', @id_cronica, 1, 'Categoría CIE-10 D62: Anemia posthemorrágica aguda', 1),
('D63', 'Anemia en enfermedades crónicas clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 D63: Anemia en enfermedades crónicas clasificadas en otra parte', 1),
('D64', 'Otras anemias', @id_cronica, 1, 'Categoría CIE-10 D64: Otras anemias', 1),
('D55', 'Anemia debida a trastornos enzimáticos', @id_cronica, 1, 'Categoría CIE-10 D55: Anemia debida a trastornos enzimáticos', 1),
('D56', 'Talasemia', @id_cronica, 1, 'Categoría CIE-10 D56: Talasemia', 1),
('D57', 'Trastornos falciformes', @id_cronica, 1, 'Categoría CIE-10 D57: Trastornos falciformes', 1),
('D58', 'Otras anemias hemolíticas hereditarias', @id_cronica, 1, 'Categoría CIE-10 D58: Otras anemias hemolíticas hereditarias', 1),
('D59', 'Anemia hemolítica adquirida', @id_cronica, 1, 'Categoría CIE-10 D59: Anemia hemolítica adquirida', 1),
('D50', 'Anemias por deficiencia de hierro', @id_cronica, 1, 'Categoría CIE-10 D50: Anemias por deficiencia de hierro', 1),
('D51', 'Anemia por deficiencia de vitamina B12', @id_cronica, 1, 'Categoría CIE-10 D51: Anemia por deficiencia de vitamina B12', 1),
('D52', 'Anemia por deficiencia de folatos', @id_cronica, 1, 'Categoría CIE-10 D52: Anemia por deficiencia de folatos', 1),
('D53', 'Otras anemias nutricionales', @id_cronica, 1, 'Categoría CIE-10 D53: Otras anemias nutricionales', 1),
('E20', 'Hipoparatiroidismo', @id_cronica, 1, 'Categoría CIE-10 E20: Hipoparatiroidismo', 1),
('E21', 'Hiperparatiroidismo y otros trastornos de la glándula paratiroides', @id_cronica, 1, 'Categoría CIE-10 E21: Hiperparatiroidismo y otros trastornos de la glándula paratiroides', 1),
('E22', 'Hiperfunción de la glándula hipófisis', @id_cronica, 1, 'Categoría CIE-10 E22: Hiperfunción de la glándula hipófisis', 1),
('E23', 'Hipofunción y otros trastornos de la glándula hipófisis', @id_cronica, 1, 'Categoría CIE-10 E23: Hipofunción y otros trastornos de la glándula hipófisis', 1),
('E24', 'Síndrome de Cushing', @id_cronica, 1, 'Categoría CIE-10 E24: Síndrome de Cushing', 1),
('E15', 'Coma hipoglicémico no diabético', @id_cronica, 1, 'Categoría CIE-10 E15: Coma hipoglicémico no diabético', 1),
('E16', 'Otros trastornos de la secreción interna del páncreas', @id_cronica, 1, 'Categoría CIE-10 E16: Otros trastornos de la secreción interna del páncreas', 1),
('E12', 'Diabetes mellitus asociada con desnutrición', @id_cronica, 1, 'Categoría CIE-10 E12: Diabetes mellitus asociada con desnutrición', 1),
('E13', 'Otras diabetes mellitus especificadas', @id_cronica, 1, 'Categoría CIE-10 E13: Otras diabetes mellitus especificadas', 1),
('E00', 'Síndrome congénito de deficiencia de yodo', @id_cronica, 1, 'Categoría CIE-10 E00: Síndrome congénito de deficiencia de yodo', 1),
('E01', 'Trastornos tiroideos vinculados a deficiencia de yodo y afecciones relacionadas', @id_cronica, 1, 'Categoría CIE-10 E01: Trastornos tiroideos vinculados a deficiencia de yodo y afecciones relacionadas', 1),
('E02', 'Hipotiroidismo subclínico por deficiencia de yodo', @id_cronica, 1, 'Categoría CIE-10 E02: Hipotiroidismo subclínico por deficiencia de yodo', 1),
('E04', 'Otros bocios no tóxicos', @id_cronica, 1, 'Categoría CIE-10 E04: Otros bocios no tóxicos', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);

INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
('E05', 'Tirotoxicosis [hipertiroidismo]', @id_cronica, 1, 'Categoría CIE-10 E05: Tirotoxicosis [hipertiroidismo]', 1),
('E06', 'Tiroiditis', @id_cronica, 1, 'Categoría CIE-10 E06: Tiroiditis', 1),
('F25', 'Trastornos esquizoafectivos', @id_cronica, 1, 'Categoría CIE-10 F25: Trastornos esquizoafectivos', 1),
('F28', 'Otros trastornos psicóticos de origen no orgánico', @id_cronica, 1, 'Categoría CIE-10 F28: Otros trastornos psicóticos de origen no orgánico', 1),
('F29', 'Psicosis de origen no orgánico, no especificada', @id_cronica, 1, 'Categoría CIE-10 F29: Psicosis de origen no orgánico, no especificada', 1),
('F16', 'Trastornos mentales y del comportamiento debidos al uso de alucinógenos', @id_cronica, 1, 'Categoría CIE-10 F16: Trastornos mentales y del comportamiento debidos al uso de alucinógenos', 1),
('F17', 'Trastornos mentales y del comportamiento debidos al uso de tabaco', @id_cronica, 1, 'Categoría CIE-10 F17: Trastornos mentales y del comportamiento debidos al uso de tabaco', 1),
('F18', 'Trastornos mentales y del comportamiento debidos al uso de disolventes volátiles', @id_cronica, 1, 'Categoría CIE-10 F18: Trastornos mentales y del comportamiento debidos al uso de disolventes volátiles', 1),
('F19', 'Trastornos mentales y del comportamiento debidos al uso de múltiples drogas y al uso de otras sustancias psicoactivas', @id_cronica, 1, 'Categoría CIE-10 F19: Trastornos mentales y del comportamiento debidos al uso de múltiples drogas y al uso de otras sustancias psicoactivas', 1),
('F03', 'Demencia, no especificada', @id_cronica, 1, 'Categoría CIE-10 F03: Demencia, no especificada', 1),
('F04', 'Síndrome amnésico orgánico, no inducido por alcohol o por otras sustancias psicoactivas', @id_cronica, 1, 'Categoría CIE-10 F04: Síndrome amnésico orgánico, no inducido por alcohol o por otras sustancias psicoactivas', 1),
('F05', 'Delirio, no inducido por alcohol o por otras sustancias psicoactivas', @id_cronica, 1, 'Categoría CIE-10 F05: Delirio, no inducido por alcohol o por otras sustancias psicoactivas', 1),
('F06', 'Otros trastornos mentales debidos a lesión y disfunción cerebral, y a enfermedad física', @id_cronica, 1, 'Categoría CIE-10 F06: Otros trastornos mentales debidos a lesión y disfunción cerebral, y a enfermedad física', 1),
('F07', 'Trastornos de la personalidad y del comportamiento debidos a enfermedad, lesión o disfunción cerebral', @id_cronica, 1, 'Categoría CIE-10 F07: Trastornos de la personalidad y del comportamiento debidos a enfermedad, lesión o disfunción cerebral', 1),
('F09', 'Trastorno mental orgánico o sintomático, no especificado', @id_cronica, 1, 'Categoría CIE-10 F09: Trastorno mental orgánico o sintomático, no especificado', 1),
('H33', 'Desprendimiento y desgarro de la retina', @id_cronica, 1, 'Categoría CIE-10 H33: Desprendimiento y desgarro de la retina', 1),
('H34', 'Oclusión vascular de la retina', @id_cronica, 1, 'Categoría CIE-10 H34: Oclusión vascular de la retina', 1),
('H35', 'Otros trastornos de la retina', @id_cronica, 1, 'Categoría CIE-10 H35: Otros trastornos de la retina', 1),
('H36', 'Trastornos de la retina en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 H36: Trastornos de la retina en enfermedades clasificadas en otra parte', 1),
('G26', 'Trastornos extrapiramidales y del movimiento en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G26: Trastornos extrapiramidales y del movimiento en enfermedades clasificadas en otra parte', 1),
('Z30', 'Atención para la anticoncepción', @id_aguda, 0, 'Categoría CIE-10 Z30: Atención para la anticoncepción', 1),
('Z31', 'Atención para la procreación', @id_aguda, 0, 'Categoría CIE-10 Z31: Atención para la procreación', 1),
('Z32', 'Examen y prueba del embarazo', @id_aguda, 0, 'Categoría CIE-10 Z32: Examen y prueba del embarazo', 1),
('Z33', 'Estado de embarazo, incidental', @id_aguda, 0, 'Categoría CIE-10 Z33: Estado de embarazo, incidental', 1),
('Z34', 'Supervisión de embarazo normal', @id_aguda, 0, 'Categoría CIE-10 Z34: Supervisión de embarazo normal', 1),
('Z35', 'Supervisión de embarazo de alto riesgo', @id_aguda, 0, 'Categoría CIE-10 Z35: Supervisión de embarazo de alto riesgo', 1),
('Z20', 'Contacto con y exposición a enfermedades transmisibles', @id_aguda, 0, 'Categoría CIE-10 Z20: Contacto con y exposición a enfermedades transmisibles', 1),
('Z21', 'Estado de infección asintomática por el virus de la inmunodeficiencia humana [VIH]', @id_aguda, 0, 'Categoría CIE-10 Z21: Estado de infección asintomática por el virus de la inmunodeficiencia humana [VIH]', 1),
('Z22', 'Portador de agente de enfermedad infecciosa', @id_aguda, 0, 'Categoría CIE-10 Z22: Portador de agente de enfermedad infecciosa', 1),
('Z00', 'Examen general e investigación de personas sin quejas o sin diagnóstico informado', @id_aguda, 0, 'Categoría CIE-10 Z00: Examen general e investigación de personas sin quejas o sin diagnóstico informado', 1),
('Z01', 'Otros exámenes especiales e investigaciones en personas sin quejas o sin diagnóstico informado', @id_aguda, 0, 'Categoría CIE-10 Z01: Otros exámenes especiales e investigaciones en personas sin quejas o sin diagnóstico informado', 1),
('Z02', 'Exámenes y contactos para fines administrativos', @id_aguda, 0, 'Categoría CIE-10 Z02: Exámenes y contactos para fines administrativos', 1),
('Z03', 'Observación y evaluación médicas por sospecha de enfermedades y afecciones', @id_aguda, 0, 'Categoría CIE-10 Z03: Observación y evaluación médicas por sospecha de enfermedades y afecciones', 1),
('Z04', 'Examen y observación por otras razones', @id_aguda, 0, 'Categoría CIE-10 Z04: Examen y observación por otras razones', 1),
('Z08', 'Examen de seguimiento consecutivo al tratamiento por tumor maligno', @id_aguda, 0, 'Categoría CIE-10 Z08: Examen de seguimiento consecutivo al tratamiento por tumor maligno', 1),
('T00', 'Traumatismos superficiales que afectan múltiples regiones del cuerpo', @id_aguda, 0, 'Categoría CIE-10 T00: Traumatismos superficiales que afectan múltiples regiones del cuerpo', 1),
('T01', 'Heridas que afectan múltiples regiones del cuerpo', @id_aguda, 0, 'Categoría CIE-10 T01: Heridas que afectan múltiples regiones del cuerpo', 1),
('S90', 'Traumatismo superficial del tobillo y del pie', @id_aguda, 0, 'Categoría CIE-10 S90: Traumatismo superficial del tobillo y del pie', 1),
('S91', 'Herida del tobillo y del pie', @id_aguda, 0, 'Categoría CIE-10 S91: Herida del tobillo y del pie', 1),
('S92', 'Fractura del pie, excepto del tobillo', @id_aguda, 0, 'Categoría CIE-10 S92: Fractura del pie, excepto del tobillo', 1),
('S93', 'Luxación, esguince y torcedura de articulaciones y ligamentos del tobillo y del pie', @id_aguda, 0, 'Categoría CIE-10 S93: Luxación, esguince y torcedura de articulaciones y ligamentos del tobillo y del pie', 1),
('S94', 'Traumatismo de nervios a nivel del pie y del tobillo', @id_aguda, 0, 'Categoría CIE-10 S94: Traumatismo de nervios a nivel del pie y del tobillo', 1),
('S80', 'Traumatismo superficial de la pierna', @id_aguda, 0, 'Categoría CIE-10 S80: Traumatismo superficial de la pierna', 1),
('S81', 'Herida de la pierna', @id_aguda, 0, 'Categoría CIE-10 S81: Herida de la pierna', 1),
('S82', 'Fractura de la pierna, inclusive el tobillo', @id_aguda, 0, 'Categoría CIE-10 S82: Fractura de la pierna, inclusive el tobillo', 1),
('S83', 'Luxación, esguince y torcedura de articulaciones y ligamentos de la rodilla', @id_aguda, 0, 'Categoría CIE-10 S83: Luxación, esguince y torcedura de articulaciones y ligamentos de la rodilla', 1),
('S70', 'Traumatismo superficial de la cadera y del muslo', @id_aguda, 0, 'Categoría CIE-10 S70: Traumatismo superficial de la cadera y del muslo', 1),
('S71', 'Herida de la cadera y del muslo', @id_aguda, 0, 'Categoría CIE-10 S71: Herida de la cadera y del muslo', 1),
('S72', 'Fractura del fémur', @id_aguda, 0, 'Categoría CIE-10 S72: Fractura del fémur', 1),
('S73', 'Luxación, esguince y torcedura de la articulación y de los ligamentos de la cadera', @id_aguda, 0, 'Categoría CIE-10 S73: Luxación, esguince y torcedura de la articulación y de los ligamentos de la cadera', 1),
('S60', 'Traumatismo superficial de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S60: Traumatismo superficial de la muñeca y de la mano', 1),
('S61', 'Herida de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S61: Herida de la muñeca y de la mano', 1),
('S62', 'Fractura a nivel de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S62: Fractura a nivel de la muñeca y de la mano', 1),
('S50', 'Traumatismo superficial del antebrazo y del codo', @id_aguda, 0, 'Categoría CIE-10 S50: Traumatismo superficial del antebrazo y del codo', 1),
('S51', 'Herida del antebrazo y del codo', @id_aguda, 0, 'Categoría CIE-10 S51: Herida del antebrazo y del codo', 1),
('S52', 'Fractura del antebrazo', @id_aguda, 0, 'Categoría CIE-10 S52: Fractura del antebrazo', 1),
('S53', 'Luxación, esguince y torcedura de articulaciones y ligamentos del codo', @id_aguda, 0, 'Categoría CIE-10 S53: Luxación, esguince y torcedura de articulaciones y ligamentos del codo', 1),
('S54', 'Traumatismo de nervios a nivel del antebrazo', @id_aguda, 0, 'Categoría CIE-10 S54: Traumatismo de nervios a nivel del antebrazo', 1),
('S40', 'Traumatismo superficial del hombro y del brazo', @id_aguda, 0, 'Categoría CIE-10 S40: Traumatismo superficial del hombro y del brazo', 1),
('S41', 'Herida del hombro y del brazo', @id_aguda, 0, 'Categoría CIE-10 S41: Herida del hombro y del brazo', 1),
('S42', 'Fractura del hombro y del brazo', @id_aguda, 0, 'Categoría CIE-10 S42: Fractura del hombro y del brazo', 1),
('S43', 'Luxación, esguince y torcedura de articulaciones y ligamentos de la cintura escapular', @id_aguda, 0, 'Categoría CIE-10 S43: Luxación, esguince y torcedura de articulaciones y ligamentos de la cintura escapular', 1),
('S44', 'Traumatismo de nervios a nivel del hombro y del brazo', @id_aguda, 0, 'Categoría CIE-10 S44: Traumatismo de nervios a nivel del hombro y del brazo', 1),
('I20', 'Angina de pecho', @id_cronica, 1, 'Categoría CIE-10 I20: Angina de pecho', 1),
('I21', 'Infarto agudo del miocardio', @id_cronica, 1, 'Categoría CIE-10 I21: Infarto agudo del miocardio', 1),
('I22', 'Infarto subsecuente del miocardio', @id_cronica, 1, 'Categoría CIE-10 I22: Infarto subsecuente del miocardio', 1),
('I23', 'Ciertas complicaciones presentes posteriores al infarto agudo del miocardio', @id_cronica, 1, 'Categoría CIE-10 I23: Ciertas complicaciones presentes posteriores al infarto agudo del miocardio', 1),
('I11', 'Enfermedad cardíaca hipertensiva', @id_cronica, 1, 'Categoría CIE-10 I11: Enfermedad cardíaca hipertensiva', 1),
('I12', 'Enfermedad renal hipertensiva', @id_cronica, 1, 'Categoría CIE-10 I12: Enfermedad renal hipertensiva', 1),
('I05', 'Enfermedades reumáticas de la válvula mitral', @id_cronica, 1, 'Categoría CIE-10 I05: Enfermedades reumáticas de la válvula mitral', 1),
('I06', 'Enfermedades reumáticas de la válvula aórtica', @id_cronica, 1, 'Categoría CIE-10 I06: Enfermedades reumáticas de la válvula aórtica', 1),
('I07', 'Enfermedades reumáticas de la válvula tricúspide', @id_cronica, 1, 'Categoría CIE-10 I07: Enfermedades reumáticas de la válvula tricúspide', 1),
('I08', 'Enfermedades valvulares múltiples', @id_cronica, 1, 'Categoría CIE-10 I08: Enfermedades valvulares múltiples', 1),
('I09', 'Otras enfermedades reumáticas del corazón', @id_cronica, 1, 'Categoría CIE-10 I09: Otras enfermedades reumáticas del corazón', 1),
('I00', 'Fiebre reumática sin mención de complicación cardíaca', @id_cronica, 1, 'Categoría CIE-10 I00: Fiebre reumática sin mención de complicación cardíaca', 1),
('I01', 'Fiebre reumática con complicación cardíaca', @id_cronica, 1, 'Categoría CIE-10 I01: Fiebre reumática con complicación cardíaca', 1),
('I02', 'Corea reumática', @id_cronica, 1, 'Categoría CIE-10 I02: Corea reumática', 1),
('J30', 'Rinitis alérgica y vasomotora', @id_aguda, 0, 'Categoría CIE-10 J30: Rinitis alérgica y vasomotora', 1),
('J31', 'Rinitis, rinofaringitis y faringitis crónicas', @id_aguda, 0, 'Categoría CIE-10 J31: Rinitis, rinofaringitis y faringitis crónicas', 1),
('J32', 'Sinusitis crónica', @id_aguda, 0, 'Categoría CIE-10 J32: Sinusitis crónica', 1),
('J33', 'Pólipo nasal', @id_aguda, 0, 'Categoría CIE-10 J33: Pólipo nasal', 1),
('J20', 'Bronquitis aguda', @id_aguda, 0, 'Categoría CIE-10 J20: Bronquitis aguda', 1),
('J21', 'Bronquiolitis aguda', @id_aguda, 0, 'Categoría CIE-10 J21: Bronquiolitis aguda', 1),
('J22', 'Infección aguda no especificada de las vías respiratorias inferiores', @id_aguda, 0, 'Categoría CIE-10 J22: Infección aguda no especificada de las vías respiratorias inferiores', 1),
('J09', 'Influenza debida a virus de la influenza aviar identificado', @id_aguda, 0, 'Categoría CIE-10 J09: Influenza debida a virus de la influenza aviar identificado', 1),
('J10', 'Influenza debida a otro virus de la influenza identificado', @id_aguda, 0, 'Categoría CIE-10 J10: Influenza debida a otro virus de la influenza identificado', 1),
('J11', 'Influenza debida a virus no identificado', @id_aguda, 0, 'Categoría CIE-10 J11: Influenza debida a virus no identificado', 1),
('J12', 'Neumonía viral, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 J12: Neumonía viral, no clasificada en otra parte', 1),
('J00', 'Rinofaringitis aguda [resfriado común]', @id_aguda, 0, 'Categoría CIE-10 J00: Rinofaringitis aguda [resfriado común]', 1),
('J01', 'Sinusitis aguda', @id_aguda, 0, 'Categoría CIE-10 J01: Sinusitis aguda', 1),
('J02', 'Faringitis aguda', @id_aguda, 0, 'Categoría CIE-10 J02: Faringitis aguda', 1),
('J03', 'Amigdalitis aguda', @id_aguda, 0, 'Categoría CIE-10 J03: Amigdalitis aguda', 1),
('J04', 'Laringitis y traqueítis agudas', @id_aguda, 0, 'Categoría CIE-10 J04: Laringitis y traqueítis agudas', 1),
('J05', 'Laringitis obstructiva aguda [crup] y epiglotitis', @id_aguda, 0, 'Categoría CIE-10 J05: Laringitis obstructiva aguda [crup] y epiglotitis', 1),
('K55', 'Trastornos vasculares de los intestinos', @id_cronica, 1, 'Categoría CIE-10 K55: Trastornos vasculares de los intestinos', 1),
('K56', 'Íleo paralítico y obstrucción intestinal sin hernia', @id_cronica, 1, 'Categoría CIE-10 K56: Íleo paralítico y obstrucción intestinal sin hernia', 1),
('K57', 'Enfermedad diverticular del intestino', @id_cronica, 1, 'Categoría CIE-10 K57: Enfermedad diverticular del intestino', 1),
('K58', 'Síndrome del colon irritable', @id_cronica, 1, 'Categoría CIE-10 K58: Síndrome del colon irritable', 1),
('K59', 'Otros trastornos funcionales del intestino', @id_cronica, 1, 'Categoría CIE-10 K59: Otros trastornos funcionales del intestino', 1),
('K60', 'Fisura y fístula de las regiones anal y rectal', @id_cronica, 1, 'Categoría CIE-10 K60: Fisura y fístula de las regiones anal y rectal', 1),
('K61', 'Absceso de las regiones anal y rectal', @id_cronica, 1, 'Categoría CIE-10 K61: Absceso de las regiones anal y rectal', 1),
('K50', 'Enfermedad de Crohn [enteritis regional]', @id_cronica, 1, 'Categoría CIE-10 K50: Enfermedad de Crohn [enteritis regional]', 1),
('K51', 'Colitis ulcerativa', @id_cronica, 1, 'Categoría CIE-10 K51: Colitis ulcerativa', 1),
('K52', 'Otras colitis y gastroenteritis no infecciosas', @id_cronica, 1, 'Categoría CIE-10 K52: Otras colitis y gastroenteritis no infecciosas', 1),
('K40', 'Hernia inguinal', @id_cronica, 1, 'Categoría CIE-10 K40: Hernia inguinal', 1),
('K41', 'Hernia femoral', @id_cronica, 1, 'Categoría CIE-10 K41: Hernia femoral', 1),
('K42', 'Hernia umbilical', @id_cronica, 1, 'Categoría CIE-10 K42: Hernia umbilical', 1),
('K43', 'Hernia ventral', @id_cronica, 1, 'Categoría CIE-10 K43: Hernia ventral', 1),
('K35', 'Apendicitis aguda', @id_cronica, 1, 'Categoría CIE-10 K35: Apendicitis aguda', 1),
('K36', 'Otros tipos de apendicitis', @id_cronica, 1, 'Categoría CIE-10 K36: Otros tipos de apendicitis', 1),
('K37', 'Apendicitis, no especificada', @id_cronica, 1, 'Categoría CIE-10 K37: Apendicitis, no especificada', 1),
('K38', 'Otras enfermedades del apéndice', @id_cronica, 1, 'Categoría CIE-10 K38: Otras enfermedades del apéndice', 1),
('K20', 'Esofagitis', @id_cronica, 1, 'Categoría CIE-10 K20: Esofagitis', 1),
('K21', 'Enfermedad del reflujo gastroesofágico', @id_cronica, 1, 'Categoría CIE-10 K21: Enfermedad del reflujo gastroesofágico', 1),
('K22', 'Otras enfermedades del esófago', @id_cronica, 1, 'Categoría CIE-10 K22: Otras enfermedades del esófago', 1),
('K00', 'Trastornos del desarrollo y de la erupción de los dientes', @id_aguda, 0, 'Categoría CIE-10 K00: Trastornos del desarrollo y de la erupción de los dientes', 1),
('K01', 'Dientes incluidos e impactados', @id_aguda, 0, 'Categoría CIE-10 K01: Dientes incluidos e impactados', 1),
('K02', 'Caries dental', @id_aguda, 0, 'Categoría CIE-10 K02: Caries dental', 1),
('K03', 'Otras enfermedades de los tejidos duros de los dientes', @id_aguda, 0, 'Categoría CIE-10 K03: Otras enfermedades de los tejidos duros de los dientes', 1),
('K04', 'Enfermedades de la pulpa y de los tejidos periapicales', @id_aguda, 0, 'Categoría CIE-10 K04: Enfermedades de la pulpa y de los tejidos periapicales', 1),
('K05', 'Gingivitis y enfermedades periodontales', @id_aguda, 0, 'Categoría CIE-10 K05: Gingivitis y enfermedades periodontales', 1),
('L40', 'Psoriasis', @id_cronica, 1, 'Categoría CIE-10 L40: Psoriasis', 1),
('L41', 'Parapsoriasis', @id_cronica, 1, 'Categoría CIE-10 L41: Parapsoriasis', 1),
('L42', 'Pitiriasis rosada', @id_cronica, 1, 'Categoría CIE-10 L42: Pitiriasis rosada', 1),
('L43', 'Liquen plano', @id_cronica, 1, 'Categoría CIE-10 L43: Liquen plano', 1),
('L44', 'Otros trastornos papuloescamosos', @id_cronica, 1, 'Categoría CIE-10 L44: Otros trastornos papuloescamosos', 1),
('L20', 'Dermatitis atópica', @id_cronica, 1, 'Categoría CIE-10 L20: Dermatitis atópica', 1),
('L21', 'Dermatitis seborreica', @id_cronica, 1, 'Categoría CIE-10 L21: Dermatitis seborreica', 1),
('L22', 'Dermatitis del pañal', @id_cronica, 1, 'Categoría CIE-10 L22: Dermatitis del pañal', 1),
('L23', 'Dermatitis alérgica de contacto', @id_cronica, 1, 'Categoría CIE-10 L23: Dermatitis alérgica de contacto', 1),
('L24', 'Dermatitis de contacto por irritantes', @id_cronica, 1, 'Categoría CIE-10 L24: Dermatitis de contacto por irritantes', 1),
('L25', 'Dermatitis de contacto, forma no especificada', @id_cronica, 1, 'Categoría CIE-10 L25: Dermatitis de contacto, forma no especificada', 1),
('L26', 'Dermatitis exfoliativa', @id_cronica, 1, 'Categoría CIE-10 L26: Dermatitis exfoliativa', 1),
('L10', 'Pénfigo', @id_aguda, 0, 'Categoría CIE-10 L10: Pénfigo', 1),
('L11', 'Otros trastornos acantolíticos', @id_aguda, 0, 'Categoría CIE-10 L11: Otros trastornos acantolíticos', 1),
('L12', 'Penfigoide', @id_aguda, 0, 'Categoría CIE-10 L12: Penfigoide', 1),
('L00', 'Síndrome estafilocócico de la piel escaldada', @id_aguda, 0, 'Categoría CIE-10 L00: Síndrome estafilocócico de la piel escaldada', 1),
('L01', 'Impétigo', @id_aguda, 0, 'Categoría CIE-10 L01: Impétigo', 1),
('L02', 'Absceso cutáneo, furúnculo y carbunco', @id_aguda, 0, 'Categoría CIE-10 L02: Absceso cutáneo, furúnculo y carbunco', 1),
('L03', 'Celulitis', @id_aguda, 0, 'Categoría CIE-10 L03: Celulitis', 1),
('L04', 'Linfadenitis aguda', @id_aguda, 0, 'Categoría CIE-10 L04: Linfadenitis aguda', 1),
('M30', 'Poliarteritis nudosa y afecciones relacionadas', @id_cronica, 1, 'Categoría CIE-10 M30: Poliarteritis nudosa y afecciones relacionadas', 1),
('M31', 'Otras vasculopatías necrotizantes', @id_cronica, 1, 'Categoría CIE-10 M31: Otras vasculopatías necrotizantes', 1),
('M32', 'Lupus eritematoso sistémico', @id_cronica, 1, 'Categoría CIE-10 M32: Lupus eritematoso sistémico', 1),
('M33', 'Dermatopolimiositis', @id_cronica, 1, 'Categoría CIE-10 M33: Dermatopolimiositis', 1),
('M34', 'Esclerosis sistémica', @id_cronica, 1, 'Categoría CIE-10 M34: Esclerosis sistémica', 1),
('M35', 'Otro compromiso sistémico del tejido conjuntivo', @id_cronica, 1, 'Categoría CIE-10 M35: Otro compromiso sistémico del tejido conjuntivo', 1),
('M36', 'Trastornos sistémicos del tejido conjuntivo en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M36: Trastornos sistémicos del tejido conjuntivo en enfermedades clasificadas en otra parte', 1),
('A90', 'Fiebre del dengue [dengue clásico]', @id_epidem, 0, 'Categoría CIE-10 A90: Fiebre del dengue [dengue clásico]', 1),
('A91', 'Fiebre del dengue hemorrágico', @id_epidem, 0, 'Categoría CIE-10 A91: Fiebre del dengue hemorrágico', 1),
('A92', 'Otras fiebres virales transmitidas por mosquitos', @id_epidem, 0, 'Categoría CIE-10 A92: Otras fiebres virales transmitidas por mosquitos', 1),
('A93', 'Otras fiebres virales transmitidas por artrópodos, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 A93: Otras fiebres virales transmitidas por artrópodos, no clasificadas en otra parte', 1),
('A80', 'Poliomielitis aguda', @id_epidem, 0, 'Categoría CIE-10 A80: Poliomielitis aguda', 1),
('A81', 'Infecciones del sistema nervioso central por virus atípico', @id_epidem, 0, 'Categoría CIE-10 A81: Infecciones del sistema nervioso central por virus atípico', 1),
('A82', 'Rabia', @id_epidem, 0, 'Categoría CIE-10 A82: Rabia', 1),
('A83', 'Encefalitis viral transmitida por mosquitos', @id_epidem, 0, 'Categoría CIE-10 A83: Encefalitis viral transmitida por mosquitos', 1),
('A84', 'Encefalitis viral transmitida por garrapatas', @id_epidem, 0, 'Categoría CIE-10 A84: Encefalitis viral transmitida por garrapatas', 1),
('A85', 'Otras encefalitis virales, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 A85: Otras encefalitis virales, no clasificadas en otra parte', 1),
('A75', 'Tifus', @id_epidem, 0, 'Categoría CIE-10 A75: Tifus', 1),
('A77', 'Fiebre maculosa [rickettsiosis transmitida por garrapatas]', @id_epidem, 0, 'Categoría CIE-10 A77: Fiebre maculosa [rickettsiosis transmitida por garrapatas]', 1),
('A78', 'Fiebre Q', @id_epidem, 0, 'Categoría CIE-10 A78: Fiebre Q', 1),
('A79', 'Otras rickettsiosis', @id_epidem, 0, 'Categoría CIE-10 A79: Otras rickettsiosis', 1),
('A70', 'Infección debida a Chlamydia psittaci', @id_epidem, 0, 'Categoría CIE-10 A70: Infección debida a Chlamydia psittaci', 1),
('A71', 'Tracoma', @id_epidem, 0, 'Categoría CIE-10 A71: Tracoma', 1),
('A74', 'Otras enfermedades causadas por clamidias', @id_epidem, 0, 'Categoría CIE-10 A74: Otras enfermedades causadas por clamidias', 1),
('A65', 'Sífilis no venérea', @id_epidem, 0, 'Categoría CIE-10 A65: Sífilis no venérea', 1),
('A66', 'Frambesia', @id_epidem, 0, 'Categoría CIE-10 A66: Frambesia', 1),
('A67', 'Pinta [carate]', @id_epidem, 0, 'Categoría CIE-10 A67: Pinta [carate]', 1),
('A68', 'Fiebres recurrentes', @id_epidem, 0, 'Categoría CIE-10 A68: Fiebres recurrentes', 1),
('A69', 'Otras infecciones causadas por espiroquetas', @id_epidem, 0, 'Categoría CIE-10 A69: Otras infecciones causadas por espiroquetas', 1),
('A50', 'Sífilis congénita', @id_epidem, 0, 'Categoría CIE-10 A50: Sífilis congénita', 1),
('A51', 'Sífilis precoz', @id_epidem, 0, 'Categoría CIE-10 A51: Sífilis precoz', 1),
('A52', 'Sífilis tardía', @id_epidem, 0, 'Categoría CIE-10 A52: Sífilis tardía', 1),
('A53', 'Otras sífilis y las no especificadas', @id_epidem, 0, 'Categoría CIE-10 A53: Otras sífilis y las no especificadas', 1),
('A30', 'Lepra [enfermedad de Hansen]', @id_epidem, 0, 'Categoría CIE-10 A30: Lepra [enfermedad de Hansen]', 1),
('A31', 'Infecciones debidas a otras micobacterias', @id_epidem, 0, 'Categoría CIE-10 A31: Infecciones debidas a otras micobacterias', 1),
('A32', 'Listeriosis', @id_epidem, 0, 'Categoría CIE-10 A32: Listeriosis', 1),
('A33', 'Tétanos neonatal', @id_epidem, 0, 'Categoría CIE-10 A33: Tétanos neonatal', 1),
('A34', 'Tétanos obstétrico', @id_epidem, 0, 'Categoría CIE-10 A34: Tétanos obstétrico', 1),
('A35', 'Otros tétanos', @id_epidem, 0, 'Categoría CIE-10 A35: Otros tétanos', 1),
('A20', 'Peste', @id_epidem, 0, 'Categoría CIE-10 A20: Peste', 1),
('A21', 'Tularemia', @id_epidem, 0, 'Categoría CIE-10 A21: Tularemia', 1),
('A22', 'Carbunco [ántrax]', @id_epidem, 0, 'Categoría CIE-10 A22: Carbunco [ántrax]', 1),
('A23', 'Brucelosis', @id_epidem, 0, 'Categoría CIE-10 A23: Brucelosis', 1),
('A24', 'Muermo y melioidosis', @id_epidem, 0, 'Categoría CIE-10 A24: Muermo y melioidosis', 1),
('A15', 'Tuberculosis respiratoria, confirmada bacteriológica e histológicamente', @id_epidem, 0, 'Categoría CIE-10 A15: Tuberculosis respiratoria, confirmada bacteriológica e histológicamente', 1),
('A16', 'Tuberculosis respiratoria, no confirmada bacteriológica o histológicamente', @id_epidem, 0, 'Categoría CIE-10 A16: Tuberculosis respiratoria, no confirmada bacteriológica o histológicamente', 1),
('A17', 'Tuberculosis del sistema nervioso', @id_epidem, 0, 'Categoría CIE-10 A17: Tuberculosis del sistema nervioso', 1),
('A18', 'Tuberculosis de otros órganos', @id_epidem, 0, 'Categoría CIE-10 A18: Tuberculosis de otros órganos', 1),
('A19', 'Tuberculosis miliar', @id_epidem, 0, 'Categoría CIE-10 A19: Tuberculosis miliar', 1),
('N20', 'Cálculo del riñón y del uréter', @id_aguda, 0, 'Categoría CIE-10 N20: Cálculo del riñón y del uréter', 1),
('N21', 'Cálculo de las vías urinarias inferiores', @id_aguda, 0, 'Categoría CIE-10 N21: Cálculo de las vías urinarias inferiores', 1),
('N22', 'Cálculo de las vías urinarias en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 N22: Cálculo de las vías urinarias en enfermedades clasificadas en otra parte', 1),
('N23', 'Cólico renal, no especificado', @id_aguda, 0, 'Categoría CIE-10 N23: Cólico renal, no especificado', 1),
('N17', 'Insuficiencia renal aguda', @id_aguda, 0, 'Categoría CIE-10 N17: Insuficiencia renal aguda', 1),
('N18', 'Insuficiencia renal crónica', @id_cronica, 1, 'Categoría CIE-10 N18: Insuficiencia renal crónica', 1),
('N19', 'Insuficiencia renal no especificada', @id_cronica, 1, 'Categoría CIE-10 N19: Insuficiencia renal no especificada', 1),
('N10', 'Nefritis tubulointersticial aguda', @id_aguda, 0, 'Categoría CIE-10 N10: Nefritis tubulointersticial aguda', 1),
('N11', 'Nefritis tubulointersticial crónica', @id_aguda, 0, 'Categoría CIE-10 N11: Nefritis tubulointersticial crónica', 1),
('N12', 'Nefritis tubulointersticial, no especificada como aguda o crónica', @id_aguda, 0, 'Categoría CIE-10 N12: Nefritis tubulointersticial, no especificada como aguda o crónica', 1),
('N13', 'Uropatía obstructiva y por reflujo', @id_aguda, 0, 'Categoría CIE-10 N13: Uropatía obstructiva y por reflujo', 1),
('N14', 'Afecciones tubulares y tubulointersticiales inducidas por drogas y por metales pesados', @id_aguda, 0, 'Categoría CIE-10 N14: Afecciones tubulares y tubulointersticiales inducidas por drogas y por metales pesados', 1),
('N00', 'Síndrome nefrítico agudo', @id_aguda, 0, 'Categoría CIE-10 N00: Síndrome nefrítico agudo', 1),
('N01', 'Síndrome nefrítico rápidamente progresivo', @id_aguda, 0, 'Categoría CIE-10 N01: Síndrome nefrítico rápidamente progresivo', 1),
('N02', 'Hematuria recurrente y persistente', @id_aguda, 0, 'Categoría CIE-10 N02: Hematuria recurrente y persistente', 1),
('N03', 'Síndrome nefrítico crónico', @id_aguda, 0, 'Categoría CIE-10 N03: Síndrome nefrítico crónico', 1),
('N04', 'Síndrome nefrótico', @id_aguda, 0, 'Categoría CIE-10 N04: Síndrome nefrótico', 1),
('N05', 'Síndrome nefrítico no especificado', @id_aguda, 0, 'Categoría CIE-10 N05: Síndrome nefrítico no especificado', 1),
('N06', 'Proteinuria aislada con lesión morfológica especificada', @id_aguda, 0, 'Categoría CIE-10 N06: Proteinuria aislada con lesión morfológica especificada', 1),
('O30', 'Embarazo múltiple', @id_aguda, 0, 'Categoría CIE-10 O30: Embarazo múltiple', 1),
('O31', 'Complicaciones específicas del embarazo múltiple', @id_aguda, 0, 'Categoría CIE-10 O31: Complicaciones específicas del embarazo múltiple', 1),
('O32', 'Atención materna por presentación anormal del feto, conocida o presunta', @id_aguda, 0, 'Categoría CIE-10 O32: Atención materna por presentación anormal del feto, conocida o presunta', 1),
('O33', 'Atención materna por desproporción conocida o presunta', @id_aguda, 0, 'Categoría CIE-10 O33: Atención materna por desproporción conocida o presunta', 1),
('O34', 'Atención materna por anormalidades conocidas o presuntas de los órganos pelvianos de la madre', @id_aguda, 0, 'Categoría CIE-10 O34: Atención materna por anormalidades conocidas o presuntas de los órganos pelvianos de la madre', 1),
('G06', 'Absceso y granuloma intracraneal e intrarraquídeo', @id_cronica, 1, 'Categoría CIE-10 G06: Absceso y granuloma intracraneal e intrarraquídeo', 1),
('G07', 'Absceso y granuloma intracraneal e intrarraquídeo en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G07: Absceso y granuloma intracraneal e intrarraquídeo en enfermedades clasificadas en otra parte', 1),
('G08', 'Flebitis y tromboflebitis intracraneal e intrarraquídea', @id_cronica, 1, 'Categoría CIE-10 G08: Flebitis y tromboflebitis intracraneal e intrarraquídea', 1),
('G09', 'Secuelas de enfermedades inflamatorias del sistema nervioso central', @id_cronica, 1, 'Categoría CIE-10 G09: Secuelas de enfermedades inflamatorias del sistema nervioso central', 1),
('S32', 'Fractura de la columna lumbar y de la pelvis', @id_aguda, 0, 'Categoría CIE-10 S32: Fractura de la columna lumbar y de la pelvis', 1),
('S33', 'Luxación, esguince y torcedura de articulaciones y ligamentos de la columna lumbar y de la pelvis', @id_aguda, 0, 'Categoría CIE-10 S33: Luxación, esguince y torcedura de articulaciones y ligamentos de la columna lumbar y de la pelvis', 1),
('S34', 'Traumatismo de los nervios y de la médula espinal lumbar, a nivel del abdomen, de la región lumbosacra y de la pelvis', @id_aguda, 0, 'Categoría CIE-10 S34: Traumatismo de los nervios y de la médula espinal lumbar, a nivel del abdomen, de la región lumbosacra y de la pelvis', 1),
('S35', 'Traumatismo de vasos sanguíneos a nivel del abdomen, de la región lumbosacra y de la pelvis', @id_aguda, 0, 'Categoría CIE-10 S35: Traumatismo de vasos sanguíneos a nivel del abdomen, de la región lumbosacra y de la pelvis', 1),
('S36', 'Traumatismo de órganos intraabdominales', @id_aguda, 0, 'Categoría CIE-10 S36: Traumatismo de órganos intraabdominales', 1),
('S37', 'Traumatismo del aparato urinario y de los órganos pélvicos', @id_aguda, 0, 'Categoría CIE-10 S37: Traumatismo del aparato urinario y de los órganos pélvicos', 1),
('S38', 'Traumatismo por aplastamiento y amputación traumática de parte del abdomen, de la región lumbosacra y de la pelvis', @id_aguda, 0, 'Categoría CIE-10 S38: Traumatismo por aplastamiento y amputación traumática de parte del abdomen, de la región lumbosacra y de la pelvis', 1),
('S39', 'Otros traumatismos y los no especificados del abdomen, de la región lumbosacra y de la pelvis', @id_aguda, 0, 'Categoría CIE-10 S39: Otros traumatismos y los no especificados del abdomen, de la región lumbosacra y de la pelvis', 1),
('S25', 'Traumatismo de vasos sanguíneos del tórax', @id_aguda, 0, 'Categoría CIE-10 S25: Traumatismo de vasos sanguíneos del tórax', 1),
('S26', 'Traumatismo del corazón', @id_aguda, 0, 'Categoría CIE-10 S26: Traumatismo del corazón', 1),
('S27', 'Traumatismo de otros órganos intratorácicos y de los no especificados', @id_aguda, 0, 'Categoría CIE-10 S27: Traumatismo de otros órganos intratorácicos y de los no especificados', 1),
('S28', 'Traumatismo por aplastamiento del tórax y amputación traumática de parte del tórax', @id_aguda, 0, 'Categoría CIE-10 S28: Traumatismo por aplastamiento del tórax y amputación traumática de parte del tórax', 1),
('S29', 'Otros traumatismos y los no especificados del tórax', @id_aguda, 0, 'Categoría CIE-10 S29: Otros traumatismos y los no especificados del tórax', 1),
('O20', 'Hemorragia precoz del embarazo', @id_aguda, 0, 'Categoría CIE-10 O20: Hemorragia precoz del embarazo', 1),
('O21', 'Vómitos excesivos en el embarazo', @id_aguda, 0, 'Categoría CIE-10 O21: Vómitos excesivos en el embarazo', 1),
('O22', 'Complicaciones venosas en el embarazo', @id_aguda, 0, 'Categoría CIE-10 O22: Complicaciones venosas en el embarazo', 1),
('O23', 'Infección de las vías genitourinarias en el embarazo', @id_aguda, 0, 'Categoría CIE-10 O23: Infección de las vías genitourinarias en el embarazo', 1),
('O24', 'Diabetes mellitus en el embarazo', @id_aguda, 0, 'Categoría CIE-10 O24: Diabetes mellitus en el embarazo', 1),
('O25', 'Desnutrición en el embarazo', @id_aguda, 0, 'Categoría CIE-10 O25: Desnutrición en el embarazo', 1),
('O26', 'Atención a la madre por otras complicaciones principalmente relacionadas con el embarazo', @id_aguda, 0, 'Categoría CIE-10 O26: Atención a la madre por otras complicaciones principalmente relacionadas con el embarazo', 1),
('S13', 'Luxación, esguince y torcedura de articulaciones y ligamentos del cuello', @id_aguda, 0, 'Categoría CIE-10 S13: Luxación, esguince y torcedura de articulaciones y ligamentos del cuello', 1),
('S14', 'Traumatismo de la médula espinal y de nervios a nivel del cuello', @id_aguda, 0, 'Categoría CIE-10 S14: Traumatismo de la médula espinal y de nervios a nivel del cuello', 1),
('S15', 'Traumatismo de vasos sanguíneos a nivel del cuello', @id_aguda, 0, 'Categoría CIE-10 S15: Traumatismo de vasos sanguíneos a nivel del cuello', 1),
('S16', 'Traumatismo de tendón y músculos a nivel del cuello', @id_aguda, 0, 'Categoría CIE-10 S16: Traumatismo de tendón y músculos a nivel del cuello', 1),
('S17', 'Traumatismo por aplastamiento del cuello', @id_aguda, 0, 'Categoría CIE-10 S17: Traumatismo por aplastamiento del cuello', 1),
('S18', 'Amputación traumática a nivel del cuello', @id_aguda, 0, 'Categoría CIE-10 S18: Amputación traumática a nivel del cuello', 1),
('S19', 'Otros traumatismos y los no especificados del cuello', @id_aguda, 0, 'Categoría CIE-10 S19: Otros traumatismos y los no especificados del cuello', 1),
('S05', 'Traumatismo del ojo y de la órbita', @id_aguda, 0, 'Categoría CIE-10 S05: Traumatismo del ojo y de la órbita', 1),
('S06', 'Traumatismo intracraneal', @id_aguda, 0, 'Categoría CIE-10 S06: Traumatismo intracraneal', 1),
('S07', 'Traumatismo por aplastamiento de la cabeza', @id_aguda, 0, 'Categoría CIE-10 S07: Traumatismo por aplastamiento de la cabeza', 1),
('S08', 'Amputación traumática de parte de la cabeza', @id_aguda, 0, 'Categoría CIE-10 S08: Amputación traumática de parte de la cabeza', 1),
('S09', 'Otros traumatismos y los no especificados de la cabeza', @id_aguda, 0, 'Categoría CIE-10 S09: Otros traumatismos y los no especificados de la cabeza', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);

INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
('O10', 'Hipertensión preexistente que complica el embarazo, el parto y el puerperio', @id_aguda, 0, 'Categoría CIE-10 O10: Hipertensión preexistente que complica el embarazo, el parto y el puerperio', 1),
('O11', 'Trastornos hipertensivos preexistentes, con proteinuria agregada', @id_aguda, 0, 'Categoría CIE-10 O11: Trastornos hipertensivos preexistentes, con proteinuria agregada', 1),
('O12', 'Edema y proteinuria gestacionales [inducidos por el embarazo] sin hipertensión', @id_aguda, 0, 'Categoría CIE-10 O12: Edema y proteinuria gestacionales [inducidos por el embarazo] sin hipertensión', 1),
('O13', 'Hipertensión gestacional [inducida por el embarazo] sin proteinuria significativa', @id_aguda, 0, 'Categoría CIE-10 O13: Hipertensión gestacional [inducida por el embarazo] sin proteinuria significativa', 1),
('O14', 'Hipertensión gestacional [inducida por el embarazo] con proteinuria significativa', @id_aguda, 0, 'Categoría CIE-10 O14: Hipertensión gestacional [inducida por el embarazo] con proteinuria significativa', 1),
('F88', 'Otros trastornos del desarrollo psicológico', @id_cronica, 1, 'Categoría CIE-10 F88: Otros trastornos del desarrollo psicológico', 1),
('F89', 'Trastorno del desarrollo psicológico, no especificado', @id_cronica, 1, 'Categoría CIE-10 F89: Trastorno del desarrollo psicológico, no especificado', 1),
('O00', 'Embarazo ectópico', @id_aguda, 0, 'Categoría CIE-10 O00: Embarazo ectópico', 1),
('O01', 'Mola hidatiforme', @id_aguda, 0, 'Categoría CIE-10 O01: Mola hidatiforme', 1),
('O02', 'Otros productos anormales de la concepción', @id_aguda, 0, 'Categoría CIE-10 O02: Otros productos anormales de la concepción', 1),
('O03', 'Aborto espontáneo', @id_aguda, 0, 'Categoría CIE-10 O03: Aborto espontáneo', 1),
('O04', 'Aborto médico', @id_aguda, 0, 'Categoría CIE-10 O04: Aborto médico', 1),
('O05', 'Otro aborto', @id_aguda, 0, 'Categoría CIE-10 O05: Otro aborto', 1),
('O06', 'Aborto no especificado', @id_aguda, 0, 'Categoría CIE-10 O06: Aborto no especificado', 1),
('O07', 'Intento fallido de aborto', @id_aguda, 0, 'Categoría CIE-10 O07: Intento fallido de aborto', 1),
('D80', 'Inmunodeficiencia con predominio de defectos de los anticuerpos', @id_cronica, 1, 'Categoría CIE-10 D80: Inmunodeficiencia con predominio de defectos de los anticuerpos', 1),
('D81', 'Inmunodeficiencias combinadas', @id_cronica, 1, 'Categoría CIE-10 D81: Inmunodeficiencias combinadas', 1),
('D82', 'Inmunodeficiencia asociada con otros defectos mayores', @id_cronica, 1, 'Categoría CIE-10 D82: Inmunodeficiencia asociada con otros defectos mayores', 1),
('D83', 'Inmunodeficiencia variable común', @id_cronica, 1, 'Categoría CIE-10 D83: Inmunodeficiencia variable común', 1),
('D84', 'Otras inmunodeficiencias', @id_cronica, 1, 'Categoría CIE-10 D84: Otras inmunodeficiencias', 1),
('D86', 'Sarcoidosis', @id_cronica, 1, 'Categoría CIE-10 D86: Sarcoidosis', 1),
('D89', 'Otros trastornos que afectan el mecanismo de la inmunidad, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 D89: Otros trastornos que afectan el mecanismo de la inmunidad, no clasificados en otra parte', 1),
('P70', 'Trastornos transitorios del metabolismo de los carbohidratos específicos del feto y del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P70: Trastornos transitorios del metabolismo de los carbohidratos específicos del feto y del recién nacido', 1),
('P71', 'Trastornos neonatales transitorios del metabolismo del calcio y del magnesio', @id_aguda, 0, 'Categoría CIE-10 P71: Trastornos neonatales transitorios del metabolismo del calcio y del magnesio', 1),
('P72', 'Otros trastornos endocrinos neonatales transitorios', @id_aguda, 0, 'Categoría CIE-10 P72: Otros trastornos endocrinos neonatales transitorios', 1),
('P74', 'Otras alteraciones metabólicas y electrolíticas neonatales transitorias', @id_aguda, 0, 'Categoría CIE-10 P74: Otras alteraciones metabólicas y electrolíticas neonatales transitorias', 1),
('P50', 'Pérdida de sangre fetal', @id_aguda, 0, 'Categoría CIE-10 P50: Pérdida de sangre fetal', 1),
('P51', 'Hemorragia umbilical del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P51: Hemorragia umbilical del recién nacido', 1),
('P52', 'Hemorragia intracraneal no traumática del feto y del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P52: Hemorragia intracraneal no traumática del feto y del recién nacido', 1),
('P53', 'Enfermedad hemorrágica del feto y del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P53: Enfermedad hemorrágica del feto y del recién nacido', 1),
('P35', 'Enfermedades virales congénitas', @id_aguda, 0, 'Categoría CIE-10 P35: Enfermedades virales congénitas', 1),
('P36', 'Sepsis bacteriana del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P36: Sepsis bacteriana del recién nacido', 1),
('P37', 'Otras enfermedades infecciosas y parasitarias congénitas', @id_aguda, 0, 'Categoría CIE-10 P37: Otras enfermedades infecciosas y parasitarias congénitas', 1),
('P38', 'Onfalitis del recién nacido con o sin hemorragia leve', @id_aguda, 0, 'Categoría CIE-10 P38: Onfalitis del recién nacido con o sin hemorragia leve', 1),
('P39', 'Otras infecciones específicas del período perinatal', @id_aguda, 0, 'Categoría CIE-10 P39: Otras infecciones específicas del período perinatal', 1),
('F79', 'Retraso mental, no especificado', @id_cronica, 1, 'Categoría CIE-10 F79: Retraso mental, no especificado', 1),
('P20', 'Hipoxia intrauterina', @id_aguda, 0, 'Categoría CIE-10 P20: Hipoxia intrauterina', 1),
('P21', 'Asfixia del nacimiento', @id_aguda, 0, 'Categoría CIE-10 P21: Asfixia del nacimiento', 1),
('P22', 'Dificultad respiratoria del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P22: Dificultad respiratoria del recién nacido', 1),
('P23', 'Neumonía congénita', @id_aguda, 0, 'Categoría CIE-10 P23: Neumonía congénita', 1),
('F63', 'Trastornos de los hábitos y de los impulsos', @id_cronica, 1, 'Categoría CIE-10 F63: Trastornos de los hábitos y de los impulsos', 1),
('F64', 'Trastornos de la identidad de género', @id_cronica, 1, 'Categoría CIE-10 F64: Trastornos de la identidad de género', 1),
('F65', 'Trastornos de la preferencia sexual', @id_cronica, 1, 'Categoría CIE-10 F65: Trastornos de la preferencia sexual', 1),
('F66', 'Trastornos psicológicos y del comportamiento asociados con el desarrollo y con la orientación sexuales', @id_cronica, 1, 'Categoría CIE-10 F66: Trastornos psicológicos y del comportamiento asociados con el desarrollo y con la orientación sexuales', 1),
('F68', 'Otros trastornos de la personalidad y del comportamiento en adultos', @id_cronica, 1, 'Categoría CIE-10 F68: Otros trastornos de la personalidad y del comportamiento en adultos', 1),
('F69', 'Trastorno de la personalidad y del comportamiento en adultos, no especificado', @id_cronica, 1, 'Categoría CIE-10 F69: Trastorno de la personalidad y del comportamiento en adultos, no especificado', 1),
('F59', 'Síndromes del comportamiento asociados con alteraciones fisiológicas y factores físicos, no especificados', @id_cronica, 1, 'Categoría CIE-10 F59: Síndromes del comportamiento asociados con alteraciones fisiológicas y factores físicos, no especificados', 1),
('P10', 'Hemorragia y laceración intracraneal debidas a traumatismo del nacimiento', @id_aguda, 0, 'Categoría CIE-10 P10: Hemorragia y laceración intracraneal debidas a traumatismo del nacimiento', 1),
('P11', 'Otros traumatismos del nacimiento en el sistema nervioso central', @id_aguda, 0, 'Categoría CIE-10 P11: Otros traumatismos del nacimiento en el sistema nervioso central', 1),
('P12', 'Traumatismo del nacimiento en el cuero cabelludo', @id_aguda, 0, 'Categoría CIE-10 P12: Traumatismo del nacimiento en el cuero cabelludo', 1),
('P13', 'Traumatismo del esqueleto durante el nacimiento', @id_aguda, 0, 'Categoría CIE-10 P13: Traumatismo del esqueleto durante el nacimiento', 1),
('P14', 'Traumatismo del sistema nervioso periférico durante el nacimiento', @id_aguda, 0, 'Categoría CIE-10 P14: Traumatismo del sistema nervioso periférico durante el nacimiento', 1),
('P15', 'Otros traumatismos del nacimiento', @id_aguda, 0, 'Categoría CIE-10 P15: Otros traumatismos del nacimiento', 1),
('A07', 'Otras enfermedades intestinales debidas a protozoarios', @id_epidem, 0, 'Categoría CIE-10 A07: Otras enfermedades intestinales debidas a protozoarios', 1),
('A08', 'Infecciones intestinales debidas a virus y otros organismos especificados', @id_epidem, 0, 'Categoría CIE-10 A08: Infecciones intestinales debidas a virus y otros organismos especificados', 1),
('A09', 'Diarrea y gastroenteritis de presunto origen infeccioso', @id_epidem, 0, 'Categoría CIE-10 A09: Diarrea y gastroenteritis de presunto origen infeccioso', 1),
('G97', 'Trastornos del sistema nervioso consecutivos a procedimientos, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 G97: Trastornos del sistema nervioso consecutivos a procedimientos, no clasificados en otra parte', 1),
('G98', 'Otros trastornos del sistema nervioso, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 G98: Otros trastornos del sistema nervioso, no clasificados en otra parte', 1),
('G99', 'Otros trastornos del sistema nervioso en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G99: Otros trastornos del sistema nervioso en enfermedades clasificadas en otra parte', 1),
('P05', 'Retardo del crecimiento fetal y desnutrición fetal', @id_aguda, 0, 'Categoría CIE-10 P05: Retardo del crecimiento fetal y desnutrición fetal', 1),
('P00', 'Feto y recién nacido afectados por condiciones de la madre no necesariamente relacionadas con el embarazo presente', @id_aguda, 0, 'Categoría CIE-10 P00: Feto y recién nacido afectados por condiciones de la madre no necesariamente relacionadas con el embarazo presente', 1),
('P01', 'Feto y recién nacido afectados por complicaciones maternas del embarazo', @id_aguda, 0, 'Categoría CIE-10 P01: Feto y recién nacido afectados por complicaciones maternas del embarazo', 1),
('P02', 'Feto y recién nacido afectados por complicaciones de la placenta, del cordón umbilical y de las membranas', @id_aguda, 0, 'Categoría CIE-10 P02: Feto y recién nacido afectados por complicaciones de la placenta, del cordón umbilical y de las membranas', 1),
('P03', 'Feto y recién nacido afectados por otras complicaciones del trabajo de parto y del parto', @id_aguda, 0, 'Categoría CIE-10 P03: Feto y recién nacido afectados por otras complicaciones del trabajo de parto y del parto', 1),
('P04', 'Feto y recién nacido afectados por influencias nocivas transmitidas a través de la placenta o de la leche materna', @id_aguda, 0, 'Categoría CIE-10 P04: Feto y recién nacido afectados por influencias nocivas transmitidas a través de la placenta o de la leche materna', 1),
('G54', 'Trastornos de las raíces y de los plexos nerviosos', @id_cronica, 1, 'Categoría CIE-10 G54: Trastornos de las raíces y de los plexos nerviosos', 1),
('G55', 'Compresiones de las raíces y de los plexos nerviosos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G55: Compresiones de las raíces y de los plexos nerviosos en enfermedades clasificadas en otra parte', 1),
('G56', 'Mononeuropatías del miembro superior', @id_cronica, 1, 'Categoría CIE-10 G56: Mononeuropatías del miembro superior', 1),
('G57', 'Mononeuropatías del miembro inferior', @id_cronica, 1, 'Categoría CIE-10 G57: Mononeuropatías del miembro inferior', 1),
('G58', 'Otras mononeuropatías', @id_cronica, 1, 'Categoría CIE-10 G58: Otras mononeuropatías', 1),
('G59', 'Mononeuropatía en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 G59: Mononeuropatía en enfermedades clasificadas en otra parte', 1),
('E70', 'Trastornos del metabolismo de los aminoácidos aromáticos', @id_cronica, 1, 'Categoría CIE-10 E70: Trastornos del metabolismo de los aminoácidos aromáticos', 1),
('E71', 'Trastornos del metabolismo de los aminoácidos de cadena ramificada y de los ácidos grasos', @id_cronica, 1, 'Categoría CIE-10 E71: Trastornos del metabolismo de los aminoácidos de cadena ramificada y de los ácidos grasos', 1),
('E72', 'Otros trastornos del metabolismo de los aminoácidos', @id_cronica, 1, 'Categoría CIE-10 E72: Otros trastornos del metabolismo de los aminoácidos', 1),
('E65', 'Adiposidad localizada', @id_cronica, 1, 'Categoría CIE-10 E65: Adiposidad localizada', 1),
('E66', 'Obesidad', @id_cronica, 1, 'Categoría CIE-10 E66: Obesidad', 1),
('E67', 'Otros tipos de hiperalimentación', @id_cronica, 1, 'Categoría CIE-10 E67: Otros tipos de hiperalimentación', 1),
('E68', 'Secuelas de hiperalimentación', @id_cronica, 1, 'Categoría CIE-10 E68: Secuelas de hiperalimentación', 1),
('E50', 'Deficiencia de vitamina A', @id_cronica, 1, 'Categoría CIE-10 E50: Deficiencia de vitamina A', 1),
('E51', 'Deficiencia de tiamina', @id_cronica, 1, 'Categoría CIE-10 E51: Deficiencia de tiamina', 1),
('E52', 'Deficiencia de niacina [pelagra]', @id_cronica, 1, 'Categoría CIE-10 E52: Deficiencia de niacina [pelagra]', 1),
('E53', 'Deficiencias de otras vitaminas del grupo B', @id_cronica, 1, 'Categoría CIE-10 E53: Deficiencias de otras vitaminas del grupo B', 1),
('E54', 'Deficiencia de ácido ascórbico', @id_cronica, 1, 'Categoría CIE-10 E54: Deficiencia de ácido ascórbico', 1),
('E55', 'Deficiencia de vitamina D', @id_cronica, 1, 'Categoría CIE-10 E55: Deficiencia de vitamina D', 1),
('E56', 'Otras deficiencias de vitaminas', @id_cronica, 1, 'Categoría CIE-10 E56: Otras deficiencias de vitaminas', 1),
('G44', 'Otros síndromes de cefalea', @id_cronica, 1, 'Categoría CIE-10 G44: Otros síndromes de cefalea', 1),
('G45', 'Ataques de isquemia cerebral transitoria y síndromes afines', @id_cronica, 1, 'Categoría CIE-10 G45: Ataques de isquemia cerebral transitoria y síndromes afines', 1),
('G46', 'Síndromes vasculares encefálicos en enfermedades cerebrovasculares (I60–I67)', @id_cronica, 1, 'Categoría CIE-10 G46: Síndromes vasculares encefálicos en enfermedades cerebrovasculares (I60–I67)', 1),
('G47', 'Trastornos del sueño', @id_cronica, 1, 'Categoría CIE-10 G47: Trastornos del sueño', 1),
('E40', 'Kwashiorkor', @id_cronica, 1, 'Categoría CIE-10 E40: Kwashiorkor', 1),
('E41', 'Marasmo nutricional', @id_cronica, 1, 'Categoría CIE-10 E41: Marasmo nutricional', 1),
('E42', 'Kwashiorkor marasmático', @id_cronica, 1, 'Categoría CIE-10 E42: Kwashiorkor marasmático', 1),
('Q20', 'Malformaciones congénitas de las cámaras cardíacas y sus conexiones', @id_cronica, 1, 'Categoría CIE-10 Q20: Malformaciones congénitas de las cámaras cardíacas y sus conexiones', 1),
('Q21', 'Malformaciones congénitas de los tabiques cardíacos', @id_cronica, 1, 'Categoría CIE-10 Q21: Malformaciones congénitas de los tabiques cardíacos', 1),
('Q22', 'Malformaciones congénitas de las válvulas pulmonar y tricúspide', @id_cronica, 1, 'Categoría CIE-10 Q22: Malformaciones congénitas de las válvulas pulmonar y tricúspide', 1),
('Q23', 'Malformaciones congénitas de las válvulas aórtica y mitral', @id_cronica, 1, 'Categoría CIE-10 Q23: Malformaciones congénitas de las válvulas aórtica y mitral', 1),
('Q24', 'Otras malformaciones congénitas del corazón', @id_cronica, 1, 'Categoría CIE-10 Q24: Otras malformaciones congénitas del corazón', 1),
('Q25', 'Malformaciones congénitas de las grandes arterias', @id_cronica, 1, 'Categoría CIE-10 Q25: Malformaciones congénitas de las grandes arterias', 1),
('Q10', 'Malformaciones congénitas de los párpados, del aparato lagrimal y de la órbita', @id_cronica, 1, 'Categoría CIE-10 Q10: Malformaciones congénitas de los párpados, del aparato lagrimal y de la órbita', 1),
('Q11', 'Anoftalmía, microftalmía y macroftalmía', @id_cronica, 1, 'Categoría CIE-10 Q11: Anoftalmía, microftalmía y macroftalmía', 1),
('Q12', 'Malformaciones congénitas del cristalino', @id_cronica, 1, 'Categoría CIE-10 Q12: Malformaciones congénitas del cristalino', 1),
('Q00', 'Anencefalia y malformaciones congénitas similares', @id_cronica, 1, 'Categoría CIE-10 Q00: Anencefalia y malformaciones congénitas similares', 1),
('Q01', 'Encefalocele', @id_cronica, 1, 'Categoría CIE-10 Q01: Encefalocele', 1),
('Q02', 'Microcefalia', @id_cronica, 1, 'Categoría CIE-10 Q02: Microcefalia', 1),
('Q03', 'Hidrocéfalo congénito', @id_cronica, 1, 'Categoría CIE-10 Q03: Hidrocéfalo congénito', 1),
('Q04', 'Otras malformaciones congénitas del encéfalo', @id_cronica, 1, 'Categoría CIE-10 Q04: Otras malformaciones congénitas del encéfalo', 1),
('Q05', 'Espina bífida', @id_cronica, 1, 'Categoría CIE-10 Q05: Espina bífida', 1),
('R47', 'Alteraciones del habla, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 R47: Alteraciones del habla, no clasificadas en otra parte', 1),
('R48', 'Dislexia y otras disfunciones simbólicas, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 R48: Dislexia y otras disfunciones simbólicas, no clasificadas en otra parte', 1),
('R49', 'Alteraciones de la voz', @id_aguda, 0, 'Categoría CIE-10 R49: Alteraciones de la voz', 1),
('R40', 'Somnolencia, estupor y coma', @id_aguda, 0, 'Categoría CIE-10 R40: Somnolencia, estupor y coma', 1),
('R41', 'Otros síntomas y signos que involucran la función cognoscitiva y la conciencia', @id_aguda, 0, 'Categoría CIE-10 R41: Otros síntomas y signos que involucran la función cognoscitiva y la conciencia', 1),
('R42', 'Mareo y desvanecimiento', @id_aguda, 0, 'Categoría CIE-10 R42: Mareo y desvanecimiento', 1),
('R43', 'Trastornos del olfato y del gusto', @id_aguda, 0, 'Categoría CIE-10 R43: Trastornos del olfato y del gusto', 1),
('R30', 'Dolor asociado con la micción', @id_aguda, 0, 'Categoría CIE-10 R30: Dolor asociado con la micción', 1),
('R31', 'Hematuria, no especificada', @id_aguda, 0, 'Categoría CIE-10 R31: Hematuria, no especificada', 1),
('R32', 'Incontinencia urinaria, no especificada', @id_aguda, 0, 'Categoría CIE-10 R32: Incontinencia urinaria, no especificada', 1),
('R25', 'Movimientos involuntarios anormales', @id_aguda, 0, 'Categoría CIE-10 R25: Movimientos involuntarios anormales', 1),
('R26', 'Anormalidades de la marcha y de la movilidad', @id_aguda, 0, 'Categoría CIE-10 R26: Anormalidades de la marcha y de la movilidad', 1),
('R27', 'Otras fallas de coordinación', @id_aguda, 0, 'Categoría CIE-10 R27: Otras fallas de coordinación', 1),
('R29', 'Otros síntomas y signos que involucran los sistemas nervioso y osteomuscular', @id_aguda, 0, 'Categoría CIE-10 R29: Otros síntomas y signos que involucran los sistemas nervioso y osteomuscular', 1),
('R20', 'Alteraciones de la sensibilidad cutánea', @id_aguda, 0, 'Categoría CIE-10 R20: Alteraciones de la sensibilidad cutánea', 1),
('R21', 'Salpullido y otras erupciones cutáneas no especificadas', @id_aguda, 0, 'Categoría CIE-10 R21: Salpullido y otras erupciones cutáneas no especificadas', 1),
('R22', 'Tumefacción, masa o prominencia de la piel y del tejido subcutáneo localizadas', @id_aguda, 0, 'Categoría CIE-10 R22: Tumefacción, masa o prominencia de la piel y del tejido subcutáneo localizadas', 1),
('R23', 'Otros cambios en la piel', @id_aguda, 0, 'Categoría CIE-10 R23: Otros cambios en la piel', 1),
('R10', 'Dolor abdominal y pélvico', @id_aguda, 0, 'Categoría CIE-10 R10: Dolor abdominal y pélvico', 1),
('R11', 'Náusea y vómito', @id_aguda, 0, 'Categoría CIE-10 R11: Náusea y vómito', 1),
('R12', 'Acidez', @id_aguda, 0, 'Categoría CIE-10 R12: Acidez', 1),
('R13', 'Disfagia', @id_aguda, 0, 'Categoría CIE-10 R13: Disfagia', 1),
('R00', 'Anormalidades del latido cardíaco', @id_aguda, 0, 'Categoría CIE-10 R00: Anormalidades del latido cardíaco', 1),
('D44', 'Tumor de comportamiento incierto o desconocido de las glándulas endocrinas', @id_cronica, 1, 'Categoría CIE-10 D44: Tumor de comportamiento incierto o desconocido de las glándulas endocrinas', 1),
('D45', 'Policitemia vera', @id_cronica, 1, 'Categoría CIE-10 D45: Policitemia vera', 1),
('D46', 'Síndromes mielodisplásicos', @id_cronica, 1, 'Categoría CIE-10 D46: Síndromes mielodisplásicos', 1),
('D47', 'Otros tumores de comportamiento incierto o desconocido del tejido linfático, de los órganos hematopoyéticos y de tejidos afines', @id_cronica, 1, 'Categoría CIE-10 D47: Otros tumores de comportamiento incierto o desconocido del tejido linfático, de los órganos hematopoyéticos y de tejidos afines', 1),
('D48', 'Tumor de comportamiento incierto o desconocido de otros sitios y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 D48: Tumor de comportamiento incierto o desconocido de otros sitios y de los no especificados', 1),
('D13', 'Tumor benigno de otras partes y de las mal definidas del sistema digestivo', @id_cronica, 1, 'Categoría CIE-10 D13: Tumor benigno de otras partes y de las mal definidas del sistema digestivo', 1),
('D14', 'Tumor benigno del oído medio y del sistema respiratorio', @id_cronica, 1, 'Categoría CIE-10 D14: Tumor benigno del oído medio y del sistema respiratorio', 1),
('D15', 'Tumor benigno de otros órganos intratorácicos y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 D15: Tumor benigno de otros órganos intratorácicos y de los no especificados', 1),
('D16', 'Tumor benigno del hueso y del cartílago articular', @id_cronica, 1, 'Categoría CIE-10 D16: Tumor benigno del hueso y del cartílago articular', 1),
('D17', 'Tumores benignos lipomatosos', @id_cronica, 1, 'Categoría CIE-10 D17: Tumores benignos lipomatosos', 1),
('D18', 'Hemangioma y linfangioma de cualquier sitio', @id_cronica, 1, 'Categoría CIE-10 D18: Hemangioma y linfangioma de cualquier sitio', 1),
('D19', 'Tumores benignos del tejido mesotelial', @id_cronica, 1, 'Categoría CIE-10 D19: Tumores benignos del tejido mesotelial', 1),
('D20', 'Tumor benigno del tejido blando del peritoneo y del retroperitoneo', @id_cronica, 1, 'Categoría CIE-10 D20: Tumor benigno del tejido blando del peritoneo y del retroperitoneo', 1),
('D07', 'Carcinoma in situ de otros órganos genitales y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 D07: Carcinoma in situ de otros órganos genitales y de los no especificados', 1),
('D09', 'Carcinoma in situ de otros sitios y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 D09: Carcinoma in situ de otros sitios y de los no especificados', 1),
('D75', 'Otras enfermedades de la sangre y de los órganos hematopoyéticos', @id_cronica, 1, 'Categoría CIE-10 D75: Otras enfermedades de la sangre y de los órganos hematopoyéticos', 1),
('D76', 'Ciertas enfermedades que afectan al tejido linforreticular y al sistema reticuloendotelial', @id_cronica, 1, 'Categoría CIE-10 D76: Ciertas enfermedades que afectan al tejido linforreticular y al sistema reticuloendotelial', 1),
('D77', 'Otros trastornos de la sangre y de los órganos hematopoyéticos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 D77: Otros trastornos de la sangre y de los órganos hematopoyéticos en enfermedades clasificadas en otra parte', 1),
('E25', 'Trastornos adrenogenitales', @id_cronica, 1, 'Categoría CIE-10 E25: Trastornos adrenogenitales', 1),
('E26', 'Hiperaldosteronismo', @id_cronica, 1, 'Categoría CIE-10 E26: Hiperaldosteronismo', 1),
('E27', 'Otros trastornos de la glándula suprarrenal', @id_cronica, 1, 'Categoría CIE-10 E27: Otros trastornos de la glándula suprarrenal', 1),
('E28', 'Disfunción ovárica', @id_cronica, 1, 'Categoría CIE-10 E28: Disfunción ovárica', 1),
('E29', 'Disfunción testicular', @id_cronica, 1, 'Categoría CIE-10 E29: Disfunción testicular', 1),
('E30', 'Trastornos de la pubertad, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 E30: Trastornos de la pubertad, no clasificados en otra parte', 1),
('E31', 'Disfunción poliglandular', @id_cronica, 1, 'Categoría CIE-10 E31: Disfunción poliglandular', 1),
('E32', 'Enfermedades del timo', @id_cronica, 1, 'Categoría CIE-10 E32: Enfermedades del timo', 1),
('E14', 'Diabetes mellitus, no especificada', @id_cronica, 1, 'Categoría CIE-10 E14: Diabetes mellitus, no especificada', 1),
('E07', 'Otros trastornos tiroideos', @id_cronica, 1, 'Categoría CIE-10 E07: Otros trastornos tiroideos', 1),
('Z80', 'Historia familiar de tumor maligno', @id_aguda, 0, 'Categoría CIE-10 Z80: Historia familiar de tumor maligno', 1),
('Z81', 'Historia familiar de trastornos mentales y del comportamiento', @id_aguda, 0, 'Categoría CIE-10 Z81: Historia familiar de trastornos mentales y del comportamiento', 1),
('Z82', 'Historia familiar de ciertas discapacidades y enfermedades crónicas incapacitantes', @id_aguda, 0, 'Categoría CIE-10 Z82: Historia familiar de ciertas discapacidades y enfermedades crónicas incapacitantes', 1),
('Z83', 'Historia familiar de otros trastornos específicos', @id_aguda, 0, 'Categoría CIE-10 Z83: Historia familiar de otros trastornos específicos', 1),
('Z84', 'Historia familiar de otras afecciones', @id_aguda, 0, 'Categoría CIE-10 Z84: Historia familiar de otras afecciones', 1),
('Z70', 'Consulta relacionada con actitud, conducta u orientación sexual', @id_aguda, 0, 'Categoría CIE-10 Z70: Consulta relacionada con actitud, conducta u orientación sexual', 1),
('Z71', 'Personas en contacto con los servicios de salud por otras consultas y consejos médicos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 Z71: Personas en contacto con los servicios de salud por otras consultas y consejos médicos, no clasificados en otra parte', 1),
('Z72', 'Problemas relacionados con el estilo de vida', @id_aguda, 0, 'Categoría CIE-10 Z72: Problemas relacionados con el estilo de vida', 1),
('Z73', 'Problemas relacionados con dificultades con el modo de vida', @id_aguda, 0, 'Categoría CIE-10 Z73: Problemas relacionados con dificultades con el modo de vida', 1),
('Z74', 'Problemas relacionados con dependencia del prestador de servicios', @id_aguda, 0, 'Categoría CIE-10 Z74: Problemas relacionados con dependencia del prestador de servicios', 1),
('Z75', 'Problemas relacionados con facilidades de atención médica u otros servicios de salud', @id_aguda, 0, 'Categoría CIE-10 Z75: Problemas relacionados con facilidades de atención médica u otros servicios de salud', 1),
('Z76', 'Personas en contacto con los servicios de salud por otras circunstancias', @id_aguda, 0, 'Categoría CIE-10 Z76: Personas en contacto con los servicios de salud por otras circunstancias', 1),
('Z55', 'Problemas relacionados con la educación y la alfabetización', @id_aguda, 0, 'Categoría CIE-10 Z55: Problemas relacionados con la educación y la alfabetización', 1),
('Z56', 'Problemas relacionados con el empleo y el desempleo', @id_aguda, 0, 'Categoría CIE-10 Z56: Problemas relacionados con el empleo y el desempleo', 1),
('Z57', 'Exposición a factores de riesgo ocupacional', @id_aguda, 0, 'Categoría CIE-10 Z57: Exposición a factores de riesgo ocupacional', 1),
('Z58', 'Problemas relacionados con el ambiente físico', @id_aguda, 0, 'Categoría CIE-10 Z58: Problemas relacionados con el ambiente físico', 1),
('Z59', 'Problemas relacionados con la vivienda y las circunstancias económicas', @id_aguda, 0, 'Categoría CIE-10 Z59: Problemas relacionados con la vivienda y las circunstancias económicas', 1),
('Z60', 'Problemas relacionados con el ambiente social', @id_aguda, 0, 'Categoría CIE-10 Z60: Problemas relacionados con el ambiente social', 1),
('Z40', 'Cirugía profiláctica', @id_aguda, 0, 'Categoría CIE-10 Z40: Cirugía profiláctica', 1),
('Z41', 'Procedimientos para otros propósitos que no sean los de mejorar el estado de salud', @id_aguda, 0, 'Categoría CIE-10 Z41: Procedimientos para otros propósitos que no sean los de mejorar el estado de salud', 1),
('Z42', 'Cuidados posteriores a la cirugía plástica', @id_aguda, 0, 'Categoría CIE-10 Z42: Cuidados posteriores a la cirugía plástica', 1),
('T66', 'Efectos no especificados de la radiación', @id_aguda, 0, 'Categoría CIE-10 T66: Efectos no especificados de la radiación', 1),
('T67', 'Efectos del calor y de la luz', @id_aguda, 0, 'Categoría CIE-10 T67: Efectos del calor y de la luz', 1),
('T68', 'Hipotermia', @id_aguda, 0, 'Categoría CIE-10 T68: Hipotermia', 1),
('T69', 'Otros efectos de la reducción de la temperatura', @id_aguda, 0, 'Categoría CIE-10 T69: Otros efectos de la reducción de la temperatura', 1),
('T70', 'Efectos de la presión del aire y de la presión del agua', @id_aguda, 0, 'Categoría CIE-10 T70: Efectos de la presión del aire y de la presión del agua', 1),
('T51', 'Efecto tóxico del alcohol', @id_aguda, 0, 'Categoría CIE-10 T51: Efecto tóxico del alcohol', 1),
('T52', 'Efecto tóxico de disolventes orgánicos', @id_aguda, 0, 'Categoría CIE-10 T52: Efecto tóxico de disolventes orgánicos', 1),
('T53', 'Efecto tóxico de los derivados halogenados de los hidrocarburos alifáticos y aromáticos', @id_aguda, 0, 'Categoría CIE-10 T53: Efecto tóxico de los derivados halogenados de los hidrocarburos alifáticos y aromáticos', 1),
('T54', 'Efecto tóxico de sustancias corrosivas', @id_aguda, 0, 'Categoría CIE-10 T54: Efecto tóxico de sustancias corrosivas', 1),
('T55', 'Efecto tóxico de detergentes y jabones', @id_aguda, 0, 'Categoría CIE-10 T55: Efecto tóxico de detergentes y jabones', 1),
('T36', 'Envenenamiento por antibióticos sistémicos', @id_aguda, 0, 'Categoría CIE-10 T36: Envenenamiento por antibióticos sistémicos', 1),
('T37', 'Envenenamiento por otros antiinfecciosos y antiparasitarios sistémicos', @id_aguda, 0, 'Categoría CIE-10 T37: Envenenamiento por otros antiinfecciosos y antiparasitarios sistémicos', 1),
('T38', 'Envenenamiento por hormonas y sus sustitutos y antagonistas sintéticos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 T38: Envenenamiento por hormonas y sus sustitutos y antagonistas sintéticos, no clasificados en otra parte', 1),
('T33', 'Congelamiento superficial', @id_aguda, 0, 'Categoría CIE-10 T33: Congelamiento superficial', 1),
('T34', 'Congelamiento con necrosis tisular', @id_aguda, 0, 'Categoría CIE-10 T34: Congelamiento con necrosis tisular', 1),
('T35', 'Congelamiento que afecta múltiples regiones del cuerpo y congelamiento no especificado', @id_aguda, 0, 'Categoría CIE-10 T35: Congelamiento que afecta múltiples regiones del cuerpo y congelamiento no especificado', 1),
('T15', 'Cuerpo extraño en parte externa del ojo', @id_aguda, 0, 'Categoría CIE-10 T15: Cuerpo extraño en parte externa del ojo', 1),
('T16', 'Cuerpo extraño en el oído', @id_aguda, 0, 'Categoría CIE-10 T16: Cuerpo extraño en el oído', 1),
('T17', 'Cuerpo extraño en las vías respiratorias', @id_aguda, 0, 'Categoría CIE-10 T17: Cuerpo extraño en las vías respiratorias', 1),
('T18', 'Cuerpo extraño en el tubo digestivo', @id_aguda, 0, 'Categoría CIE-10 T18: Cuerpo extraño en el tubo digestivo', 1),
('T08', 'Fractura de la columna vertebral, nivel no especificado', @id_aguda, 0, 'Categoría CIE-10 T08: Fractura de la columna vertebral, nivel no especificado', 1),
('T09', 'Otros traumatismos de la columna vertebral y del tronco, nivel no especificado', @id_aguda, 0, 'Categoría CIE-10 T09: Otros traumatismos de la columna vertebral y del tronco, nivel no especificado', 1),
('T10', 'Fractura de miembro superior, nivel no especificado', @id_aguda, 0, 'Categoría CIE-10 T10: Fractura de miembro superior, nivel no especificado', 1),
('T11', 'Otros traumatismos de miembro superior, nivel no especificado', @id_aguda, 0, 'Categoría CIE-10 T11: Otros traumatismos de miembro superior, nivel no especificado', 1),
('T12', 'Fractura de miembro inferior, nivel no especificado', @id_aguda, 0, 'Categoría CIE-10 T12: Fractura de miembro inferior, nivel no especificado', 1),
('T13', 'Otros traumatismos de miembro inferior, nivel no especificado', @id_aguda, 0, 'Categoría CIE-10 T13: Otros traumatismos de miembro inferior, nivel no especificado', 1),
('T14', 'Traumatismo de regiones no especificadas del cuerpo', @id_aguda, 0, 'Categoría CIE-10 T14: Traumatismo de regiones no especificadas del cuerpo', 1),
('I95', 'Hipotensión', @id_cronica, 1, 'Categoría CIE-10 I95: Hipotensión', 1),
('I97', 'Trastornos del sistema circulatorio consecutivos a procedimientos, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 I97: Trastornos del sistema circulatorio consecutivos a procedimientos, no clasificados en otra parte', 1),
('I98', 'Otros trastornos del sistema circulatorio en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 I98: Otros trastornos del sistema circulatorio en enfermedades clasificadas en otra parte', 1),
('I99', 'Otros trastornos y los no especificados del sistema circulatorio', @id_cronica, 1, 'Categoría CIE-10 I99: Otros trastornos y los no especificados del sistema circulatorio', 1),
('I80', 'Flebitis y tromboflebitis', @id_cronica, 1, 'Categoría CIE-10 I80: Flebitis y tromboflebitis', 1),
('I81', 'Trombosis de la vena porta', @id_cronica, 1, 'Categoría CIE-10 I81: Trombosis de la vena porta', 1),
('I82', 'Otras embolias y trombosis venosas', @id_cronica, 1, 'Categoría CIE-10 I82: Otras embolias y trombosis venosas', 1),
('I83', 'Venas varicosas de los miembros inferiores', @id_cronica, 1, 'Categoría CIE-10 I83: Venas varicosas de los miembros inferiores', 1),
('I84', 'Hemorroides', @id_cronica, 1, 'Categoría CIE-10 I84: Hemorroides', 1),
('I85', 'Várices esofágicas', @id_cronica, 1, 'Categoría CIE-10 I85: Várices esofágicas', 1),
('I70', 'Aterosclerosis', @id_cronica, 1, 'Categoría CIE-10 I70: Aterosclerosis', 1),
('I71', 'Aneurisma y disección aórticos', @id_cronica, 1, 'Categoría CIE-10 I71: Aneurisma y disección aórticos', 1),
('I72', 'Otros aneurismas', @id_cronica, 1, 'Categoría CIE-10 I72: Otros aneurismas', 1),
('I73', 'Otras enfermedades vasculares periféricas', @id_cronica, 1, 'Categoría CIE-10 I73: Otras enfermedades vasculares periféricas', 1),
('I74', 'Embolia y trombosis arteriales', @id_cronica, 1, 'Categoría CIE-10 I74: Embolia y trombosis arteriales', 1),
('I60', 'Hemorragia subaracnoidea', @id_cronica, 1, 'Categoría CIE-10 I60: Hemorragia subaracnoidea', 1),
('I61', 'Hemorragia intraencefálica', @id_cronica, 1, 'Categoría CIE-10 I61: Hemorragia intraencefálica', 1),
('I62', 'Otras hemorragias intracraneales no traumáticas', @id_cronica, 1, 'Categoría CIE-10 I62: Otras hemorragias intracraneales no traumáticas', 1),
('I63', 'Infarto cerebral', @id_cronica, 1, 'Categoría CIE-10 I63: Infarto cerebral', 1),
('I64', 'Accidente vascular encefálico agudo, no especificado como hemorrágico o isquémico', @id_cronica, 1, 'Categoría CIE-10 I64: Accidente vascular encefálico agudo, no especificado como hemorrágico o isquémico', 1),
('I65', 'Oclusión y estenosis de las arterias precerebrales sin ocasionar infarto cerebral', @id_cronica, 1, 'Categoría CIE-10 I65: Oclusión y estenosis de las arterias precerebrales sin ocasionar infarto cerebral', 1),
('I30', 'Pericarditis aguda', @id_cronica, 1, 'Categoría CIE-10 I30: Pericarditis aguda', 1),
('I31', 'Otras enfermedades del pericardio', @id_cronica, 1, 'Categoría CIE-10 I31: Otras enfermedades del pericardio', 1),
('I32', 'Pericarditis en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 I32: Pericarditis en enfermedades clasificadas en otra parte', 1),
('I26', 'Embolia pulmonar', @id_cronica, 1, 'Categoría CIE-10 I26: Embolia pulmonar', 1),
('I27', 'Otras enfermedades cardiopulmonares', @id_cronica, 1, 'Categoría CIE-10 I27: Otras enfermedades cardiopulmonares', 1),
('I28', 'Otras enfermedades de los vasos pulmonares', @id_cronica, 1, 'Categoría CIE-10 I28: Otras enfermedades de los vasos pulmonares', 1),
('J95', 'Trastornos del sistema respiratorio consecutivos a procedimientos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 J95: Trastornos del sistema respiratorio consecutivos a procedimientos, no clasificados en otra parte', 1),
('J96', 'Insuficiencia respiratoria, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 J96: Insuficiencia respiratoria, no clasificada en otra parte', 1),
('J98', 'Otros trastornos respiratorios', @id_aguda, 0, 'Categoría CIE-10 J98: Otros trastornos respiratorios', 1),
('J90', 'Derrame pleural no clasificado en otra parte', @id_aguda, 0, 'Categoría CIE-10 J90: Derrame pleural no clasificado en otra parte', 1),
('J91', 'Derrame pleural en afecciones clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 J91: Derrame pleural en afecciones clasificadas en otra parte', 1),
('J92', 'Paquipleuritis', @id_aguda, 0, 'Categoría CIE-10 J92: Paquipleuritis', 1),
('J93', 'Neumotórax', @id_aguda, 0, 'Categoría CIE-10 J93: Neumotórax', 1),
('J94', 'Otras afecciones de la pleura', @id_aguda, 0, 'Categoría CIE-10 J94: Otras afecciones de la pleura', 1),
('J85', 'Absceso del pulmón y del mediastino', @id_aguda, 0, 'Categoría CIE-10 J85: Absceso del pulmón y del mediastino', 1),
('J86', 'Piotórax', @id_aguda, 0, 'Categoría CIE-10 J86: Piotórax', 1),
('J80', 'Síndrome de dificultad respiratoria del adulto', @id_aguda, 0, 'Categoría CIE-10 J80: Síndrome de dificultad respiratoria del adulto', 1),
('J81', 'Edema pulmonar', @id_aguda, 0, 'Categoría CIE-10 J81: Edema pulmonar', 1),
('J82', 'Eosinofilia pulmonar, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 J82: Eosinofilia pulmonar, no clasificada en otra parte', 1),
('J84', 'Otras enfermedades pulmonares intersticiales', @id_aguda, 0, 'Categoría CIE-10 J84: Otras enfermedades pulmonares intersticiales', 1),
('J60', 'Neumoconiosis de los mineros del carbón', @id_aguda, 0, 'Categoría CIE-10 J60: Neumoconiosis de los mineros del carbón', 1),
('J61', 'Neumoconiosis debida al asbesto y a otras fibras minerales', @id_aguda, 0, 'Categoría CIE-10 J61: Neumoconiosis debida al asbesto y a otras fibras minerales', 1),
('J40', 'Bronquitis, no especificada como aguda o crónica', @id_cronica, 1, 'Categoría CIE-10 J40: Bronquitis, no especificada como aguda o crónica', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);

INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
('J41', 'Bronquitis crónica simple y mucopurulenta', @id_cronica, 1, 'Categoría CIE-10 J41: Bronquitis crónica simple y mucopurulenta', 1),
('J42', 'Bronquitis crónica no especificada', @id_cronica, 1, 'Categoría CIE-10 J42: Bronquitis crónica no especificada', 1),
('J43', 'Enfisema', @id_cronica, 1, 'Categoría CIE-10 J43: Enfisema', 1),
('J44', 'Otras enfermedades pulmonares obstructivas crónicas', @id_cronica, 1, 'Categoría CIE-10 J44: Otras enfermedades pulmonares obstructivas crónicas', 1),
('K90', 'Malabsorción intestinal', @id_cronica, 1, 'Categoría CIE-10 K90: Malabsorción intestinal', 1),
('K91', 'Trastornos del sistema digestivo consecutivos a procedimientos, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 K91: Trastornos del sistema digestivo consecutivos a procedimientos, no clasificados en otra parte', 1),
('K92', 'Otras enfermedades del sistema digestivo', @id_cronica, 1, 'Categoría CIE-10 K92: Otras enfermedades del sistema digestivo', 1),
('K93', 'Trastornos de otros órganos digestivos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 K93: Trastornos de otros órganos digestivos en enfermedades clasificadas en otra parte', 1),
('K80', 'Colelitiasis', @id_cronica, 1, 'Categoría CIE-10 K80: Colelitiasis', 1),
('K81', 'Colecistitis', @id_cronica, 1, 'Categoría CIE-10 K81: Colecistitis', 1),
('K82', 'Otras enfermedades de la vesícula biliar', @id_cronica, 1, 'Categoría CIE-10 K82: Otras enfermedades de la vesícula biliar', 1),
('K83', 'Otras enfermedades de las vías biliares', @id_cronica, 1, 'Categoría CIE-10 K83: Otras enfermedades de las vías biliares', 1),
('K70', 'Enfermedad alcohólica del hígado', @id_cronica, 1, 'Categoría CIE-10 K70: Enfermedad alcohólica del hígado', 1),
('K71', 'Enfermedad tóxica del hígado', @id_cronica, 1, 'Categoría CIE-10 K71: Enfermedad tóxica del hígado', 1),
('K72', 'Insuficiencia hepática, no clasificada en otra parte', @id_cronica, 1, 'Categoría CIE-10 K72: Insuficiencia hepática, no clasificada en otra parte', 1),
('K73', 'Hepatitis crónica, no clasificada en otra parte', @id_cronica, 1, 'Categoría CIE-10 K73: Hepatitis crónica, no clasificada en otra parte', 1),
('K74', 'Fibrosis y cirrosis del hígado', @id_cronica, 1, 'Categoría CIE-10 K74: Fibrosis y cirrosis del hígado', 1),
('K75', 'Otras enfermedades inflamatorias del hígado', @id_cronica, 1, 'Categoría CIE-10 K75: Otras enfermedades inflamatorias del hígado', 1),
('K76', 'Otras enfermedades del hígado', @id_cronica, 1, 'Categoría CIE-10 K76: Otras enfermedades del hígado', 1),
('K65', 'Peritonitis', @id_cronica, 1, 'Categoría CIE-10 K65: Peritonitis', 1),
('K66', 'Otros trastornos del peritoneo', @id_cronica, 1, 'Categoría CIE-10 K66: Otros trastornos del peritoneo', 1),
('K67', 'Trastornos del peritoneo en enfermedades infecciosas clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 K67: Trastornos del peritoneo en enfermedades infecciosas clasificadas en otra parte', 1),
('L80', 'Vitíligo', @id_cronica, 1, 'Categoría CIE-10 L80: Vitíligo', 1),
('L81', 'Otros trastornos de la pigmentación', @id_cronica, 1, 'Categoría CIE-10 L81: Otros trastornos de la pigmentación', 1),
('L82', 'Queratosis seborreica', @id_cronica, 1, 'Categoría CIE-10 L82: Queratosis seborreica', 1),
('L60', 'Trastornos de las uñas', @id_cronica, 1, 'Categoría CIE-10 L60: Trastornos de las uñas', 1),
('L62', 'Trastornos de las uñas en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 L62: Trastornos de las uñas en enfermedades clasificadas en otra parte', 1),
('L63', 'Alopecia areata', @id_cronica, 1, 'Categoría CIE-10 L63: Alopecia areata', 1),
('L64', 'Alopecia andrógena', @id_cronica, 1, 'Categoría CIE-10 L64: Alopecia andrógena', 1),
('L55', 'Quemadura solar', @id_cronica, 1, 'Categoría CIE-10 L55: Quemadura solar', 1),
('L56', 'Otros cambios agudos de la piel debidos a radiación ultravioleta', @id_cronica, 1, 'Categoría CIE-10 L56: Otros cambios agudos de la piel debidos a radiación ultravioleta', 1),
('L57', 'Cambios de la piel debidos a exposición crónica a radiación no ionizante', @id_cronica, 1, 'Categoría CIE-10 L57: Cambios de la piel debidos a exposición crónica a radiación no ionizante', 1),
('L58', 'Radiodermatitis', @id_cronica, 1, 'Categoría CIE-10 L58: Radiodermatitis', 1),
('L59', 'Otros trastornos de la piel y del tejido subcutáneo relacionados con radiación', @id_cronica, 1, 'Categoría CIE-10 L59: Otros trastornos de la piel y del tejido subcutáneo relacionados con radiación', 1),
('L50', 'Urticaria', @id_cronica, 1, 'Categoría CIE-10 L50: Urticaria', 1),
('L51', 'Eritema multiforme', @id_cronica, 1, 'Categoría CIE-10 L51: Eritema multiforme', 1),
('L52', 'Eritema nudoso', @id_cronica, 1, 'Categoría CIE-10 L52: Eritema nudoso', 1),
('L53', 'Otras afecciones eritematosas', @id_cronica, 1, 'Categoría CIE-10 L53: Otras afecciones eritematosas', 1),
('L54', 'Eritema en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 L54: Eritema en enfermedades clasificadas en otra parte', 1),
('M95', 'Otras deformidades adquiridas del sistema osteomuscular y del tejido conjuntivo', @id_cronica, 1, 'Categoría CIE-10 M95: Otras deformidades adquiridas del sistema osteomuscular y del tejido conjuntivo', 1),
('M96', 'Trastornos osteomusculares consecutivos a procedimientos, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 M96: Trastornos osteomusculares consecutivos a procedimientos, no clasificados en otra parte', 1),
('M99', 'Lesiones biomecánicas, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M99: Lesiones biomecánicas, no clasificadas en otra parte', 1),
('B95', 'Estreptococos y estafilococos como causa de enfermedades clasificadas en otros capítulos', @id_epidem, 0, 'Categoría CIE-10 B95: Estreptococos y estafilococos como causa de enfermedades clasificadas en otros capítulos', 1),
('B96', 'Otros agentes bacterianos como causa de enfermedades clasificadas en otros capítulos', @id_epidem, 0, 'Categoría CIE-10 B96: Otros agentes bacterianos como causa de enfermedades clasificadas en otros capítulos', 1),
('B97', 'Agentes virales como causa de enfermedades clasificadas en otros capítulos', @id_epidem, 0, 'Categoría CIE-10 B97: Agentes virales como causa de enfermedades clasificadas en otros capítulos', 1),
('B90', 'Secuelas de tuberculosis', @id_epidem, 0, 'Categoría CIE-10 B90: Secuelas de tuberculosis', 1),
('B91', 'Secuelas de poliomielitis', @id_epidem, 0, 'Categoría CIE-10 B91: Secuelas de poliomielitis', 1),
('B92', 'Secuelas de lepra', @id_epidem, 0, 'Categoría CIE-10 B92: Secuelas de lepra', 1),
('B94', 'Secuelas de otras enfermedades infecciosas y parasitarias y de las no especificadas', @id_epidem, 0, 'Categoría CIE-10 B94: Secuelas de otras enfermedades infecciosas y parasitarias y de las no especificadas', 1),
('B85', 'Pediculosis y phthiriasis', @id_epidem, 0, 'Categoría CIE-10 B85: Pediculosis y phthiriasis', 1),
('B86', 'Escabiosis', @id_epidem, 0, 'Categoría CIE-10 B86: Escabiosis', 1),
('B87', 'Miasis', @id_epidem, 0, 'Categoría CIE-10 B87: Miasis', 1),
('B88', 'Otras infestaciones', @id_epidem, 0, 'Categoría CIE-10 B88: Otras infestaciones', 1),
('B65', 'Esquistosomiasis [bilharziasis]', @id_epidem, 0, 'Categoría CIE-10 B65: Esquistosomiasis [bilharziasis]', 1),
('B66', 'Otras infecciones debidas a trematodos', @id_epidem, 0, 'Categoría CIE-10 B66: Otras infecciones debidas a trematodos', 1),
('B67', 'Equinococosis', @id_epidem, 0, 'Categoría CIE-10 B67: Equinococosis', 1),
('B68', 'Teniasis', @id_epidem, 0, 'Categoría CIE-10 B68: Teniasis', 1),
('B69', 'Cisticercosis', @id_epidem, 0, 'Categoría CIE-10 B69: Cisticercosis', 1),
('B50', 'Paludismo [malaria] debido a Plasmodium falciparum', @id_epidem, 0, 'Categoría CIE-10 B50: Paludismo [malaria] debido a Plasmodium falciparum', 1),
('B51', 'Paludismo [malaria] debido a Plasmodium vivax', @id_epidem, 0, 'Categoría CIE-10 B51: Paludismo [malaria] debido a Plasmodium vivax', 1),
('B52', 'Paludismo [malaria] debido a Plasmodium malariae', @id_epidem, 0, 'Categoría CIE-10 B52: Paludismo [malaria] debido a Plasmodium malariae', 1),
('B53', 'Otro paludismo [malaria] confirmado parasitológicamente', @id_epidem, 0, 'Categoría CIE-10 B53: Otro paludismo [malaria] confirmado parasitológicamente', 1),
('B54', 'Paludismo [malaria] no especificado', @id_epidem, 0, 'Categoría CIE-10 B54: Paludismo [malaria] no especificado', 1),
('B35', 'Dermatofitosis', @id_epidem, 0, 'Categoría CIE-10 B35: Dermatofitosis', 1),
('B36', 'Otras micosis superficiales', @id_epidem, 0, 'Categoría CIE-10 B36: Otras micosis superficiales', 1),
('B37', 'Candidiasis', @id_epidem, 0, 'Categoría CIE-10 B37: Candidiasis', 1),
('B25', 'Enfermedad debida a virus citomegálico', @id_epidem, 0, 'Categoría CIE-10 B25: Enfermedad debida a virus citomegálico', 1),
('Z36', 'Pesquisas prenatales', @id_aguda, 0, 'Categoría CIE-10 Z36: Pesquisas prenatales', 1),
('Z37', 'Producto del parto', @id_aguda, 0, 'Categoría CIE-10 Z37: Producto del parto', 1),
('Z38', 'Nacidos vivos según lugar de nacimiento', @id_aguda, 0, 'Categoría CIE-10 Z38: Nacidos vivos según lugar de nacimiento', 1),
('Z39', 'Examen y atención del postparto', @id_aguda, 0, 'Categoría CIE-10 Z39: Examen y atención del postparto', 1),
('Z23', 'Necesidad de inmunización contra enfermedad bacteriana única', @id_aguda, 0, 'Categoría CIE-10 Z23: Necesidad de inmunización contra enfermedad bacteriana única', 1),
('Z24', 'Necesidad de inmunización contra ciertas enfermedades virales', @id_aguda, 0, 'Categoría CIE-10 Z24: Necesidad de inmunización contra ciertas enfermedades virales', 1),
('Z25', 'Necesidad de inmunización contra otras enfermedades virales únicas', @id_aguda, 0, 'Categoría CIE-10 Z25: Necesidad de inmunización contra otras enfermedades virales únicas', 1),
('Z26', 'Necesidad de inmunización contra otras enfermedades infecciosas únicas', @id_aguda, 0, 'Categoría CIE-10 Z26: Necesidad de inmunización contra otras enfermedades infecciosas únicas', 1),
('Z27', 'Necesidad de inmunización contra combinaciones de enfermedades infecciosas', @id_aguda, 0, 'Categoría CIE-10 Z27: Necesidad de inmunización contra combinaciones de enfermedades infecciosas', 1),
('Z28', 'Inmunización no realizada', @id_aguda, 0, 'Categoría CIE-10 Z28: Inmunización no realizada', 1),
('Z29', 'Necesidad de otras medidas profilácticas', @id_aguda, 0, 'Categoría CIE-10 Z29: Necesidad de otras medidas profilácticas', 1),
('Z09', 'Examen de seguimiento consecutivo a tratamiento por otras afecciones diferentes a tumores malignos', @id_aguda, 0, 'Categoría CIE-10 Z09: Examen de seguimiento consecutivo a tratamiento por otras afecciones diferentes a tumores malignos', 1),
('Z10', 'Control general de salud de rutina de subpoblaciones definidas', @id_aguda, 0, 'Categoría CIE-10 Z10: Control general de salud de rutina de subpoblaciones definidas', 1),
('Z11', 'Examen de pesquisa especial para enfermedades infecciosas y parasitarias', @id_aguda, 0, 'Categoría CIE-10 Z11: Examen de pesquisa especial para enfermedades infecciosas y parasitarias', 1),
('Z12', 'Examen de pesquisa especial para tumores', @id_aguda, 0, 'Categoría CIE-10 Z12: Examen de pesquisa especial para tumores', 1),
('Z13', 'Examen de pesquisa especial para otras enfermedades y trastornos', @id_aguda, 0, 'Categoría CIE-10 Z13: Examen de pesquisa especial para otras enfermedades y trastornos', 1),
('B20', 'Enfermedad por virus de la inmunodeficiencia humana [VIH], resultante en enfermedades infecciosas y parasitarias', @id_epidem, 1, 'Categoría CIE-10 B20: Enfermedad por virus de la inmunodeficiencia humana [VIH], resultante en enfermedades infecciosas y parasitarias', 1),
('B21', 'Enfermedad por virus de la inmunodeficiencia humana [VIH], resultante en tumores malignos', @id_epidem, 1, 'Categoría CIE-10 B21: Enfermedad por virus de la inmunodeficiencia humana [VIH], resultante en tumores malignos', 1),
('B22', 'Enfermedad por virus de la inmunodeficiencia humana [VIH], resultante en otras enfermedades especificadas', @id_epidem, 1, 'Categoría CIE-10 B22: Enfermedad por virus de la inmunodeficiencia humana [VIH], resultante en otras enfermedades especificadas', 1),
('B23', 'Enfermedad por virus de la inmunodeficiencia humana [VIH], resultante en otras afecciones', @id_epidem, 1, 'Categoría CIE-10 B23: Enfermedad por virus de la inmunodeficiencia humana [VIH], resultante en otras afecciones', 1),
('B24', 'Enfermedad por virus de la inmunodeficiencia humana [VIH], sin otra especificación', @id_epidem, 1, 'Categoría CIE-10 B24: Enfermedad por virus de la inmunodeficiencia humana [VIH], sin otra especificación', 1),
('T02', 'Fracturas que afectan múltiples regiones del cuerpo', @id_aguda, 0, 'Categoría CIE-10 T02: Fracturas que afectan múltiples regiones del cuerpo', 1),
('T03', 'Luxaciones, torceduras y esguinces que afectan múltiples regiones del cuerpo', @id_aguda, 0, 'Categoría CIE-10 T03: Luxaciones, torceduras y esguinces que afectan múltiples regiones del cuerpo', 1),
('T04', 'Traumatismos por aplastamiento que afectan múltiples regiones del cuerpo', @id_aguda, 0, 'Categoría CIE-10 T04: Traumatismos por aplastamiento que afectan múltiples regiones del cuerpo', 1),
('T05', 'Amputaciones traumáticas que afectan múltiples regiones del cuerpo', @id_aguda, 0, 'Categoría CIE-10 T05: Amputaciones traumáticas que afectan múltiples regiones del cuerpo', 1),
('T06', 'Otros traumatismos que afectan múltiples regiones del cuerpo, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 T06: Otros traumatismos que afectan múltiples regiones del cuerpo, no clasificados en otra parte', 1),
('T07', 'Traumatismos múltiples, no especificados', @id_aguda, 0, 'Categoría CIE-10 T07: Traumatismos múltiples, no especificados', 1),
('S95', 'Traumatismo de vasos sanguíneos a nivel del pie y del tobillo', @id_aguda, 0, 'Categoría CIE-10 S95: Traumatismo de vasos sanguíneos a nivel del pie y del tobillo', 1),
('S96', 'Traumatismo de tendón y músculo a nivel del pie y del tobillo', @id_aguda, 0, 'Categoría CIE-10 S96: Traumatismo de tendón y músculo a nivel del pie y del tobillo', 1),
('S97', 'Traumatismo por aplastamiento del pie y del tobillo', @id_aguda, 0, 'Categoría CIE-10 S97: Traumatismo por aplastamiento del pie y del tobillo', 1),
('S98', 'Amputación traumática del pie y del tobillo', @id_aguda, 0, 'Categoría CIE-10 S98: Amputación traumática del pie y del tobillo', 1),
('S99', 'Otros traumatismos y los no especificados del pie y del tobillo', @id_aguda, 0, 'Categoría CIE-10 S99: Otros traumatismos y los no especificados del pie y del tobillo', 1),
('B15', 'Hepatitis aguda tipo A', @id_epidem, 0, 'Categoría CIE-10 B15: Hepatitis aguda tipo A', 1),
('B16', 'Hepatitis aguda tipo B', @id_epidem, 0, 'Categoría CIE-10 B16: Hepatitis aguda tipo B', 1),
('B17', 'Otras hepatitis virales agudas', @id_epidem, 0, 'Categoría CIE-10 B17: Otras hepatitis virales agudas', 1),
('B18', 'Hepatitis viral crónica', @id_epidem, 0, 'Categoría CIE-10 B18: Hepatitis viral crónica', 1),
('B19', 'Hepatitis viral, sin otra especificación', @id_epidem, 0, 'Categoría CIE-10 B19: Hepatitis viral, sin otra especificación', 1),
('S84', 'Traumatismo de nervios a nivel de la pierna', @id_aguda, 0, 'Categoría CIE-10 S84: Traumatismo de nervios a nivel de la pierna', 1),
('S85', 'Traumatismo de vasos sanguíneos a nivel de la pierna', @id_aguda, 0, 'Categoría CIE-10 S85: Traumatismo de vasos sanguíneos a nivel de la pierna', 1),
('S86', 'Traumatismo de tendón y músculo a nivel de la pierna', @id_aguda, 0, 'Categoría CIE-10 S86: Traumatismo de tendón y músculo a nivel de la pierna', 1),
('S87', 'Traumatismo por aplastamiento de la pierna', @id_aguda, 0, 'Categoría CIE-10 S87: Traumatismo por aplastamiento de la pierna', 1),
('S88', 'Amputación traumática de la pierna', @id_aguda, 0, 'Categoría CIE-10 S88: Amputación traumática de la pierna', 1),
('S89', 'Otros traumatismos y los no especificados de la pierna', @id_aguda, 0, 'Categoría CIE-10 S89: Otros traumatismos y los no especificados de la pierna', 1),
('S74', 'Traumatismo de nervios a nivel de la cadera y del muslo', @id_aguda, 0, 'Categoría CIE-10 S74: Traumatismo de nervios a nivel de la cadera y del muslo', 1),
('S75', 'Traumatismo de vasos sanguíneos a nivel de la cadera y del muslo', @id_aguda, 0, 'Categoría CIE-10 S75: Traumatismo de vasos sanguíneos a nivel de la cadera y del muslo', 1),
('S76', 'Traumatismo de tendón y músculo a nivel de la cadera y del muslo', @id_aguda, 0, 'Categoría CIE-10 S76: Traumatismo de tendón y músculo a nivel de la cadera y del muslo', 1),
('S77', 'Traumatismo por aplastamiento de la cadera y del muslo', @id_aguda, 0, 'Categoría CIE-10 S77: Traumatismo por aplastamiento de la cadera y del muslo', 1),
('S78', 'Amputación traumática de la cadera y del muslo', @id_aguda, 0, 'Categoría CIE-10 S78: Amputación traumática de la cadera y del muslo', 1),
('S79', 'Otros traumatismos y los no especificados de la cadera y del muslo', @id_aguda, 0, 'Categoría CIE-10 S79: Otros traumatismos y los no especificados de la cadera y del muslo', 1),
('S63', 'Luxación, esguince y torcedura de articulaciones y ligamentos a nivel de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S63: Luxación, esguince y torcedura de articulaciones y ligamentos a nivel de la muñeca y de la mano', 1),
('S64', 'Traumatismo de nervios a nivel de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S64: Traumatismo de nervios a nivel de la muñeca y de la mano', 1),
('S65', 'Traumatismo de vasos sanguíneos a nivel de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S65: Traumatismo de vasos sanguíneos a nivel de la muñeca y de la mano', 1),
('S66', 'Traumatismo de tendón y músculo a nivel de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S66: Traumatismo de tendón y músculo a nivel de la muñeca y de la mano', 1),
('S67', 'Traumatismo por aplastamiento de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S67: Traumatismo por aplastamiento de la muñeca y de la mano', 1),
('S68', 'Amputación traumática de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S68: Amputación traumática de la muñeca y de la mano', 1),
('B00', 'Infecciones herpéticas [herpes simple]', @id_epidem, 0, 'Categoría CIE-10 B00: Infecciones herpéticas [herpes simple]', 1),
('B01', 'Varicela', @id_epidem, 0, 'Categoría CIE-10 B01: Varicela', 1),
('B02', 'Herpes zoster', @id_epidem, 0, 'Categoría CIE-10 B02: Herpes zoster', 1),
('B03', 'Viruela1', @id_epidem, 0, 'Categoría CIE-10 B03: Viruela1', 1),
('B04', 'Viruela de los monos', @id_epidem, 0, 'Categoría CIE-10 B04: Viruela de los monos', 1),
('S55', 'Traumatismo de los vasos sanguíneos a nivel del antebrazo', @id_aguda, 0, 'Categoría CIE-10 S55: Traumatismo de los vasos sanguíneos a nivel del antebrazo', 1),
('S56', 'Traumatismo de tendón y músculo a nivel del antebrazo', @id_aguda, 0, 'Categoría CIE-10 S56: Traumatismo de tendón y músculo a nivel del antebrazo', 1),
('S57', 'Traumatismo por aplastamiento del antebrazo', @id_aguda, 0, 'Categoría CIE-10 S57: Traumatismo por aplastamiento del antebrazo', 1),
('S58', 'Amputación traumática del antebrazo', @id_aguda, 0, 'Categoría CIE-10 S58: Amputación traumática del antebrazo', 1),
('S59', 'Otros traumatismos y los no especificados del antebrazo', @id_aguda, 0, 'Categoría CIE-10 S59: Otros traumatismos y los no especificados del antebrazo', 1),
('S45', 'Traumatismo de vasos sanguíneos a nivel del hombro y del brazo', @id_aguda, 0, 'Categoría CIE-10 S45: Traumatismo de vasos sanguíneos a nivel del hombro y del brazo', 1),
('S46', 'Traumatismo de tendón y músculo a nivel del hombro y del brazo', @id_aguda, 0, 'Categoría CIE-10 S46: Traumatismo de tendón y músculo a nivel del hombro y del brazo', 1),
('S47', 'Traumatismo por aplastamiento del hombro y del brazo', @id_aguda, 0, 'Categoría CIE-10 S47: Traumatismo por aplastamiento del hombro y del brazo', 1),
('S48', 'Amputación traumática del hombro y del brazo', @id_aguda, 0, 'Categoría CIE-10 S48: Amputación traumática del hombro y del brazo', 1),
('S49', 'Otros traumatismos y los no especificados del hombro y del brazo', @id_aguda, 0, 'Categoría CIE-10 S49: Otros traumatismos y los no especificados del hombro y del brazo', 1),
('I24', 'Otras enfermedades isquémicas agudas del corazón', @id_cronica, 1, 'Categoría CIE-10 I24: Otras enfermedades isquémicas agudas del corazón', 1),
('I25', 'Enfermedad isquémica crónica del corazón', @id_cronica, 1, 'Categoría CIE-10 I25: Enfermedad isquémica crónica del corazón', 1),
('I13', 'Enfermedad cardiorrenal hipertensiva', @id_cronica, 1, 'Categoría CIE-10 I13: Enfermedad cardiorrenal hipertensiva', 1),
('I15', 'Hipertensión secundaria', @id_cronica, 1, 'Categoría CIE-10 I15: Hipertensión secundaria', 1),
('J34', 'Otros trastornos de la nariz y de los senos paranasales', @id_aguda, 0, 'Categoría CIE-10 J34: Otros trastornos de la nariz y de los senos paranasales', 1),
('J35', 'Enfermedades crónicas de las amígdalas y de las adenoides', @id_aguda, 0, 'Categoría CIE-10 J35: Enfermedades crónicas de las amígdalas y de las adenoides', 1),
('J36', 'Absceso periamigdalino', @id_aguda, 0, 'Categoría CIE-10 J36: Absceso periamigdalino', 1),
('J37', 'Laringitis y laringotraqueítis crónicas', @id_aguda, 0, 'Categoría CIE-10 J37: Laringitis y laringotraqueítis crónicas', 1),
('J38', 'Enfermedades de las cuerdas vocales y de la laringe, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 J38: Enfermedades de las cuerdas vocales y de la laringe, no clasificadas en otra parte', 1),
('J39', 'Otras enfermedades de las vías respiratorias superiores', @id_aguda, 0, 'Categoría CIE-10 J39: Otras enfermedades de las vías respiratorias superiores', 1),
('J13', 'Neumonía debida a Streptococcus pneumoniae', @id_aguda, 0, 'Categoría CIE-10 J13: Neumonía debida a Streptococcus pneumoniae', 1),
('J14', 'Neumonía debida a Haemophilus influenzae', @id_aguda, 0, 'Categoría CIE-10 J14: Neumonía debida a Haemophilus influenzae', 1),
('J15', 'Neumonía bacteriana, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 J15: Neumonía bacteriana, no clasificada en otra parte', 1),
('J16', 'Neumonía debida a otros microorganismos infecciosos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 J16: Neumonía debida a otros microorganismos infecciosos, no clasificados en otra parte', 1),
('J17', 'Neumonía en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 J17: Neumonía en enfermedades clasificadas en otra parte', 1),
('J18', 'Neumonía, organismo no especificado', @id_aguda, 0, 'Categoría CIE-10 J18: Neumonía, organismo no especificado', 1),
('J06', 'Infecciones agudas de las vías respiratorias superiores, de sitios múltiples o no especificados', @id_aguda, 0, 'Categoría CIE-10 J06: Infecciones agudas de las vías respiratorias superiores, de sitios múltiples o no especificados', 1),
('K62', 'Otras enfermedades del ano y del recto', @id_cronica, 1, 'Categoría CIE-10 K62: Otras enfermedades del ano y del recto', 1),
('K63', 'Otras enfermedades de los intestinos', @id_cronica, 1, 'Categoría CIE-10 K63: Otras enfermedades de los intestinos', 1),
('K44', 'Hernia diafragmática', @id_cronica, 1, 'Categoría CIE-10 K44: Hernia diafragmática', 1),
('K45', 'Otras hernias de la cavidad abdominal', @id_cronica, 1, 'Categoría CIE-10 K45: Otras hernias de la cavidad abdominal', 1),
('K46', 'Hernia no especificada de la cavidad abdominal', @id_cronica, 1, 'Categoría CIE-10 K46: Hernia no especificada de la cavidad abdominal', 1),
('K23', 'Trastornos del esófago en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 K23: Trastornos del esófago en enfermedades clasificadas en otra parte', 1),
('K25', 'Úlcera gástrica', @id_cronica, 1, 'Categoría CIE-10 K25: Úlcera gástrica', 1),
('K26', 'Úlcera duodenal', @id_cronica, 1, 'Categoría CIE-10 K26: Úlcera duodenal', 1),
('K27', 'Úlcera péptica, de sitio no especificado', @id_cronica, 1, 'Categoría CIE-10 K27: Úlcera péptica, de sitio no especificado', 1),
('K28', 'Úlcera gastroyeyunal', @id_cronica, 1, 'Categoría CIE-10 K28: Úlcera gastroyeyunal', 1),
('K29', 'Gastritis y duodenitis', @id_cronica, 1, 'Categoría CIE-10 K29: Gastritis y duodenitis', 1),
('K30', 'Dispepsia', @id_cronica, 1, 'Categoría CIE-10 K30: Dispepsia', 1),
('K31', 'Otras enfermedades del estómago y del duodeno', @id_cronica, 1, 'Categoría CIE-10 K31: Otras enfermedades del estómago y del duodeno', 1),
('K06', 'Otros trastornos de la encía y de la zona edéntula', @id_aguda, 0, 'Categoría CIE-10 K06: Otros trastornos de la encía y de la zona edéntula', 1),
('K07', 'Anomalías dentofaciales [incluso la maloclusión]', @id_aguda, 0, 'Categoría CIE-10 K07: Anomalías dentofaciales [incluso la maloclusión]', 1),
('K08', 'Otros trastornos de los dientes y de sus estructuras de sostén', @id_aguda, 0, 'Categoría CIE-10 K08: Otros trastornos de los dientes y de sus estructuras de sostén', 1),
('K09', 'Quistes de la región bucal, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 K09: Quistes de la región bucal, no clasificados en otra parte', 1),
('K10', 'Otras enfermedades de los maxilares', @id_aguda, 0, 'Categoría CIE-10 K10: Otras enfermedades de los maxilares', 1),
('K11', 'Enfermedades de las glándulas salivales', @id_aguda, 0, 'Categoría CIE-10 K11: Enfermedades de las glándulas salivales', 1),
('K12', 'Estomatitis y lesiones afines', @id_aguda, 0, 'Categoría CIE-10 K12: Estomatitis y lesiones afines', 1),
('K13', 'Otras enfermedades de los labios y de la mucosa bucal', @id_aguda, 0, 'Categoría CIE-10 K13: Otras enfermedades de los labios y de la mucosa bucal', 1),
('K14', 'Enfermedades de la lengua', @id_aguda, 0, 'Categoría CIE-10 K14: Enfermedades de la lengua', 1),
('L45', 'Trastornos papuloescamosos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 L45: Trastornos papuloescamosos en enfermedades clasificadas en otra parte', 1),
('L27', 'Dermatitis debida a sustancias ingeridas', @id_cronica, 1, 'Categoría CIE-10 L27: Dermatitis debida a sustancias ingeridas', 1),
('L28', 'Liquen simple crónico y prurigo', @id_cronica, 1, 'Categoría CIE-10 L28: Liquen simple crónico y prurigo', 1),
('L29', 'Prurito', @id_cronica, 1, 'Categoría CIE-10 L29: Prurito', 1),
('L30', 'Otras dermatitis', @id_cronica, 1, 'Categoría CIE-10 L30: Otras dermatitis', 1),
('L13', 'Otros trastornos flictenulares', @id_aguda, 0, 'Categoría CIE-10 L13: Otros trastornos flictenulares', 1),
('L14', 'Trastornos flictenulares en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 L14: Trastornos flictenulares en enfermedades clasificadas en otra parte', 1),
('L05', 'Quiste pilonidal', @id_aguda, 0, 'Categoría CIE-10 L05: Quiste pilonidal', 1),
('L08', 'Otras infecciones locales de la piel y del tejido subcutáneo', @id_aguda, 0, 'Categoría CIE-10 L08: Otras infecciones locales de la piel y del tejido subcutáneo', 1),
('N80', 'Endometriosis', @id_aguda, 0, 'Categoría CIE-10 N80: Endometriosis', 1),
('N81', 'Prolapso genital femenino', @id_aguda, 0, 'Categoría CIE-10 N81: Prolapso genital femenino', 1),
('N82', 'Fístulas que afectan el tracto genital femenino', @id_aguda, 0, 'Categoría CIE-10 N82: Fístulas que afectan el tracto genital femenino', 1),
('N83', 'Trastornos no inflamatorios del ovario, de la trompa de Falopio y del ligamento ancho', @id_aguda, 0, 'Categoría CIE-10 N83: Trastornos no inflamatorios del ovario, de la trompa de Falopio y del ligamento ancho', 1),
('N84', 'Pólipo del tracto genital femenino', @id_aguda, 0, 'Categoría CIE-10 N84: Pólipo del tracto genital femenino', 1),
('N70', 'Salpingitis y ooforitis', @id_aguda, 0, 'Categoría CIE-10 N70: Salpingitis y ooforitis', 1),
('N71', 'Enfermedad inflamatoria del útero, excepto del cuello uterino', @id_aguda, 0, 'Categoría CIE-10 N71: Enfermedad inflamatoria del útero, excepto del cuello uterino', 1),
('N72', 'Enfermedad inflamatoria del cuello uterino', @id_aguda, 0, 'Categoría CIE-10 N72: Enfermedad inflamatoria del cuello uterino', 1),
('N73', 'Otras enfermedades pélvicas inflamatorias femeninas', @id_aguda, 0, 'Categoría CIE-10 N73: Otras enfermedades pélvicas inflamatorias femeninas', 1),
('N74', 'Trastornos inflamatorios de la pelvis femenina en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 N74: Trastornos inflamatorios de la pelvis femenina en enfermedades clasificadas en otra parte', 1),
('N75', 'Enfermedades de la glándula de Bartholin', @id_aguda, 0, 'Categoría CIE-10 N75: Enfermedades de la glándula de Bartholin', 1),
('N60', 'Displasia mamaria benigna', @id_aguda, 0, 'Categoría CIE-10 N60: Displasia mamaria benigna', 1),
('N61', 'Trastornos inflamatorios de la mama', @id_aguda, 0, 'Categoría CIE-10 N61: Trastornos inflamatorios de la mama', 1),
('N62', 'Hipertrofia de la mama', @id_aguda, 0, 'Categoría CIE-10 N62: Hipertrofia de la mama', 1),
('N63', 'Masa no especificada en la mama', @id_aguda, 0, 'Categoría CIE-10 N63: Masa no especificada en la mama', 1),
('N64', 'Otros trastornos de la mama', @id_aguda, 0, 'Categoría CIE-10 N64: Otros trastornos de la mama', 1),
('N40', 'Hiperplasia de la próstata', @id_aguda, 0, 'Categoría CIE-10 N40: Hiperplasia de la próstata', 1),
('N41', 'Enfermedades inflamatorias de la próstata', @id_aguda, 0, 'Categoría CIE-10 N41: Enfermedades inflamatorias de la próstata', 1),
('N42', 'Otros trastornos de la próstata', @id_aguda, 0, 'Categoría CIE-10 N42: Otros trastornos de la próstata', 1),
('N43', 'Hidrocele y espermatocele', @id_aguda, 0, 'Categoría CIE-10 N43: Hidrocele y espermatocele', 1),
('N44', 'Torsión del testículo', @id_aguda, 0, 'Categoría CIE-10 N44: Torsión del testículo', 1),
('N45', 'Orquitis y epididimitis', @id_aguda, 0, 'Categoría CIE-10 N45: Orquitis y epididimitis', 1),
('N30', 'Cistitis', @id_aguda, 0, 'Categoría CIE-10 N30: Cistitis', 1),
('N31', 'Disfunción neuromuscular de la vejiga, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 N31: Disfunción neuromuscular de la vejiga, no clasificada en otra parte', 1),
('N32', 'Otros trastornos de la vejiga', @id_aguda, 0, 'Categoría CIE-10 N32: Otros trastornos de la vejiga', 1),
('N33', 'Trastornos de la vejiga en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 N33: Trastornos de la vejiga en enfermedades clasificadas en otra parte', 1),
('N34', 'Uretritis y síndrome uretral', @id_aguda, 0, 'Categoría CIE-10 N34: Uretritis y síndrome uretral', 1),
('N25', 'Trastornos resultantes de la función tubular renal alterada', @id_aguda, 0, 'Categoría CIE-10 N25: Trastornos resultantes de la función tubular renal alterada', 1),
('N26', 'Riñón contraído, no especificado', @id_aguda, 0, 'Categoría CIE-10 N26: Riñón contraído, no especificado', 1),
('N27', 'Riñón pequeño de causa desconocida', @id_aguda, 0, 'Categoría CIE-10 N27: Riñón pequeño de causa desconocida', 1),
('N28', 'Otros trastornos del riñón y del uréter, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 N28: Otros trastornos del riñón y del uréter, no clasificados en otra parte', 1),
('N29', 'Otros trastornos del riñón y del uréter en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 N29: Otros trastornos del riñón y del uréter en enfermedades clasificadas en otra parte', 1),
('A94', 'Fiebre viral transmitida por artrópodos, no especificada', @id_epidem, 0, 'Categoría CIE-10 A94: Fiebre viral transmitida por artrópodos, no especificada', 1),
('A95', 'Fiebre amarilla', @id_epidem, 0, 'Categoría CIE-10 A95: Fiebre amarilla', 1),
('A96', 'Fiebre hemorrágica por arenavirus', @id_epidem, 0, 'Categoría CIE-10 A96: Fiebre hemorrágica por arenavirus', 1),
('A98', 'Otras fiebres virales hemorrágicas, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 A98: Otras fiebres virales hemorrágicas, no clasificadas en otra parte', 1),
('A99', 'Fiebre viral hemorrágica, no especificada', @id_epidem, 0, 'Categoría CIE-10 A99: Fiebre viral hemorrágica, no especificada', 1),
('A86', 'Encefalitis viral, no especificada', @id_epidem, 0, 'Categoría CIE-10 A86: Encefalitis viral, no especificada', 1),
('A87', 'Meningitis viral', @id_epidem, 0, 'Categoría CIE-10 A87: Meningitis viral', 1),
('A88', 'Otras infecciones virales del sistema nervioso central, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 A88: Otras infecciones virales del sistema nervioso central, no clasificadas en otra parte', 1),
('A89', 'Infección viral del sistema nervioso central, no especificada', @id_epidem, 0, 'Categoría CIE-10 A89: Infección viral del sistema nervioso central, no especificada', 1),
('A54', 'Infección gonocócica', @id_epidem, 0, 'Categoría CIE-10 A54: Infección gonocócica', 1),
('A55', 'Linfogranuloma (venéreo) por clamidias', @id_epidem, 0, 'Categoría CIE-10 A55: Linfogranuloma (venéreo) por clamidias', 1),
('A56', 'Otras enfermedades de transmisión sexual debidas a clamidias', @id_epidem, 0, 'Categoría CIE-10 A56: Otras enfermedades de transmisión sexual debidas a clamidias', 1),
('A57', 'Chancro blando', @id_epidem, 0, 'Categoría CIE-10 A57: Chancro blando', 1),
('A58', 'Granuloma inguinal', @id_epidem, 0, 'Categoría CIE-10 A58: Granuloma inguinal', 1),
('A59', 'Tricomoniasis', @id_epidem, 0, 'Categoría CIE-10 A59: Tricomoniasis', 1),
('A60', 'Infección anogenital debida a virus del herpes [herpes simple]', @id_epidem, 0, 'Categoría CIE-10 A60: Infección anogenital debida a virus del herpes [herpes simple]', 1),
('A63', 'Otras enfermedades de transmisión predominantemente sexual, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 A63: Otras enfermedades de transmisión predominantemente sexual, no clasificadas en otra parte', 1),
('A64', 'Enfermedad de transmisión sexual no especificada', @id_epidem, 0, 'Categoría CIE-10 A64: Enfermedad de transmisión sexual no especificada', 1),
('A36', 'Difteria', @id_epidem, 0, 'Categoría CIE-10 A36: Difteria', 1),
('A37', 'Tos ferina [tos convulsiva]', @id_epidem, 0, 'Categoría CIE-10 A37: Tos ferina [tos convulsiva]', 1),
('A38', 'Escarlatina', @id_epidem, 0, 'Categoría CIE-10 A38: Escarlatina', 1),
('A39', 'Enfermedad meningocócica', @id_epidem, 0, 'Categoría CIE-10 A39: Enfermedad meningocócica', 1),
('A40', 'Septicemia estreptocócica', @id_epidem, 0, 'Categoría CIE-10 A40: Septicemia estreptocócica', 1),
('A41', 'Otras septicemias', @id_epidem, 0, 'Categoría CIE-10 A41: Otras septicemias', 1),
('A42', 'Actinomicosis', @id_epidem, 0, 'Categoría CIE-10 A42: Actinomicosis', 1),
('A43', 'Nocardiosis', @id_epidem, 0, 'Categoría CIE-10 A43: Nocardiosis', 1),
('A44', 'Bartonelosis', @id_epidem, 0, 'Categoría CIE-10 A44: Bartonelosis', 1),
('A25', 'Fiebres por mordedura de rata', @id_epidem, 0, 'Categoría CIE-10 A25: Fiebres por mordedura de rata', 1),
('A26', 'Erisipeloide', @id_epidem, 0, 'Categoría CIE-10 A26: Erisipeloide', 1),
('A27', 'Leptospirosis', @id_epidem, 0, 'Categoría CIE-10 A27: Leptospirosis', 1),
('A28', 'Otras enfermedades zoonóticas bacterianas, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 A28: Otras enfermedades zoonóticas bacterianas, no clasificadas en otra parte', 1),
('N15', 'Otras enfermedades renales tubulointersticiales', @id_aguda, 0, 'Categoría CIE-10 N15: Otras enfermedades renales tubulointersticiales', 1),
('N16', 'Trastornos renales tubulointersticiales en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 N16: Trastornos renales tubulointersticiales en enfermedades clasificadas en otra parte', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);

INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
('N07', 'Nefropatía hereditaria, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 N07: Nefropatía hereditaria, no clasificada en otra parte', 1),
('N08', 'Trastornos glomerulares en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 N08: Trastornos glomerulares en enfermedades clasificadas en otra parte', 1),
('O35', 'Atención materna por anormalidad o lesión fetal, conocida o presunta', @id_aguda, 0, 'Categoría CIE-10 O35: Atención materna por anormalidad o lesión fetal, conocida o presunta', 1),
('O36', 'Atención materna por otros problemas fetales conocidos o presuntos', @id_aguda, 0, 'Categoría CIE-10 O36: Atención materna por otros problemas fetales conocidos o presuntos', 1),
('O40', 'Polihidramnios', @id_aguda, 0, 'Categoría CIE-10 O40: Polihidramnios', 1),
('O41', 'Otros trastornos del líquido amniótico y de las membranas', @id_aguda, 0, 'Categoría CIE-10 O41: Otros trastornos del líquido amniótico y de las membranas', 1),
('O42', 'Ruptura prematura de las membranas', @id_aguda, 0, 'Categoría CIE-10 O42: Ruptura prematura de las membranas', 1),
('O43', 'Trastornos placentarios', @id_aguda, 0, 'Categoría CIE-10 O43: Trastornos placentarios', 1),
('O44', 'Placenta previa', @id_aguda, 0, 'Categoría CIE-10 O44: Placenta previa', 1),
('O45', 'Desprendimiento prematuro de la placenta [abruptio placentae]', @id_aguda, 0, 'Categoría CIE-10 O45: Desprendimiento prematuro de la placenta [abruptio placentae]', 1),
('O46', 'Hemorragia anteparto, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 O46: Hemorragia anteparto, no clasificada en otra parte', 1),
('O28', 'Hallazgos anormales en el examen prenatal de la madre', @id_aguda, 0, 'Categoría CIE-10 O28: Hallazgos anormales en el examen prenatal de la madre', 1),
('O29', 'Complicaciones de la anestesia administrada durante el embarazo', @id_aguda, 0, 'Categoría CIE-10 O29: Complicaciones de la anestesia administrada durante el embarazo', 1),
('O15', 'Eclampsia', @id_aguda, 0, 'Categoría CIE-10 O15: Eclampsia', 1),
('O16', 'Hipertensión materna, no especificada', @id_aguda, 0, 'Categoría CIE-10 O16: Hipertensión materna, no especificada', 1),
('O08', 'Complicaciones consecutivas al aborto, al embarazo ectópico y al embarazomolar', @id_aguda, 0, 'Categoría CIE-10 O08: Complicaciones consecutivas al aborto, al embarazo ectópico y al embarazomolar', 1),
('P54', 'Otras hemorragias neonatales', @id_aguda, 0, 'Categoría CIE-10 P54: Otras hemorragias neonatales', 1),
('P55', 'Enfermedad hemolítica del feto y del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P55: Enfermedad hemolítica del feto y del recién nacido', 1),
('P56', 'Hidropesía fetal debida a enfermedad hemolítica', @id_aguda, 0, 'Categoría CIE-10 P56: Hidropesía fetal debida a enfermedad hemolítica', 1),
('P57', 'Kernicterus', @id_aguda, 0, 'Categoría CIE-10 P57: Kernicterus', 1),
('P58', 'Ictericia neonatal debida a otras hemólisis excesivas', @id_aguda, 0, 'Categoría CIE-10 P58: Ictericia neonatal debida a otras hemólisis excesivas', 1),
('P59', 'Ictericia neonatal por otras causas y por las no especificadas', @id_aguda, 0, 'Categoría CIE-10 P59: Ictericia neonatal por otras causas y por las no especificadas', 1),
('P60', 'Coagulación intravascular diseminada en el feto y el recién nacido', @id_aguda, 0, 'Categoría CIE-10 P60: Coagulación intravascular diseminada en el feto y el recién nacido', 1),
('P61', 'Otros trastornos hematológicos perinatales', @id_aguda, 0, 'Categoría CIE-10 P61: Otros trastornos hematológicos perinatales', 1),
('P24', 'Síndromes de aspiración neonatal', @id_aguda, 0, 'Categoría CIE-10 P24: Síndromes de aspiración neonatal', 1),
('P25', 'Enfisema intersticial y afecciones relacionadas, originadas en el período perinatal', @id_aguda, 0, 'Categoría CIE-10 P25: Enfisema intersticial y afecciones relacionadas, originadas en el período perinatal', 1),
('P26', 'Hemorragia pulmonar originada en el período perinatal', @id_aguda, 0, 'Categoría CIE-10 P26: Hemorragia pulmonar originada en el período perinatal', 1),
('P27', 'Enfermedad respiratoria crónica originada en el período perinatal', @id_aguda, 0, 'Categoría CIE-10 P27: Enfermedad respiratoria crónica originada en el período perinatal', 1),
('P28', 'Otros problemas respiratorios del recién nacido, originados en el período perinatal', @id_aguda, 0, 'Categoría CIE-10 P28: Otros problemas respiratorios del recién nacido, originados en el período perinatal', 1),
('P29', 'Trastornos cardiovasculares originados en el período perinatal', @id_aguda, 0, 'Categoría CIE-10 P29: Trastornos cardiovasculares originados en el período perinatal', 1),
('P07', 'Trastornos relacionados con duración corta de la gestación y con bajo peso al nacer, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 P07: Trastornos relacionados con duración corta de la gestación y con bajo peso al nacer, no clasificados en otra parte', 1),
('P08', 'Trastornos relacionados con el embarazo prolongado y con sobrepeso al nacer', @id_aguda, 0, 'Categoría CIE-10 P08: Trastornos relacionados con el embarazo prolongado y con sobrepeso al nacer', 1),
('E73', 'Intolerancia a la lactosa', @id_cronica, 1, 'Categoría CIE-10 E73: Intolerancia a la lactosa', 1),
('E74', 'Otros trastornos del metabolismo de los carbohidratos', @id_cronica, 1, 'Categoría CIE-10 E74: Otros trastornos del metabolismo de los carbohidratos', 1),
('E75', 'Trastornos del metabolismo de los esfingolípidos y otros trastornos por almacenamiento de lípidos', @id_cronica, 1, 'Categoría CIE-10 E75: Trastornos del metabolismo de los esfingolípidos y otros trastornos por almacenamiento de lípidos', 1),
('E76', 'Trastornos del metabolismo de los glucosaminoglicanos', @id_cronica, 1, 'Categoría CIE-10 E76: Trastornos del metabolismo de los glucosaminoglicanos', 1),
('E77', 'Trastornos del metabolismo de las glucoproteínas', @id_cronica, 1, 'Categoría CIE-10 E77: Trastornos del metabolismo de las glucoproteínas', 1),
('E78', 'Trastornos del metabolismo de las lipoproteínas y otras lipidemias', @id_cronica, 1, 'Categoría CIE-10 E78: Trastornos del metabolismo de las lipoproteínas y otras lipidemias', 1),
('E79', 'Trastornos del metabolismo de las purinas y de las pirimidinas', @id_cronica, 1, 'Categoría CIE-10 E79: Trastornos del metabolismo de las purinas y de las pirimidinas', 1),
('E80', 'Trastornos del metabolismo de las porfirinas y de la bilirrubina', @id_cronica, 1, 'Categoría CIE-10 E80: Trastornos del metabolismo de las porfirinas y de la bilirrubina', 1),
('E83', 'Trastornos del metabolismo de los minerales', @id_cronica, 1, 'Categoría CIE-10 E83: Trastornos del metabolismo de los minerales', 1),
('E58', 'Deficiencia dietética de calcio', @id_cronica, 1, 'Categoría CIE-10 E58: Deficiencia dietética de calcio', 1),
('E59', 'Deficiencia dietética de selenio', @id_cronica, 1, 'Categoría CIE-10 E59: Deficiencia dietética de selenio', 1),
('E60', 'Deficiencia dietética de zinc', @id_cronica, 1, 'Categoría CIE-10 E60: Deficiencia dietética de zinc', 1),
('E61', 'Deficiencias de otros elementos nutricionales', @id_cronica, 1, 'Categoría CIE-10 E61: Deficiencias de otros elementos nutricionales', 1),
('E63', 'Otras deficiencias nutricionales', @id_cronica, 1, 'Categoría CIE-10 E63: Otras deficiencias nutricionales', 1),
('E64', 'Secuelas de la desnutrición y de otras deficiencias nutricionales', @id_cronica, 1, 'Categoría CIE-10 E64: Secuelas de la desnutrición y de otras deficiencias nutricionales', 1),
('E43', 'Desnutrición proteicocalórica severa, no especificada', @id_cronica, 1, 'Categoría CIE-10 E43: Desnutrición proteicocalórica severa, no especificada', 1),
('E44', 'Desnutrición proteicocalórica de grado moderado y leve', @id_cronica, 1, 'Categoría CIE-10 E44: Desnutrición proteicocalórica de grado moderado y leve', 1),
('E45', 'Retardo del desarrollo debido a desnutrición proteicocalórica', @id_cronica, 1, 'Categoría CIE-10 E45: Retardo del desarrollo debido a desnutrición proteicocalórica', 1),
('E46', 'Desnutrición proteicocalórica, no especificada', @id_cronica, 1, 'Categoría CIE-10 E46: Desnutrición proteicocalórica, no especificada', 1),
('Q26', 'Malformaciones congénitas de las grandes venas', @id_cronica, 1, 'Categoría CIE-10 Q26: Malformaciones congénitas de las grandes venas', 1),
('Q27', 'Otras malformaciones congénitas del sistema vascular periférico', @id_cronica, 1, 'Categoría CIE-10 Q27: Otras malformaciones congénitas del sistema vascular periférico', 1),
('Q28', 'Otras malformaciones congénitas del sistema circulatorio', @id_cronica, 1, 'Categoría CIE-10 Q28: Otras malformaciones congénitas del sistema circulatorio', 1),
('Q13', 'Malformaciones congénitas del segmento anterior del ojo', @id_cronica, 1, 'Categoría CIE-10 Q13: Malformaciones congénitas del segmento anterior del ojo', 1),
('Q14', 'Malformaciones congénitas del segmento posterior del ojo', @id_cronica, 1, 'Categoría CIE-10 Q14: Malformaciones congénitas del segmento posterior del ojo', 1),
('Q15', 'Otras malformaciones congénitas del ojo', @id_cronica, 1, 'Categoría CIE-10 Q15: Otras malformaciones congénitas del ojo', 1),
('Q16', 'Malformaciones congénitas del oído que causan alteración de la audición', @id_cronica, 1, 'Categoría CIE-10 Q16: Malformaciones congénitas del oído que causan alteración de la audición', 1),
('Q17', 'Otras malformaciones congénitas del oído', @id_cronica, 1, 'Categoría CIE-10 Q17: Otras malformaciones congénitas del oído', 1),
('Q18', 'Otras malformaciones congénitas de la cara y del cuello', @id_cronica, 1, 'Categoría CIE-10 Q18: Otras malformaciones congénitas de la cara y del cuello', 1),
('Q06', 'Otras malformaciones congénitas de la médula espinal', @id_cronica, 1, 'Categoría CIE-10 Q06: Otras malformaciones congénitas de la médula espinal', 1),
('Q07', 'Otras malformaciones congénitas del sistema nervioso', @id_cronica, 1, 'Categoría CIE-10 Q07: Otras malformaciones congénitas del sistema nervioso', 1),
('R44', 'Otros síntomas y signos que involucran las sensaciones y percepciones generales', @id_aguda, 0, 'Categoría CIE-10 R44: Otros síntomas y signos que involucran las sensaciones y percepciones generales', 1),
('R45', 'Síntomas y signos que involucran el estado emocional', @id_aguda, 0, 'Categoría CIE-10 R45: Síntomas y signos que involucran el estado emocional', 1),
('R46', 'Síntomas y signos que involucran la apariencia y el comportamiento', @id_aguda, 0, 'Categoría CIE-10 R46: Síntomas y signos que involucran la apariencia y el comportamiento', 1),
('R33', 'Retención de orina', @id_aguda, 0, 'Categoría CIE-10 R33: Retención de orina', 1),
('R34', 'Anuria y oliguria', @id_aguda, 0, 'Categoría CIE-10 R34: Anuria y oliguria', 1),
('R35', 'Poliuria', @id_aguda, 0, 'Categoría CIE-10 R35: Poliuria', 1),
('R36', 'Descarga uretral', @id_aguda, 0, 'Categoría CIE-10 R36: Descarga uretral', 1),
('R39', 'Otros síntomas y signos que involucran el sistema urinario', @id_aguda, 0, 'Categoría CIE-10 R39: Otros síntomas y signos que involucran el sistema urinario', 1),
('R14', 'Flatulencia y afecciones afines', @id_aguda, 0, 'Categoría CIE-10 R14: Flatulencia y afecciones afines', 1),
('R15', 'Incontinencia fecal', @id_aguda, 0, 'Categoría CIE-10 R15: Incontinencia fecal', 1),
('R16', 'Hepatomegalia y esplenomegalia, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 R16: Hepatomegalia y esplenomegalia, no clasificadas en otra parte', 1),
('R17', 'Ictericia no especificada', @id_aguda, 0, 'Categoría CIE-10 R17: Ictericia no especificada', 1),
('R18', 'Ascitis', @id_aguda, 0, 'Categoría CIE-10 R18: Ascitis', 1),
('R19', 'Otros síntomas y signos que involucran el sistema digestivo y el abdomen', @id_aguda, 0, 'Categoría CIE-10 R19: Otros síntomas y signos que involucran el sistema digestivo y el abdomen', 1),
('R01', 'Soplos y otros sonidos cardíacos', @id_aguda, 0, 'Categoría CIE-10 R01: Soplos y otros sonidos cardíacos', 1),
('R02', 'Gangrena, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 R02: Gangrena, no clasificada en otra parte', 1),
('R03', 'Lectura de presión sanguínea anormal, sin diagnóstico', @id_aguda, 0, 'Categoría CIE-10 R03: Lectura de presión sanguínea anormal, sin diagnóstico', 1),
('R04', 'Hemorragias de las vías respiratorias', @id_aguda, 0, 'Categoría CIE-10 R04: Hemorragias de las vías respiratorias', 1),
('R05', 'Tos', @id_aguda, 0, 'Categoría CIE-10 R05: Tos', 1),
('R06', 'Anormalidades de la respiración', @id_aguda, 0, 'Categoría CIE-10 R06: Anormalidades de la respiración', 1),
('D21', 'Otros tumores benignos del tejido conjuntivo y de los tejidos blandos', @id_cronica, 1, 'Categoría CIE-10 D21: Otros tumores benignos del tejido conjuntivo y de los tejidos blandos', 1),
('D22', 'Nevo melanocítico', @id_cronica, 1, 'Categoría CIE-10 D22: Nevo melanocítico', 1),
('D23', 'Otros tumores benignos de la piel', @id_cronica, 1, 'Categoría CIE-10 D23: Otros tumores benignos de la piel', 1),
('D24', 'Tumor benigno de la mama', @id_cronica, 1, 'Categoría CIE-10 D24: Tumor benigno de la mama', 1),
('D25', 'Leiomioma del útero', @id_cronica, 1, 'Categoría CIE-10 D25: Leiomioma del útero', 1),
('D26', 'Otros tumores benignos del útero', @id_cronica, 1, 'Categoría CIE-10 D26: Otros tumores benignos del útero', 1),
('D27', 'Tumor benigno del ovario', @id_cronica, 1, 'Categoría CIE-10 D27: Tumor benigno del ovario', 1),
('E34', 'Otros trastornos endocrinos', @id_cronica, 1, 'Categoría CIE-10 E34: Otros trastornos endocrinos', 1),
('E35', 'Trastornos endocrinos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 E35: Trastornos endocrinos en enfermedades clasificadas en otra parte', 1),
('T90', 'Secuelas de traumatismos de la cabeza', @id_aguda, 0, 'Categoría CIE-10 T90: Secuelas de traumatismos de la cabeza', 1),
('T91', 'Secuelas de traumatismos del cuello y del tronco', @id_aguda, 0, 'Categoría CIE-10 T91: Secuelas de traumatismos del cuello y del tronco', 1),
('T92', 'Secuelas de traumatismos de miembro superior', @id_aguda, 0, 'Categoría CIE-10 T92: Secuelas de traumatismos de miembro superior', 1),
('T93', 'Secuelas de traumatismos de miembro inferior', @id_aguda, 0, 'Categoría CIE-10 T93: Secuelas de traumatismos de miembro inferior', 1),
('T80', 'Complicaciones consecutivas a infusión, transfusión e inyección terapéutica', @id_aguda, 0, 'Categoría CIE-10 T80: Complicaciones consecutivas a infusión, transfusión e inyección terapéutica', 1),
('T81', 'Complicaciones de procedimientos, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 T81: Complicaciones de procedimientos, no clasificadas en otra parte', 1),
('T82', 'Complicaciones de dispositivos protésicos, implantes e injertos cardiovasculares', @id_aguda, 0, 'Categoría CIE-10 T82: Complicaciones de dispositivos protésicos, implantes e injertos cardiovasculares', 1),
('T83', 'Complicaciones de dispositivos, implantes e injertos genitourinarios', @id_aguda, 0, 'Categoría CIE-10 T83: Complicaciones de dispositivos, implantes e injertos genitourinarios', 1),
('T84', 'Complicaciones de dispositivos protésicos, implantes e injertos ortopédicos internos', @id_aguda, 0, 'Categoría CIE-10 T84: Complicaciones de dispositivos protésicos, implantes e injertos ortopédicos internos', 1),
('Z85', 'Historia personal de tumor maligno', @id_aguda, 0, 'Categoría CIE-10 Z85: Historia personal de tumor maligno', 1),
('Z86', 'Historia personal de algunas otras enfermedades', @id_aguda, 0, 'Categoría CIE-10 Z86: Historia personal de algunas otras enfermedades', 1),
('Z87', 'Historia personal de otras enfermedades y afecciones', @id_aguda, 0, 'Categoría CIE-10 Z87: Historia personal de otras enfermedades y afecciones', 1),
('Z88', 'Historia personal de alergia a drogas, medicamentos y sustancias biológicas', @id_aguda, 0, 'Categoría CIE-10 Z88: Historia personal de alergia a drogas, medicamentos y sustancias biológicas', 1),
('Z89', 'Ausencia adquirida de miembros', @id_aguda, 0, 'Categoría CIE-10 Z89: Ausencia adquirida de miembros', 1),
('Z90', 'Ausencia adquirida de órganos, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 Z90: Ausencia adquirida de órganos, no clasificada en otra parte', 1),
('Z91', 'Historia personal de factores de riesgo, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 Z91: Historia personal de factores de riesgo, no clasificados en otra parte', 1),
('Z92', 'Historia personal de tratamiento médico', @id_aguda, 0, 'Categoría CIE-10 Z92: Historia personal de tratamiento médico', 1),
('Z61', 'Problemas relacionados con hechos negativos en la niñez', @id_aguda, 0, 'Categoría CIE-10 Z61: Problemas relacionados con hechos negativos en la niñez', 1),
('Z62', 'Otros problemas relacionados con la crianza del niño', @id_aguda, 0, 'Categoría CIE-10 Z62: Otros problemas relacionados con la crianza del niño', 1),
('Z63', 'Otros problemas relacionados con el grupo primario de apoyo, inclusive circunstancias familiares', @id_aguda, 0, 'Categoría CIE-10 Z63: Otros problemas relacionados con el grupo primario de apoyo, inclusive circunstancias familiares', 1),
('Z64', 'Problemas relacionados con ciertas circunstancias psicosociales', @id_aguda, 0, 'Categoría CIE-10 Z64: Problemas relacionados con ciertas circunstancias psicosociales', 1),
('Z65', 'Problemas relacionados con otras circunstancias psicosociales', @id_aguda, 0, 'Categoría CIE-10 Z65: Problemas relacionados con otras circunstancias psicosociales', 1),
('Z43', 'Atención de orificios artificiales', @id_aguda, 0, 'Categoría CIE-10 Z43: Atención de orificios artificiales', 1),
('Z44', 'Prueba y ajuste de dispositivos protésicos externos', @id_aguda, 0, 'Categoría CIE-10 Z44: Prueba y ajuste de dispositivos protésicos externos', 1),
('Z45', 'Asistencia y ajuste de dispositivos implantados', @id_aguda, 0, 'Categoría CIE-10 Z45: Asistencia y ajuste de dispositivos implantados', 1),
('Z46', 'Prueba y ajuste de otros dispositivos', @id_aguda, 0, 'Categoría CIE-10 Z46: Prueba y ajuste de otros dispositivos', 1),
('Z47', 'Otros cuidados posteriores a la ortopedia', @id_aguda, 0, 'Categoría CIE-10 Z47: Otros cuidados posteriores a la ortopedia', 1),
('Z48', 'Otros cuidados posteriores a la cirugía', @id_aguda, 0, 'Categoría CIE-10 Z48: Otros cuidados posteriores a la cirugía', 1),
('Z49', 'Cuidados relativos al procedimiento de diálisis', @id_aguda, 0, 'Categoría CIE-10 Z49: Cuidados relativos al procedimiento de diálisis', 1),
('Z50', 'Atención por el uso de procedimientos de rehabilitación', @id_aguda, 0, 'Categoría CIE-10 Z50: Atención por el uso de procedimientos de rehabilitación', 1),
('Z51', 'Otra atención médica', @id_aguda, 0, 'Categoría CIE-10 Z51: Otra atención médica', 1),
('Z52', 'Donantes de órganos y tejidos', @id_aguda, 0, 'Categoría CIE-10 Z52: Donantes de órganos y tejidos', 1),
('T71', 'Asfixia', @id_aguda, 0, 'Categoría CIE-10 T71: Asfixia', 1),
('T73', 'Efectos de otras privaciones', @id_aguda, 0, 'Categoría CIE-10 T73: Efectos de otras privaciones', 1),
('T74', 'Síndromes del maltrato', @id_aguda, 0, 'Categoría CIE-10 T74: Síndromes del maltrato', 1),
('T75', 'Efectos de otras causas externas', @id_aguda, 0, 'Categoría CIE-10 T75: Efectos de otras causas externas', 1),
('T78', 'Efectos adversos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 T78: Efectos adversos, no clasificados en otra parte', 1),
('T56', 'Efecto tóxico de metales', @id_aguda, 0, 'Categoría CIE-10 T56: Efecto tóxico de metales', 1),
('T57', 'Efecto tóxico de otras sustancias inorgánicas', @id_aguda, 0, 'Categoría CIE-10 T57: Efecto tóxico de otras sustancias inorgánicas', 1),
('T58', 'Efecto tóxico del monóxido de carbono', @id_aguda, 0, 'Categoría CIE-10 T58: Efecto tóxico del monóxido de carbono', 1),
('T59', 'Efecto tóxico de otros gases, humos y vapores', @id_aguda, 0, 'Categoría CIE-10 T59: Efecto tóxico de otros gases, humos y vapores', 1),
('T60', 'Efecto tóxico de plaguicidas [pesticidas]', @id_aguda, 0, 'Categoría CIE-10 T60: Efecto tóxico de plaguicidas [pesticidas]', 1),
('T61', 'Efecto tóxico de sustancias nocivas ingeridas como alimentos marinos', @id_aguda, 0, 'Categoría CIE-10 T61: Efecto tóxico de sustancias nocivas ingeridas como alimentos marinos', 1),
('T62', 'Efecto tóxico de otras sustancias nocivas ingeridas como alimento', @id_aguda, 0, 'Categoría CIE-10 T62: Efecto tóxico de otras sustancias nocivas ingeridas como alimento', 1),
('T63', 'Efecto tóxico del contacto con animales venenosos', @id_aguda, 0, 'Categoría CIE-10 T63: Efecto tóxico del contacto con animales venenosos', 1),
('T39', 'Envenenamiento por analgésicos no narcóticos, antipiréticos y antirreumáticos', @id_aguda, 0, 'Categoría CIE-10 T39: Envenenamiento por analgésicos no narcóticos, antipiréticos y antirreumáticos', 1),
('T40', 'Envenenamiento por narcóticos y psicodislépticos [alucinógenos]', @id_aguda, 0, 'Categoría CIE-10 T40: Envenenamiento por narcóticos y psicodislépticos [alucinógenos]', 1),
('T41', 'Envenenamiento por anestésicos y gases terapéuticos', @id_aguda, 0, 'Categoría CIE-10 T41: Envenenamiento por anestésicos y gases terapéuticos', 1),
('T42', 'Envenenamiento por antiepilépticos, hipnóticos-sedantes y drogas antiparkinsonianas', @id_aguda, 0, 'Categoría CIE-10 T42: Envenenamiento por antiepilépticos, hipnóticos-sedantes y drogas antiparkinsonianas', 1),
('T43', 'Envenenamiento por psicotrópicos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 T43: Envenenamiento por psicotrópicos, no clasificados en otra parte', 1),
('T44', 'Envenenamiento por drogas que afectan principalmente el sistema nervioso autónomo', @id_aguda, 0, 'Categoría CIE-10 T44: Envenenamiento por drogas que afectan principalmente el sistema nervioso autónomo', 1),
('T19', 'Cuerpo extraño en las vías genitourinarias', @id_aguda, 0, 'Categoría CIE-10 T19: Cuerpo extraño en las vías genitourinarias', 1),
('I86', 'Várices de otros sitios', @id_cronica, 1, 'Categoría CIE-10 I86: Várices de otros sitios', 1),
('I87', 'Otros trastornos de las venas', @id_cronica, 1, 'Categoría CIE-10 I87: Otros trastornos de las venas', 1),
('I88', 'Linfadenitis inespecífica', @id_cronica, 1, 'Categoría CIE-10 I88: Linfadenitis inespecífica', 1),
('I89', 'Otros trastornos no infecciosos de los vasos y ganglios linfáticos', @id_cronica, 1, 'Categoría CIE-10 I89: Otros trastornos no infecciosos de los vasos y ganglios linfáticos', 1),
('I77', 'Otros trastornos arteriales o arteriolares', @id_cronica, 1, 'Categoría CIE-10 I77: Otros trastornos arteriales o arteriolares', 1),
('I78', 'Enfermedades de los vasos capilares', @id_cronica, 1, 'Categoría CIE-10 I78: Enfermedades de los vasos capilares', 1),
('I79', 'Trastornos de las arterias, de las arteriolas y de los vasos capilares en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 I79: Trastornos de las arterias, de las arteriolas y de los vasos capilares en enfermedades clasificadas en otra parte', 1),
('I66', 'Oclusión y estenosis de las arterias cerebrales sin ocasionar infarto cerebral', @id_cronica, 1, 'Categoría CIE-10 I66: Oclusión y estenosis de las arterias cerebrales sin ocasionar infarto cerebral', 1),
('I67', 'Otras enfermedades cerebrovasculares', @id_cronica, 1, 'Categoría CIE-10 I67: Otras enfermedades cerebrovasculares', 1),
('I68', 'Trastornos cerebrovasculares en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 I68: Trastornos cerebrovasculares en enfermedades clasificadas en otra parte', 1),
('I69', 'Secuelas de enfermedad cerebrovascular', @id_cronica, 1, 'Categoría CIE-10 I69: Secuelas de enfermedad cerebrovascular', 1),
('I33', 'Endocarditis aguda y subaguda', @id_cronica, 1, 'Categoría CIE-10 I33: Endocarditis aguda y subaguda', 1),
('I34', 'Trastornos no reumáticos de la válvula mitral', @id_cronica, 1, 'Categoría CIE-10 I34: Trastornos no reumáticos de la válvula mitral', 1),
('I35', 'Trastornos no reumáticos de la válvula aórtica', @id_cronica, 1, 'Categoría CIE-10 I35: Trastornos no reumáticos de la válvula aórtica', 1),
('I36', 'Trastornos no reumáticos de la válvula tricúspide', @id_cronica, 1, 'Categoría CIE-10 I36: Trastornos no reumáticos de la válvula tricúspide', 1),
('I37', 'Trastornos de la válvula pulmonar', @id_cronica, 1, 'Categoría CIE-10 I37: Trastornos de la válvula pulmonar', 1),
('I38', 'Endocarditis, válvula no especificada', @id_cronica, 1, 'Categoría CIE-10 I38: Endocarditis, válvula no especificada', 1),
('J99', 'Trastornos respiratorios en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 J99: Trastornos respiratorios en enfermedades clasificadas en otra parte', 1),
('J62', 'Neumoconiosis debida a polvo de sílice', @id_aguda, 0, 'Categoría CIE-10 J62: Neumoconiosis debida a polvo de sílice', 1),
('J63', 'Neumoconiosis debida a otros polvos inorgánicos', @id_aguda, 0, 'Categoría CIE-10 J63: Neumoconiosis debida a otros polvos inorgánicos', 1),
('J64', 'Neumoconiosis, no especificada', @id_aguda, 0, 'Categoría CIE-10 J64: Neumoconiosis, no especificada', 1),
('J65', 'Neumoconiosis asociada con tuberculosis', @id_aguda, 0, 'Categoría CIE-10 J65: Neumoconiosis asociada con tuberculosis', 1),
('J66', 'Enfermedades de las vías aéreas debidas a polvos orgánicos específicos', @id_aguda, 0, 'Categoría CIE-10 J66: Enfermedades de las vías aéreas debidas a polvos orgánicos específicos', 1),
('J67', 'Neumonitis debida a hipersensibilidad al polvo orgánico', @id_aguda, 0, 'Categoría CIE-10 J67: Neumonitis debida a hipersensibilidad al polvo orgánico', 1),
('J46', 'Estado asmático', @id_cronica, 1, 'Categoría CIE-10 J46: Estado asmático', 1),
('J47', 'Bronquiectasia', @id_cronica, 1, 'Categoría CIE-10 J47: Bronquiectasia', 1),
('K85', 'Pancreatitis aguda', @id_cronica, 1, 'Categoría CIE-10 K85: Pancreatitis aguda', 1),
('K86', 'Otras enfermedades del páncreas', @id_cronica, 1, 'Categoría CIE-10 K86: Otras enfermedades del páncreas', 1),
('K87', 'Trastornos de la vesícula biliar, de las vías biliares y del páncreas en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 K87: Trastornos de la vesícula biliar, de las vías biliares y del páncreas en enfermedades clasificadas en otra parte', 1),
('K77', 'Trastornos del hígado en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 K77: Trastornos del hígado en enfermedades clasificadas en otra parte', 1),
('L83', 'Acantosis nigricans', @id_cronica, 1, 'Categoría CIE-10 L83: Acantosis nigricans', 1),
('L84', 'Callos y callosidades', @id_cronica, 1, 'Categoría CIE-10 L84: Callos y callosidades', 1),
('L85', 'Otros tipos de engrosamiento epidérmico', @id_cronica, 1, 'Categoría CIE-10 L85: Otros tipos de engrosamiento epidérmico', 1),
('L86', 'Queratoderma en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 L86: Queratoderma en enfermedades clasificadas en otra parte', 1),
('L87', 'Trastornos de la eliminación transepidérmica', @id_cronica, 1, 'Categoría CIE-10 L87: Trastornos de la eliminación transepidérmica', 1),
('L88', 'Pioderma gangrenoso', @id_cronica, 1, 'Categoría CIE-10 L88: Pioderma gangrenoso', 1),
('L89', 'Úlcera de decúbito', @id_cronica, 1, 'Categoría CIE-10 L89: Úlcera de decúbito', 1),
('L90', 'Trastornos atróficos de la piel', @id_cronica, 1, 'Categoría CIE-10 L90: Trastornos atróficos de la piel', 1),
('L91', 'Trastornos hipertróficos de la piel', @id_cronica, 1, 'Categoría CIE-10 L91: Trastornos hipertróficos de la piel', 1),
('L92', 'Trastornos granulomatosos de la piel y del tejido subcutáneo', @id_cronica, 1, 'Categoría CIE-10 L92: Trastornos granulomatosos de la piel y del tejido subcutáneo', 1),
('L65', 'Otra pérdida no cicatricial del pelo', @id_cronica, 1, 'Categoría CIE-10 L65: Otra pérdida no cicatricial del pelo', 1),
('L66', 'Alopecia cicatricial [pérdida cicatricial del pelo]', @id_cronica, 1, 'Categoría CIE-10 L66: Alopecia cicatricial [pérdida cicatricial del pelo]', 1),
('L67', 'Anormalidades del tallo y del color del pelo', @id_cronica, 1, 'Categoría CIE-10 L67: Anormalidades del tallo y del color del pelo', 1),
('L68', 'Hipertricosis', @id_cronica, 1, 'Categoría CIE-10 L68: Hipertricosis', 1),
('L70', 'Acné', @id_cronica, 1, 'Categoría CIE-10 L70: Acné', 1),
('B89', 'Enfermedad parasitaria, no especificada', @id_epidem, 0, 'Categoría CIE-10 B89: Enfermedad parasitaria, no especificada', 1),
('B70', 'Difilobotriasis y esparganosis', @id_epidem, 0, 'Categoría CIE-10 B70: Difilobotriasis y esparganosis', 1),
('B71', 'Otras infecciones debidas a cestodos', @id_epidem, 0, 'Categoría CIE-10 B71: Otras infecciones debidas a cestodos', 1),
('B72', 'Dracontiasis', @id_epidem, 0, 'Categoría CIE-10 B72: Dracontiasis', 1),
('B73', 'Oncocercosis', @id_epidem, 0, 'Categoría CIE-10 B73: Oncocercosis', 1),
('B74', 'Filariasis', @id_epidem, 0, 'Categoría CIE-10 B74: Filariasis', 1),
('B75', 'Triquinosis', @id_epidem, 0, 'Categoría CIE-10 B75: Triquinosis', 1),
('B76', 'Anquilostomiasis y necatoriasis', @id_epidem, 0, 'Categoría CIE-10 B76: Anquilostomiasis y necatoriasis', 1),
('B77', 'Ascariasis', @id_epidem, 0, 'Categoría CIE-10 B77: Ascariasis', 1),
('B55', 'Leishmaniasis', @id_epidem, 0, 'Categoría CIE-10 B55: Leishmaniasis', 1),
('B56', 'Tripanosomiasis africana', @id_epidem, 0, 'Categoría CIE-10 B56: Tripanosomiasis africana', 1),
('B57', 'Enfermedad de Chagas', @id_epidem, 0, 'Categoría CIE-10 B57: Enfermedad de Chagas', 1),
('B58', 'Toxoplasmosis', @id_epidem, 0, 'Categoría CIE-10 B58: Toxoplasmosis', 1),
('B59', 'Neumocistosis (J17.3)', @id_epidem, 0, 'Categoría CIE-10 B59: Neumocistosis (J17.3)', 1),
('B38', 'Coccidioidomicosis', @id_epidem, 0, 'Categoría CIE-10 B38: Coccidioidomicosis', 1),
('B39', 'Histoplasmosis', @id_epidem, 0, 'Categoría CIE-10 B39: Histoplasmosis', 1),
('B40', 'Blastomicosis', @id_epidem, 0, 'Categoría CIE-10 B40: Blastomicosis', 1),
('B41', 'Paracoccidioidomicosis', @id_epidem, 0, 'Categoría CIE-10 B41: Paracoccidioidomicosis', 1),
('B42', 'Esporotricosis', @id_epidem, 0, 'Categoría CIE-10 B42: Esporotricosis', 1),
('B43', 'Cromomicosis y absceso feomicótico', @id_epidem, 0, 'Categoría CIE-10 B43: Cromomicosis y absceso feomicótico', 1),
('B44', 'Aspergilosis', @id_epidem, 0, 'Categoría CIE-10 B44: Aspergilosis', 1),
('B26', 'Parotiditis infecciosa', @id_epidem, 0, 'Categoría CIE-10 B26: Parotiditis infecciosa', 1),
('B27', 'Mononucleosis infecciosa', @id_epidem, 0, 'Categoría CIE-10 B27: Mononucleosis infecciosa', 1),
('B30', 'Conjuntivitis viral', @id_epidem, 0, 'Categoría CIE-10 B30: Conjuntivitis viral', 1),
('B33', 'Otras enfermedades virales, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 B33: Otras enfermedades virales, no clasificadas en otra parte', 1),
('B34', 'Infección viral de sitio no especificado', @id_epidem, 0, 'Categoría CIE-10 B34: Infección viral de sitio no especificado', 1),
('S69', 'Otros traumatismos y los no especificados de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 S69: Otros traumatismos y los no especificados de la muñeca y de la mano', 1),
('B05', 'Sarampión', @id_epidem, 0, 'Categoría CIE-10 B05: Sarampión', 1),
('B06', 'Rubéola [sarampión alemán]', @id_epidem, 0, 'Categoría CIE-10 B06: Rubéola [sarampión alemán]', 1),
('B07', 'Verrugas víricas', @id_epidem, 0, 'Categoría CIE-10 B07: Verrugas víricas', 1),
('B08', 'Otras infecciones víricas caracterizadas por lesiones de la piel y de las membranas mucosas, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 B08: Otras infecciones víricas caracterizadas por lesiones de la piel y de las membranas mucosas, no clasificadas en otra parte', 1),
('B09', 'Infección viral no especificada, caracterizada por lesiones de la piel y de las membranas mucosas', @id_epidem, 0, 'Categoría CIE-10 B09: Infección viral no especificada, caracterizada por lesiones de la piel y de las membranas mucosas', 1),
('N85', 'Otros trastornos no inflamatorios del útero, excepto del cuello', @id_aguda, 0, 'Categoría CIE-10 N85: Otros trastornos no inflamatorios del útero, excepto del cuello', 1),
('N86', 'Erosión y ectropión del cuello del útero', @id_aguda, 0, 'Categoría CIE-10 N86: Erosión y ectropión del cuello del útero', 1),
('N87', 'Displasia del cuello uterino', @id_aguda, 0, 'Categoría CIE-10 N87: Displasia del cuello uterino', 1),
('N88', 'Otros trastornos no inflamatorios del cuello del útero', @id_aguda, 0, 'Categoría CIE-10 N88: Otros trastornos no inflamatorios del cuello del útero', 1),
('N89', 'Otros trastornos no inflamatorios de la vagina', @id_aguda, 0, 'Categoría CIE-10 N89: Otros trastornos no inflamatorios de la vagina', 1),
('N90', 'Otros trastornos no inflamatorios de la vulva y del perineo', @id_aguda, 0, 'Categoría CIE-10 N90: Otros trastornos no inflamatorios de la vulva y del perineo', 1),
('N91', 'Menstruación ausente, escasa o rara', @id_aguda, 0, 'Categoría CIE-10 N91: Menstruación ausente, escasa o rara', 1),
('N92', 'Menstruación excesiva, frecuente e irregular', @id_aguda, 0, 'Categoría CIE-10 N92: Menstruación excesiva, frecuente e irregular', 1),
('N76', 'Otras afecciones inflamatorias de la vagina y de la vulva', @id_aguda, 0, 'Categoría CIE-10 N76: Otras afecciones inflamatorias de la vagina y de la vulva', 1),
('N77', 'Ulceración e inflamación vulvovaginal en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 N77: Ulceración e inflamación vulvovaginal en enfermedades clasificadas en otra parte', 1),
('N46', 'Esterilidad en el varón', @id_aguda, 0, 'Categoría CIE-10 N46: Esterilidad en el varón', 1),
('N47', 'Prepucio redundante, fimosis y parafimosis', @id_aguda, 0, 'Categoría CIE-10 N47: Prepucio redundante, fimosis y parafimosis', 1),
('N48', 'Otros trastornos del pene', @id_aguda, 0, 'Categoría CIE-10 N48: Otros trastornos del pene', 1),
('N49', 'Trastornos inflamatorios de órganos genitales masculinos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 N49: Trastornos inflamatorios de órganos genitales masculinos, no clasificados en otra parte', 1),
('N50', 'Otros trastornos de los órganos genitales masculinos', @id_aguda, 0, 'Categoría CIE-10 N50: Otros trastornos de los órganos genitales masculinos', 1),
('N51', 'Trastornos de los órganos genitales masculinos en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 N51: Trastornos de los órganos genitales masculinos en enfermedades clasificadas en otra parte', 1),
('N35', 'Estrechez uretral', @id_aguda, 0, 'Categoría CIE-10 N35: Estrechez uretral', 1),
('N36', 'Otros trastornos de la uretra', @id_aguda, 0, 'Categoría CIE-10 N36: Otros trastornos de la uretra', 1),
('N37', 'Trastornos de la uretra en enfermedades clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 N37: Trastornos de la uretra en enfermedades clasificadas en otra parte', 1),
('N39', 'Otros trastornos del sistema urinario', @id_aguda, 0, 'Categoría CIE-10 N39: Otros trastornos del sistema urinario', 1),
('A46', 'Erisipela', @id_epidem, 0, 'Categoría CIE-10 A46: Erisipela', 1),
('A48', 'Otras enfermedades bacterianas, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 A48: Otras enfermedades bacterianas, no clasificadas en otra parte', 1),
('A49', 'Infección bacteriana de sitio no especificado', @id_epidem, 0, 'Categoría CIE-10 A49: Infección bacteriana de sitio no especificado', 1),
('O47', 'Falso trabajo de parto', @id_aguda, 0, 'Categoría CIE-10 O47: Falso trabajo de parto', 1),
('O48', 'Embarazo prolongado', @id_aguda, 0, 'Categoría CIE-10 O48: Embarazo prolongado', 1),
('E84', 'Fibrosis quística', @id_cronica, 1, 'Categoría CIE-10 E84: Fibrosis quística', 1),
('E85', 'Amiloidosis', @id_cronica, 1, 'Categoría CIE-10 E85: Amiloidosis', 1),
('E86', 'Depleción del volumen', @id_cronica, 1, 'Categoría CIE-10 E86: Depleción del volumen', 1),
('E87', 'Otros trastornos de los líquidos, de los electrólitos y del equilibrio ácido-básico', @id_cronica, 1, 'Categoría CIE-10 E87: Otros trastornos de los líquidos, de los electrólitos y del equilibrio ácido-básico', 1),
('E88', 'Otros trastornos metabólicos', @id_cronica, 1, 'Categoría CIE-10 E88: Otros trastornos metabólicos', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);

INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
('E89', 'Trastornos endocrinos y metabólicos consecutivos a procedimientos, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 E89: Trastornos endocrinos y metabólicos consecutivos a procedimientos, no clasificados en otra parte', 1),
('E90', 'Trastornos nutricionales y metabólicos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 E90: Trastornos nutricionales y metabólicos en enfermedades clasificadas en otra parte', 1),
('R07', 'Dolor de garganta y en el pecho', @id_aguda, 0, 'Categoría CIE-10 R07: Dolor de garganta y en el pecho', 1),
('R09', 'Otros síntomas y signos que involucran los sistemas circulatorio y respiratorio', @id_aguda, 0, 'Categoría CIE-10 R09: Otros síntomas y signos que involucran los sistemas circulatorio y respiratorio', 1),
('D28', 'Tumor benigno de otros órganos genitales femeninos y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 D28: Tumor benigno de otros órganos genitales femeninos y de los no especificados', 1),
('D29', 'Tumor benigno de los órganos genitales masculinos', @id_cronica, 1, 'Categoría CIE-10 D29: Tumor benigno de los órganos genitales masculinos', 1),
('D30', 'Tumor benigno de los órganos urinarios', @id_cronica, 1, 'Categoría CIE-10 D30: Tumor benigno de los órganos urinarios', 1),
('D31', 'Tumor benigno del ojo y sus anexos', @id_cronica, 1, 'Categoría CIE-10 D31: Tumor benigno del ojo y sus anexos', 1),
('D32', 'Tumores benignos de las meninges', @id_cronica, 1, 'Categoría CIE-10 D32: Tumores benignos de las meninges', 1),
('D33', 'Tumor benigno del encéfalo y de otras partes del sistema nervioso central', @id_cronica, 1, 'Categoría CIE-10 D33: Tumor benigno del encéfalo y de otras partes del sistema nervioso central', 1),
('D34', 'Tumor benigno de la glándula tiroides', @id_cronica, 1, 'Categoría CIE-10 D34: Tumor benigno de la glándula tiroides', 1),
('D35', 'Tumor benigno de otras glándulas endocrinas y de las no especificadas', @id_cronica, 1, 'Categoría CIE-10 D35: Tumor benigno de otras glándulas endocrinas y de las no especificadas', 1),
('T94', 'Secuelas de traumatismos que afectan múltiples regiones del cuerpo y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 T94: Secuelas de traumatismos que afectan múltiples regiones del cuerpo y las no especificadas', 1),
('T95', 'Secuelas de quemaduras, corrosiones y congelamientos', @id_aguda, 0, 'Categoría CIE-10 T95: Secuelas de quemaduras, corrosiones y congelamientos', 1),
('T96', 'Secuelas de envenenamientos por drogas, medicamentos y sustancias biológicas', @id_aguda, 0, 'Categoría CIE-10 T96: Secuelas de envenenamientos por drogas, medicamentos y sustancias biológicas', 1),
('T97', 'Secuelas de efectos tóxicos de sustancias de procedencia principalmente no medicinal', @id_aguda, 0, 'Categoría CIE-10 T97: Secuelas de efectos tóxicos de sustancias de procedencia principalmente no medicinal', 1),
('T98', 'Secuelas de otros efectos y los no especificados de causas externas', @id_aguda, 0, 'Categoría CIE-10 T98: Secuelas de otros efectos y los no especificados de causas externas', 1),
('T85', 'Complicaciones de otros dispositivos protésicos, implantes e injertos internos', @id_aguda, 0, 'Categoría CIE-10 T85: Complicaciones de otros dispositivos protésicos, implantes e injertos internos', 1),
('T86', 'Falla y rechazo del trasplante de órganos y tejidos', @id_aguda, 0, 'Categoría CIE-10 T86: Falla y rechazo del trasplante de órganos y tejidos', 1),
('T87', 'Complicaciones peculiares de la reinserción y amputación', @id_aguda, 0, 'Categoría CIE-10 T87: Complicaciones peculiares de la reinserción y amputación', 1),
('T88', 'Otras complicaciones de la atención médica y quirúrgica, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 T88: Otras complicaciones de la atención médica y quirúrgica, no clasificadas en otra parte', 1),
('Z93', 'Aberturas artificiales', @id_aguda, 0, 'Categoría CIE-10 Z93: Aberturas artificiales', 1),
('Z94', 'Órganos y tejidos trasplantados', @id_aguda, 0, 'Categoría CIE-10 Z94: Órganos y tejidos trasplantados', 1),
('Z95', 'Presencia de implantes e injertos cardiovasculares', @id_aguda, 0, 'Categoría CIE-10 Z95: Presencia de implantes e injertos cardiovasculares', 1),
('Z96', 'Presencia de otros implantes funcionales', @id_aguda, 0, 'Categoría CIE-10 Z96: Presencia de otros implantes funcionales', 1),
('Z97', 'Presencia de otros dispositivos', @id_aguda, 0, 'Categoría CIE-10 Z97: Presencia de otros dispositivos', 1),
('Z98', 'Otros estados postquirúrgicos', @id_aguda, 0, 'Categoría CIE-10 Z98: Otros estados postquirúrgicos', 1),
('Z99', 'Dependencia de máquinas y dispositivos capacitantes, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 Z99: Dependencia de máquinas y dispositivos capacitantes, no clasificada en otra parte', 1),
('Z53', 'Persona en contacto con los servicios de salud para procedimientos específicos no realizados', @id_aguda, 0, 'Categoría CIE-10 Z53: Persona en contacto con los servicios de salud para procedimientos específicos no realizados', 1),
('Z54', 'Convalecencia', @id_aguda, 0, 'Categoría CIE-10 Z54: Convalecencia', 1),
('T64', 'Efecto tóxico de aflatoxina y otras micotoxinas contaminantes de alimentos', @id_aguda, 0, 'Categoría CIE-10 T64: Efecto tóxico de aflatoxina y otras micotoxinas contaminantes de alimentos', 1),
('T65', 'Efecto tóxico de otras sustancias y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 T65: Efecto tóxico de otras sustancias y las no especificadas', 1),
('T45', 'Envenenamiento por agentes principalmente sistémicos y hematológicos, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 T45: Envenenamiento por agentes principalmente sistémicos y hematológicos, no clasificados en otra parte', 1),
('T46', 'Envenenamiento por agentes que afectan principalmente el sistema cardiovascular', @id_aguda, 0, 'Categoría CIE-10 T46: Envenenamiento por agentes que afectan principalmente el sistema cardiovascular', 1),
('T47', 'Envenenamiento por agentes que afectan principalmente el sistema gastrointestinal', @id_aguda, 0, 'Categoría CIE-10 T47: Envenenamiento por agentes que afectan principalmente el sistema gastrointestinal', 1),
('T48', 'Envenenamiento por agentes con acción principal sobre los músculos lisos y esqueléticos y sobre el sistema respiratorio', @id_aguda, 0, 'Categoría CIE-10 T48: Envenenamiento por agentes con acción principal sobre los músculos lisos y esqueléticos y sobre el sistema respiratorio', 1),
('T49', 'Envenenamiento por agentes tópicos que afectan principalmente la piel y las membranas mucosas y por drogas oftalmológicas, otorrinolaringológicas y dentales', @id_aguda, 0, 'Categoría CIE-10 T49: Envenenamiento por agentes tópicos que afectan principalmente la piel y las membranas mucosas y por drogas oftalmológicas, otorrinolaringológicas y dentales', 1),
('T50', 'Envenenamiento por diuréticos y otras drogas, medicamentos y sustancias biológicas no especificadas', @id_aguda, 0, 'Categoría CIE-10 T50: Envenenamiento por diuréticos y otras drogas, medicamentos y sustancias biológicas no especificadas', 1),
('I39', 'Endocarditis y trastornos valvulares en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 I39: Endocarditis y trastornos valvulares en enfermedades clasificadas en otra parte', 1),
('I40', 'Miocarditis aguda', @id_cronica, 1, 'Categoría CIE-10 I40: Miocarditis aguda', 1),
('I41', 'Miocarditis en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 I41: Miocarditis en enfermedades clasificadas en otra parte', 1),
('I42', 'Cardiomiopatía', @id_cronica, 1, 'Categoría CIE-10 I42: Cardiomiopatía', 1),
('I43', 'Cardiomiopatía en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 I43: Cardiomiopatía en enfermedades clasificadas en otra parte', 1),
('I44', 'Bloqueo auriculoventricular y de rama izquierda del haz', @id_cronica, 1, 'Categoría CIE-10 I44: Bloqueo auriculoventricular y de rama izquierda del haz', 1),
('I45', 'Otros trastornos de la conducción', @id_cronica, 1, 'Categoría CIE-10 I45: Otros trastornos de la conducción', 1),
('I46', 'Paro cardíaco', @id_cronica, 1, 'Categoría CIE-10 I46: Paro cardíaco', 1),
('I47', 'Taquicardia paroxística', @id_cronica, 1, 'Categoría CIE-10 I47: Taquicardia paroxística', 1),
('J68', 'Afecciones respiratorias debidas a inhalación de gases, humos, vapores y sustancias químicas', @id_aguda, 0, 'Categoría CIE-10 J68: Afecciones respiratorias debidas a inhalación de gases, humos, vapores y sustancias químicas', 1),
('J69', 'Neumonitis debida a sólidos y líquidos', @id_aguda, 0, 'Categoría CIE-10 J69: Neumonitis debida a sólidos y líquidos', 1),
('J70', 'Afecciones respiratorias debidas a otros agentes externos', @id_aguda, 0, 'Categoría CIE-10 J70: Afecciones respiratorias debidas a otros agentes externos', 1),
('L93', 'Lupus eritematoso', @id_cronica, 1, 'Categoría CIE-10 L93: Lupus eritematoso', 1),
('L94', 'Otros trastornos localizados del tejido conjuntivo', @id_cronica, 1, 'Categoría CIE-10 L94: Otros trastornos localizados del tejido conjuntivo', 1),
('L95', 'Vasculitis limitada a la piel, no clasificada en otra parte', @id_cronica, 1, 'Categoría CIE-10 L95: Vasculitis limitada a la piel, no clasificada en otra parte', 1),
('L97', 'Úlcera de miembro inferior, no clasificada en otra parte', @id_cronica, 1, 'Categoría CIE-10 L97: Úlcera de miembro inferior, no clasificada en otra parte', 1),
('L98', 'Otros trastornos de la piel y del tejido subcutáneo, no clasificados en otra par', @id_cronica, 1, 'Categoría CIE-10 L98: Otros trastornos de la piel y del tejido subcutáneo, no clasificados en otra par', 1),
('L99', 'Otros trastornos de la piel y del tejido subcutáneo en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 L99: Otros trastornos de la piel y del tejido subcutáneo en enfermedades clasificadas en otra parte', 1),
('L71', 'Rosácea', @id_cronica, 1, 'Categoría CIE-10 L71: Rosácea', 1),
('L72', 'Quiste folicular de la piel y del tejido subcutáneo', @id_cronica, 1, 'Categoría CIE-10 L72: Quiste folicular de la piel y del tejido subcutáneo', 1),
('L73', 'Otros trastornos foliculares', @id_cronica, 1, 'Categoría CIE-10 L73: Otros trastornos foliculares', 1),
('L74', 'Trastornos sudoríparos ecrinos', @id_cronica, 1, 'Categoría CIE-10 L74: Trastornos sudoríparos ecrinos', 1),
('L75', 'Trastornos sudoríparos apocrinos', @id_cronica, 1, 'Categoría CIE-10 L75: Trastornos sudoríparos apocrinos', 1),
('B78', 'Estrongiloidiasis', @id_epidem, 0, 'Categoría CIE-10 B78: Estrongiloidiasis', 1),
('B79', 'Tricuriasis', @id_epidem, 0, 'Categoría CIE-10 B79: Tricuriasis', 1),
('B80', 'Enterobiasis', @id_epidem, 0, 'Categoría CIE-10 B80: Enterobiasis', 1),
('B81', 'Otras helmintiasis intestinales, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 B81: Otras helmintiasis intestinales, no clasificadas en otra parte', 1),
('B82', 'Parasitosis intestinales, sin otra especificación', @id_epidem, 0, 'Categoría CIE-10 B82: Parasitosis intestinales, sin otra especificación', 1),
('B83', 'Otras helmintiasis', @id_epidem, 0, 'Categoría CIE-10 B83: Otras helmintiasis', 1),
('B60', 'Otras enfermedades debidas a protozoarios, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 B60: Otras enfermedades debidas a protozoarios, no clasificadas en otra parte', 1),
('B64', 'Enfermedad debida a protozoarios, no especificada', @id_epidem, 0, 'Categoría CIE-10 B64: Enfermedad debida a protozoarios, no especificada', 1),
('B45', 'Criptococosis', @id_epidem, 0, 'Categoría CIE-10 B45: Criptococosis', 1),
('B46', 'Cigomicosis', @id_epidem, 0, 'Categoría CIE-10 B46: Cigomicosis', 1),
('B47', 'Micetoma', @id_epidem, 0, 'Categoría CIE-10 B47: Micetoma', 1),
('B48', 'Otras micosis, no clasificadas en otra parte', @id_epidem, 0, 'Categoría CIE-10 B48: Otras micosis, no clasificadas en otra parte', 1),
('B49', 'Micosis, no especificada', @id_epidem, 0, 'Categoría CIE-10 B49: Micosis, no especificada', 1),
('N93', 'Otras hemorragias uterinas o vaginales anormales', @id_aguda, 0, 'Categoría CIE-10 N93: Otras hemorragias uterinas o vaginales anormales', 1),
('N94', 'Dolor y otras afecciones relacionadas con los órganos genitales femeninos y con el ciclo menstrual', @id_aguda, 0, 'Categoría CIE-10 N94: Dolor y otras afecciones relacionadas con los órganos genitales femeninos y con el ciclo menstrual', 1),
('N95', 'Otros trastornos menopáusicos y perimenopáusicos', @id_aguda, 0, 'Categoría CIE-10 N95: Otros trastornos menopáusicos y perimenopáusicos', 1),
('N96', 'Abortadora habitual', @id_aguda, 0, 'Categoría CIE-10 N96: Abortadora habitual', 1),
('N97', 'Infertilidad femenina', @id_aguda, 0, 'Categoría CIE-10 N97: Infertilidad femenina', 1),
('N98', 'Complicaciones asociadas con la fecundación artificial', @id_aguda, 0, 'Categoría CIE-10 N98: Complicaciones asociadas con la fecundación artificial', 1),
('D36', 'Tumor benigno de otros sitios y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 D36: Tumor benigno de otros sitios y de los no especificados', 1),
('I48', 'Fibrilación y aleteo auricular', @id_cronica, 1, 'Categoría CIE-10 I48: Fibrilación y aleteo auricular', 1),
('I49', 'Otras arritmias cardíacas', @id_cronica, 1, 'Categoría CIE-10 I49: Otras arritmias cardíacas', 1),
('I50', 'Insuficiencia cardíaca', @id_cronica, 1, 'Categoría CIE-10 I50: Insuficiencia cardíaca', 1),
('I51', 'Complicaciones y descripciones mal definidas de enfermedad cardíaca', @id_cronica, 1, 'Categoría CIE-10 I51: Complicaciones y descripciones mal definidas de enfermedad cardíaca', 1),
('I52', 'Otros trastornos cardíacos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 I52: Otros trastornos cardíacos en enfermedades clasificadas en otra parte', 1),
('T29', 'Quemaduras y corrosiones de múltiples regiones del cuerpo', @id_aguda, 0, 'Categoría CIE-10 T29: Quemaduras y corrosiones de múltiples regiones del cuerpo', 1),
('T30', 'Quemadura y corrosión, región del cuerpo no especificada', @id_aguda, 0, 'Categoría CIE-10 T30: Quemadura y corrosión, región del cuerpo no especificada', 1),
('T26', 'Quemadura y corrosión limitada al ojo y sus anexos', @id_aguda, 0, 'Categoría CIE-10 T26: Quemadura y corrosión limitada al ojo y sus anexos', 1),
('T27', 'Quemadura y corrosión de las vías respiratorias', @id_aguda, 0, 'Categoría CIE-10 T27: Quemadura y corrosión de las vías respiratorias', 1),
('T28', 'Quemadura y corrosión de otros órganos internos', @id_aguda, 0, 'Categoría CIE-10 T28: Quemadura y corrosión de otros órganos internos', 1),
('T20', 'Quemadura y corrosión de la cabeza y del cuello', @id_aguda, 0, 'Categoría CIE-10 T20: Quemadura y corrosión de la cabeza y del cuello', 1),
('T21', 'Quemadura y corrosión del tronco', @id_aguda, 0, 'Categoría CIE-10 T21: Quemadura y corrosión del tronco', 1),
('T22', 'Quemadura y corrosión del hombro y miembro superior, excepto de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 T22: Quemadura y corrosión del hombro y miembro superior, excepto de la muñeca y de la mano', 1),
('T23', 'Quemadura y corrosión de la muñeca y de la mano', @id_aguda, 0, 'Categoría CIE-10 T23: Quemadura y corrosión de la muñeca y de la mano', 1),
('T31', 'Quemaduras clasificadas según la extensión de la superficie del cuerpo afectada', @id_aguda, 0, 'Categoría CIE-10 T31: Quemaduras clasificadas según la extensión de la superficie del cuerpo afectada', 1),
('T32', 'Corrosiones clasificadas según la extensión de la superficie del cuerpo afectada', @id_aguda, 0, 'Categoría CIE-10 T32: Corrosiones clasificadas según la extensión de la superficie del cuerpo afectada', 1),
('T24', 'Quemadura y corrosión de la cadera y miembro inferior, excepto tobillo y pie', @id_aguda, 0, 'Categoría CIE-10 T24: Quemadura y corrosión de la cadera y miembro inferior, excepto tobillo y pie', 1),
('T25', 'Quemadura y corrosión del tobillo y del pie', @id_aguda, 0, 'Categoría CIE-10 T25: Quemadura y corrosión del tobillo y del pie', 1),
('M20', 'Deformidades adquiridas de los dedos de la mano y del pie', @id_cronica, 1, 'Categoría CIE-10 M20: Deformidades adquiridas de los dedos de la mano y del pie', 1),
('M21', 'Otras deformidades adquiridas de los miembros', @id_cronica, 1, 'Categoría CIE-10 M21: Otras deformidades adquiridas de los miembros', 1),
('M22', 'Trastornos de la rótula', @id_cronica, 1, 'Categoría CIE-10 M22: Trastornos de la rótula', 1),
('M23', 'Trastorno interno de la rodilla', @id_cronica, 1, 'Categoría CIE-10 M23: Trastorno interno de la rodilla', 1),
('M24', 'Otros trastornos articulares específicos', @id_cronica, 1, 'Categoría CIE-10 M24: Otros trastornos articulares específicos', 1),
('M25', 'Otros trastornos articulares, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 M25: Otros trastornos articulares, no clasificados en otra parte', 1),
('M15', 'Poliartrosis', @id_cronica, 1, 'Categoría CIE-10 M15: Poliartrosis', 1),
('M16', 'Coxartrosis [artrosis de la cadera]', @id_cronica, 1, 'Categoría CIE-10 M16: Coxartrosis [artrosis de la cadera]', 1),
('M17', 'Gonartrosis [artrosis de la rodilla]', @id_cronica, 1, 'Categoría CIE-10 M17: Gonartrosis [artrosis de la rodilla]', 1),
('M18', 'Artrosis de la primera articulación carpometacarpiana', @id_cronica, 1, 'Categoría CIE-10 M18: Artrosis de la primera articulación carpometacarpiana', 1),
('M05', 'Artritis reumatoide seropositiva', @id_cronica, 1, 'Categoría CIE-10 M05: Artritis reumatoide seropositiva', 1),
('M06', 'Otras artritis reumatoides', @id_cronica, 1, 'Categoría CIE-10 M06: Otras artritis reumatoides', 1),
('M07', 'Artropatías psoriásicas y enteropáticas', @id_cronica, 1, 'Categoría CIE-10 M07: Artropatías psoriásicas y enteropáticas', 1),
('M08', 'Artritis juvenil', @id_cronica, 1, 'Categoría CIE-10 M08: Artritis juvenil', 1),
('M09', 'Artritis juvenil en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M09: Artritis juvenil en enfermedades clasificadas en otra parte', 1),
('M10', 'Gota', @id_cronica, 1, 'Categoría CIE-10 M10: Gota', 1),
('M11', 'Otras artropatías por cristales', @id_cronica, 1, 'Categoría CIE-10 M11: Otras artropatías por cristales', 1),
('M00', 'Artritis piógena', @id_cronica, 1, 'Categoría CIE-10 M00: Artritis piógena', 1),
('M01', 'Infecciones directas de la articulación en enfermedades infecciosas y parasitarias clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M01: Infecciones directas de la articulación en enfermedades infecciosas y parasitarias clasificadas en otra parte', 1),
('M02', 'Artropatías reactivas', @id_cronica, 1, 'Categoría CIE-10 M02: Artropatías reactivas', 1),
('M03', 'Artropatías postinfecciosas y reactivas en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M03: Artropatías postinfecciosas y reactivas en enfermedades clasificadas en otra parte', 1),
('M50', 'Trastornos de disco cervical', @id_cronica, 1, 'Categoría CIE-10 M50: Trastornos de disco cervical', 1),
('M51', 'Otros trastornos de los discos intervertebrales', @id_cronica, 1, 'Categoría CIE-10 M51: Otros trastornos de los discos intervertebrales', 1),
('M53', 'Otras dorsopatías, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M53: Otras dorsopatías, no clasificadas en otra parte', 1),
('M54', 'Dorsalgia', @id_cronica, 1, 'Categoría CIE-10 M54: Dorsalgia', 1),
('M45', 'Espondilitis anquilosante', @id_cronica, 1, 'Categoría CIE-10 M45: Espondilitis anquilosante', 1),
('M46', 'Otras espondilopatías inflamatorias', @id_cronica, 1, 'Categoría CIE-10 M46: Otras espondilopatías inflamatorias', 1),
('M47', 'Espondilosis', @id_cronica, 1, 'Categoría CIE-10 M47: Espondilosis', 1),
('M48', 'Otras espondilopatías', @id_cronica, 1, 'Categoría CIE-10 M48: Otras espondilopatías', 1),
('M49', 'Espondilopatías en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M49: Espondilopatías en enfermedades clasificadas en otra parte', 1),
('M40', 'Cifosis y lordosis', @id_cronica, 1, 'Categoría CIE-10 M40: Cifosis y lordosis', 1),
('M41', 'Escoliosis', @id_cronica, 1, 'Categoría CIE-10 M41: Escoliosis', 1),
('M42', 'Osteocondrosis de la columna vertebral', @id_cronica, 1, 'Categoría CIE-10 M42: Osteocondrosis de la columna vertebral', 1),
('M43', 'Otras dorsopatías deformantes', @id_cronica, 1, 'Categoría CIE-10 M43: Otras dorsopatías deformantes', 1),
('M70', 'Trastornos de los tejidos blandos relacionados con el uso, el uso excesivo y la presión', @id_cronica, 1, 'Categoría CIE-10 M70: Trastornos de los tejidos blandos relacionados con el uso, el uso excesivo y la presión', 1),
('M71', 'Otras bursopatías', @id_cronica, 1, 'Categoría CIE-10 M71: Otras bursopatías', 1),
('M72', 'Trastornos fibroblásticos', @id_cronica, 1, 'Categoría CIE-10 M72: Trastornos fibroblásticos', 1),
('M73', 'Trastornos de los tejidos blandos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M73: Trastornos de los tejidos blandos en enfermedades clasificadas en otra parte', 1),
('M65', 'Sinovitis y tenosinovitis', @id_cronica, 1, 'Categoría CIE-10 M65: Sinovitis y tenosinovitis', 1),
('M66', 'Ruptura espontánea de la sinovia y del tendón', @id_cronica, 1, 'Categoría CIE-10 M66: Ruptura espontánea de la sinovia y del tendón', 1),
('M67', 'Otros trastornos de la sinovia y del tendón', @id_cronica, 1, 'Categoría CIE-10 M67: Otros trastornos de la sinovia y del tendón', 1),
('M68', 'Trastornos de los tendones y de la sinovia en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M68: Trastornos de los tendones y de la sinovia en enfermedades clasificadas en otra parte', 1),
('M60', 'Miositis', @id_cronica, 1, 'Categoría CIE-10 M60: Miositis', 1),
('M61', 'Calcificación y osificación del músculo', @id_cronica, 1, 'Categoría CIE-10 M61: Calcificación y osificación del músculo', 1),
('M62', 'Otros trastornos de los músculos', @id_cronica, 1, 'Categoría CIE-10 M62: Otros trastornos de los músculos', 1),
('M91', 'Osteocondrosis juvenil de la cadera y de la pelvis', @id_cronica, 1, 'Categoría CIE-10 M91: Osteocondrosis juvenil de la cadera y de la pelvis', 1),
('M92', 'Otras osteocondrosis juveniles', @id_cronica, 1, 'Categoría CIE-10 M92: Otras osteocondrosis juveniles', 1),
('M93', 'Otras osteocondropatías', @id_cronica, 1, 'Categoría CIE-10 M93: Otras osteocondropatías', 1),
('M86', 'Osteomielitis', @id_cronica, 1, 'Categoría CIE-10 M86: Osteomielitis', 1),
('M87', 'Osteonecrosis', @id_cronica, 1, 'Categoría CIE-10 M87: Osteonecrosis', 1),
('M88', 'Enfermedad de Paget de los huesos [osteítis deformante]', @id_cronica, 1, 'Categoría CIE-10 M88: Enfermedad de Paget de los huesos [osteítis deformante]', 1),
('M89', 'Otros trastornos del hueso', @id_cronica, 1, 'Categoría CIE-10 M89: Otros trastornos del hueso', 1),
('M90', 'Osteopatías en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M90: Osteopatías en enfermedades clasificadas en otra parte', 1),
('M80', 'Osteoporosis con fractura patológica', @id_cronica, 1, 'Categoría CIE-10 M80: Osteoporosis con fractura patológica', 1),
('M81', 'Osteoporosis sin fractura patológica', @id_cronica, 1, 'Categoría CIE-10 M81: Osteoporosis sin fractura patológica', 1),
('M82', 'Osteoporosis en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M82: Osteoporosis en enfermedades clasificadas en otra parte', 1),
('M83', 'Osteomalacia del adulto', @id_cronica, 1, 'Categoría CIE-10 M83: Osteomalacia del adulto', 1),
('M84', 'Trastornos de la continuidad del hueso', @id_cronica, 1, 'Categoría CIE-10 M84: Trastornos de la continuidad del hueso', 1),
('M19', 'Otras artrosis', @id_cronica, 1, 'Categoría CIE-10 M19: Otras artrosis', 1),
('M12', 'Otras artropatías específicas', @id_cronica, 1, 'Categoría CIE-10 M12: Otras artropatías específicas', 1),
('M13', 'Otras artritis', @id_cronica, 1, 'Categoría CIE-10 M13: Otras artritis', 1),
('M14', 'Artropatía en otras enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M14: Artropatía en otras enfermedades clasificadas en otra parte', 1),
('M75', 'Lesiones del hombro', @id_cronica, 1, 'Categoría CIE-10 M75: Lesiones del hombro', 1),
('M76', 'Entesopatías del miembro inferior, excluido el pie', @id_cronica, 1, 'Categoría CIE-10 M76: Entesopatías del miembro inferior, excluido el pie', 1),
('M77', 'Otras entesopatías', @id_cronica, 1, 'Categoría CIE-10 M77: Otras entesopatías', 1),
('M79', 'Otros trastornos de los tejidos blandos, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 M79: Otros trastornos de los tejidos blandos, no clasificados en otra parte', 1),
('M63', 'Trastornos de los músculos en enfermedades clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 M63: Trastornos de los músculos en enfermedades clasificadas en otra parte', 1),
('M94', 'Otros trastornos del cartílago', @id_cronica, 1, 'Categoría CIE-10 M94: Otros trastornos del cartílago', 1),
('M85', 'Otros trastornos de la densidad y de la estructura óseas', @id_cronica, 1, 'Categoría CIE-10 M85: Otros trastornos de la densidad y de la estructura óseas', 1),
('C81', 'Enfermedad de Hodgkin', @id_cronica, 1, 'Categoría CIE-10 C81: Enfermedad de Hodgkin', 1),
('C82', 'Linfoma no Hodgkin folicular [nodular]', @id_cronica, 1, 'Categoría CIE-10 C82: Linfoma no Hodgkin folicular [nodular]', 1),
('C83', 'Linfoma no Hodgkin difuso', @id_cronica, 1, 'Categoría CIE-10 C83: Linfoma no Hodgkin difuso', 1),
('C76', 'Tumor maligno de otros sitios y de sitios mal definidos', @id_cronica, 1, 'Categoría CIE-10 C76: Tumor maligno de otros sitios y de sitios mal definidos', 1),
('C77', 'Tumor maligno secundario y el no especificado de los ganglios linfáticos', @id_cronica, 1, 'Categoría CIE-10 C77: Tumor maligno secundario y el no especificado de los ganglios linfáticos', 1),
('Y90', 'Evidencia de alcoholismo determinada por el nivel de alcohol en la sangre', @id_aguda, 0, 'Categoría CIE-10 Y90: Evidencia de alcoholismo determinada por el nivel de alcohol en la sangre', 1),
('Y91', 'Evidencia de alcoholismo determinada por el nivel de intoxicación', @id_aguda, 0, 'Categoría CIE-10 Y91: Evidencia de alcoholismo determinada por el nivel de intoxicación', 1),
('Y95', 'Afección nosocomial', @id_aguda, 0, 'Categoría CIE-10 Y95: Afección nosocomial', 1),
('Y96', 'Afección relacionada con el trabajo', @id_aguda, 0, 'Categoría CIE-10 Y96: Afección relacionada con el trabajo', 1),
('Y97', 'Afección relacionada con la contaminación ambiental', @id_aguda, 0, 'Categoría CIE-10 Y97: Afección relacionada con la contaminación ambiental', 1),
('Y85', 'Secuelas de accidentes de transporte', @id_aguda, 0, 'Categoría CIE-10 Y85: Secuelas de accidentes de transporte', 1),
('Y86', 'Secuelas de otros accidentes', @id_aguda, 0, 'Categoría CIE-10 Y86: Secuelas de otros accidentes', 1),
('Y87', 'Secuelas de lesiones autoinfligidas intencionalmente, agresiones y eventos de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y87: Secuelas de lesiones autoinfligidas intencionalmente, agresiones y eventos de intención no determinada', 1),
('Y88', 'Secuelas con atención médica y quirúrgica como causa externa', @id_aguda, 0, 'Categoría CIE-10 Y88: Secuelas con atención médica y quirúrgica como causa externa', 1),
('Y89', 'Secuelas de otras causas externas', @id_aguda, 0, 'Categoría CIE-10 Y89: Secuelas de otras causas externas', 1),
('C84', 'Linfoma de células T, periférico y cutáneo', @id_cronica, 1, 'Categoría CIE-10 C84: Linfoma de células T, periférico y cutáneo', 1),
('C85', 'Linfoma no Hodgkin de otro tipo y el no especificado', @id_cronica, 1, 'Categoría CIE-10 C85: Linfoma no Hodgkin de otro tipo y el no especificado', 1),
('C88', 'Enfermedades inmunoproliferativas malignas', @id_cronica, 1, 'Categoría CIE-10 C88: Enfermedades inmunoproliferativas malignas', 1),
('C90', 'Mieloma múltiple y tumores malignos de células plasmáticas', @id_cronica, 1, 'Categoría CIE-10 C90: Mieloma múltiple y tumores malignos de células plasmáticas', 1),
('C91', 'Leucemia linfoide', @id_cronica, 1, 'Categoría CIE-10 C91: Leucemia linfoide', 1),
('C92', 'Leucemia mieloide', @id_cronica, 1, 'Categoría CIE-10 C92: Leucemia mieloide', 1),
('C93', 'Leucemia monocítica', @id_cronica, 1, 'Categoría CIE-10 C93: Leucemia monocítica', 1),
('C94', 'Otras leucemias de tipo celular especificado', @id_cronica, 1, 'Categoría CIE-10 C94: Otras leucemias de tipo celular especificado', 1),
('C78', 'Tumor maligno secundario de los órganos respiratorios y digestivos', @id_cronica, 1, 'Categoría CIE-10 C78: Tumor maligno secundario de los órganos respiratorios y digestivos', 1),
('C79', 'Tumor maligno secundario de otros sitios', @id_cronica, 1, 'Categoría CIE-10 C79: Tumor maligno secundario de otros sitios', 1),
('C80', 'Tumor maligno de sitios no especificados', @id_cronica, 1, 'Categoría CIE-10 C80: Tumor maligno de sitios no especificados', 1),
('C50', 'Tumor maligno de la mama', @id_cronica, 1, 'Categoría CIE-10 C50: Tumor maligno de la mama', 1),
('O94', 'Secuelas de complicaciones del embarazo, del parto y del puerperio', @id_aguda, 0, 'Categoría CIE-10 O94: Secuelas de complicaciones del embarazo, del parto y del puerperio', 1),
('O95', 'Muerte obstétrica de causa no especificada', @id_aguda, 0, 'Categoría CIE-10 O95: Muerte obstétrica de causa no especificada', 1),
('O96', 'Muerte materna debida a cualquier causa obstétrica que ocurre después de 42 días pero antes de un año del parto', @id_aguda, 0, 'Categoría CIE-10 O96: Muerte materna debida a cualquier causa obstétrica que ocurre después de 42 días pero antes de un año del parto', 1),
('O97', 'Muerte por secuelas de causas obstétricas directas', @id_aguda, 0, 'Categoría CIE-10 O97: Muerte por secuelas de causas obstétricas directas', 1),
('O85', 'Sepsis puerperal', @id_aguda, 0, 'Categoría CIE-10 O85: Sepsis puerperal', 1),
('O86', 'Otras infecciones puerperales', @id_aguda, 0, 'Categoría CIE-10 O86: Otras infecciones puerperales', 1),
('O87', 'Complicaciones venosas en el puerperio', @id_aguda, 0, 'Categoría CIE-10 O87: Complicaciones venosas en el puerperio', 1),
('O88', 'Embolia obstétrica', @id_aguda, 0, 'Categoría CIE-10 O88: Embolia obstétrica', 1),
('O89', 'Complicaciones de la anestesia administrada durante el puerperio', @id_aguda, 0, 'Categoría CIE-10 O89: Complicaciones de la anestesia administrada durante el puerperio', 1),
('O90', 'Complicaciones del puerperio, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 O90: Complicaciones del puerperio, no clasificadas en otra parte', 1),
('O80', 'Parto único espontáneo', @id_aguda, 0, 'Categoría CIE-10 O80: Parto único espontáneo', 1),
('O81', 'Parto único con fórceps y ventosa extractora', @id_aguda, 0, 'Categoría CIE-10 O81: Parto único con fórceps y ventosa extractora', 1),
('O82', 'Parto único por cesárea', @id_aguda, 0, 'Categoría CIE-10 O82: Parto único por cesárea', 1),
('O83', 'Otros partos únicos asistidos', @id_aguda, 0, 'Categoría CIE-10 O83: Otros partos únicos asistidos', 1),
('O84', 'Parto múltiple', @id_aguda, 0, 'Categoría CIE-10 O84: Parto múltiple', 1),
('O60', 'Trabajo de parto prematuro', @id_aguda, 0, 'Categoría CIE-10 O60: Trabajo de parto prematuro', 1),
('O61', 'Fracaso de la inducción del trabajo de parto', @id_aguda, 0, 'Categoría CIE-10 O61: Fracaso de la inducción del trabajo de parto', 1),
('O62', 'Anormalidades de la dinámica del trabajo de parto', @id_aguda, 0, 'Categoría CIE-10 O62: Anormalidades de la dinámica del trabajo de parto', 1),
('O63', 'Trabajo de parto prolongado', @id_aguda, 0, 'Categoría CIE-10 O63: Trabajo de parto prolongado', 1),
('O64', 'Trabajo de parto obstruido debido a mala posición y presentación anormal del feto', @id_aguda, 0, 'Categoría CIE-10 O64: Trabajo de parto obstruido debido a mala posición y presentación anormal del feto', 1),
('O65', 'Trabajo de parto obstruido debido a anormalidad de la pelvis materna', @id_aguda, 0, 'Categoría CIE-10 O65: Trabajo de parto obstruido debido a anormalidad de la pelvis materna', 1),
('P90', 'Convulsiones del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P90: Convulsiones del recién nacido', 1),
('P91', 'Otras alteraciones cerebrales del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P91: Otras alteraciones cerebrales del recién nacido', 1),
('P92', 'Problemas de la ingestión de alimentos del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P92: Problemas de la ingestión de alimentos del recién nacido', 1),
('P93', 'Reacciones e intoxicaciones debidas a drogas administradas al feto y al recién nacido', @id_aguda, 0, 'Categoría CIE-10 P93: Reacciones e intoxicaciones debidas a drogas administradas al feto y al recién nacido', 1),
('P94', 'Trastornos del tono muscular en el recién nacido', @id_aguda, 0, 'Categoría CIE-10 P94: Trastornos del tono muscular en el recién nacido', 1),
('P95', 'Muerte fetal de causa no especificada', @id_aguda, 0, 'Categoría CIE-10 P95: Muerte fetal de causa no especificada', 1),
('P80', 'Hipotermia del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P80: Hipotermia del recién nacido', 1),
('P81', 'Otras alteraciones de la regulación de la temperatura en el recién nacido', @id_aguda, 0, 'Categoría CIE-10 P81: Otras alteraciones de la regulación de la temperatura en el recién nacido', 1),
('P83', 'Otras afecciones de la piel específicas del feto y del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P83: Otras afecciones de la piel específicas del feto y del recién nacido', 1),
('P75', 'Íleo meconial (E84.1)', @id_aguda, 0, 'Categoría CIE-10 P75: Íleo meconial (E84.1)', 1),
('P76', 'Otras obstrucciones intestinales del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P76: Otras obstrucciones intestinales del recién nacido', 1),
('P77', 'Enterocolitis necrotizante del feto y del recién nacido', @id_aguda, 0, 'Categoría CIE-10 P77: Enterocolitis necrotizante del feto y del recién nacido', 1),
('P78', 'Otros trastornos perinatales del sistema digestivo', @id_aguda, 0, 'Categoría CIE-10 P78: Otros trastornos perinatales del sistema digestivo', 1),
('Q90', 'Síndrome de Down', @id_cronica, 1, 'Categoría CIE-10 Q90: Síndrome de Down', 1),
('Q91', 'Síndrome de Edwards y síndrome de Patau', @id_cronica, 1, 'Categoría CIE-10 Q91: Síndrome de Edwards y síndrome de Patau', 1),
('Q92', 'Otras trisomías y trisomías parciales de los autosomas, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q92: Otras trisomías y trisomías parciales de los autosomas, no clasificadas en otra parte', 1),
('Q93', 'Monosomías y supresiones de los autosomas, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q93: Monosomías y supresiones de los autosomas, no clasificadas en otra parte', 1),
('Q95', 'Reordenamientos equilibrados y marcadores estructurales, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q95: Reordenamientos equilibrados y marcadores estructurales, no clasificados en otra parte', 1),
('Q96', 'Síndrome de Turner', @id_cronica, 1, 'Categoría CIE-10 Q96: Síndrome de Turner', 1),
('Q97', 'Otras anomalías de los cromosomas sexuales, con fenotipo femenino, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q97: Otras anomalías de los cromosomas sexuales, con fenotipo femenino, no clasificadas en otra parte', 1),
('Q80', 'Ictiosis congénita', @id_cronica, 1, 'Categoría CIE-10 Q80: Ictiosis congénita', 1),
('Q81', 'Epidermólisis bullosa', @id_cronica, 1, 'Categoría CIE-10 Q81: Epidermólisis bullosa', 1),
('Q82', 'Otras malformaciones congénitas de la piel', @id_cronica, 1, 'Categoría CIE-10 Q82: Otras malformaciones congénitas de la piel', 1),
('Q83', 'Malformaciones congénitas de la mama', @id_cronica, 1, 'Categoría CIE-10 Q83: Malformaciones congénitas de la mama', 1),
('Q65', 'Deformidades congénitas de la cadera', @id_cronica, 1, 'Categoría CIE-10 Q65: Deformidades congénitas de la cadera', 1),
('Q66', 'Deformidades congénitas de los pies', @id_cronica, 1, 'Categoría CIE-10 Q66: Deformidades congénitas de los pies', 1),
('Q67', 'Deformidades osteomusculares congénitas de la cabeza, de la cara, de la columna vertebral y del tórax', @id_cronica, 1, 'Categoría CIE-10 Q67: Deformidades osteomusculares congénitas de la cabeza, de la cara, de la columna vertebral y del tórax', 1),
('Q68', 'Otras deformidades osteomusculares congénitas', @id_cronica, 1, 'Categoría CIE-10 Q68: Otras deformidades osteomusculares congénitas', 1),
('Q69', 'Polidactilia', @id_cronica, 1, 'Categoría CIE-10 Q69: Polidactilia', 1),
('Q70', 'Sindactilia', @id_cronica, 1, 'Categoría CIE-10 Q70: Sindactilia', 1),
('Q60', 'Agenesia renal y otras malformaciones hipoplásicas del riñón', @id_cronica, 1, 'Categoría CIE-10 Q60: Agenesia renal y otras malformaciones hipoplásicas del riñón', 1),
('Q61', 'Enfermedad quística del riñón', @id_cronica, 1, 'Categoría CIE-10 Q61: Enfermedad quística del riñón', 1),
('Q62', 'Defectos obstructivos congénitos de la pelvis renal y malformaciones congénitas del uréter', @id_cronica, 1, 'Categoría CIE-10 Q62: Defectos obstructivos congénitos de la pelvis renal y malformaciones congénitas del uréter', 1),
('Q63', 'Otras malformaciones congénitas del riñón', @id_cronica, 1, 'Categoría CIE-10 Q63: Otras malformaciones congénitas del riñón', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);

INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
('Q64', 'Otras malformaciones congénitas del sistema urinario', @id_cronica, 1, 'Categoría CIE-10 Q64: Otras malformaciones congénitas del sistema urinario', 1),
('Q50', 'Malformaciones congénitas de los ovarios, de las trompas de Falopio y de los ligamentos anchos', @id_cronica, 1, 'Categoría CIE-10 Q50: Malformaciones congénitas de los ovarios, de las trompas de Falopio y de los ligamentos anchos', 1),
('Q51', 'Malformaciones congénitas del útero y del cuello uterino', @id_cronica, 1, 'Categoría CIE-10 Q51: Malformaciones congénitas del útero y del cuello uterino', 1),
('Q52', 'Otras malformaciones congénitas de los órganos genitales femeninos', @id_cronica, 1, 'Categoría CIE-10 Q52: Otras malformaciones congénitas de los órganos genitales femeninos', 1),
('Q53', 'Testículo no descendido', @id_cronica, 1, 'Categoría CIE-10 Q53: Testículo no descendido', 1),
('Q54', 'Hipospadias', @id_cronica, 1, 'Categoría CIE-10 Q54: Hipospadias', 1),
('Q55', 'Otras malformaciones congénitas de los órganos genitales masculinos', @id_cronica, 1, 'Categoría CIE-10 Q55: Otras malformaciones congénitas de los órganos genitales masculinos', 1),
('Q56', 'Sexo indeterminado y seudohermafroditismo', @id_cronica, 1, 'Categoría CIE-10 Q56: Sexo indeterminado y seudohermafroditismo', 1),
('Q38', 'Otras malformaciones congénitas de la lengua, de la boca y de la faringe', @id_cronica, 1, 'Categoría CIE-10 Q38: Otras malformaciones congénitas de la lengua, de la boca y de la faringe', 1),
('Q39', 'Malformaciones congénitas del esófago', @id_cronica, 1, 'Categoría CIE-10 Q39: Malformaciones congénitas del esófago', 1),
('Q35', 'Fisura del paladar', @id_cronica, 1, 'Categoría CIE-10 Q35: Fisura del paladar', 1),
('Q36', 'Labio leporino', @id_cronica, 1, 'Categoría CIE-10 Q36: Labio leporino', 1),
('Q37', 'Fisura del paladar con labio leporino', @id_cronica, 1, 'Categoría CIE-10 Q37: Fisura del paladar con labio leporino', 1),
('Q30', 'Malformaciones congénitas de la nariz', @id_cronica, 1, 'Categoría CIE-10 Q30: Malformaciones congénitas de la nariz', 1),
('Q31', 'Malformaciones congénitas de la laringe', @id_cronica, 1, 'Categoría CIE-10 Q31: Malformaciones congénitas de la laringe', 1),
('Q32', 'Malformaciones congénitas de la tráquea y de los bronquios', @id_cronica, 1, 'Categoría CIE-10 Q32: Malformaciones congénitas de la tráquea y de los bronquios', 1),
('Q33', 'Malformaciones congénitas del pulmón', @id_cronica, 1, 'Categoría CIE-10 Q33: Malformaciones congénitas del pulmón', 1),
('R95', 'Síndrome de la muerte súbita infantil', @id_aguda, 0, 'Categoría CIE-10 R95: Síndrome de la muerte súbita infantil', 1),
('R96', 'Otras muertes súbitas de causa desconocida', @id_aguda, 0, 'Categoría CIE-10 R96: Otras muertes súbitas de causa desconocida', 1),
('R90', 'Hallazgos anormales en diagnóstico por imagen del sistema nervioso central', @id_aguda, 0, 'Categoría CIE-10 R90: Hallazgos anormales en diagnóstico por imagen del sistema nervioso central', 1),
('R91', 'Hallazgos anormales en diagnóstico por imagen del pulmón', @id_aguda, 0, 'Categoría CIE-10 R91: Hallazgos anormales en diagnóstico por imagen del pulmón', 1),
('R92', 'Hallazgos anormales en diagnóstico por imagen de la mama', @id_aguda, 0, 'Categoría CIE-10 R92: Hallazgos anormales en diagnóstico por imagen de la mama', 1),
('R93', 'Hallazgos anormales en diagnóstico por imagen de otras estructuras del cuerpo', @id_aguda, 0, 'Categoría CIE-10 R93: Hallazgos anormales en diagnóstico por imagen de otras estructuras del cuerpo', 1),
('R94', 'Resultados anormales de estudios funcionales', @id_aguda, 0, 'Categoría CIE-10 R94: Resultados anormales de estudios funcionales', 1),
('R83', 'Hallazgos anormales en el líquido cefalorraquídeo', @id_aguda, 0, 'Categoría CIE-10 R83: Hallazgos anormales en el líquido cefalorraquídeo', 1),
('R84', 'Hallazgos anormales en muestras tomadas de órganos respiratorios y torácicos', @id_aguda, 0, 'Categoría CIE-10 R84: Hallazgos anormales en muestras tomadas de órganos respiratorios y torácicos', 1),
('R85', 'Hallazgos anormales en muestras tomadas de órganos digestivos y de la cavidad abdominal', @id_aguda, 0, 'Categoría CIE-10 R85: Hallazgos anormales en muestras tomadas de órganos digestivos y de la cavidad abdominal', 1),
('R86', 'Hallazgos anormales en muestras tomadas de órganos genitales masculinos', @id_aguda, 0, 'Categoría CIE-10 R86: Hallazgos anormales en muestras tomadas de órganos genitales masculinos', 1),
('R80', 'Proteinuria aislada', @id_aguda, 0, 'Categoría CIE-10 R80: Proteinuria aislada', 1),
('R81', 'Glucosuria', @id_aguda, 0, 'Categoría CIE-10 R81: Glucosuria', 1),
('R82', 'Otros hallazgos anormales en la orina', @id_aguda, 0, 'Categoría CIE-10 R82: Otros hallazgos anormales en la orina', 1),
('R70', 'Velocidad de eritrosedimentación elevada y otras anormalidades de la viscosidad del plasma', @id_aguda, 0, 'Categoría CIE-10 R70: Velocidad de eritrosedimentación elevada y otras anormalidades de la viscosidad del plasma', 1),
('R71', 'Anormalidad de los eritrocitos', @id_aguda, 0, 'Categoría CIE-10 R71: Anormalidad de los eritrocitos', 1),
('R72', 'Anormalidades de los leucocitos, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 R72: Anormalidades de los leucocitos, no clasificadas en otra parte', 1),
('R73', 'Nivel elevado de glucosa en sangre', @id_aguda, 0, 'Categoría CIE-10 R73: Nivel elevado de glucosa en sangre', 1),
('R74', 'Nivel anormal de enzimas en suero', @id_aguda, 0, 'Categoría CIE-10 R74: Nivel anormal de enzimas en suero', 1),
('R50', 'Fiebre de otro origen y de origen desconocido', @id_aguda, 0, 'Categoría CIE-10 R50: Fiebre de otro origen y de origen desconocido', 1),
('R51', 'Cefalea', @id_aguda, 0, 'Categoría CIE-10 R51: Cefalea', 1),
('R52', 'Dolor, no clasificado en otra parte', @id_aguda, 0, 'Categoría CIE-10 R52: Dolor, no clasificado en otra parte', 1),
('R53', 'Malestar y fatiga', @id_aguda, 0, 'Categoría CIE-10 R53: Malestar y fatiga', 1),
('R54', 'Senilidad', @id_aguda, 0, 'Categoría CIE-10 R54: Senilidad', 1),
('R55', 'Síncope y colapso', @id_aguda, 0, 'Categoría CIE-10 R55: Síncope y colapso', 1),
('Y98', 'Afección relacionada con el estilo de vida', @id_aguda, 0, 'Categoría CIE-10 Y98: Afección relacionada con el estilo de vida', 1),
('C95', 'Leucemia de células de tipo no especificado', @id_cronica, 1, 'Categoría CIE-10 C95: Leucemia de células de tipo no especificado', 1),
('C96', 'Otros tumores malignos y los no especificados del tejido linfático, de los órganos hematopoyéticos y de tejidos afines', @id_cronica, 1, 'Categoría CIE-10 C96: Otros tumores malignos y los no especificados del tejido linfático, de los órganos hematopoyéticos y de tejidos afines', 1),
('O98', 'Enfermedades maternas infecciosas y parasitarias clasificables en otra parte, pero que complican el embarazo, el parto y el puerperio', @id_aguda, 0, 'Categoría CIE-10 O98: Enfermedades maternas infecciosas y parasitarias clasificables en otra parte, pero que complican el embarazo, el parto y el puerperio', 1),
('O99', 'Otras enfermedades maternas clasificables en otra parte, pero que complican el embarazo, el parto y el puerperio', @id_aguda, 0, 'Categoría CIE-10 O99: Otras enfermedades maternas clasificables en otra parte, pero que complican el embarazo, el parto y el puerperio', 1),
('O91', 'Infecciones de la mama asociadas con el parto', @id_aguda, 0, 'Categoría CIE-10 O91: Infecciones de la mama asociadas con el parto', 1),
('O92', 'Otros trastornos de la mama y de la lactancia asociados con el parto', @id_aguda, 0, 'Categoría CIE-10 O92: Otros trastornos de la mama y de la lactancia asociados con el parto', 1),
('O66', 'Otras obstrucciones del trabajo de parto', @id_aguda, 0, 'Categoría CIE-10 O66: Otras obstrucciones del trabajo de parto', 1),
('O67', 'Trabajo de parto y parto complicados por hemorragia intraparto, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 O67: Trabajo de parto y parto complicados por hemorragia intraparto, no clasificados en otra parte', 1),
('O68', 'Trabajo de parto y parto complicados por sufrimiento fetal', @id_aguda, 0, 'Categoría CIE-10 O68: Trabajo de parto y parto complicados por sufrimiento fetal', 1),
('O69', 'Trabajo de parto y parto complicados por problemas del cordón umbilical', @id_aguda, 0, 'Categoría CIE-10 O69: Trabajo de parto y parto complicados por problemas del cordón umbilical', 1),
('O70', 'Desgarro perineal durante el parto', @id_aguda, 0, 'Categoría CIE-10 O70: Desgarro perineal durante el parto', 1),
('O71', 'Otro trauma obstétrico', @id_aguda, 0, 'Categoría CIE-10 O71: Otro trauma obstétrico', 1),
('P96', 'Otras afecciones originadas en el período perinatal', @id_aguda, 0, 'Categoría CIE-10 P96: Otras afecciones originadas en el período perinatal', 1),
('C40', 'Tumor maligno de los huesos y de los cartílagos articulares de los miembros', @id_cronica, 1, 'Categoría CIE-10 C40: Tumor maligno de los huesos y de los cartílagos articulares de los miembros', 1),
('C41', 'Tumor maligno de los huesos y de los cartílagos articulares, de otros sitios y de sitios no especificados', @id_cronica, 1, 'Categoría CIE-10 C41: Tumor maligno de los huesos y de los cartílagos articulares, de otros sitios y de sitios no especificados', 1),
('C30', 'Tumor maligno de las fosas nasales y del oído medio', @id_cronica, 1, 'Categoría CIE-10 C30: Tumor maligno de las fosas nasales y del oído medio', 1),
('C31', 'Tumor maligno de los senos paranasales', @id_cronica, 1, 'Categoría CIE-10 C31: Tumor maligno de los senos paranasales', 1),
('C32', 'Tumor maligno de la laringe', @id_cronica, 1, 'Categoría CIE-10 C32: Tumor maligno de la laringe', 1),
('C33', 'Tumor maligno de la tráquea', @id_cronica, 1, 'Categoría CIE-10 C33: Tumor maligno de la tráquea', 1),
('C34', 'Tumor maligno de los bronquios y del pulmón', @id_cronica, 1, 'Categoría CIE-10 C34: Tumor maligno de los bronquios y del pulmón', 1),
('C37', 'Tumor maligno del timo', @id_cronica, 1, 'Categoría CIE-10 C37: Tumor maligno del timo', 1),
('C38', 'Tumor maligno del corazón, del mediastino y de la pleura', @id_cronica, 1, 'Categoría CIE-10 C38: Tumor maligno del corazón, del mediastino y de la pleura', 1),
('C15', 'Tumor maligno del esófago', @id_cronica, 1, 'Categoría CIE-10 C15: Tumor maligno del esófago', 1),
('C16', 'Tumor maligno del estómago', @id_cronica, 1, 'Categoría CIE-10 C16: Tumor maligno del estómago', 1),
('C17', 'Tumor maligno del intestino delgado', @id_cronica, 1, 'Categoría CIE-10 C17: Tumor maligno del intestino delgado', 1),
('C00', 'Tumor maligno del labio', @id_cronica, 1, 'Categoría CIE-10 C00: Tumor maligno del labio', 1),
('C01', 'Tumor maligno de la base de la lengua', @id_cronica, 1, 'Categoría CIE-10 C01: Tumor maligno de la base de la lengua', 1),
('C02', 'Tumor maligno de otras partes y de las no especificadas de la lengua', @id_cronica, 1, 'Categoría CIE-10 C02: Tumor maligno de otras partes y de las no especificadas de la lengua', 1),
('Q98', 'Otras anomalías de los cromosomas sexuales, con fenotipo masculino, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q98: Otras anomalías de los cromosomas sexuales, con fenotipo masculino, no clasificadas en otra parte', 1),
('Q99', 'Otras anomalías cromosómicas, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q99: Otras anomalías cromosómicas, no clasificadas en otra parte', 1),
('Q84', 'Otras malformaciones congénitas de las faneras', @id_cronica, 1, 'Categoría CIE-10 Q84: Otras malformaciones congénitas de las faneras', 1),
('Q85', 'Facomatosis, no clasificada en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q85: Facomatosis, no clasificada en otra parte', 1),
('Q86', 'Síndromes de malformaciones congénitas debidos a causas exógenas conocidas, no clasificados en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q86: Síndromes de malformaciones congénitas debidos a causas exógenas conocidas, no clasificados en otra parte', 1),
('Q87', 'Otros síndromes de malformaciones congénitas especificados que afectan múltiples sistemas', @id_cronica, 1, 'Categoría CIE-10 Q87: Otros síndromes de malformaciones congénitas especificados que afectan múltiples sistemas', 1),
('Q89', 'Otras malformaciones congénitas, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q89: Otras malformaciones congénitas, no clasificadas en otra parte', 1),
('Q71', 'Defectos por reducción del miembro superior', @id_cronica, 1, 'Categoría CIE-10 Q71: Defectos por reducción del miembro superior', 1),
('Q72', 'Defectos por reducción del miembro inferior', @id_cronica, 1, 'Categoría CIE-10 Q72: Defectos por reducción del miembro inferior', 1),
('Q73', 'Defectos por reducción de miembro no especificado', @id_cronica, 1, 'Categoría CIE-10 Q73: Defectos por reducción de miembro no especificado', 1),
('Q74', 'Otras anomalías congénitas del (de los) miembro(s)', @id_cronica, 1, 'Categoría CIE-10 Q74: Otras anomalías congénitas del (de los) miembro(s)', 1),
('Q75', 'Otras malformaciones congénitas de los huesos del cráneo y de la cara', @id_cronica, 1, 'Categoría CIE-10 Q75: Otras malformaciones congénitas de los huesos del cráneo y de la cara', 1),
('Q76', 'Malformaciones congénitas de la columna vertebral y tórax óseo', @id_cronica, 1, 'Categoría CIE-10 Q76: Malformaciones congénitas de la columna vertebral y tórax óseo', 1),
('Q77', 'Osteocondrodisplasia con defecto del crecimiento de los huesos largos y de la columna vertebral', @id_cronica, 1, 'Categoría CIE-10 Q77: Osteocondrodisplasia con defecto del crecimiento de los huesos largos y de la columna vertebral', 1),
('Q78', 'Otras osteocondrodisplasias', @id_cronica, 1, 'Categoría CIE-10 Q78: Otras osteocondrodisplasias', 1),
('Q79', 'Malformaciones congénitas del sistema osteomuscular, no clasificadas en otra parte', @id_cronica, 1, 'Categoría CIE-10 Q79: Malformaciones congénitas del sistema osteomuscular, no clasificadas en otra parte', 1),
('Y35', 'Intervención legal', @id_aguda, 0, 'Categoría CIE-10 Y35: Intervención legal', 1),
('Y36', 'Operaciones de guerra', @id_aguda, 0, 'Categoría CIE-10 Y36: Operaciones de guerra', 1),
('Y10', 'Envenenamiento por, y exposición a analgésicos no narcóticos, antipiréticos y antirreumáticos, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y10: Envenenamiento por, y exposición a analgésicos no narcóticos, antipiréticos y antirreumáticos, de intención no determinada', 1),
('Y11', 'Envenenamiento por, y exposición a drogas antiepilépticas, sedantes, hipnóticas, antiparkinsonianas y psicotrópicas, no clasificadas en otra parte, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y11: Envenenamiento por, y exposición a drogas antiepilépticas, sedantes, hipnóticas, antiparkinsonianas y psicotrópicas, no clasificadas en otra parte, de intención no determinada', 1),
('Y12', 'Envenenamiento por, y exposición a narcóticos y psicodislépticos [alucinógenos], no clasificados en otra parte, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y12: Envenenamiento por, y exposición a narcóticos y psicodislépticos [alucinógenos], no clasificados en otra parte, de intención no determinada', 1),
('X85', 'Agresión con drogas, medicamentos y sustancias biológicas', @id_aguda, 0, 'Categoría CIE-10 X85: Agresión con drogas, medicamentos y sustancias biológicas', 1),
('X86', 'Agresión con sustancia corrosiva', @id_aguda, 0, 'Categoría CIE-10 X86: Agresión con sustancia corrosiva', 1),
('X87', 'Agresión con plaguicidas', @id_aguda, 0, 'Categoría CIE-10 X87: Agresión con plaguicidas', 1),
('X60', 'Envenenamiento autoinfligido intencionalmente por, y exposición a analgésicos no narcóticos, antipiréticos y antirreumáticos', @id_aguda, 0, 'Categoría CIE-10 X60: Envenenamiento autoinfligido intencionalmente por, y exposición a analgésicos no narcóticos, antipiréticos y antirreumáticos', 1),
('X61', 'Envenenamiento autoinfligido intencionalmente por, y exposición a drogas antiepilépticas, sedantes, hipnóticas, antiparkinsonianas y psicotrópicas, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 X61: Envenenamiento autoinfligido intencionalmente por, y exposición a drogas antiepilépticas, sedantes, hipnóticas, antiparkinsonianas y psicotrópicas, no clasificadas en otra parte', 1),
('X62', 'Envenenamiento autoinfligido intencionalmente por, y exposición a narcóticos y psicodislépticos [alucinógenos], no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 X62: Envenenamiento autoinfligido intencionalmente por, y exposición a narcóticos y psicodislépticos [alucinógenos], no clasificados en otra parte', 1),
('Q40', 'Otras malformaciones congénitas de la parte superior del tubo digestivo', @id_cronica, 1, 'Categoría CIE-10 Q40: Otras malformaciones congénitas de la parte superior del tubo digestivo', 1),
('Q41', 'Ausencia, atresia y estenosis congénita del intestino delgado', @id_cronica, 1, 'Categoría CIE-10 Q41: Ausencia, atresia y estenosis congénita del intestino delgado', 1),
('Q42', 'Ausencia, atresia y estenosis congénita del intestino grueso', @id_cronica, 1, 'Categoría CIE-10 Q42: Ausencia, atresia y estenosis congénita del intestino grueso', 1),
('Q43', 'Otras malformaciones congénitas del intestino', @id_cronica, 1, 'Categoría CIE-10 Q43: Otras malformaciones congénitas del intestino', 1),
('Q44', 'Malformaciones congénitas de la vesícula biliar, de los conductos biliares y del hígado', @id_cronica, 1, 'Categoría CIE-10 Q44: Malformaciones congénitas de la vesícula biliar, de los conductos biliares y del hígado', 1),
('Q45', 'Otras malformaciones congénitas del sistema digestivo', @id_cronica, 1, 'Categoría CIE-10 Q45: Otras malformaciones congénitas del sistema digestivo', 1),
('Q34', 'Otras malformaciones congénitas del sistema respiratorio', @id_cronica, 1, 'Categoría CIE-10 Q34: Otras malformaciones congénitas del sistema respiratorio', 1),
('R98', 'Muerte sin asistencia', @id_aguda, 0, 'Categoría CIE-10 R98: Muerte sin asistencia', 1),
('R99', 'Otras causas mal definidas y las no especificadas de mortalidad', @id_aguda, 0, 'Categoría CIE-10 R99: Otras causas mal definidas y las no especificadas de mortalidad', 1),
('R87', 'Hallazgos anormales en muestras tomadas de órganos genitales femeninos', @id_aguda, 0, 'Categoría CIE-10 R87: Hallazgos anormales en muestras tomadas de órganos genitales femeninos', 1),
('R89', 'Hallazgos anormales en muestras tomadas de otros órganos, sistemas y tejidos', @id_aguda, 0, 'Categoría CIE-10 R89: Hallazgos anormales en muestras tomadas de otros órganos, sistemas y tejidos', 1),
('R75', 'Evidencias de laboratorio del virus de la inmunodeficiencia humana [VIH]', @id_aguda, 0, 'Categoría CIE-10 R75: Evidencias de laboratorio del virus de la inmunodeficiencia humana [VIH]', 1),
('R76', 'Otros hallazgos inmunológicos anormales en suero', @id_aguda, 0, 'Categoría CIE-10 R76: Otros hallazgos inmunológicos anormales en suero', 1),
('R77', 'Otras anormalidades de las proteínas plasmáticas', @id_aguda, 0, 'Categoría CIE-10 R77: Otras anormalidades de las proteínas plasmáticas', 1),
('R78', 'Hallazgo de drogas y otras sustancias que normalmente no se encuentran en la sangre', @id_aguda, 0, 'Categoría CIE-10 R78: Hallazgo de drogas y otras sustancias que normalmente no se encuentran en la sangre', 1),
('R79', 'Otros hallazgos anormales en la química sanguínea', @id_aguda, 0, 'Categoría CIE-10 R79: Otros hallazgos anormales en la química sanguínea', 1),
('R56', 'Convulsiones, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 R56: Convulsiones, no clasificadas en otra parte', 1),
('R57', 'Choque, no clasificado en otra parte', @id_aguda, 0, 'Categoría CIE-10 R57: Choque, no clasificado en otra parte', 1),
('R58', 'Hemorragia, no clasificada en otra parte', @id_aguda, 0, 'Categoría CIE-10 R58: Hemorragia, no clasificada en otra parte', 1),
('R59', 'Adenomegalia', @id_aguda, 0, 'Categoría CIE-10 R59: Adenomegalia', 1),
('R60', 'Edema, no clasificado en otra parte', @id_aguda, 0, 'Categoría CIE-10 R60: Edema, no clasificado en otra parte', 1),
('R61', 'Hiperhidrosis', @id_aguda, 0, 'Categoría CIE-10 R61: Hiperhidrosis', 1),
('R62', 'Falta del desarrollo fisiológico normal esperado', @id_aguda, 0, 'Categoría CIE-10 R62: Falta del desarrollo fisiológico normal esperado', 1),
('R63', 'Síntomas y signos concernientes a la alimentación y a la ingestión de líquidos', @id_aguda, 0, 'Categoría CIE-10 R63: Síntomas y signos concernientes a la alimentación y a la ingestión de líquidos', 1),
('C73', 'Tumor maligno de la glándula tiroides', @id_cronica, 1, 'Categoría CIE-10 C73: Tumor maligno de la glándula tiroides', 1),
('C74', 'Tumor maligno de la glándula suprarrenal', @id_cronica, 1, 'Categoría CIE-10 C74: Tumor maligno de la glándula suprarrenal', 1),
('C75', 'Tumor maligno de otras glándulas endocrinas y de estructuras afines', @id_cronica, 1, 'Categoría CIE-10 C75: Tumor maligno de otras glándulas endocrinas y de estructuras afines', 1),
('C69', 'Tumor maligno del ojo y sus anexos', @id_cronica, 1, 'Categoría CIE-10 C69: Tumor maligno del ojo y sus anexos', 1),
('C70', 'Tumor maligno de las meninges', @id_cronica, 1, 'Categoría CIE-10 C70: Tumor maligno de las meninges', 1),
('C71', 'Tumor maligno del encéfalo', @id_cronica, 1, 'Categoría CIE-10 C71: Tumor maligno del encéfalo', 1),
('C72', 'Tumor maligno de la médula espinal, de los nervios craneales y de otras partes del sistema nervioso central', @id_cronica, 1, 'Categoría CIE-10 C72: Tumor maligno de la médula espinal, de los nervios craneales y de otras partes del sistema nervioso central', 1),
('C64', 'Tumor maligno del riñón, excepto de la pelvis renal', @id_cronica, 1, 'Categoría CIE-10 C64: Tumor maligno del riñón, excepto de la pelvis renal', 1),
('C65', 'Tumor maligno de la pelvis renal', @id_cronica, 1, 'Categoría CIE-10 C65: Tumor maligno de la pelvis renal', 1),
('C66', 'Tumor maligno del uréter', @id_cronica, 1, 'Categoría CIE-10 C66: Tumor maligno del uréter', 1),
('C67', 'Tumor maligno de la vejiga urinaria', @id_cronica, 1, 'Categoría CIE-10 C67: Tumor maligno de la vejiga urinaria', 1),
('C60', 'Tumor maligno del pene', @id_cronica, 1, 'Categoría CIE-10 C60: Tumor maligno del pene', 1),
('C61', 'Tumor maligno de la próstata', @id_cronica, 1, 'Categoría CIE-10 C61: Tumor maligno de la próstata', 1),
('C62', 'Tumor maligno del testículo', @id_cronica, 1, 'Categoría CIE-10 C62: Tumor maligno del testículo', 1),
('C63', 'Tumor maligno de otros órganos genitales masculinos y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 C63: Tumor maligno de otros órganos genitales masculinos y de los no especificados', 1),
('C51', 'Tumor maligno de la vulva', @id_cronica, 1, 'Categoría CIE-10 C51: Tumor maligno de la vulva', 1),
('C52', 'Tumor maligno de la vagina', @id_cronica, 1, 'Categoría CIE-10 C52: Tumor maligno de la vagina', 1),
('C53', 'Tumor maligno del cuello del útero', @id_cronica, 1, 'Categoría CIE-10 C53: Tumor maligno del cuello del útero', 1),
('C54', 'Tumor maligno del cuerpo del útero', @id_cronica, 1, 'Categoría CIE-10 C54: Tumor maligno del cuerpo del útero', 1),
('C55', 'Tumor maligno del útero, parte no especificada', @id_cronica, 1, 'Categoría CIE-10 C55: Tumor maligno del útero, parte no especificada', 1),
('C56', 'Tumor maligno del ovario', @id_cronica, 1, 'Categoría CIE-10 C56: Tumor maligno del ovario', 1),
('C57', 'Tumor maligno de otros órganos genitales femeninos y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 C57: Tumor maligno de otros órganos genitales femeninos y de los no especificados', 1),
('C45', 'Mesotelioma', @id_cronica, 1, 'Categoría CIE-10 C45: Mesotelioma', 1),
('C46', 'Sarcoma de Kaposi', @id_cronica, 1, 'Categoría CIE-10 C46: Sarcoma de Kaposi', 1),
('C47', 'Tumor maligno de los nervios periféricos y del sistema', @id_cronica, 1, 'Categoría CIE-10 C47: Tumor maligno de los nervios periféricos y del sistema', 1),
('C43', 'Melanoma maligno de la piel', @id_cronica, 1, 'Categoría CIE-10 C43: Melanoma maligno de la piel', 1),
('C44', 'Otros tumores malignos de la piel', @id_cronica, 1, 'Categoría CIE-10 C44: Otros tumores malignos de la piel', 1),
('O72', 'Hemorragia postparto', @id_aguda, 0, 'Categoría CIE-10 O72: Hemorragia postparto', 1),
('O73', 'Retención de la placenta o de las membranas, sin hemorragia', @id_aguda, 0, 'Categoría CIE-10 O73: Retención de la placenta o de las membranas, sin hemorragia', 1),
('O74', 'Complicaciones de la anestesia administrada durante el trabajo de parto y el parto', @id_aguda, 0, 'Categoría CIE-10 O74: Complicaciones de la anestesia administrada durante el trabajo de parto y el parto', 1),
('O75', 'Otras complicaciones del trabajo de parto y del parto, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 O75: Otras complicaciones del trabajo de parto y del parto, no clasificadas en otra parte', 1),
('C39', 'Tumor maligno de otros sitios y de los mal definidos del sistema respiratorio y de los órganos intratorácicos', @id_cronica, 1, 'Categoría CIE-10 C39: Tumor maligno de otros sitios y de los mal definidos del sistema respiratorio y de los órganos intratorácicos', 1),
('C18', 'Tumor maligno del colon', @id_cronica, 1, 'Categoría CIE-10 C18: Tumor maligno del colon', 1),
('C19', 'Tumor maligno de la unión rectosigmoidea', @id_cronica, 1, 'Categoría CIE-10 C19: Tumor maligno de la unión rectosigmoidea', 1),
('C20', 'Tumor maligno del recto', @id_cronica, 1, 'Categoría CIE-10 C20: Tumor maligno del recto', 1),
('C21', 'Tumor maligno del ano y del conducto anal', @id_cronica, 1, 'Categoría CIE-10 C21: Tumor maligno del ano y del conducto anal', 1),
('C22', 'Tumor maligno del hígado y de las vías biliares intrahepáticas', @id_cronica, 1, 'Categoría CIE-10 C22: Tumor maligno del hígado y de las vías biliares intrahepáticas', 1),
('C23', 'Tumor maligno de la vesícula biliar', @id_cronica, 1, 'Categoría CIE-10 C23: Tumor maligno de la vesícula biliar', 1),
('C24', 'Tumor maligno de otras partes y de las no especificadas de las vías biliares', @id_cronica, 1, 'Categoría CIE-10 C24: Tumor maligno de otras partes y de las no especificadas de las vías biliares', 1),
('C25', 'Tumor maligno del páncreas', @id_cronica, 1, 'Categoría CIE-10 C25: Tumor maligno del páncreas', 1),
('C26', 'Tumor maligno de otros sitios y de los mal definidos de los órganos digestivos', @id_cronica, 1, 'Categoría CIE-10 C26: Tumor maligno de otros sitios y de los mal definidos de los órganos digestivos', 1),
('C03', 'Tumor maligno de la encía', @id_cronica, 1, 'Categoría CIE-10 C03: Tumor maligno de la encía', 1),
('C04', 'Tumor maligno del piso de la boca', @id_cronica, 1, 'Categoría CIE-10 C04: Tumor maligno del piso de la boca', 1),
('C05', 'Tumor maligno del paladar', @id_cronica, 1, 'Categoría CIE-10 C05: Tumor maligno del paladar', 1),
('C06', 'Tumor maligno de otras partes y de las no especificadas de la boca', @id_cronica, 1, 'Categoría CIE-10 C06: Tumor maligno de otras partes y de las no especificadas de la boca', 1),
('C07', 'Tumor maligno de la glándula parótida', @id_cronica, 1, 'Categoría CIE-10 C07: Tumor maligno de la glándula parótida', 1),
('C08', 'Tumor maligno de otras glándulas salivales mayores y de las no especificadas', @id_cronica, 1, 'Categoría CIE-10 C08: Tumor maligno de otras glándulas salivales mayores y de las no especificadas', 1),
('C09', 'Tumor maligno de la amígdala', @id_cronica, 1, 'Categoría CIE-10 C09: Tumor maligno de la amígdala', 1),
('C10', 'Tumor maligno de la orofaringe', @id_cronica, 1, 'Categoría CIE-10 C10: Tumor maligno de la orofaringe', 1),
('C11', 'Tumor maligno de la nasofaringe', @id_cronica, 1, 'Categoría CIE-10 C11: Tumor maligno de la nasofaringe', 1),
('C12', 'Tumor maligno del seno piriforme', @id_cronica, 1, 'Categoría CIE-10 C12: Tumor maligno del seno piriforme', 1),
('Y13', 'Envenenamiento por, y exposición a otras drogas que actúan sobre el sistema nervioso autónomo, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y13: Envenenamiento por, y exposición a otras drogas que actúan sobre el sistema nervioso autónomo, de intención no determinada', 1),
('Y14', 'Envenenamiento por, y exposición a otras drogas, medicamentos y sustancias biológicas, y las no especificadas, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y14: Envenenamiento por, y exposición a otras drogas, medicamentos y sustancias biológicas, y las no especificadas, de intención no determinada', 1),
('Y15', 'Envenenamiento por, y exposición al alcohol, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y15: Envenenamiento por, y exposición al alcohol, de intención no determinada', 1),
('Y16', 'Envenenamiento por, y exposición a disolventes orgánicos e hidrocarburos halogenados y sus vapores, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y16: Envenenamiento por, y exposición a disolventes orgánicos e hidrocarburos halogenados y sus vapores, de intención no determinada', 1),
('Y17', 'Envenenamiento por, y exposición a otros gases y vapores, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y17: Envenenamiento por, y exposición a otros gases y vapores, de intención no determinada', 1),
('Y18', 'Envenenamiento por, y exposición a plaguicidas, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y18: Envenenamiento por, y exposición a plaguicidas, de intención no determinada', 1),
('Y19', 'Envenenamiento por, y exposición a otros productos químicos y sustancias nocivas, y los no especificados, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y19: Envenenamiento por, y exposición a otros productos químicos y sustancias nocivas, y los no especificados, de intención no determinada', 1),
('Y20', 'Ahorcamiento, estrangulamiento y sofocación, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y20: Ahorcamiento, estrangulamiento y sofocación, de intención no determinada', 1),
('Y21', 'Ahogamiento y sumersión, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y21: Ahogamiento y sumersión, de intención no determinada', 1),
('X88', 'Agresión con gases y vapores', @id_aguda, 0, 'Categoría CIE-10 X88: Agresión con gases y vapores', 1),
('X89', 'Agresión con otros productos químicos y sustancias nocivas especificadas', @id_aguda, 0, 'Categoría CIE-10 X89: Agresión con otros productos químicos y sustancias nocivas especificadas', 1),
('X90', 'Agresión con productos químicos y sustancias nocivas no especificadas', @id_aguda, 0, 'Categoría CIE-10 X90: Agresión con productos químicos y sustancias nocivas no especificadas', 1),
('X91', 'Agresión por ahorcamiento, estrangulamiento y sofocación', @id_aguda, 0, 'Categoría CIE-10 X91: Agresión por ahorcamiento, estrangulamiento y sofocación', 1),
('X92', 'Agresión por ahogamiento y sumersión', @id_aguda, 0, 'Categoría CIE-10 X92: Agresión por ahogamiento y sumersión', 1),
('X93', 'Agresión con disparo de arma corta', @id_aguda, 0, 'Categoría CIE-10 X93: Agresión con disparo de arma corta', 1),
('X94', 'Agresión con disparo de rifle, escopeta y arma larga', @id_aguda, 0, 'Categoría CIE-10 X94: Agresión con disparo de rifle, escopeta y arma larga', 1),
('X95', 'Agresión con disparo de otras armas de fuego, y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 X95: Agresión con disparo de otras armas de fuego, y las no especificadas', 1),
('X96', 'Agresión con material explosivo', @id_aguda, 0, 'Categoría CIE-10 X96: Agresión con material explosivo', 1),
('X97', 'Agresión con humo, fuego y llamas', @id_aguda, 0, 'Categoría CIE-10 X97: Agresión con humo, fuego y llamas', 1),
('X63', 'Envenenamiento autoinfligido intencionalmente por, y exposición a otras drogas que actúan sobre el sistema nervioso autónomo', @id_aguda, 0, 'Categoría CIE-10 X63: Envenenamiento autoinfligido intencionalmente por, y exposición a otras drogas que actúan sobre el sistema nervioso autónomo', 1),
('X64', 'Envenenamiento autoinfligido intencionalmente por, y exposición a otras drogas, medicamentos y sustancias biológicas, y los no especificados', @id_aguda, 0, 'Categoría CIE-10 X64: Envenenamiento autoinfligido intencionalmente por, y exposición a otras drogas, medicamentos y sustancias biológicas, y los no especificados', 1),
('X65', 'Envenenamiento autoinfligido intencionalmente por, y exposición al alcohol', @id_aguda, 0, 'Categoría CIE-10 X65: Envenenamiento autoinfligido intencionalmente por, y exposición al alcohol', 1),
('X66', 'Envenenamiento autoinfligido intencionalmente por, y exposición a disolventes orgánicos e hidrocarburos halogenados y sus vapores', @id_aguda, 0, 'Categoría CIE-10 X66: Envenenamiento autoinfligido intencionalmente por, y exposición a disolventes orgánicos e hidrocarburos halogenados y sus vapores', 1),
('X67', 'Envenenamiento autoinfligido intencionalmente por, y exposición a otros gases y vapores', @id_aguda, 0, 'Categoría CIE-10 X67: Envenenamiento autoinfligido intencionalmente por, y exposición a otros gases y vapores', 1),
('X68', 'Envenenamiento autoinfligido intencionalmente por, y exposición a plaguicidas', @id_aguda, 0, 'Categoría CIE-10 X68: Envenenamiento autoinfligido intencionalmente por, y exposición a plaguicidas', 1),
('R64', 'Caquexia', @id_aguda, 0, 'Categoría CIE-10 R64: Caquexia', 1),
('R68', 'Otros síntomas y signos generales', @id_aguda, 0, 'Categoría CIE-10 R68: Otros síntomas y signos generales', 1),
('R69', 'Causas de morbilidad desconocidas y no especificadas', @id_aguda, 0, 'Categoría CIE-10 R69: Causas de morbilidad desconocidas y no especificadas', 1),
('C68', 'Tumor maligno de otros órganos urinarios y de los no especificados', @id_cronica, 1, 'Categoría CIE-10 C68: Tumor maligno de otros órganos urinarios y de los no especificados', 1),
('C58', 'Tumor maligno de la placenta', @id_cronica, 1, 'Categoría CIE-10 C58: Tumor maligno de la placenta', 1),
('C48', 'Tumor maligno del peritoneo y del retroperitoneo', @id_cronica, 1, 'Categoría CIE-10 C48: Tumor maligno del peritoneo y del retroperitoneo', 1),
('C49', 'Tumor maligno de otros tejidos conjuntivos y de tejidos blandos', @id_cronica, 1, 'Categoría CIE-10 C49: Tumor maligno de otros tejidos conjuntivos y de tejidos blandos', 1),
('C13', 'Tumor maligno de la hipofaringe', @id_cronica, 1, 'Categoría CIE-10 C13: Tumor maligno de la hipofaringe', 1),
('C14', 'Tumor maligno de otros sitios y de los mal definidos del labio, de la cavidad bucal y de la faringe', @id_cronica, 1, 'Categoría CIE-10 C14: Tumor maligno de otros sitios y de los mal definidos del labio, de la cavidad bucal y de la faringe', 1),
('Y22', 'Disparo de arma corta, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y22: Disparo de arma corta, de intención no determinada', 1),
('Y23', 'Disparo de rifle, escopeta y arma larga, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y23: Disparo de rifle, escopeta y arma larga, de intención no determinada', 1),
('Y24', 'Disparo de otras armas de fuego, y las no especificadas, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y24: Disparo de otras armas de fuego, y las no especificadas, de intención no determinada', 1),
('Y25', 'Contacto traumático con material explosivo, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y25: Contacto traumático con material explosivo, de intención no determinada', 1),
('Y26', 'Exposición al humo, fuego y llamas, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y26: Exposición al humo, fuego y llamas, de intención no determinada', 1),
('Y27', 'Contacto con vapor de agua, vapores y objetos calientes, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y27: Contacto con vapor de agua, vapores y objetos calientes, de intención no determinada', 1),
('X98', 'Agresión con vapor de agua, vapores y objetos calientes', @id_aguda, 0, 'Categoría CIE-10 X98: Agresión con vapor de agua, vapores y objetos calientes', 1),
('X99', 'Agresión con objeto cortante', @id_aguda, 0, 'Categoría CIE-10 X99: Agresión con objeto cortante', 1),
('Y00', 'Agresión con objeto romo o sin filo', @id_aguda, 0, 'Categoría CIE-10 Y00: Agresión con objeto romo o sin filo', 1),
('Y01', 'Agresión por empujón desde un lugar elevado', @id_aguda, 0, 'Categoría CIE-10 Y01: Agresión por empujón desde un lugar elevado', 1),
('Y02', 'Agresión por empujar o colocar a la víctima delante de objeto en movimiento', @id_aguda, 0, 'Categoría CIE-10 Y02: Agresión por empujar o colocar a la víctima delante de objeto en movimiento', 1),
('Y03', 'Agresión por colisión de vehículo de motor', @id_aguda, 0, 'Categoría CIE-10 Y03: Agresión por colisión de vehículo de motor', 1),
('X69', 'Envenenamiento autoinfligido intencionalmente por, y exposición a otros productos químicos y sustancias nocivas, y los no especificados', @id_aguda, 0, 'Categoría CIE-10 X69: Envenenamiento autoinfligido intencionalmente por, y exposición a otros productos químicos y sustancias nocivas, y los no especificados', 1),
('X70', 'Lesión autoinfligida intencionalmente por ahorcamiento, estrangulamiento o sofocación', @id_aguda, 0, 'Categoría CIE-10 X70: Lesión autoinfligida intencionalmente por ahorcamiento, estrangulamiento o sofocación', 1),
('X71', 'Lesión autoinfligida intencionalmente por ahogamiento y sumersión', @id_aguda, 0, 'Categoría CIE-10 X71: Lesión autoinfligida intencionalmente por ahogamiento y sumersión', 1),
('X72', 'Lesión autoinfligida intencionalmente por disparo de arma corta', @id_aguda, 0, 'Categoría CIE-10 X72: Lesión autoinfligida intencionalmente por disparo de arma corta', 1),
('X73', 'Lesión autoinfligida intencionalmente por disparo de rifle, escopeta y arma larga', @id_aguda, 0, 'Categoría CIE-10 X73: Lesión autoinfligida intencionalmente por disparo de rifle, escopeta y arma larga', 1),
('X74', 'Lesión autoinfligida intencionalmente por disparo de otras armas de fuego, y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 X74: Lesión autoinfligida intencionalmente por disparo de otras armas de fuego, y las no especificadas', 1),
('X75', 'Lesión autoinfligida intencionalmente por material explosivo', @id_aguda, 0, 'Categoría CIE-10 X75: Lesión autoinfligida intencionalmente por material explosivo', 1),
('V20', 'Motociclista lesionado por colisión con peatón o animal', @id_aguda, 0, 'Categoría CIE-10 V20: Motociclista lesionado por colisión con peatón o animal', 1),
('V21', 'Motociclista lesionado por colisión con vehículo de pedal', @id_aguda, 0, 'Categoría CIE-10 V21: Motociclista lesionado por colisión con vehículo de pedal', 1),
('V22', 'Motociclista lesionado por colisión con vehículo de motor de dos o tres ruedas', @id_aguda, 0, 'Categoría CIE-10 V22: Motociclista lesionado por colisión con vehículo de motor de dos o tres ruedas', 1),
('V23', 'Motociclista lesionado por colisión con automóvil, camioneta o furgoneta', @id_aguda, 0, 'Categoría CIE-10 V23: Motociclista lesionado por colisión con automóvil, camioneta o furgoneta', 1),
('V10', 'Ciclista lesionado por colisión con peatón o animal', @id_aguda, 0, 'Categoría CIE-10 V10: Ciclista lesionado por colisión con peatón o animal', 1),
('V11', 'Ciclista lesionado por colisión con otro ciclista', @id_aguda, 0, 'Categoría CIE-10 V11: Ciclista lesionado por colisión con otro ciclista', 1),
('V12', 'Ciclista lesionado por colisión con vehículo de motor de dos o tres ruedas', @id_aguda, 0, 'Categoría CIE-10 V12: Ciclista lesionado por colisión con vehículo de motor de dos o tres ruedas', 1),
('V13', 'Ciclista lesionado por colisión con automóvil, camioneta o furgoneta', @id_aguda, 0, 'Categoría CIE-10 V13: Ciclista lesionado por colisión con automóvil, camioneta o furgoneta', 1),
('V14', 'Ciclista lesionado por colisión con vehículo de transporte pesado o autobús', @id_aguda, 0, 'Categoría CIE-10 V14: Ciclista lesionado por colisión con vehículo de transporte pesado o autobús', 1),
('V15', 'Ciclista lesionado por colisión con tren o vehículo de rieles', @id_aguda, 0, 'Categoría CIE-10 V15: Ciclista lesionado por colisión con tren o vehículo de rieles', 1),
('V16', 'Ciclista lesionado por colisión con otros vehículos sin motor', @id_aguda, 0, 'Categoría CIE-10 V16: Ciclista lesionado por colisión con otros vehículos sin motor', 1),
('V01', 'Peatón lesionado por colisión con vehículo de pedal', @id_aguda, 0, 'Categoría CIE-10 V01: Peatón lesionado por colisión con vehículo de pedal', 1),
('V02', 'Peatón lesionado por colisión con vehículo de motor de dos o tres ruedas', @id_aguda, 0, 'Categoría CIE-10 V02: Peatón lesionado por colisión con vehículo de motor de dos o tres ruedas', 1),
('V03', 'Peatón lesionado por colisión con automóvil, camioneta o furgoneta', @id_aguda, 0, 'Categoría CIE-10 V03: Peatón lesionado por colisión con automóvil, camioneta o furgoneta', 1),
('V04', 'Peatón lesionado por colisión con vehículo de transporte pesado o autobús', @id_aguda, 0, 'Categoría CIE-10 V04: Peatón lesionado por colisión con vehículo de transporte pesado o autobús', 1),
('V05', 'Peatón lesionado por colisión con tren o vehículo de rieles', @id_aguda, 0, 'Categoría CIE-10 V05: Peatón lesionado por colisión con tren o vehículo de rieles', 1),
('V06', 'Peatón lesionado por colisión con otros vehículos sin motor', @id_aguda, 0, 'Categoría CIE-10 V06: Peatón lesionado por colisión con otros vehículos sin motor', 1),
('V09', 'Peatón lesionado en otros accidentes de transporte, y en los no especificados', @id_aguda, 0, 'Categoría CIE-10 V09: Peatón lesionado en otros accidentes de transporte, y en los no especificados', 1),
('Y60', 'Corte, punción, perforación o hemorragia no intencional durante la atención médica y quirúrgica', @id_aguda, 0, 'Categoría CIE-10 Y60: Corte, punción, perforación o hemorragia no intencional durante la atención médica y quirúrgica', 1),
('Y61', 'Objeto extraño dejado accidentalmente en el cuerpo durante la atención médica y quirúrgica', @id_aguda, 0, 'Categoría CIE-10 Y61: Objeto extraño dejado accidentalmente en el cuerpo durante la atención médica y quirúrgica', 1),
('Y40', 'Efectos adversos de antibióticos sistémicos', @id_aguda, 0, 'Categoría CIE-10 Y40: Efectos adversos de antibióticos sistémicos', 1),
('Y41', 'Efectos adversos de otros antiinfecciosos y antiparasitarios sistémicos', @id_aguda, 0, 'Categoría CIE-10 Y41: Efectos adversos de otros antiinfecciosos y antiparasitarios sistémicos', 1),
('Y28', 'Contacto traumático con objeto cortante, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y28: Contacto traumático con objeto cortante, de intención no determinada', 1),
('Y29', 'Contacto traumático con objeto romo o sin filo, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y29: Contacto traumático con objeto romo o sin filo, de intención no determinada', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);

INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
('Y30', 'Caída, salto o empujón desde lugar elevado, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y30: Caída, salto o empujón desde lugar elevado, de intención no determinada', 1),
('Y31', 'Caída, permanencia o carrera delante o hacia objeto en movimiento, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y31: Caída, permanencia o carrera delante o hacia objeto en movimiento, de intención no determinada', 1),
('Y32', 'Colisión de vehículo de motor, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y32: Colisión de vehículo de motor, de intención no determinada', 1),
('Y04', 'Agresión con fuerza corporal', @id_aguda, 0, 'Categoría CIE-10 Y04: Agresión con fuerza corporal', 1),
('Y05', 'Agresión sexual con fuerza corporal', @id_aguda, 0, 'Categoría CIE-10 Y05: Agresión sexual con fuerza corporal', 1),
('Y06', 'Negligencia y abandono', @id_aguda, 0, 'Categoría CIE-10 Y06: Negligencia y abandono', 1),
('Y07', 'Otros síndromes de maltrato', @id_aguda, 0, 'Categoría CIE-10 Y07: Otros síndromes de maltrato', 1),
('Y08', 'Agresión por otros medios especificados', @id_aguda, 0, 'Categoría CIE-10 Y08: Agresión por otros medios especificados', 1),
('Y09', 'Agresión por medios no especificados', @id_aguda, 0, 'Categoría CIE-10 Y09: Agresión por medios no especificados', 1),
('X76', 'Lesión autoinfligida intencionalmente por humo, fuego y llamas', @id_aguda, 0, 'Categoría CIE-10 X76: Lesión autoinfligida intencionalmente por humo, fuego y llamas', 1),
('X77', 'Lesión autoinfligida intencionalmente por vapor de agua, vapores y objetos calientes', @id_aguda, 0, 'Categoría CIE-10 X77: Lesión autoinfligida intencionalmente por vapor de agua, vapores y objetos calientes', 1),
('X78', 'Lesión autoinfligida intencionalmente por objeto cortante', @id_aguda, 0, 'Categoría CIE-10 X78: Lesión autoinfligida intencionalmente por objeto cortante', 1),
('X79', 'Lesión autoinfligida intencionalmente por objeto romo o sin filo', @id_aguda, 0, 'Categoría CIE-10 X79: Lesión autoinfligida intencionalmente por objeto romo o sin filo', 1),
('X80', 'Lesión autoinfligida intencionalmente al saltar desde un lugar elevado', @id_aguda, 0, 'Categoría CIE-10 X80: Lesión autoinfligida intencionalmente al saltar desde un lugar elevado', 1),
('X81', 'Lesión autoinfligida intencionalmente por arrojarse o colocarse delante de objeto en movimiento', @id_aguda, 0, 'Categoría CIE-10 X81: Lesión autoinfligida intencionalmente por arrojarse o colocarse delante de objeto en movimiento', 1),
('V95', 'Accidente de aeronave de motor, con ocupante lesionado', @id_aguda, 0, 'Categoría CIE-10 V95: Accidente de aeronave de motor, con ocupante lesionado', 1),
('V96', 'Accidente de aeronave sin motor, con ocupante lesionado', @id_aguda, 0, 'Categoría CIE-10 V96: Accidente de aeronave sin motor, con ocupante lesionado', 1),
('V97', 'Otros accidentes de transporte aéreo especificados', @id_aguda, 0, 'Categoría CIE-10 V97: Otros accidentes de transporte aéreo especificados', 1),
('V90', 'Accidente de embarcación que causa ahogamiento y sumersión', @id_aguda, 0, 'Categoría CIE-10 V90: Accidente de embarcación que causa ahogamiento y sumersión', 1),
('V91', 'Accidente de embarcación que causa otros tipos de traumatismo', @id_aguda, 0, 'Categoría CIE-10 V91: Accidente de embarcación que causa otros tipos de traumatismo', 1),
('V92', 'Ahogamiento y sumersión relacionados con transporte por agua, sin accidente a la embarcación', @id_aguda, 0, 'Categoría CIE-10 V92: Ahogamiento y sumersión relacionados con transporte por agua, sin accidente a la embarcación', 1),
('V93', 'Accidente en una embarcación, sin accidente a la embarcación, que no causa ahogamiento o sumersión', @id_aguda, 0, 'Categoría CIE-10 V93: Accidente en una embarcación, sin accidente a la embarcación, que no causa ahogamiento o sumersión', 1),
('V80', 'Jinete u ocupante de vehículo de tracción animal lesionado en accidente de transporte', @id_aguda, 0, 'Categoría CIE-10 V80: Jinete u ocupante de vehículo de tracción animal lesionado en accidente de transporte', 1),
('V81', 'Ocupante de tren o vehículo de rieles lesionado en accidente de transporte', @id_aguda, 0, 'Categoría CIE-10 V81: Ocupante de tren o vehículo de rieles lesionado en accidente de transporte', 1),
('V82', 'Ocupante de tranvía lesionado en accidente de transporte', @id_aguda, 0, 'Categoría CIE-10 V82: Ocupante de tranvía lesionado en accidente de transporte', 1),
('V83', 'Ocupante de vehículo especial (de motor) para uso principalmente en plantas industriales lesionado en accidente de transporte', @id_aguda, 0, 'Categoría CIE-10 V83: Ocupante de vehículo especial (de motor) para uso principalmente en plantas industriales lesionado en accidente de transporte', 1),
('V84', 'Ocupante de vehículo especial (de motor) para uso principalmente en agricultura lesionado en accidente de transporte', @id_aguda, 0, 'Categoría CIE-10 V84: Ocupante de vehículo especial (de motor) para uso principalmente en agricultura lesionado en accidente de transporte', 1),
('V85', 'Ocupante de vehículo especial (de motor) para construcción lesionado en accidente de transporte', @id_aguda, 0, 'Categoría CIE-10 V85: Ocupante de vehículo especial (de motor) para construcción lesionado en accidente de transporte', 1),
('V70', 'Ocupante de autobús lesionado por colisión con peatón o animal', @id_aguda, 0, 'Categoría CIE-10 V70: Ocupante de autobús lesionado por colisión con peatón o animal', 1),
('V71', 'Ocupante de autobús lesionado por colisión con vehículo de pedal', @id_aguda, 0, 'Categoría CIE-10 V71: Ocupante de autobús lesionado por colisión con vehículo de pedal', 1),
('V72', 'Ocupante de autobús lesionado por colisión con vehículo de motor de dos o tres ruedas', @id_aguda, 0, 'Categoría CIE-10 V72: Ocupante de autobús lesionado por colisión con vehículo de motor de dos o tres ruedas', 1),
('V73', 'Ocupante de autobús lesionado por colisión con automóvil, camioneta o furgoneta', @id_aguda, 0, 'Categoría CIE-10 V73: Ocupante de autobús lesionado por colisión con automóvil, camioneta o furgoneta', 1),
('V60', 'Ocupante de vehículo de transporte pesado lesionado por colisión con peatón o animal', @id_aguda, 0, 'Categoría CIE-10 V60: Ocupante de vehículo de transporte pesado lesionado por colisión con peatón o animal', 1),
('V61', 'Ocupante de vehículo de transporte pesado lesionado por colisión con vehículo de pedal', @id_aguda, 0, 'Categoría CIE-10 V61: Ocupante de vehículo de transporte pesado lesionado por colisión con vehículo de pedal', 1),
('V62', 'Ocupante de vehículo de transporte pesado lesionado por colisión con vehículo de motor de dos o tres ruedas', @id_aguda, 0, 'Categoría CIE-10 V62: Ocupante de vehículo de transporte pesado lesionado por colisión con vehículo de motor de dos o tres ruedas', 1),
('V63', 'Ocupante de vehículo de transporte pesado lesionado por colisión con automóvil, camioneta o furgoneta', @id_aguda, 0, 'Categoría CIE-10 V63: Ocupante de vehículo de transporte pesado lesionado por colisión con automóvil, camioneta o furgoneta', 1),
('V64', 'Ocupante de vehículo de transporte pesado lesionado por colisión con otro vehículo de transporte pesado o autobús', @id_aguda, 0, 'Categoría CIE-10 V64: Ocupante de vehículo de transporte pesado lesionado por colisión con otro vehículo de transporte pesado o autobús', 1),
('V65', 'Ocupante de vehículo de transporte pesado lesionado por colisión con tren o vehículo de rieles', @id_aguda, 0, 'Categoría CIE-10 V65: Ocupante de vehículo de transporte pesado lesionado por colisión con tren o vehículo de rieles', 1),
('V50', 'Ocupante de camioneta o furgoneta lesionado por colisión con peatón o animal', @id_aguda, 0, 'Categoría CIE-10 V50: Ocupante de camioneta o furgoneta lesionado por colisión con peatón o animal', 1),
('V51', 'Ocupante de camioneta o furgoneta lesionado por colisión con vehículo de pedal', @id_aguda, 0, 'Categoría CIE-10 V51: Ocupante de camioneta o furgoneta lesionado por colisión con vehículo de pedal', 1),
('V52', 'Ocupante de camioneta o furgoneta lesionado por colisión con vehículo de motor de dos o tres ruedas', @id_aguda, 0, 'Categoría CIE-10 V52: Ocupante de camioneta o furgoneta lesionado por colisión con vehículo de motor de dos o tres ruedas', 1),
('V53', 'Ocupante de camioneta o furgoneta lesionado por colisión con automóvil, camioneta o furgoneta', @id_aguda, 0, 'Categoría CIE-10 V53: Ocupante de camioneta o furgoneta lesionado por colisión con automóvil, camioneta o furgoneta', 1),
('V54', 'Ocupante de camioneta o furgoneta lesionado por colisión con vehículo de transporte pesado o autobús', @id_aguda, 0, 'Categoría CIE-10 V54: Ocupante de camioneta o furgoneta lesionado por colisión con vehículo de transporte pesado o autobús', 1),
('V55', 'Ocupante de camioneta o furgoneta lesionado por colisión con tren o vehículo de rieles', @id_aguda, 0, 'Categoría CIE-10 V55: Ocupante de camioneta o furgoneta lesionado por colisión con tren o vehículo de rieles', 1),
('V56', 'Ocupante de camioneta o furgoneta lesionado por colisión con otros vehículos sin motor', @id_aguda, 0, 'Categoría CIE-10 V56: Ocupante de camioneta o furgoneta lesionado por colisión con otros vehículos sin motor', 1),
('V40', 'Ocupante de automóvil lesionado por colisión con peatón o animal', @id_aguda, 0, 'Categoría CIE-10 V40: Ocupante de automóvil lesionado por colisión con peatón o animal', 1),
('V41', 'Ocupante de automóvil lesionado por colisión con vehículo de pedal', @id_aguda, 0, 'Categoría CIE-10 V41: Ocupante de automóvil lesionado por colisión con vehículo de pedal', 1),
('V42', 'Ocupante de automóvil lesionado por colisión con vehículo de motor de dos o tres ruedas', @id_aguda, 0, 'Categoría CIE-10 V42: Ocupante de automóvil lesionado por colisión con vehículo de motor de dos o tres ruedas', 1),
('V43', 'Ocupante de automóvil lesionado por colisión con otro automóvil, camioneta o furgoneta', @id_aguda, 0, 'Categoría CIE-10 V43: Ocupante de automóvil lesionado por colisión con otro automóvil, camioneta o furgoneta', 1),
('V44', 'Ocupante de automóvil lesionado por colisión con vehículo de transporte pesado o autobús', @id_aguda, 0, 'Categoría CIE-10 V44: Ocupante de automóvil lesionado por colisión con vehículo de transporte pesado o autobús', 1),
('V30', 'Ocupante de vehículo de motor de tres ruedas lesionado por colisión con peatón o animal', @id_aguda, 0, 'Categoría CIE-10 V30: Ocupante de vehículo de motor de tres ruedas lesionado por colisión con peatón o animal', 1),
('V31', 'Ocupante de vehículo de motor de tres ruedas lesionado por colisión con vehículo de pedal', @id_aguda, 0, 'Categoría CIE-10 V31: Ocupante de vehículo de motor de tres ruedas lesionado por colisión con vehículo de pedal', 1),
('V32', 'Ocupante de vehículo de motor de tres ruedas lesionado por colisión con otro vehículo de motor de dos o tres ruedas', @id_aguda, 0, 'Categoría CIE-10 V32: Ocupante de vehículo de motor de tres ruedas lesionado por colisión con otro vehículo de motor de dos o tres ruedas', 1),
('V33', 'Ocupante de vehículo de motor de tres ruedas lesionado por colisión con automóvil, camioneta o furgoneta', @id_aguda, 0, 'Categoría CIE-10 V33: Ocupante de vehículo de motor de tres ruedas lesionado por colisión con automóvil, camioneta o furgoneta', 1),
('V34', 'Ocupante de vehículo de motor de tres ruedas lesionado por colisión con vehículo de transporte pesado o autobús', @id_aguda, 0, 'Categoría CIE-10 V34: Ocupante de vehículo de motor de tres ruedas lesionado por colisión con vehículo de transporte pesado o autobús', 1),
('V35', 'Ocupante de vehículo de motor de tres ruedas lesionado por colisión con tren o vehículo de rieles', @id_aguda, 0, 'Categoría CIE-10 V35: Ocupante de vehículo de motor de tres ruedas lesionado por colisión con tren o vehículo de rieles', 1),
('V24', 'Motociclista lesionado por colisión con vehículo de transporte pesado o autobús', @id_aguda, 0, 'Categoría CIE-10 V24: Motociclista lesionado por colisión con vehículo de transporte pesado o autobús', 1),
('V25', 'Motociclista lesionado por colisión con tren o vehículo de rieles', @id_aguda, 0, 'Categoría CIE-10 V25: Motociclista lesionado por colisión con tren o vehículo de rieles', 1),
('V26', 'Motociclista lesionado por colisión con otros vehículos sin motor', @id_aguda, 0, 'Categoría CIE-10 V26: Motociclista lesionado por colisión con otros vehículos sin motor', 1),
('V27', 'Motociclista lesionado por colisión con objeto fijo o estacionado', @id_aguda, 0, 'Categoría CIE-10 V27: Motociclista lesionado por colisión con objeto fijo o estacionado', 1),
('V28', 'Motociclista lesionado en accidente de transporte sin colisión', @id_aguda, 0, 'Categoría CIE-10 V28: Motociclista lesionado en accidente de transporte sin colisión', 1),
('V29', 'Motociclista lesionado en otros accidentes de transporte, y en los no especificados', @id_aguda, 0, 'Categoría CIE-10 V29: Motociclista lesionado en otros accidentes de transporte, y en los no especificados', 1),
('V17', 'Ciclista lesionado por colisión con objeto estacionado o fijo', @id_aguda, 0, 'Categoría CIE-10 V17: Ciclista lesionado por colisión con objeto estacionado o fijo', 1),
('V18', 'Ciclista lesionado en accidente de transporte sin colisión', @id_aguda, 0, 'Categoría CIE-10 V18: Ciclista lesionado en accidente de transporte sin colisión', 1),
('V19', 'Ciclista lesionado en otros accidentes de transporte, y en los no especificados', @id_aguda, 0, 'Categoría CIE-10 V19: Ciclista lesionado en otros accidentes de transporte, y en los no especificados', 1),
('Y62', 'Fallas en la esterilización durante la atención médica y quirúrgica', @id_aguda, 0, 'Categoría CIE-10 Y62: Fallas en la esterilización durante la atención médica y quirúrgica', 1),
('Y63', 'Falla en la dosificación durante la atención médica y quirúrgica', @id_aguda, 0, 'Categoría CIE-10 Y63: Falla en la dosificación durante la atención médica y quirúrgica', 1),
('Y64', 'Medicamentos o sustancias biológicas contaminados', @id_aguda, 0, 'Categoría CIE-10 Y64: Medicamentos o sustancias biológicas contaminados', 1),
('Y65', 'Otros incidentes durante la atención médica y quirúrgica', @id_aguda, 0, 'Categoría CIE-10 Y65: Otros incidentes durante la atención médica y quirúrgica', 1),
('Y66', 'No administración de la atención médica y quirúrgica', @id_aguda, 0, 'Categoría CIE-10 Y66: No administración de la atención médica y quirúrgica', 1),
('Y69', 'Incidentes no especificados durante la atención médica y quirúrgica', @id_aguda, 0, 'Categoría CIE-10 Y69: Incidentes no especificados durante la atención médica y quirúrgica', 1),
('Y42', 'Efectos adversos de hormonas y sus sustitutos sintéticos y antagonistas, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 Y42: Efectos adversos de hormonas y sus sustitutos sintéticos y antagonistas, no clasificados en otra parte', 1),
('Y43', 'Efectos adversos de agentes sistémicos primarios', @id_aguda, 0, 'Categoría CIE-10 Y43: Efectos adversos de agentes sistémicos primarios', 1),
('Y44', 'Efectos adversos de agentes que afectan primariamente los constituyentes de la sangre', @id_aguda, 0, 'Categoría CIE-10 Y44: Efectos adversos de agentes que afectan primariamente los constituyentes de la sangre', 1),
('Y45', 'Efectos adversos de drogas analgésicas, antipiréticas y antiinflamatorias', @id_aguda, 0, 'Categoría CIE-10 Y45: Efectos adversos de drogas analgésicas, antipiréticas y antiinflamatorias', 1),
('Y46', 'Efectos adversos de drogas antiepilépticas y antiparkinsonianas', @id_aguda, 0, 'Categoría CIE-10 Y46: Efectos adversos de drogas antiepilépticas y antiparkinsonianas', 1),
('Y47', 'Efectos adversos de drogas sedantes, hipnóticas y ansiolíticas', @id_aguda, 0, 'Categoría CIE-10 Y47: Efectos adversos de drogas sedantes, hipnóticas y ansiolíticas', 1),
('Y48', 'Efectos adversos de gases anestésicos y terapéuticos', @id_aguda, 0, 'Categoría CIE-10 Y48: Efectos adversos de gases anestésicos y terapéuticos', 1),
('Y49', 'Efectos adversos de drogas psicotrópicas, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 Y49: Efectos adversos de drogas psicotrópicas, no clasificadas en otra parte', 1),
('Y50', 'Efectos adversos de estimulantes del sistema nervioso central, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 Y50: Efectos adversos de estimulantes del sistema nervioso central, no clasificados en otra parte', 1),
('Y51', 'Efectos adversos de drogas que afectan primariamente el sistema nervioso autónomo', @id_aguda, 0, 'Categoría CIE-10 Y51: Efectos adversos de drogas que afectan primariamente el sistema nervioso autónomo', 1),
('Y33', 'Otros eventos especificados, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y33: Otros eventos especificados, de intención no determinada', 1),
('Y34', 'Evento no especificado, de intención no determinada', @id_aguda, 0, 'Categoría CIE-10 Y34: Evento no especificado, de intención no determinada', 1),
('X82', 'Lesión autoinfligida intencionalmente por colisión de vehículo de motor', @id_aguda, 0, 'Categoría CIE-10 X82: Lesión autoinfligida intencionalmente por colisión de vehículo de motor', 1),
('X83', 'Lesión autoinfligida intencionalmente por otros medios especificados', @id_aguda, 0, 'Categoría CIE-10 X83: Lesión autoinfligida intencionalmente por otros medios especificados', 1),
('X84', 'Lesión autoinfligida intencionalmente por medios no especificados', @id_aguda, 0, 'Categoría CIE-10 X84: Lesión autoinfligida intencionalmente por medios no especificados', 1),
('W00', 'Caída en el mismo nivel por hielo o nieve', @id_aguda, 0, 'Categoría CIE-10 W00: Caída en el mismo nivel por hielo o nieve', 1),
('W01', 'Caída en el mismo nivel por deslizamiento, tropezón y traspié', @id_aguda, 0, 'Categoría CIE-10 W01: Caída en el mismo nivel por deslizamiento, tropezón y traspié', 1),
('W02', 'Caída por patines para hielo, esquís, patines de ruedas o patineta', @id_aguda, 0, 'Categoría CIE-10 W02: Caída por patines para hielo, esquís, patines de ruedas o patineta', 1),
('W03', 'Otras caídas en el mismo nivel por colisión con o por empujón de otra persona', @id_aguda, 0, 'Categoría CIE-10 W03: Otras caídas en el mismo nivel por colisión con o por empujón de otra persona', 1),
('V98', 'Otros accidentes de transporte especificados', @id_aguda, 0, 'Categoría CIE-10 V98: Otros accidentes de transporte especificados', 1),
('V99', 'Accidente de transporte no especificado', @id_aguda, 0, 'Categoría CIE-10 V99: Accidente de transporte no especificado', 1),
('Y83', 'Cirugía y otros procedimientos quirúrgicos como la causa de reacción anormal del paciente o de complicación posterior, sin mención de incidente en el momento de efectuar el procedimiento', @id_aguda, 0, 'Categoría CIE-10 Y83: Cirugía y otros procedimientos quirúrgicos como la causa de reacción anormal del paciente o de complicación posterior, sin mención de incidente en el momento de efectuar el procedimiento', 1),
('Y84', 'Otros procedimientos médicos como la causa de reacción anormal del paciente o de complicación posterior, sin mención de incidente en el momento de efectuar el procedimiento', @id_aguda, 0, 'Categoría CIE-10 Y84: Otros procedimientos médicos como la causa de reacción anormal del paciente o de complicación posterior, sin mención de incidente en el momento de efectuar el procedimiento', 1),
('Y70', 'Dispositivos de anestesiología asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y70: Dispositivos de anestesiología asociados con incidentes adversos', 1),
('Y71', 'Dispositivos cardiovasculares asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y71: Dispositivos cardiovasculares asociados con incidentes adversos', 1),
('Y72', 'Dispositivos otorrinolaringológicos asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y72: Dispositivos otorrinolaringológicos asociados con incidentes adversos', 1),
('Y73', 'Dispositivos de gastroenterología y urología asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y73: Dispositivos de gastroenterología y urología asociados con incidentes adversos', 1),
('Y74', 'Dispositivos para uso hospitalario general y personal asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y74: Dispositivos para uso hospitalario general y personal asociados con incidentes adversos', 1),
('Y75', 'Dispositivos neurológicos asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y75: Dispositivos neurológicos asociados con incidentes adversos', 1),
('V94', 'Otros accidentes de transporte por agua, y los no especificados', @id_aguda, 0, 'Categoría CIE-10 V94: Otros accidentes de transporte por agua, y los no especificados', 1),
('V86', 'Ocupante de vehículo especial para todo terreno o de otro vehículo de motor para uso fuera de la carretera lesionado en accidente de transporte', @id_aguda, 0, 'Categoría CIE-10 V86: Ocupante de vehículo especial para todo terreno o de otro vehículo de motor para uso fuera de la carretera lesionado en accidente de transporte', 1),
('V87', 'Accidente de tránsito de tipo especificado, pero donde se desconoce el modo de transporte de la víctima', @id_aguda, 0, 'Categoría CIE-10 V87: Accidente de tránsito de tipo especificado, pero donde se desconoce el modo de transporte de la víctima', 1),
('V88', 'Accidente no de tránsito de tipo especificado, pero donde se desconoce el modo de transporte de la víctima', @id_aguda, 0, 'Categoría CIE-10 V88: Accidente no de tránsito de tipo especificado, pero donde se desconoce el modo de transporte de la víctima', 1),
('V89', 'Accidente de vehículo de motor o sin motor, tipo de vehículo no especificado', @id_aguda, 0, 'Categoría CIE-10 V89: Accidente de vehículo de motor o sin motor, tipo de vehículo no especificado', 1),
('V74', 'Ocupante de autobús lesionado por colisión con vehículo de transporte pesado o autobús', @id_aguda, 0, 'Categoría CIE-10 V74: Ocupante de autobús lesionado por colisión con vehículo de transporte pesado o autobús', 1),
('V75', 'Ocupante de autobús lesionado por colisión con tren o vehículo de rieles', @id_aguda, 0, 'Categoría CIE-10 V75: Ocupante de autobús lesionado por colisión con tren o vehículo de rieles', 1),
('V76', 'Ocupante de autobús lesionado por colisión con otros vehículos sin motor', @id_aguda, 0, 'Categoría CIE-10 V76: Ocupante de autobús lesionado por colisión con otros vehículos sin motor', 1),
('V77', 'Ocupante de autobús lesionado por colisión con objeto fijo o estacionado', @id_aguda, 0, 'Categoría CIE-10 V77: Ocupante de autobús lesionado por colisión con objeto fijo o estacionado', 1),
('V78', 'Ocupante de autobús lesionado en accidente de transporte sin colisión', @id_aguda, 0, 'Categoría CIE-10 V78: Ocupante de autobús lesionado en accidente de transporte sin colisión', 1),
('V79', 'Ocupante de autobús lesionado en otros accidentes de transporte, y en los no especificados', @id_aguda, 0, 'Categoría CIE-10 V79: Ocupante de autobús lesionado en otros accidentes de transporte, y en los no especificados', 1),
('V66', 'Ocupante de vehículo de transporte pesado lesionado por colisión con otros vehículos sin motor', @id_aguda, 0, 'Categoría CIE-10 V66: Ocupante de vehículo de transporte pesado lesionado por colisión con otros vehículos sin motor', 1),
('V67', 'Ocupante de vehículo de transporte pesado lesionado por colisión con objeto fijo o estacionado', @id_aguda, 0, 'Categoría CIE-10 V67: Ocupante de vehículo de transporte pesado lesionado por colisión con objeto fijo o estacionado', 1),
('V68', 'Ocupante de vehículo de transporte pesado lesionado en accidente de transporte sin colisión', @id_aguda, 0, 'Categoría CIE-10 V68: Ocupante de vehículo de transporte pesado lesionado en accidente de transporte sin colisión', 1),
('V57', 'Ocupante de camioneta o furgoneta lesionado por colisión con objeto fijo o estacionado', @id_aguda, 0, 'Categoría CIE-10 V57: Ocupante de camioneta o furgoneta lesionado por colisión con objeto fijo o estacionado', 1),
('V58', 'Ocupante de camioneta o furgoneta lesionado en accidente de transporte sin colisión', @id_aguda, 0, 'Categoría CIE-10 V58: Ocupante de camioneta o furgoneta lesionado en accidente de transporte sin colisión', 1),
('V59', 'Ocupante de camioneta o furgoneta lesionado en otros accidentes de transporte, y en los no especificados', @id_aguda, 0, 'Categoría CIE-10 V59: Ocupante de camioneta o furgoneta lesionado en otros accidentes de transporte, y en los no especificados', 1),
('V45', 'Ocupante de automóvil lesionado por colisión con tren o vehículo de rieles', @id_aguda, 0, 'Categoría CIE-10 V45: Ocupante de automóvil lesionado por colisión con tren o vehículo de rieles', 1),
('V46', 'Ocupante de automóvil lesionado por colisión con otros vehículos sin motor', @id_aguda, 0, 'Categoría CIE-10 V46: Ocupante de automóvil lesionado por colisión con otros vehículos sin motor', 1),
('V47', 'Ocupante de automóvil lesionado por colisión con objeto fijo o estacionado', @id_aguda, 0, 'Categoría CIE-10 V47: Ocupante de automóvil lesionado por colisión con objeto fijo o estacionado', 1),
('V48', 'Ocupante de automóvil lesionado en accidente de transporte sin colisión', @id_aguda, 0, 'Categoría CIE-10 V48: Ocupante de automóvil lesionado en accidente de transporte sin colisión', 1),
('V49', 'Ocupante de automóvil lesionado en otros accidentes de transporte, y en los no especificados', @id_aguda, 0, 'Categoría CIE-10 V49: Ocupante de automóvil lesionado en otros accidentes de transporte, y en los no especificados', 1),
('V36', 'Ocupante de vehículo de motor de tres ruedas lesionado por colisión con otros vehículos sin motor', @id_aguda, 0, 'Categoría CIE-10 V36: Ocupante de vehículo de motor de tres ruedas lesionado por colisión con otros vehículos sin motor', 1),
('V37', 'Ocupante de vehículo de motor de tres ruedas lesionado por colisión con objeto fijo o estacionado', @id_aguda, 0, 'Categoría CIE-10 V37: Ocupante de vehículo de motor de tres ruedas lesionado por colisión con objeto fijo o estacionado', 1),
('V38', 'Ocupante de vehículo de motor de tres ruedas lesionado en accidente de transporte sin colisión', @id_aguda, 0, 'Categoría CIE-10 V38: Ocupante de vehículo de motor de tres ruedas lesionado en accidente de transporte sin colisión', 1),
('V39', 'Ocupante de vehículo de motor de tres ruedas lesionado en otros accidentes de transporte, y en los no especificados', @id_aguda, 0, 'Categoría CIE-10 V39: Ocupante de vehículo de motor de tres ruedas lesionado en otros accidentes de transporte, y en los no especificados', 1),
('Y52', 'Efectos adversos de agentes que afectan primariamente el sistema cardiovascular', @id_aguda, 0, 'Categoría CIE-10 Y52: Efectos adversos de agentes que afectan primariamente el sistema cardiovascular', 1),
('Y53', 'Efectos adversos de agentes que afectan primariamente el sistema gastrointestinal', @id_aguda, 0, 'Categoría CIE-10 Y53: Efectos adversos de agentes que afectan primariamente el sistema gastrointestinal', 1),
('Y54', 'Efectos adversos de agentes que afectan primariamente el equilibrio hídrico y el metabolismo mineral y del ácido úrico', @id_aguda, 0, 'Categoría CIE-10 Y54: Efectos adversos de agentes que afectan primariamente el equilibrio hídrico y el metabolismo mineral y del ácido úrico', 1),
('Y55', 'Efectos adversos de agentes que actúan primariamente sobre los músculos lisos y estriados y sobre el sistema respiratorio', @id_aguda, 0, 'Categoría CIE-10 Y55: Efectos adversos de agentes que actúan primariamente sobre los músculos lisos y estriados y sobre el sistema respiratorio', 1),
('Y56', 'Efectos adversos de agentes tópicos que afectan primariamente la piel y las membranas mucosas, y drogas oftalmológicas, otorrinolaringológicas y dentales', @id_aguda, 0, 'Categoría CIE-10 Y56: Efectos adversos de agentes tópicos que afectan primariamente la piel y las membranas mucosas, y drogas oftalmológicas, otorrinolaringológicas y dentales', 1),
('Y57', 'Efectos adversos de otras drogas y medicamentos, y los no especificados', @id_aguda, 0, 'Categoría CIE-10 Y57: Efectos adversos de otras drogas y medicamentos, y los no especificados', 1),
('Y58', 'Efectos adversos de vacunas bacterianas', @id_aguda, 0, 'Categoría CIE-10 Y58: Efectos adversos de vacunas bacterianas', 1),
('Y59', 'Efectos adversos de otras vacunas y sustancias biológicas, y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 Y59: Efectos adversos de otras vacunas y sustancias biológicas, y las no especificadas', 1),
('W04', 'Caída al ser trasladado o sostenido por otras personas', @id_aguda, 0, 'Categoría CIE-10 W04: Caída al ser trasladado o sostenido por otras personas', 1),
('W05', 'Caída que implica silla de ruedas', @id_aguda, 0, 'Categoría CIE-10 W05: Caída que implica silla de ruedas', 1),
('W06', 'Caída que implica cama', @id_aguda, 0, 'Categoría CIE-10 W06: Caída que implica cama', 1),
('W07', 'Caída que implica silla', @id_aguda, 0, 'Categoría CIE-10 W07: Caída que implica silla', 1),
('W08', 'Caída que implica otro mueble', @id_aguda, 0, 'Categoría CIE-10 W08: Caída que implica otro mueble', 1),
('W09', 'Caída que implica equipos para juegos infantiles', @id_aguda, 0, 'Categoría CIE-10 W09: Caída que implica equipos para juegos infantiles', 1),
('Y76', 'Dispositivos ginecológicos y obstétricos asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y76: Dispositivos ginecológicos y obstétricos asociados con incidentes adversos', 1),
('Y77', 'Dispositivos oftálmicos asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y77: Dispositivos oftálmicos asociados con incidentes adversos', 1),
('Y78', 'Aparatos radiológicos asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y78: Aparatos radiológicos asociados con incidentes adversos', 1),
('Y79', 'Dispositivos ortopédicos asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y79: Dispositivos ortopédicos asociados con incidentes adversos', 1),
('Y80', 'Aparatos de medicina física asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y80: Aparatos de medicina física asociados con incidentes adversos', 1),
('Y81', 'Dispositivos de cirugía general y plástica asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y81: Dispositivos de cirugía general y plástica asociados con incidentes adversos', 1),
('Y82', 'Otros dispositivos médicos, y los no especificados, asociados con incidentes adversos', @id_aguda, 0, 'Categoría CIE-10 Y82: Otros dispositivos médicos, y los no especificados, asociados con incidentes adversos', 1),
('V69', 'Ocupante de vehículo de transporte pesado lesionado en otros accidentes de transporte, y en los no especificados', @id_aguda, 0, 'Categoría CIE-10 V69: Ocupante de vehículo de transporte pesado lesionado en otros accidentes de transporte, y en los no especificados', 1),
('W10', 'Caída en o desde escalera y escalones', @id_aguda, 0, 'Categoría CIE-10 W10: Caída en o desde escalera y escalones', 1),
('W11', 'Caída en o desde escaleras manuales', @id_aguda, 0, 'Categoría CIE-10 W11: Caída en o desde escaleras manuales', 1),
('W12', 'Caída en o desde andamio', @id_aguda, 0, 'Categoría CIE-10 W12: Caída en o desde andamio', 1),
('W13', 'Caída desde, fuera o a través de un edificio u otra construcción', @id_aguda, 0, 'Categoría CIE-10 W13: Caída desde, fuera o a través de un edificio u otra construcción', 1),
('W14', 'Caída desde un árbol', @id_aguda, 0, 'Categoría CIE-10 W14: Caída desde un árbol', 1),
('W15', 'Caída desde peñasco', @id_aguda, 0, 'Categoría CIE-10 W15: Caída desde peñasco', 1),
('W16', 'Salto o zambullida dentro del agua que causa otro traumatismo sin sumersión o ahogamiento', @id_aguda, 0, 'Categoría CIE-10 W16: Salto o zambullida dentro del agua que causa otro traumatismo sin sumersión o ahogamiento', 1),
('W17', 'Otras caídas de un nivel a otro', @id_aguda, 0, 'Categoría CIE-10 W17: Otras caídas de un nivel a otro', 1),
('W18', 'Otras caídas en el mismo nivel', @id_aguda, 0, 'Categoría CIE-10 W18: Otras caídas en el mismo nivel', 1),
('W19', 'Caída no especificada', @id_aguda, 0, 'Categoría CIE-10 W19: Caída no especificada', 1),
('W75', 'Sofocación y estrangulamiento accidental en la cama', @id_aguda, 0, 'Categoría CIE-10 W75: Sofocación y estrangulamiento accidental en la cama', 1),
('W76', 'Otros estrangulamientos y ahorcamientos accidentales', @id_aguda, 0, 'Categoría CIE-10 W76: Otros estrangulamientos y ahorcamientos accidentales', 1),
('W77', 'Obstrucción de la respiración debida a hundimiento, caída de tierra u otras sustancias', @id_aguda, 0, 'Categoría CIE-10 W77: Obstrucción de la respiración debida a hundimiento, caída de tierra u otras sustancias', 1),
('W78', 'Inhalación de contenidos gástricos', @id_aguda, 0, 'Categoría CIE-10 W78: Inhalación de contenidos gástricos', 1),
('W79', 'Inhalación e ingestión de alimento que causa obstrucción de las vías respiratorias', @id_aguda, 0, 'Categoría CIE-10 W79: Inhalación e ingestión de alimento que causa obstrucción de las vías respiratorias', 1),
('W65', 'Ahogamiento y sumersión mientras se está en la bañera', @id_aguda, 0, 'Categoría CIE-10 W65: Ahogamiento y sumersión mientras se está en la bañera', 1),
('W66', 'Ahogamiento y sumersión consecutivos a caída en la bañera', @id_aguda, 0, 'Categoría CIE-10 W66: Ahogamiento y sumersión consecutivos a caída en la bañera', 1),
('W67', 'Ahogamiento y sumersión mientras se está en una piscina', @id_aguda, 0, 'Categoría CIE-10 W67: Ahogamiento y sumersión mientras se está en una piscina', 1),
('W68', 'Ahogamiento y sumersión consecutivos a caída en una piscina', @id_aguda, 0, 'Categoría CIE-10 W68: Ahogamiento y sumersión consecutivos a caída en una piscina', 1),
('W50', 'Aporreo, golpe, mordedura, patada, rasguño o torcedura infligidos por otra persona', @id_aguda, 0, 'Categoría CIE-10 W50: Aporreo, golpe, mordedura, patada, rasguño o torcedura infligidos por otra persona', 1),
('W51', 'Choque o empellón contra otra persona', @id_aguda, 0, 'Categoría CIE-10 W51: Choque o empellón contra otra persona', 1),
('W52', 'Persona aplastada, empujada o pisoteada por una multitud o estampida humana', @id_aguda, 0, 'Categoría CIE-10 W52: Persona aplastada, empujada o pisoteada por una multitud o estampida humana', 1),
('W53', 'Mordedura de rata', @id_aguda, 0, 'Categoría CIE-10 W53: Mordedura de rata', 1),
('W54', 'Mordedura o ataque de perro', @id_aguda, 0, 'Categoría CIE-10 W54: Mordedura o ataque de perro', 1),
('W55', 'Mordedura o ataque de otros mamíferos', @id_aguda, 0, 'Categoría CIE-10 W55: Mordedura o ataque de otros mamíferos', 1),
('W56', 'Contacto traumático con animales marinos', @id_aguda, 0, 'Categoría CIE-10 W56: Contacto traumático con animales marinos', 1),
('W20', 'Golpe por objeto arrojado, proyectado o que cae', @id_aguda, 0, 'Categoría CIE-10 W20: Golpe por objeto arrojado, proyectado o que cae', 1),
('W21', 'Golpe contra o golpeado por equipo para deportes', @id_aguda, 0, 'Categoría CIE-10 W21: Golpe contra o golpeado por equipo para deportes', 1),
('W22', 'Golpe contra o golpeado por otros objetos', @id_aguda, 0, 'Categoría CIE-10 W22: Golpe contra o golpeado por otros objetos', 1),
('W23', 'Atrapado, aplastado, trabado o apretado en o entre objetos', @id_aguda, 0, 'Categoría CIE-10 W23: Atrapado, aplastado, trabado o apretado en o entre objetos', 1),
('W24', 'Contacto traumático con dispositivos de elevación y transmisión, no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 W24: Contacto traumático con dispositivos de elevación y transmisión, no clasificados en otra parte', 1),
('W25', 'Contacto traumático con vidrio cortante', @id_aguda, 0, 'Categoría CIE-10 W25: Contacto traumático con vidrio cortante', 1),
('W80', 'Inhalación e ingestión de otros objetos que causan obstrucción de las vías respiratorias', @id_aguda, 0, 'Categoría CIE-10 W80: Inhalación e ingestión de otros objetos que causan obstrucción de las vías respiratorias', 1),
('W81', 'Confinado o atrapado en un ambiente con bajo contenido de oxígeno', @id_aguda, 0, 'Categoría CIE-10 W81: Confinado o atrapado en un ambiente con bajo contenido de oxígeno', 1),
('W83', 'Otras obstrucciones especificadas de la respiración', @id_aguda, 0, 'Categoría CIE-10 W83: Otras obstrucciones especificadas de la respiración', 1),
('W84', 'Obstrucción no especificada de la respiración', @id_aguda, 0, 'Categoría CIE-10 W84: Obstrucción no especificada de la respiración', 1),
('W69', 'Ahogamiento y sumersión mientras se está en aguas naturales', @id_aguda, 0, 'Categoría CIE-10 W69: Ahogamiento y sumersión mientras se está en aguas naturales', 1),
('W70', 'Ahogamiento y sumersión posterior a caída en aguas naturales', @id_aguda, 0, 'Categoría CIE-10 W70: Ahogamiento y sumersión posterior a caída en aguas naturales', 1),
('W73', 'Otros ahogamientos y sumersiones especificados', @id_aguda, 0, 'Categoría CIE-10 W73: Otros ahogamientos y sumersiones especificados', 1),
('W74', 'Ahogamiento y sumersión no especificados', @id_aguda, 0, 'Categoría CIE-10 W74: Ahogamiento y sumersión no especificados', 1),
('W57', 'Mordedura o picadura de insectos y otros artrópodos no venenosos', @id_aguda, 0, 'Categoría CIE-10 W57: Mordedura o picadura de insectos y otros artrópodos no venenosos', 1),
('W58', 'Mordedura o ataque de cocodrilo o caimán', @id_aguda, 0, 'Categoría CIE-10 W58: Mordedura o ataque de cocodrilo o caimán', 1),
('W59', 'Mordedura o aplastamiento por otros reptiles', @id_aguda, 0, 'Categoría CIE-10 W59: Mordedura o aplastamiento por otros reptiles', 1),
('W60', 'Contacto traumático con aguijones, espinas u hojas cortantes de plantas', @id_aguda, 0, 'Categoría CIE-10 W60: Contacto traumático con aguijones, espinas u hojas cortantes de plantas', 1),
('W64', 'Exposición a otras fuerzas mecánicas animadas, y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 W64: Exposición a otras fuerzas mecánicas animadas, y las no especificadas', 1),
('W26', 'Contacto traumático con cuchillo, espada, daga o puñal', @id_aguda, 0, 'Categoría CIE-10 W26: Contacto traumático con cuchillo, espada, daga o puñal', 1),
('W27', 'Contacto traumático con herramientas manuales sin motor', @id_aguda, 0, 'Categoría CIE-10 W27: Contacto traumático con herramientas manuales sin motor', 1),
('W28', 'Contacto traumático con cortadora de césped, con motor', @id_aguda, 0, 'Categoría CIE-10 W28: Contacto traumático con cortadora de césped, con motor', 1),
('W29', 'Contacto traumático con otras herramientas manuales y artefactos del hogar, con motor', @id_aguda, 0, 'Categoría CIE-10 W29: Contacto traumático con otras herramientas manuales y artefactos del hogar, con motor', 1),
('W30', 'Contacto traumático con maquinaria agrícola', @id_aguda, 0, 'Categoría CIE-10 W30: Contacto traumático con maquinaria agrícola', 1),
('W31', 'Contacto traumático con otras maquinarias, y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 W31: Contacto traumático con otras maquinarias, y las no especificadas', 1),
('W32', 'Disparo de arma corta', @id_aguda, 0, 'Categoría CIE-10 W32: Disparo de arma corta', 1),
('W33', 'Disparo de rifle, escopeta y arma larga', @id_aguda, 0, 'Categoría CIE-10 W33: Disparo de rifle, escopeta y arma larga', 1),
('W34', 'Disparo de otras armas de fuego, y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 W34: Disparo de otras armas de fuego, y las no especificadas', 1),
('W35', 'Explosión y rotura de caldera', @id_aguda, 0, 'Categoría CIE-10 W35: Explosión y rotura de caldera', 1),
('W36', 'Explosión y rotura de cilindro con gas', @id_aguda, 0, 'Categoría CIE-10 W36: Explosión y rotura de cilindro con gas', 1),
('X58', 'Exposición a otros factores especificados', @id_aguda, 0, 'Categoría CIE-10 X58: Exposición a otros factores especificados', 1),
('X59', 'Exposición a factores no especificados', @id_aguda, 0, 'Categoría CIE-10 X59: Exposición a factores no especificados', 1),
('X50', 'Exceso de esfuerzo y movimientos extenuantes y repetitivos', @id_aguda, 0, 'Categoría CIE-10 X50: Exceso de esfuerzo y movimientos extenuantes y repetitivos', 1),
('X51', 'Viajes y desplazamientos', @id_aguda, 0, 'Categoría CIE-10 X51: Viajes y desplazamientos', 1),
('X52', 'Permanencia prolongada en ambiente sin gravedad', @id_aguda, 0, 'Categoría CIE-10 X52: Permanencia prolongada en ambiente sin gravedad', 1),
('X53', 'Privación de alimentos', @id_aguda, 0, 'Categoría CIE-10 X53: Privación de alimentos', 1),
('X54', 'Privación de agua', @id_aguda, 0, 'Categoría CIE-10 X54: Privación de agua', 1),
('X57', 'Privación no especificada', @id_aguda, 0, 'Categoría CIE-10 X57: Privación no especificada', 1),
('X40', 'Envenenamiento accidental por, y exposición a analgésicos no narcóticos, antipiréticos y antirreumáticos', @id_aguda, 0, 'Categoría CIE-10 X40: Envenenamiento accidental por, y exposición a analgésicos no narcóticos, antipiréticos y antirreumáticos', 1),
('X41', 'Envenenamiento accidental por, y exposición a drogas antiepilépticas, sedantes, hipnóticas, antiparkinsonianas y psicotrópicas, no clasificadas en otra parte', @id_aguda, 0, 'Categoría CIE-10 X41: Envenenamiento accidental por, y exposición a drogas antiepilépticas, sedantes, hipnóticas, antiparkinsonianas y psicotrópicas, no clasificadas en otra parte', 1),
('X42', 'Envenenamiento accidental por, y exposición a narcóticos y psicodislépticos [alucinógenos], no clasificados en otra parte', @id_aguda, 0, 'Categoría CIE-10 X42: Envenenamiento accidental por, y exposición a narcóticos y psicodislépticos [alucinógenos], no clasificados en otra parte', 1),
('X43', 'Envenenamiento accidental por, y exposición a otras drogas que actúan sobre el sistema nervioso autónomo', @id_aguda, 0, 'Categoría CIE-10 X43: Envenenamiento accidental por, y exposición a otras drogas que actúan sobre el sistema nervioso autónomo', 1),
('X44', 'Envenenamiento accidental por, y exposición a otras drogas, medicamentos y sustancias biológicas, y los no especificados', @id_aguda, 0, 'Categoría CIE-10 X44: Envenenamiento accidental por, y exposición a otras drogas, medicamentos y sustancias biológicas, y los no especificados', 1),
('X45', 'Envenenamiento accidental por, y exposición al alcohol', @id_aguda, 0, 'Categoría CIE-10 X45: Envenenamiento accidental por, y exposición al alcohol', 1),
('X30', 'Exposición al calor natural excesivo', @id_aguda, 0, 'Categoría CIE-10 X30: Exposición al calor natural excesivo', 1),
('X31', 'Exposición al frío natural excesivo', @id_aguda, 0, 'Categoría CIE-10 X31: Exposición al frío natural excesivo', 1),
('X32', 'Exposición a rayos solares', @id_aguda, 0, 'Categoría CIE-10 X32: Exposición a rayos solares', 1),
('X33', 'Víctima de rayo', @id_aguda, 0, 'Categoría CIE-10 X33: Víctima de rayo', 1),
('W37', 'Explosión y rotura de neumático, tubo o manguera de goma presurizada', @id_aguda, 0, 'Categoría CIE-10 W37: Explosión y rotura de neumático, tubo o manguera de goma presurizada', 1),
('W38', 'Explosión y rotura de otros dispositivos presurizados especificados', @id_aguda, 0, 'Categoría CIE-10 W38: Explosión y rotura de otros dispositivos presurizados especificados', 1),
('W39', 'Explosión de fuegos artificiales', @id_aguda, 0, 'Categoría CIE-10 W39: Explosión de fuegos artificiales', 1),
('W40', 'Explosión de otros materiales', @id_aguda, 0, 'Categoría CIE-10 W40: Explosión de otros materiales', 1),
('W41', 'Exposición a chorro de alta presión', @id_aguda, 0, 'Categoría CIE-10 W41: Exposición a chorro de alta presión', 1),
('W42', 'Exposición al ruido', @id_aguda, 0, 'Categoría CIE-10 W42: Exposición al ruido', 1),
('W43', 'Exposición a vibraciones', @id_aguda, 0, 'Categoría CIE-10 W43: Exposición a vibraciones', 1),
('W44', 'Cuerpo extraño que penetra por el ojo u orificio natural', @id_aguda, 0, 'Categoría CIE-10 W44: Cuerpo extraño que penetra por el ojo u orificio natural', 1),
('X20', 'Contacto traumático con serpientes y lagartos venenosos', @id_aguda, 0, 'Categoría CIE-10 X20: Contacto traumático con serpientes y lagartos venenosos', 1),
('X21', 'Contacto traumático con arañas venenosas', @id_aguda, 0, 'Categoría CIE-10 X21: Contacto traumático con arañas venenosas', 1),
('X22', 'Contacto traumático con escorpión', @id_aguda, 0, 'Categoría CIE-10 X22: Contacto traumático con escorpión', 1),
('X23', 'Contacto traumático con avispones, avispas y abejas', @id_aguda, 0, 'Categoría CIE-10 X23: Contacto traumático con avispones, avispas y abejas', 1),
('X24', 'Contacto traumático con centípodos y miriápodos venenosos (tropicales)', @id_aguda, 0, 'Categoría CIE-10 X24: Contacto traumático con centípodos y miriápodos venenosos (tropicales)', 1),
('X25', 'Contacto traumático con otros artrópodos venenosos', @id_aguda, 0, 'Categoría CIE-10 X25: Contacto traumático con otros artrópodos venenosos', 1),
('X10', 'Contacto con bebidas, alimentos, grasas y aceites para cocinar, calientes', @id_aguda, 0, 'Categoría CIE-10 X10: Contacto con bebidas, alimentos, grasas y aceites para cocinar, calientes', 1),
('X11', 'Contacto con agua caliente corriente', @id_aguda, 0, 'Categoría CIE-10 X11: Contacto con agua caliente corriente', 1),
('X12', 'Contacto con otros líquidos calientes', @id_aguda, 0, 'Categoría CIE-10 X12: Contacto con otros líquidos calientes', 1),
('X13', 'Contacto con vapor de agua y otros vapores calientes', @id_aguda, 0, 'Categoría CIE-10 X13: Contacto con vapor de agua y otros vapores calientes', 1),
('X14', 'Contacto con aire y gases calientes', @id_aguda, 0, 'Categoría CIE-10 X14: Contacto con aire y gases calientes', 1),
('X15', 'Contacto con utensilios domésticos calientes', @id_aguda, 0, 'Categoría CIE-10 X15: Contacto con utensilios domésticos calientes', 1),
('X16', 'Contacto con radiadores, cañerías y artefactos para calefacción, calientes', @id_aguda, 0, 'Categoría CIE-10 X16: Contacto con radiadores, cañerías y artefactos para calefacción, calientes', 1),
('X00', 'Exposición a fuego no controlado en edificio u otra construcción', @id_aguda, 0, 'Categoría CIE-10 X00: Exposición a fuego no controlado en edificio u otra construcción', 1),
('X01', 'Exposición a fuego no controlado en lugar que no es edificio u otra construcción', @id_aguda, 0, 'Categoría CIE-10 X01: Exposición a fuego no controlado en lugar que no es edificio u otra construcción', 1),
('X02', 'Exposición a fuego controlado en edificio u otra construcción', @id_aguda, 0, 'Categoría CIE-10 X02: Exposición a fuego controlado en edificio u otra construcción', 1),
('W85', 'Exposición a líneas de transmisión eléctrica', @id_aguda, 0, 'Categoría CIE-10 W85: Exposición a líneas de transmisión eléctrica', 1),
('W86', 'Exposición a otras corrientes eléctricas especificadas', @id_aguda, 0, 'Categoría CIE-10 W86: Exposición a otras corrientes eléctricas especificadas', 1),
('W87', 'Exposición a corriente eléctrica no especificada', @id_aguda, 0, 'Categoría CIE-10 W87: Exposición a corriente eléctrica no especificada', 1),
('W88', 'Exposición a radiación ionizante', @id_aguda, 0, 'Categoría CIE-10 W88: Exposición a radiación ionizante', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);

INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES
('X46', 'Envenenamiento accidental por, y exposición a disolventes orgánicos e hidrocarburos halogenados y sus vapores', @id_aguda, 0, 'Categoría CIE-10 X46: Envenenamiento accidental por, y exposición a disolventes orgánicos e hidrocarburos halogenados y sus vapores', 1),
('X47', 'Envenenamiento accidental por, y exposición a otros gases y vapores', @id_aguda, 0, 'Categoría CIE-10 X47: Envenenamiento accidental por, y exposición a otros gases y vapores', 1),
('X48', 'Envenenamiento accidental por, y exposición a plaguicidas', @id_aguda, 0, 'Categoría CIE-10 X48: Envenenamiento accidental por, y exposición a plaguicidas', 1),
('X49', 'Envenenamiento accidental por, y exposición a otros productos químicos y sustancias nocivas, y los no especificados', @id_aguda, 0, 'Categoría CIE-10 X49: Envenenamiento accidental por, y exposición a otros productos químicos y sustancias nocivas, y los no especificados', 1),
('X34', 'Víctima de terremoto', @id_aguda, 0, 'Categoría CIE-10 X34: Víctima de terremoto', 1),
('X35', 'Víctima de erupción volcánica', @id_aguda, 0, 'Categoría CIE-10 X35: Víctima de erupción volcánica', 1),
('X36', 'Víctima de avalancha, derrumbe y otros movimientos de tierra', @id_aguda, 0, 'Categoría CIE-10 X36: Víctima de avalancha, derrumbe y otros movimientos de tierra', 1),
('W45', 'Cuerpo extraño que penetra a través de la piel', @id_aguda, 0, 'Categoría CIE-10 W45: Cuerpo extraño que penetra a través de la piel', 1),
('W46', 'Contacto traumático con aguja hipodérmica', @id_aguda, 0, 'Categoría CIE-10 W46: Contacto traumático con aguja hipodérmica', 1),
('X26', 'Contacto traumático con animales y plantas marinas venenosos', @id_aguda, 0, 'Categoría CIE-10 X26: Contacto traumático con animales y plantas marinas venenosos', 1),
('X27', 'Contacto traumático con otros animales venenosos especificados', @id_aguda, 0, 'Categoría CIE-10 X27: Contacto traumático con otros animales venenosos especificados', 1),
('X28', 'Contacto traumático con otras plantas venenosas especificadas', @id_aguda, 0, 'Categoría CIE-10 X28: Contacto traumático con otras plantas venenosas especificadas', 1),
('X29', 'Contacto traumático con animales y plantas venenosos no especificados', @id_aguda, 0, 'Categoría CIE-10 X29: Contacto traumático con animales y plantas venenosos no especificados', 1),
('X17', 'Contacto con máquinas, motores y herramientas calientes', @id_aguda, 0, 'Categoría CIE-10 X17: Contacto con máquinas, motores y herramientas calientes', 1),
('X18', 'Contacto con otros metales calientes', @id_aguda, 0, 'Categoría CIE-10 X18: Contacto con otros metales calientes', 1),
('X19', 'Contacto con otras sustancias calientes, y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 X19: Contacto con otras sustancias calientes, y las no especificadas', 1),
('X03', 'Exposición a fuego controlado en lugar que no es edificio u otra construcción', @id_aguda, 0, 'Categoría CIE-10 X03: Exposición a fuego controlado en lugar que no es edificio u otra construcción', 1),
('X04', 'Exposición a ignición de material altamente inflamable', @id_aguda, 0, 'Categoría CIE-10 X04: Exposición a ignición de material altamente inflamable', 1),
('X05', 'Exposición a ignición o fusión de ropas de dormir', @id_aguda, 0, 'Categoría CIE-10 X05: Exposición a ignición o fusión de ropas de dormir', 1),
('X06', 'Exposición a ignición o fusión de otras ropas y accesorios', @id_aguda, 0, 'Categoría CIE-10 X06: Exposición a ignición o fusión de otras ropas y accesorios', 1),
('X08', 'Exposición a otros humos, fuegos o llamas especificados', @id_aguda, 0, 'Categoría CIE-10 X08: Exposición a otros humos, fuegos o llamas especificados', 1),
('X09', 'Exposición a humos, fuegos o llamas no especificados', @id_aguda, 0, 'Categoría CIE-10 X09: Exposición a humos, fuegos o llamas no especificados', 1),
('W89', 'Exposición a fuente de luz visible y ultravioleta, de origen artificial', @id_aguda, 0, 'Categoría CIE-10 W89: Exposición a fuente de luz visible y ultravioleta, de origen artificial', 1),
('W90', 'Exposición a otros tipos de radiación no ionizante', @id_aguda, 0, 'Categoría CIE-10 W90: Exposición a otros tipos de radiación no ionizante', 1),
('W91', 'Exposición a radiación de tipo no especificado', @id_aguda, 0, 'Categoría CIE-10 W91: Exposición a radiación de tipo no especificado', 1),
('W92', 'Exposición a calor excesivo de origen artificial', @id_aguda, 0, 'Categoría CIE-10 W92: Exposición a calor excesivo de origen artificial', 1),
('W93', 'Exposición a frío excesivo de origen artificial', @id_aguda, 0, 'Categoría CIE-10 W93: Exposición a frío excesivo de origen artificial', 1),
('W94', 'Exposición a presión de aire alta y baja y a cambios en la presión del aire', @id_aguda, 0, 'Categoría CIE-10 W94: Exposición a presión de aire alta y baja y a cambios en la presión del aire', 1),
('X37', 'Víctima de tormenta cataclísmica', @id_aguda, 0, 'Categoría CIE-10 X37: Víctima de tormenta cataclísmica', 1),
('X38', 'Víctima de inundación', @id_aguda, 0, 'Categoría CIE-10 X38: Víctima de inundación', 1),
('X39', 'Exposición a otras fuerzas de la naturaleza, y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 X39: Exposición a otras fuerzas de la naturaleza, y las no especificadas', 1),
('W49', 'Exposición a otras fuerzas mecánicas inanimadas, y las no especificadas', @id_aguda, 0, 'Categoría CIE-10 W49: Exposición a otras fuerzas mecánicas inanimadas, y las no especificadas', 1),
('W99', 'Exposición a otros factores ambientales y a los no especificados, de origen artificial', @id_aguda, 0, 'Categoría CIE-10 W99: Exposición a otros factores ambientales y a los no especificados, de origen artificial', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);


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
GRANT EXECUTE ON PROCEDURE control_medicamentos_red.sp_procesar_despacho_fefo_linea TO 'app_salud_user'@'%';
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
GRANT EXECUTE ON PROCEDURE control_medicamentos_red.sp_procesar_despacho_fefo_linea TO 'app_salud_user'@'localhost';
GRANT EXECUTE ON PROCEDURE control_medicamentos_red.sp_registrar_cambio_campo TO 'app_salud_user'@'localhost';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_caducidad_lote TO 'app_salud_user'@'localhost';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_nivel_stock TO 'app_salud_user'@'localhost';

CREATE USER IF NOT EXISTS 'backup_salud_user'@'%' IDENTIFIED BY 'backup_password_seguro_2026';
CREATE USER IF NOT EXISTS 'backup_salud_user'@'localhost' IDENTIFIED BY 'backup_password_seguro_2026';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'backup_salud_user'@'%';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'backup_salud_user'@'localhost';
GRANT SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES ON control_medicamentos_red.* TO 'backup_salud_user'@'%';
GRANT SELECT ON mysql.proc TO 'backup_salud_user'@'%';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_caducidad_lote TO 'backup_salud_user'@'%';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_nivel_stock TO 'backup_salud_user'@'%';
GRANT SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES ON control_medicamentos_red.* TO 'backup_salud_user'@'localhost';
GRANT SELECT ON mysql.proc TO 'backup_salud_user'@'localhost';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_caducidad_lote TO 'backup_salud_user'@'localhost';
GRANT EXECUTE ON FUNCTION control_medicamentos_red.fn_evaluar_nivel_stock TO 'backup_salud_user'@'localhost';

FLUSH PRIVILEGES;
