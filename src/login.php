<?php
// src/login.php
// Sistema Integrado de Control de Medicamentos | Acceso de Operadores
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/auditoria.php';
require_once __DIR__ . '/helpers/configuracion.php';

// Constante de mitigación para Timing Attacks
if (!defined('DUMMY_BCRYPT_HASH')) {
    define('DUMMY_BCRYPT_HASH', '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012');
}

$pdo = getDB();
enviarCabecerasNoCache();
$configInst = obtenerConfiguracionInstitucional($pdo);


// 1. Si no hay usuarios en la base de datos y no se pidió seed, ir a setup
if (contarUsuariosRegistrados($pdo) === 0) {
    header('Location: setup.php');
    exit;
}

// 2. Si ya está autenticado, enviar directamente al entorno de trabajo
if (obtenerUsuarioSesion() !== null) {
    header('Location: index.php');
    exit;
}

$error = $_SESSION['mensaje_error'] ?? null;
$msg   = $_SESSION['mensaje_exito'] ?? null;
unset($_SESSION['mensaje_error'], $_SESSION['mensaje_exito']);

// 3. Procesar Inicio de Sesión
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrfToken(inputStr($_POST, 'csrf_token'))) {
        $error = 'Sesión de formulario expirada o inválida. Recargue la página e intente nuevamente.';
    } else {
        $email    = trim(inputStr($_POST, 'email'));
        $password = inputStr($_POST, 'password');

        if ($email === '' || $password === '') {
            $error = 'Por favor ingrese su correo institucional y su contraseña.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Ingrese un formato de correo electrónico válido.';
        } else {
            // Consultar cuenta de usuario por correo
            $stmt = $pdo->prepare("
                SELECT u.id, u.nombre, u.email, u.password_hash, u.rol_id, r.nombre AS rol_nombre, 
                       u.centro_salud_id, cs.nombre AS centro_nombre, u.activo, u.session_version,
                       u.estado_cuenta, u.intentos_fallidos, u.bloqueado_hasta
                FROM usuarios u
                INNER JOIN roles r ON r.id = u.rol_id
                LEFT JOIN centros_salud cs ON cs.id = u.centro_salud_id
                WHERE LOWER(TRIM(u.email)) = LOWER(TRIM(:email))
                LIMIT 1
            ");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                // Mitigación de Timing Attacks: consumir tiempo de cómputo bcrypt
                password_verify($password, DUMMY_BCRYPT_HASH);
                registrarAuditoria($pdo, null, 'INTENTO_LOGIN_FALLIDO', 'usuarios', null, [
                    'motivo'          => 'Usuario no encontrado',
                    'email_ingresado' => $email
                ]);
                $error = 'Credenciales de acceso incorrectas.';
            } elseif (in_array($user['estado_cuenta'], ['PENDIENTE_ACTIVACION', 'INVITADO'], true)) {
                registrarAuditoria($pdo, (int)$user['id'], 'INTENTO_LOGIN_RECHAZADO', 'usuarios', (int)$user['id'], [
                    'motivo'          => 'Cuenta pendiente de activación',
                    'email_ingresado' => $email
                ]);
                $error = 'Su cuenta está pendiente de activación. Por favor revise el enlace de invitación enviado a su correo o contacte a la administración.';
            } elseif ($user['estado_cuenta'] === 'SUSPENDIDO' || (int)$user['activo'] === 0) {
                registrarAuditoria($pdo, (int)$user['id'], 'INTENTO_LOGIN_RECHAZADO', 'usuarios', (int)$user['id'], [
                    'motivo'          => 'Cuenta suspendida o inactiva',
                    'email_ingresado' => $email
                ]);
                $error = 'Esta cuenta de usuario se encuentra suspendida. Contacte a la dirección médica o administración.';
            } elseif (!empty($user['bloqueado_hasta']) && strtotime($user['bloqueado_hasta']) > time()) {
                $minutos = (int)ceil((strtotime($user['bloqueado_hasta']) - time()) / 60);
                registrarAuditoria($pdo, (int)$user['id'], 'INTENTO_LOGIN_BLOQUEADO', 'usuarios', (int)$user['id'], [
                    'motivo'           => 'Bloqueo temporal por intentos fallidos',
                    'bloqueado_hasta'  => $user['bloqueado_hasta'],
                    'minutos_restantes'=> $minutos,
                    'email_ingresado'  => $email
                ]);
                $error = "Acceso temporalmente bloqueado por exceso de intentos fallidos. Intente nuevamente en {$minutos} minuto(s).";
            } elseif (verificarPassword($password, $user['password_hash'])) {
                // Credenciales válidas: restablecer contadores de seguridad
                $stmtReset = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?");
                $stmtReset->execute([$user['id']]);

                registrarAuditoria($pdo, (int)$user['id'], 'LOGIN_EXITOSO', 'usuarios', (int)$user['id'], [
                    'evento'          => 'Inicio de sesión exitoso',
                    'rol'             => $user['rol_nombre'],
                    'centro_salud_id' => $user['centro_salud_id'],
                    'email'           => $user['email']
                ]);

                iniciarSesionUsuario($pdo, $user);

                header('Location: index.php');
                exit;
            } else {
                // Contraseña inválida: progressive throttling
                $intentosPrevios = (int)($user['intentos_fallidos'] ?? 0);
                if (!empty($user['bloqueado_hasta']) && strtotime($user['bloqueado_hasta']) <= time()) {
                    $intentosPrevios = 0;
                }
                $nuevosIntentos = $intentosPrevios + 1;

                if ($nuevosIntentos >= 5) {
                    $bloqueoHasta = date('Y-m-d H:i:s', time() + (15 * 60));
                    $stmtLock = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = ?, bloqueado_hasta = ? WHERE id = ?");
                    $stmtLock->execute([$nuevosIntentos, $bloqueoHasta, $user['id']]);

                    registrarAuditoria($pdo, (int)$user['id'], 'CUENTA_BLOQUEADA_THROTTLING', 'usuarios', (int)$user['id'], [
                        'motivo'          => 'Límite de 5 intentos fallidos alcanzado',
                        'intentos'        => $nuevosIntentos,
                        'bloqueado_hasta' => $bloqueoHasta,
                        'email_ingresado' => $email
                    ]);
                    $error = 'Ha alcanzado el límite de 5 intentos fallidos. Cuenta bloqueada temporalmente por 15 minutos.';
                } else {
                    $stmtFail = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = ? WHERE id = ?");
                    $stmtFail->execute([$nuevosIntentos, $user['id']]);

                    registrarAuditoria($pdo, (int)$user['id'], 'LOGIN_FALLIDO_PASSWORD', 'usuarios', (int)$user['id'], [
                        'motivo'          => 'Contraseña incorrecta',
                        'intentos'        => $nuevosIntentos,
                        'email_ingresado' => $email
                    ]);
                    $error = 'Credenciales de acceso incorrectas.';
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
    <title><?= htmlspecialchars($configInst['siglas_sistema']) ?> - <?= htmlspecialchars($configInst['nombre_sistema']) ?></title>
    <link rel="icon" type="<?= !empty($configInst['logotipo_ruta']) && file_exists(__DIR__ . '/' . $configInst['logotipo_ruta']) ? (str_ends_with(strtolower($configInst['logotipo_ruta']), '.svg') ? 'image/svg+xml' : 'image/png') : 'image/svg+xml' ?>" href="<?= !empty($configInst['logotipo_ruta']) && file_exists(__DIR__ . '/' . $configInst['logotipo_ruta']) ? htmlspecialchars($configInst['logotipo_ruta']) : 'public/img/favicon.svg' ?>">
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

    <button type="button" class="btn btn-sm btn-theme-auth position-fixed top-0 end-0 m-3 d-inline-flex align-items-center gap-2" data-theme-toggle aria-pressed="false" title="Cambiar a modo oscuro">
        <i class="bi bi-moon" data-theme-icon></i>
        <span data-theme-label>Modo oscuro</span>
    </button>

    <div class="auth-card">
        <!-- Identidad Institucional Parametrizable (White-labeling) -->
        <div class="text-center mb-3">
            <?php if (!empty($configInst['logotipo_ruta'])): ?>
                <img src="<?= htmlspecialchars($configInst['logotipo_ruta']) ?>" alt="Logotipo Institucional" style="max-height: 52px; max-width: 100%; object-fit: contain;" class="mb-2">
            <?php else: ?>
                <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary bg-opacity-10 text-primary border border-primary border-opacity-20 p-2 mb-2" style="width: 50px; height: 50px;">
                    <i class="bi bi-shield-plus fs-2"></i>
                </div>
            <?php endif; ?>
        </div>

        <div class="d-flex align-items-center justify-content-between mb-1">
            <h1 class="auth-title mb-0"><?= htmlspecialchars($configInst['nombre_sistema']) ?></h1>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace ms-2"><?= htmlspecialchars($configInst['siglas_sistema']) ?></span>
        </div>
        <div class="auth-subtitle"><?= htmlspecialchars($configInst['ente_rector']) ?> &bull; <?= htmlspecialchars($configInst['municipio']) ?></div>

        <!-- Notificaciones -->
        <?php if ($msg): ?>
            <div class="alert alert-success border-success-subtle py-2 px-3 mb-3 d-flex align-items-center gap-2" style="font-size: 0.8125rem;">
                <i class="bi bi-check-circle-fill text-success flex-shrink-0"></i>
                <span><?= htmlspecialchars($msg) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger border-danger-subtle py-2 px-3 mb-3 d-flex align-items-center gap-2" style="font-size: 0.8125rem;">
                <i class="bi bi-exclamation-triangle-fill text-danger flex-shrink-0"></i>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>

        <!-- Formulario de Acceso Institucional -->
        <form id="form-login" action="login.php" method="POST" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="mb-3">
                <label for="email" class="form-label">Correo institucional</label>
                <input type="email" class="form-control" id="email" name="email" 
                    placeholder="operador@salud.prueba.ve" required autocomplete="email"
                    value="<?= htmlspecialchars(inputStr($_POST, 'email')) ?>">
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">Contraseña</label>
                <div class="input-group">
                    <input type="password" class="form-control" id="password" name="password" 
                        placeholder="••••••••" required autocomplete="current-password"
                        style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                    <button class="btn btn-toggle-eye" type="button" id="btn-toggle-pass" title="Mostrar contraseña" aria-label="Mostrar contraseña">
                        <svg id="eye-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
                            <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-submit">
                Iniciar sesión
            </button>

            <div class="text-center mt-3">
                <a href="forgot_password.php" class="small text-secondary text-decoration-none">¿Olvidó su contraseña?</a>
            </div>
        </form>
    </div>

    <script src="public/js/theme.js?v=<?= filemtime(__DIR__ . '/public/js/theme.js') ?>"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const passInput = document.getElementById('password');
            const btnToggle = document.getElementById('btn-toggle-pass');

            // Alternar visibilidad de contraseña
            if (btnToggle && passInput) {
                btnToggle.addEventListener('click', () => {
                    const isPass = passInput.getAttribute('type') === 'password';
                    passInput.setAttribute('type', isPass ? 'text' : 'password');
                });
            }
        });
    </script>
</body>
</html>

