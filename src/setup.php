<?php
// src/setup.php
// Asistente de Inicialización de Primer Arranque (Setup Inicial)
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/auditoria.php';

$pdo = getDB();

// 1. Kill-Switch Irreversible: si ya existen usuarios registrados, el setup queda permanentemente desactivado
if (contarUsuariosRegistrados($pdo) > 0) {
    establecerMensajeError('El asistente de instalación inicial ha sido desactivado permanentemente por motivos de seguridad institucional.');
    header('Location: login.php');
    exit;
}

$error = null;

// 2. Procesar Inicialización (Acción Rápida de Demostración o Formulario Manual)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrfToken(inputStr($_POST, 'csrf_token'))) {
        $error = 'Sesión de formulario expirada o inválida. Recargue la página e intente nuevamente.';
    } else {
        $accion = inputStr($_POST, 'accion', 'manual');

        if ($accion === 'quick_demo') {
        // Inicialización Rápida en 1 Clic con credenciales canónicas de prueba
        $pdo->beginTransaction();
        try {
            // 1. Aprovisionar Ambulatorios Iniciales en Mérida si aún no existen
            $stmtCentros = $pdo->query("SELECT COUNT(*) FROM centros_salud");
            if ((int)$stmtCentros->fetchColumn() === 0) {
                $pdo->exec("
                    INSERT INTO centros_salud (id, codigo_sicm, nombre, tipo_centro_id, medico_director, horario_atencion, direccion, telefono_principal, activo) VALUES
                    (1, 'AMB-MER-001', 'Ambulatorio Urbano III El Llano', 3, 'Dr. Carlos Mendoza (MPPS 45.120)', '24 Horas / Emergencia Continua', 'Av. 3 Independencia, Sector El Llano, Mérida', '0274-2521100', 1),
                    (2, 'AMB-MER-002', 'Ambulatorio Urbano II Santa Rosa', 2, 'Dra. Elena Rivas (MPPS 52.880)', 'Lunes a Viernes 7:00 AM - 7:00 PM', 'Sector La Hechicera / Santa Rosa, Mérida', '0274-2443210', 1),
                    (3, 'AMB-MER-003', 'Ambulatorio Urbano III Belén', 3, 'Dr. Roberto Briceño (MPPS 39.410)', '24 Horas / Guardias Rotativas', 'Calle 16 entre Av. 7 y 8, Sector Belén, Mérida', '0274-2510988', 1)
                    ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);
                ");

                $pdo->exec("
                    INSERT INTO centro_recursos (centro_salud_id, recurso_id, operativo, detalle_capacidad) VALUES
                    (1, 1, 1, 'Refrigerador médico Haier Biomedical 350L'),
                    (1, 2, 1, 'Generador Cummins 30 kVA Diésel con ATS'),
                    (1, 3, 1, 'Unidad de Rescate Soporte Avanzado Toyota'),
                    (2, 1, 1, 'Refrigerador vertical 180L con monitoreo digital'),
                    (2, 5, 1, 'Atención farmacéutica ambulatoria continua'),
                    (3, 1, 1, 'Nevera horizontal grado farmacéutico 300L'),
                    (3, 2, 1, 'Generador auxiliar 25 kVA'),
                    (3, 4, 1, 'Autoclave digital a vapor 50L')
                    ON DUPLICATE KEY UPDATE operativo = VALUES(operativo);
                ");
            }

            // 2. Aprovisionar 3 Cuentas Canónicas con contraseña unificada 'prueba123'
            $passHashComun = password_hash('prueba123', PASSWORD_DEFAULT);

            // Determinar rol para supervisión / director médico (rol_auditor o rol secundario)
            $stmtRolSup = $pdo->query("SELECT id FROM roles WHERE nombre IN ('rol_auditor', 'rol_supervisor') ORDER BY id ASC LIMIT 1");
            $rolSupervisorId = (int)($stmtRolSup->fetchColumn() ?: 3);

            $stmtRolFarm = $pdo->query("SELECT id FROM roles WHERE nombre = 'rol_farmaceuta' LIMIT 1");
            $rolFarmaciaId = (int)($stmtRolFarm->fetchColumn() ?: 2);

            // 2.1 Administrador Central (rol_admin = 1)
            $stmtAdmin = $pdo->prepare("
                INSERT INTO usuarios (id, nombre, email, cedula, telefono, matricula_sacs, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta, intentos_fallidos, bloqueado_hasta)
                VALUES (1, 'Administrador Central', 'admin@salud.prueba.ve', 'V-10234567', '0414-7501100', NULL, :pass, 1, NULL, 1, 1, 'ACTIVO', 0, NULL)
                ON DUPLICATE KEY UPDATE 
                    nombre = VALUES(nombre), 
                    cedula = VALUES(cedula),
                    telefono = VALUES(telefono),
                    password_hash = VALUES(password_hash), 
                    rol_id = VALUES(rol_id), 
                    activo = 1,
                    session_version = 1,
                    estado_cuenta = 'ACTIVO',
                    intentos_fallidos = 0,
                    bloqueado_hasta = NULL
            ");
            $stmtAdmin->execute([':pass' => $passHashComun]);
            $nuevoAdminId = 1;

            // 2.2 Director Médico / Supervisor Municipal
            $stmtDirector = $pdo->prepare("
                INSERT INTO usuarios (id, nombre, email, cedula, telefono, matricula_sacs, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta, intentos_fallidos, bloqueado_hasta)
                VALUES (2, 'Dr. Carlos Mendoza', 'director@salud.prueba.ve', 'V-12456789', '0412-5558899', 'MPPS-AUD-45120', :pass, :rol, NULL, 1, 1, 'ACTIVO', 0, NULL)
                ON DUPLICATE KEY UPDATE 
                    nombre = VALUES(nombre), 
                    cedula = VALUES(cedula),
                    telefono = VALUES(telefono),
                    matricula_sacs = VALUES(matricula_sacs),
                    password_hash = VALUES(password_hash), 
                    rol_id = VALUES(rol_id), 
                    activo = 1,
                    session_version = 1,
                    estado_cuenta = 'ACTIVO',
                    intentos_fallidos = 0,
                    bloqueado_hasta = NULL
            ");
            $stmtDirector->execute([
                ':pass' => $passHashComun,
                ':rol'  => $rolSupervisorId
            ]);

            // 2.3 Farmaceuta Asistencial (Ambulatorio El Llano, centro_id = 1)
            $stmtFarm = $pdo->prepare("
                INSERT INTO usuarios (id, nombre, email, cedula, telefono, matricula_sacs, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta, intentos_fallidos, bloqueado_hasta)
                VALUES (3, 'Lcda. Elena Farmaceuta', 'farmacia.llano@salud.prueba.ve', 'V-15890123', '0424-7123456', 'SACS-FAR-09412', :pass, :rol, 1, 1, 1, 'ACTIVO', 0, NULL)
                ON DUPLICATE KEY UPDATE 
                    nombre = VALUES(nombre), 
                    cedula = VALUES(cedula),
                    telefono = VALUES(telefono),
                    matricula_sacs = VALUES(matricula_sacs),
                    password_hash = VALUES(password_hash), 
                    rol_id = VALUES(rol_id), 
                    centro_salud_id = 1, 
                    activo = 1,
                    session_version = 1,
                    estado_cuenta = 'ACTIVO',
                    intentos_fallidos = 0,
                    bloqueado_hasta = NULL
            ");
            $stmtFarm->execute([
                ':pass' => $passHashComun,
                ':rol'  => $rolFarmaciaId
            ]);

            // 3. Auditoría Forense
            registrarAuditoria($pdo, $nuevoAdminId, 'INICIALIZAR_SISTEMA', 'usuarios', $nuevoAdminId, [
                'evento'       => 'Inicialización Rápida en 1 Clic con Red Asistencial y Cuentas de Prueba',
                'admin_email'  => 'admin@salud.prueba.ve',
                'cuentas'      => ['admin@salud.prueba.ve', 'director@salud.prueba.ve', 'farmacia.llano@salud.prueba.ve'],
                'modo'         => 'Demostración Asistencial'
            ]);

            $pdo->commit();

            // 4. Autenticar automáticamente al Administrador Central e ingresar directo
            autenticarUsuario($pdo, 'admin@salud.prueba.ve', 'prueba123');

            establecerMensajeExito('Bienvenido. El sistema ha sido inicializado con datos de demostración y 3 cuentas de prueba.');
            header('Location: index.php');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[SICM SETUP QUICK DEMO ERROR]: ' . $e->getMessage());
            $error = 'Ocurrió un error interno durante la inicialización rápida de demostración. Contacte al administrador.';
        }

    } else {
        // Inicialización Manual Tradicional
        // Sanitización y prevención de abuso de inputs
        $nombre     = trim((string)filter_var(inputStr($_POST, 'nombre'), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW));
        $email      = strtolower(trim((string)filter_var(inputStr($_POST, 'email'), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW)));
        $cedula     = trim((string)filter_var(inputStr($_POST, 'cedula'), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW));
        $telefono   = trim((string)filter_var(inputStr($_POST, 'telefono'), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW));
        $password   = inputStr($_POST, 'password');
        $confirm    = inputStr($_POST, 'confirm_password');
        $cargarDemo = isset($_POST['cargar_demo']);

        // Longitudes máximas para evitar buffer overflow y DoS de hashing en Bcrypt
        $nombreLen = mb_strlen($nombre, 'UTF-8');
        $emailLen  = mb_strlen($email, 'UTF-8');
        $passLen   = strlen($password);

        // Batería de validaciones en Backend
        if ($nombreLen < 4 || $nombreLen > 80) {
            $error = 'El nombre completo debe tener entre 4 y 80 caracteres.';
        } elseif (!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s\.\-]{4,80}$/u', $nombre)) {
            $error = 'El nombre solo puede contener letras, espacios, acentos y puntos.';
        } elseif ($emailLen < 5 || $emailLen > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Debe ingresar un correo institucional válido (ej. operador@salud.prueba.ve).';
        } elseif ($passLen < 8) {
            $error = 'La contraseña debe contener al menos 8 caracteres.';
        } elseif ($passLen > 72) {
            $error = 'La contraseña no puede exceder 72 caracteres por límites de seguridad criptográfica.';
        } elseif (!preg_match('/[A-Z]/', $password)) {
            $error = 'La contraseña debe contener al menos una letra mayúscula (A-Z).';
        } elseif (!preg_match('/[a-z]/', $password)) {
            $error = 'La contraseña debe contener al menos una letra minúscula (a-z).';
        } elseif (!preg_match('/[0-9]/', $password)) {
            $error = 'La contraseña debe contener al menos un número (0-9).';
        } elseif (!preg_match('/[!@#$%^&*()_+\-=\[\]{};\':"\\|,.<>\/?]/', $password)) {
            $error = 'La contraseña debe contener al menos un símbolo especial (!@#$%...).';
        } elseif ($password !== $confirm) {
            $error = 'La confirmación de la contraseña no coincide con la original.';
        } else {
            // Ejecución Transaccional Atómica con Auditoría Forense
            $pdo->beginTransaction();
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare("
                    INSERT INTO usuarios (nombre, email, cedula, telefono, matricula_sacs, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta, intentos_fallidos, bloqueado_hasta)
                    VALUES (:nombre, :email, :cedula, :telefono, NULL, :pass, 1, NULL, 1, 1, 'ACTIVO', 0, NULL)
                ");
                $stmt->execute([
                    ':nombre'   => $nombre,
                    ':email'    => $email,
                    ':cedula'   => !empty($cedula) ? $cedula : null,
                    ':telefono' => !empty($telefono) ? $telefono : null,
                    ':pass'     => $hash
                ]);
                $nuevoAdminId = (int)$pdo->lastInsertId();

                if ($cargarDemo) {
                    // 1. Aprovisionar Ambulatorios Iniciales en Mérida si aún no existen
                    $stmtCentros = $pdo->query("SELECT COUNT(*) FROM centros_salud");
                    if ((int)$stmtCentros->fetchColumn() === 0) {
                        $pdo->exec("
                            INSERT INTO centros_salud (id, codigo_sicm, nombre, tipo_centro_id, medico_director, horario_atencion, direccion, telefono_principal, activo) VALUES
                            (1, 'AMB-MER-001', 'Ambulatorio Urbano III El Llano', 3, 'Dr. Carlos Mendoza (MPPS 45.120)', '24 Horas / Emergencia Continua', 'Av. 3 Independencia, Sector El Llano, Mérida', '0274-2521100', 1),
                            (2, 'AMB-MER-002', 'Ambulatorio Urbano II Santa Rosa', 2, 'Dra. Elena Rivas (MPPS 52.880)', 'Lunes a Viernes 7:00 AM - 7:00 PM', 'Sector La Hechicera / Santa Rosa, Mérida', '0274-2443210', 1),
                            (3, 'AMB-MER-003', 'Ambulatorio Urbano III Belén', 3, 'Dr. Roberto Briceño (MPPS 39.410)', '24 Horas / Guardias Rotativas', 'Calle 16 entre Av. 7 y 8, Sector Belén, Mérida', '0274-2510988', 1)
                            ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);
                        ");

                        $pdo->exec("
                            INSERT INTO centro_recursos (centro_salud_id, recurso_id, operativo, detalle_capacidad) VALUES
                            (1, 1, 1, 'Refrigerador médico Haier Biomedical 350L'),
                            (1, 2, 1, 'Generador Cummins 30 kVA Diésel con ATS'),
                            (1, 3, 1, 'Unidad de Rescate Soporte Avanzado Toyota'),
                            (2, 1, 1, 'Refrigerador vertical 180L con monitoreo digital'),
                            (2, 5, 1, 'Atención farmacéutica ambulatoria continua'),
                            (3, 1, 1, 'Nevera horizontal grado farmacéutico 300L'),
                            (3, 2, 1, 'Generador auxiliar 25 kVA'),
                            (3, 4, 1, 'Autoclave digital a vapor 50L')
                            ON DUPLICATE KEY UPDATE operativo = VALUES(operativo);
                        ");
                    }

                    // 2. Operador Farmaceuta de Demostración para validación de perfiles
                    $hashFarm = password_hash('prueba123', PASSWORD_DEFAULT);
                    $stmtFarm = $pdo->prepare("
                        INSERT INTO usuarios (nombre, email, cedula, telefono, matricula_sacs, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta, intentos_fallidos, bloqueado_hasta)
                        VALUES (:nombre, :email, 'V-15890123', '0424-7123456', 'SACS-FAR-09412', :pass, 2, 1, 1, 1, 'ACTIVO', 0, NULL)
                        ON DUPLICATE KEY UPDATE 
                            nombre = VALUES(nombre), 
                            cedula = VALUES(cedula),
                            telefono = VALUES(telefono),
                            matricula_sacs = VALUES(matricula_sacs),
                            password_hash = VALUES(password_hash),
                            activo = 1,
                            session_version = 1,
                            estado_cuenta = 'ACTIVO',
                            intentos_fallidos = 0,
                            bloqueado_hasta = NULL
                    ");
                    $stmtFarm->execute([
                        ':nombre' => 'Lcda. Elena Farmaceuta',
                        ':email'  => 'farmacia.llano@salud.prueba.ve',
                        ':pass'   => $hashFarm
                    ]);
                }

                registrarAuditoria($pdo, $nuevoAdminId, 'INICIALIZAR_SISTEMA', 'usuarios', $nuevoAdminId, [
                    'evento'       => 'Creación del Administrador Central mediante Asistente de Primer Arranque',
                    'nombre'       => $nombre,
                    'email'        => $email,
                    'rol_id'       => 1,
                    'rol_nombre'   => 'rol_admin',
                    'datos_prueba' => $cargarDemo ? 'Red asistencial y operador farmacéutico auxiliar cargados' : 'Instalación limpia'
                ]);

                $pdo->commit();

                // Autenticar automáticamente al nuevo Administrador
                autenticarUsuario($pdo, $email, $password);

                $msgExtra = $cargarDemo ? " Red de ambulatorios y farmaceuta sectorial aprovisionados." : "";
                establecerMensajeExito("Bienvenido. El sistema ha sido inicializado exitosamente con la cuenta de {$nombre}.{$msgExtra}");
                header('Location: index.php');
                exit;

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[SICM SETUP MANUAL ERROR]: ' . $e->getMessage());
                $error = 'Ocurrió un error interno al inicializar la base de datos. Intente nuevamente o contacte al administrador.';
            }
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inicialización | Sistema Integrado de Control de Medicamentos</title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('sicm_theme');
                var theme = (saved === 'dark' || saved === 'light')
                    ? saved
                    : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-bs-theme', theme);
            } catch (e) {
                document.documentElement.setAttribute('data-bs-theme', 'light');
            }
        })();
    </script>
    <link href="public/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="public/css/auth.css?v=<?= filemtime(__DIR__ . '/public/css/auth.css') ?>">
</head>
<body class="setup-layout">

    <div class="setup-container">
        <!-- 1. Encabezado Sobrio y Técnico -->
        <h1 class="auth-title">Sistema Integrado de Control de Medicamentos</h1>
        <div class="auth-subtitle">Red Municipal de Ambulatorios &bull; Configuración Inicial</div>

        <!-- Alerta de Error de Servidor -->
        <?php if ($error): ?>
            <div class="alert-setup" role="alert">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- 2. Bloque de Inicialización Rápida de Demostración -->
        <div class="card bg-light border mb-4 shadow-sm">
            <div class="card-body p-3">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="badge bg-secondary-subtle text-dark border px-2 py-1" style="font-size: 0.75rem;">1 Clic</span>
                    <h2 class="h6 mb-0 text-dark fw-bold">Inicialización Rápida de Demostración</h2>
                </div>
                <p class="text-secondary small mb-2" style="font-size: 0.78rem; line-height: 1.4;">
                    Haga clic para inicializar el sistema con 3 ambulatorios y 3 cuentas preparadas para pruebas:
                </p>
                <div class="p-2 rounded mb-3 font-monospace bg-white border" style="font-size: 0.75rem;">
                    <div class="text-dark mb-1"><span class="text-primary fw-semibold">admin@salud.prueba.ve</span> <span class="text-muted">(Administrador Central)</span></div>
                    <div class="text-dark mb-1"><span class="text-primary fw-semibold">director@salud.prueba.ve</span> <span class="text-muted">(Director Médico)</span></div>
                    <div class="text-dark mb-2"><span class="text-primary fw-semibold">farmacia.llano@salud.prueba.ve</span> <span class="text-muted">(Farmacia Ambulatorio El Llano)</span></div>
                    <div class="pt-1 border-top text-secondary">
                        Contraseña común: <span class="badge bg-light text-dark border font-monospace fw-bold">prueba123</span>
                    </div>
                </div>
                <form action="setup.php" method="POST" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="quick_demo">
                    <button type="submit" class="btn btn-dark w-100 fw-semibold shadow-sm py-2" style="font-size: 0.85rem;">
                        Cargar Datos de Demostración (1 Clic)
                    </button>
                </form>
            </div>
        </div>

        <!-- Divisor Alternativo -->
        <div class="position-relative my-4 text-center">
            <hr style="border-color: #334155;">
            <span class="position-absolute top-50 start-50 translate-middle px-3 text-secondary small" style="background-color: #0f172a; color: #94a3b8 !important;">
                o cree una cuenta manual
            </span>
        </div>

        <!-- 3. Formulario Manual con Validación Reactiva -->
        <form id="form-setup" action="setup.php" method="POST" novalidate autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="manual">
            
            <!-- Nombre Completo -->
            <div class="mb-3">
                <label for="nombre" class="form-label">Nombre completo del Administrador</label>
                <input type="text" class="form-control" id="nombre" name="nombre" 
                    placeholder="Ej. Mikael Pizzi" required maxlength="80" autofocus
                    value="<?= htmlspecialchars(inputStr($_POST, 'nombre')) ?>">
                <div class="feedback-msg" id="nombre-feedback">
                    Debe tener al menos 4 caracteres (solo letras y espacios).
                </div>
            </div>

            <!-- Correo Institucional -->
            <div class="mb-3">
                <label for="email" class="form-label">Correo institucional</label>
                <input type="email" class="form-control" id="email" name="email" 
                    placeholder="operador@salud.prueba.ve" required maxlength="120"
                    value="<?= htmlspecialchars(inputStr($_POST, 'email')) ?>">
                <div class="feedback-msg" id="email-feedback">
                    Debe ingresar un formato de correo válido (ej. usuario@dominio.com).
                </div>
            </div>

            <!-- Identidad Legal y Contacto -->
            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label for="cedula" class="form-label">Cédula de identidad</label>
                    <input type="text" class="form-control font-monospace" id="cedula" name="cedula" 
                        placeholder="V-10234567" maxlength="20"
                        value="<?= htmlspecialchars(inputStr($_POST, 'cedula')) ?>">
                </div>
                <div class="col-md-6">
                    <label for="telefono" class="form-label">Teléfono institucional</label>
                    <input type="text" class="form-control font-monospace" id="telefono" name="telefono" 
                        placeholder="0414-7501100" maxlength="25"
                        value="<?= htmlspecialchars(inputStr($_POST, 'telefono')) ?>">
                </div>
            </div>

            <!-- Contraseña Principal -->
            <div class="mb-3">
                <label for="password" class="form-label">Contraseña de acceso</label>
                <div class="input-group">
                    <input type="password" class="form-control" id="password" name="password" 
                        placeholder="••••••••••••" required maxlength="72"
                        style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                    <button class="btn btn-toggle-eye" type="button" id="btn-toggle-pass" title="Mostrar contraseña" tabindex="-1">
                        <svg class="eye-icon" xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
                            <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
                        </svg>
                    </button>
                </div>

                <!-- Barra de Seguridad y Checklist Dinámico -->
                <div class="strength-container">
                    <div class="strength-track">
                        <div class="strength-bar" id="strength-bar"></div>
                    </div>
                    <div class="criteria-list">
                        <div class="crit-item" id="crit-len"><span class="crit-icon"></span> 8+ caracteres</div>
                        <div class="crit-item" id="crit-upper"><span class="crit-icon"></span> 1 mayúscula (A-Z)</div>
                        <div class="crit-item" id="crit-lower"><span class="crit-icon"></span> 1 minúscula (a-z)</div>
                        <div class="crit-item" id="crit-num"><span class="crit-icon"></span> 1 número (0-9)</div>
                        <div class="crit-item" id="crit-special" style="grid-column: span 2;"><span class="crit-icon"></span> 1 símbolo especial (!@#$%...)</div>
                    </div>
                </div>
            </div>

            <!-- Confirmación de Contraseña -->
            <div class="mb-3">
                <label for="confirm_password" class="form-label">Confirmar contraseña</label>
                <div class="input-group">
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                        placeholder="••••••••••••" required maxlength="72"
                        style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                    <button class="btn btn-toggle-eye" type="button" id="btn-toggle-confirm" title="Mostrar contraseña" tabindex="-1">
                        <svg class="eye-icon" xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
                            <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
                        </svg>
                    </button>
                </div>
                <div class="feedback-msg" id="confirm-feedback">
                    Las contraseñas no coinciden.
                </div>
            </div>

            <!-- Botón de Envío -->
            <button type="submit" class="btn btn-submit" id="btn-submit">
                Crear cuenta principal
            </button>
        </form>
    </div>

    <!-- Script de Validación en Tiempo Real (Vanilla JS) -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form           = document.getElementById('form-setup');
            const nombreInput    = document.getElementById('nombre');
            const emailInput     = document.getElementById('email');
            const passInput      = document.getElementById('password');
            const confirmInput   = document.getElementById('confirm_password');
            const submitBtn      = document.getElementById('btn-submit');

            const nombreFeedback = document.getElementById('nombre-feedback');
            const emailFeedback  = document.getElementById('email-feedback');
            const confirmFeedback= document.getElementById('confirm-feedback');

            const strengthBar    = document.getElementById('strength-bar');
            const critLen        = document.getElementById('crit-len');
            const critUpper      = document.getElementById('crit-upper');
            const critLower      = document.getElementById('crit-lower');
            const critNum        = document.getElementById('crit-num');
            const critSpecial    = document.getElementById('crit-special');

            const btnTogglePass  = document.getElementById('btn-toggle-pass');
            const btnToggleConf  = document.getElementById('btn-toggle-confirm');

            // 1. Alternador de Visibilidad de Contraseñas
            const bindToggle = (btn, input) => {
                btn.addEventListener('click', () => {
                    const isPass = input.type === 'password';
                    input.type = isPass ? 'text' : 'password';
                });
            };
            bindToggle(btnTogglePass, passInput);
            bindToggle(btnToggleConf, confirmInput);

            // 2. Validación de Nombre en Tiempo Real
            const regexNombre = /^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s\.\-]{4,80}$/;
            const validarNombre = () => {
                const val = nombreInput.value.trim();
                if (regexNombre.test(val)) {
                    nombreInput.classList.remove('is-invalid');
                    nombreInput.classList.add('is-valid');
                    nombreFeedback.className = 'feedback-msg';
                    return true;
                } else {
                    nombreInput.classList.remove('is-valid');
                    if (val.length > 0) {
                        nombreInput.classList.add('is-invalid');
                        nombreFeedback.className = 'feedback-msg show-invalid';
                    } else {
                        nombreInput.classList.remove('is-invalid');
                        nombreFeedback.className = 'feedback-msg';
                    }
                    return false;
                }
            };
            nombreInput.addEventListener('input', validarNombre);
            nombreInput.addEventListener('blur', () => {
                if (nombreInput.value.trim().length === 0) {
                    nombreInput.classList.add('is-invalid');
                    nombreFeedback.className = 'feedback-msg show-invalid';
                }
            });

            // 3. Validación de Correo en Tiempo Real
            const regexEmail = /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;
            const validarEmail = () => {
                const val = emailInput.value.trim();
                if (regexEmail.test(val) && val.length <= 120) {
                    emailInput.classList.remove('is-invalid');
                    emailInput.classList.add('is-valid');
                    emailFeedback.className = 'feedback-msg';
                    return true;
                } else {
                    emailInput.classList.remove('is-valid');
                    if (val.length > 0) {
                        emailInput.classList.add('is-invalid');
                        emailFeedback.className = 'feedback-msg show-invalid';
                    } else {
                        emailInput.classList.remove('is-invalid');
                        emailFeedback.className = 'feedback-msg';
                    }
                    return false;
                }
            };
            emailInput.addEventListener('input', validarEmail);
            emailInput.addEventListener('blur', () => {
                if (!regexEmail.test(emailInput.value.trim())) {
                    emailInput.classList.add('is-invalid');
                    emailFeedback.className = 'feedback-msg show-invalid';
                }
            });

            // 4. Validación Reactiva de Complejidad de Contraseña
            const regexUpper   = /[A-Z]/;
            const regexLower   = /[a-z]/;
            const regexNum     = /[0-9]/;
            const regexSpecial = /[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/;

            const validarPassword = () => {
                const pass = passInput.value;
                const hasLen     = pass.length >= 8 && pass.length <= 72;
                const hasUpper   = regexUpper.test(pass);
                const hasLower   = regexLower.test(pass);
                const hasNum     = regexNum.test(pass);
                const hasSpecial = regexSpecial.test(pass);

                // Actualizar Checklist dinámico
                critLen.classList.toggle('met', hasLen);
                critUpper.classList.toggle('met', hasUpper);
                critLower.classList.toggle('met', hasLower);
                critNum.classList.toggle('met', hasNum);
                critSpecial.classList.toggle('met', hasSpecial);

                // Calcular puntaje (0 a 5)
                const score = [hasLen, hasUpper, hasLower, hasNum, hasSpecial].filter(Boolean).length;
                const percentage = (score / 5) * 100;
                strengthBar.style.width = percentage + '%';

                if (score <= 2) {
                    strengthBar.style.backgroundColor = 'var(--danger)';
                } else if (score <= 4) {
                    strengthBar.style.backgroundColor = 'var(--warning)';
                } else {
                    strengthBar.style.backgroundColor = 'var(--success)';
                }

                const isValid = score === 5;
                if (pass.length > 0) {
                    passInput.classList.toggle('is-valid', isValid);
                    passInput.classList.toggle('is-invalid', !isValid);
                } else {
                    passInput.classList.remove('is-valid', 'is-invalid');
                }

                validarConfirm();
                return isValid;
            };
            passInput.addEventListener('input', validarPassword);

            // 5. Validación de Confirmación
            const validarConfirm = () => {
                const pass = passInput.value;
                const conf = confirmInput.value;

                if (conf.length === 0) {
                    confirmInput.classList.remove('is-valid', 'is-invalid');
                    confirmFeedback.className = 'feedback-msg';
                    return false;
                }

                if (pass === conf && pass.length >= 8) {
                    confirmInput.classList.remove('is-invalid');
                    confirmInput.classList.add('is-valid');
                    confirmFeedback.textContent = 'Las contraseñas coinciden.';
                    confirmFeedback.className = 'feedback-msg show-valid';
                    return true;
                } else {
                    confirmInput.classList.remove('is-valid');
                    confirmInput.classList.add('is-invalid');
                    confirmFeedback.textContent = 'Las contraseñas no coinciden.';
                    confirmFeedback.className = 'feedback-msg show-invalid';
                    return false;
                }
            };
            confirmInput.addEventListener('input', validarConfirm);

            // 6. Control de Envío (Submit Guard)
            form.addEventListener('submit', (e) => {
                const nOk = validarNombre();
                const eOk = validarEmail();
                const pOk = validarPassword();
                const cOk = validarConfirm();

                if (!nOk || !eOk || !pOk || !cOk) {
                    e.preventDefault();
                    e.stopPropagation();

                    // Forzar mensajes de error en los campos incompletos
                    if (!nOk) {
                        nombreInput.classList.add('is-invalid');
                        nombreFeedback.className = 'feedback-msg show-invalid';
                        nombreInput.focus();
                    } else if (!eOk) {
                        emailInput.classList.add('is-invalid');
                        emailFeedback.className = 'feedback-msg show-invalid';
                        emailInput.focus();
                    } else if (!pOk) {
                        passInput.classList.add('is-invalid');
                        passInput.focus();
                    } else if (!cOk) {
                        confirmInput.classList.add('is-invalid');
                        confirmFeedback.className = 'feedback-msg show-invalid';
                        confirmInput.focus();
                    }
                } else {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Inicializando sistema...';
                }
            });
        });
    </script>
</body>
</html>
