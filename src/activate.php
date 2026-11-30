<?php
// src/activate.php
// Sistema Integrado de Control de Medicamentos | Activación de Cuenta y Definición de Contraseña
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/auditoria.php';
require_once __DIR__ . '/helpers/configuracion.php';

$pdo = getDB();
enviarCabecerasNoCache();
$configInst = obtenerConfiguracionInstitucional($pdo);

// Si ya está autenticado, enviar directamente al entorno de trabajo
if (obtenerUsuarioSesion() !== null) {
    header('Location: index.php');
    exit;
}

$tokenPlano = trim(inputStr($_GET, 'token', inputStr($_POST, 'token')));
$error = null;
$tokenInvalido = false;
$tokenData = null;
$usuario = null;

if ($tokenPlano === '') {
    $tokenInvalido = true;
} else {
    $tokenHash = hash('sha256', $tokenPlano);

    $stmt = $pdo->prepare("
        SELECT id, usuario_id, tipo_token, expiracion, usado
        FROM tokens_seguridad
        WHERE token_hash = :thash 
          AND tipo_token = 'ACTIVACION' 
          AND usado = 0 
          AND expiracion >= NOW()
        LIMIT 1
    ");
    $stmt->execute([':thash' => $tokenHash]);
    $tokenData = $stmt->fetch();

    if (!$tokenData) {
        $tokenInvalido = true;
    } else {
        $stmtUsr = $pdo->prepare("
            SELECT u.id, u.nombre, u.cedula, u.email, u.telefono, u.matricula_sacs,
                   u.rol_id, r.nombre AS rol_nombre, u.centro_salud_id, cs.nombre AS centro_nombre,
                   u.estado_cuenta, u.activo, u.session_version
            FROM usuarios u
            INNER JOIN roles r ON r.id = u.rol_id
            LEFT JOIN centros_salud cs ON cs.id = u.centro_salud_id
            WHERE u.id = :uid
            LIMIT 1
        ");
        $stmtUsr->execute([':uid' => (int)$tokenData['usuario_id']]);
        $usuario = $stmtUsr->fetch();

        if (!$usuario || (int)$usuario['activo'] !== 1 || $usuario['estado_cuenta'] !== 'INVITADO') {
            $tokenInvalido = true;
        }
    }
}

// Procesar activación de cuenta y establecimiento de contraseña (POST)
if (!$tokenInvalido && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = inputStr($_POST, 'csrf_token');
    if (!validarCsrfToken($csrfToken)) {
        $error = 'La sesión del formulario ha expirado. Por favor intente nuevamente.';
    } else {
        $password = inputStr($_POST, 'password');
        $confirmPassword = inputStr($_POST, 'confirm_password');

        // Validación estricta de complejidad
        $len = strlen($password);
        if ($len < 8 || $len > 72) {
            $error = 'La contraseña debe contener entre 8 y 72 caracteres.';
        } elseif (!preg_match('/[A-Z]/', $password)) {
            $error = 'La contraseña debe incluir al menos una letra mayúscula (A-Z).';
        } elseif (!preg_match('/[a-z]/', $password)) {
            $error = 'La contraseña debe incluir al menos una letra minúscula (a-z).';
        } elseif (!preg_match('/[0-9]/', $password)) {
            $error = 'La contraseña debe incluir al menos un número (0-9).';
        } elseif (!preg_match('/[^a-zA-Z0-9]/', $password)) {
            $error = 'La contraseña debe incluir al menos un símbolo o carácter especial (!@#$%^&*...).';
        } elseif ($password !== $confirmPassword) {
            $error = 'La confirmación de la contraseña no coincide con la contraseña ingresada.';
        } else {
            try {
                $pdo->beginTransaction();

                $hashBcrypt = password_hash($password, PASSWORD_DEFAULT);
                $usuarioId = (int)$usuario['id'];
                $tokenId   = (int)$tokenData['id'];

                // Actualizar usuario: activar cuenta, fijar credencial y sesión inicial
                $stmtUpdate = $pdo->prepare("
                    UPDATE usuarios 
                    SET password_hash = :hash,
                        estado_cuenta = 'ACTIVO',
                        activo = 1,
                        session_version = 1,
                        intentos_fallidos = 0,
                        bloqueado_hasta = NULL
                    WHERE id = :uid
                ");
                $stmtUpdate->execute([
                    ':hash' => $hashBcrypt,
                    ':uid'  => $usuarioId
                ]);

                // Marcar token como consumido
                $stmtTokenU = $pdo->prepare("
                    UPDATE tokens_seguridad 
                    SET usado = 1 
                    WHERE id = :tid
                ");
                $stmtTokenU->execute([':tid' => $tokenId]);

                // Auditoría forense inmutable WORM
                registrarAuditoria($pdo, $usuarioId, 'ACTIVAR_CUENTA', 'usuarios', $usuarioId, [
                    'evento'          => 'Activación de credencial y establecimiento de contraseña personal',
                    'nombre'          => $usuario['nombre'],
                    'email'           => $usuario['email'],
                    'rol'             => $usuario['rol_nombre'],
                    'centro_salud_id' => $usuario['centro_salud_id']
                ]);

                $pdo->commit();

                // Recargar registro fresco del usuario para iniciar sesión
                $stmtFresh = $pdo->prepare("
                    SELECT u.id, u.nombre, u.email, u.rol_id, r.nombre AS rol_nombre,
                           u.centro_salud_id, cs.nombre AS centro_nombre, u.session_version
                    FROM usuarios u
                    INNER JOIN roles r ON r.id = u.rol_id
                    LEFT JOIN centros_salud cs ON cs.id = u.centro_salud_id
                    WHERE u.id = :uid
                    LIMIT 1
                ");
                $stmtFresh->execute([':uid' => $usuarioId]);
                $usuarioSesion = $stmtFresh->fetch();

                iniciarSesionUsuario($pdo, $usuarioSesion);

                establecerMensajeExito('Cuenta activada exitosamente. Bienvenido al Sistema Integrado de Control de Medicamentos.');
                header('Location: index.php');
                exit;

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[ACTIVATE ERROR]: ' . $e->getMessage());
                $error = 'Ocurrió un error al procesar la activación. Por favor intente más tarde.';
            }
        }
    }
}

// Normalización de etiquetas para la vista
$rolLabel = match ($usuario['rol_nombre'] ?? '') {
    'rol_admin' => 'Administrador Central',
    'rol_farmaceuta' => 'Farmacéutico Operador',
    'rol_auditor' => 'Auditor Sanitario',
    default => ucwords(str_replace(['rol_', '_'], ['', ' '], (string)($usuario['rol_nombre'] ?? 'Operador')))
};
$centroLabel = !empty($usuario['centro_nombre']) ? (string)$usuario['centro_nombre'] : 'Sede Central / Red Municipal Completa';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activación de Cuenta - <?= htmlspecialchars($configInst['siglas_sistema']) ?></title>
    <?php $logoUrlAuth = obtenerLogoInstitucionalUrl($configInst); ?>
    <link rel="icon" type="<?= str_ends_with(strtolower($logoUrlAuth), '.svg') ? 'image/svg+xml' : 'image/png' ?>" href="<?= htmlspecialchars($logoUrlAuth) ?>">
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
    <link rel="stylesheet" href="public/vendor/bootstrap-icons/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="public/css/auth.css?v=<?= filemtime(__DIR__ . '/public/css/auth.css') ?>">
</head>
<body class="auth-layout">

    <div class="auth-card auth-card-wide">
        <!-- Identidad Institucional -->
        <div class="text-center mb-3">
            <?php if ($logoUrlAuth !== 'public/img/favicon.svg'): ?>
                <img src="<?= htmlspecialchars($logoUrlAuth) ?>" alt="Logotipo Institucional" style="max-height: 52px; max-width: 100%; object-fit: contain;" class="mb-2">
            <?php else: ?>
                <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary bg-opacity-10 text-primary border border-primary border-opacity-20 p-2 mb-2" style="width: 50px; height: 50px;">
                    <i class="bi bi-person-check fs-2"></i>
                </div>
            <?php endif; ?>
        </div>

        <div class="d-flex align-items-center justify-content-between mb-1">
            <h1 class="auth-title mb-0">Activación de Credencial Institucional</h1>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace ms-2"><?= htmlspecialchars($configInst['siglas_sistema']) ?></span>
        </div>
        <div class="auth-subtitle">Definición de Contraseña Personal</div>

        <?php if ($tokenInvalido): ?>
            <!-- Estado: Token Inválido o Expirado -->
            <div class="alert alert-warning border-warning-subtle py-2 px-3 mb-3 d-flex align-items-center gap-2" style="font-size: 0.8125rem;">
                <i class="bi bi-exclamation-triangle-fill text-warning flex-shrink-0"></i>
                <div>
                    <strong>Enlace no válido o expirado.</strong><br>
                    El enlace de activación ha caducado (validez máxima de 48 horas). Solicite al administrador de su sede el reenvío de una nueva invitación.
                </div>
            </div>

            <div class="d-grid mt-4">
                <a href="login.php" class="btn btn-light btn-sm py-2 text-secondary">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Volver al inicio de sesión
                </a>
            </div>

        <?php else: ?>
            <!-- Notificación de Error -->
            <?php if ($error): ?>
                <div class="alert alert-danger border-danger-subtle py-2 px-3 mb-3 d-flex align-items-center gap-2" style="font-size: 0.8125rem;">
                    <i class="bi bi-exclamation-triangle-fill text-danger flex-shrink-0"></i>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <!-- Resumen de Identidad en Solo Lectura -->
            <div class="p-3 mb-3 bg-light rounded border border-light-subtle" style="font-size: 0.8125rem;">
                <div class="text-uppercase text-muted fw-semibold mb-2" style="font-size: 0.7rem; letter-spacing: 0.04em;">Expediente de Funcionario</div>
                <div class="row g-2">
                    <div class="col-12">
                        <span class="text-muted">Funcionario:</span>
                        <strong><?= htmlspecialchars((string)$usuario['nombre']) ?></strong>
                        <?php if (!empty($usuario['cedula'])): ?>
                            <span class="text-secondary">(C.I. <span class="font-monospace"><?= htmlspecialchars((string)$usuario['cedula']) ?></span>)</span>
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <span class="text-muted">Correo:</span>
                        <span class="font-monospace"><?= htmlspecialchars((string)$usuario['email']) ?></span>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted">Rol Operativo:</span>
                        <div><span class="badge bg-secondary-subtle text-secondary border"><?= htmlspecialchars($rolLabel) ?></span></div>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted">Sede Asignada:</span>
                        <div class="small fw-semibold text-truncate" title="<?= htmlspecialchars($centroLabel) ?>"><?= htmlspecialchars($centroLabel) ?></div>
                    </div>
                    <?php if (!empty($usuario['matricula_sacs'])): ?>
                        <div class="col-12">
                            <span class="text-muted">Matrícula SACS / MPPS:</span>
                            <span class="font-monospace fw-semibold"><?= htmlspecialchars((string)$usuario['matricula_sacs']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Formulario de Definición de Contraseña -->
            <form id="form-activate" action="activate.php" method="POST" novalidate>
                <input type="hidden" name="token" value="<?= htmlspecialchars($tokenPlano, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">

                <div class="mb-3">
                    <label for="password" class="form-label">Contraseña Personal</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="password" name="password" 
                            placeholder="Mínimo 8 caracteres" required autocomplete="new-password" maxlength="72"
                            style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                        <button class="btn btn-toggle-eye" type="button" id="btn-toggle-pass" title="Mostrar contraseña" aria-label="Mostrar contraseña">
                            <i class="bi bi-eye" id="eye-icon-pass"></i>
                        </button>
                    </div>
                    <div class="strength-container">
                        <div class="strength-track">
                            <div class="strength-bar" id="strength-bar"></div>
                        </div>
                        <div class="criteria-list">
                            <div class="crit-item" id="crit-len"><span class="crit-icon"></span> 8+ caracteres</div>
                            <div class="crit-item" id="crit-upper"><span class="crit-icon"></span> 1 mayúscula (A-Z)</div>
                            <div class="crit-item" id="crit-lower"><span class="crit-icon"></span> 1 minúscula (a-z)</div>
                            <div class="crit-item" id="crit-num"><span class="crit-icon"></span> 1 número (0-9)</div>
                            <div class="crit-item" id="crit-special"><span class="crit-icon"></span> 1 carácter especial</div>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="confirm_password" class="form-label">Confirmar Contraseña Personal</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                            placeholder="Repita su contraseña" required autocomplete="new-password" maxlength="72"
                            style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                        <button class="btn btn-toggle-eye" type="button" id="btn-toggle-confirm" title="Mostrar confirmación" aria-label="Mostrar confirmación">
                            <i class="bi bi-eye" id="eye-icon-confirm"></i>
                        </button>
                    </div>
                    <div class="feedback-msg" id="confirm-feedback"></div>
                </div>

                <button type="submit" class="btn btn-submit mb-3">
                    Activar Cuenta y Acceder al Sistema
                </button>

                <div class="text-center">
                    <a href="login.php" class="small text-secondary text-decoration-none">
                        <i class="bi bi-arrow-left me-1"></i>Cancelar y volver al inicio
                    </a>
                </div>
            </form>

            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const passInput = document.getElementById('password');
                    const confirmInput = document.getElementById('confirm_password');
                    const btnTogglePass = document.getElementById('btn-toggle-pass');
                    const btnToggleConfirm = document.getElementById('btn-toggle-confirm');
                    const iconPass = document.getElementById('eye-icon-pass');
                    const iconConfirm = document.getElementById('eye-icon-confirm');

                    function toggleVisibility(input, icon) {
                        const isPass = input.getAttribute('type') === 'password';
                        input.setAttribute('type', isPass ? 'text' : 'password');
                        if (icon) {
                            icon.classList.toggle('bi-eye', !isPass);
                            icon.classList.toggle('bi-eye-slash', isPass);
                        }
                    }

                    if (btnTogglePass && passInput) {
                        btnTogglePass.addEventListener('click', () => toggleVisibility(passInput, iconPass));
                    }
                    if (btnToggleConfirm && confirmInput) {
                        btnToggleConfirm.addEventListener('click', () => toggleVisibility(confirmInput, iconConfirm));
                    }
                });
            </script>
        <?php endif; ?>
    </div>

    <script src="public/js/validaciones.js?v=<?= filemtime(__DIR__ . '/public/js/validaciones.js') ?>"></script>
</body>
</html>
