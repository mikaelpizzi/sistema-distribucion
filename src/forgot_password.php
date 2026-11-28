<?php
// src/forgot_password.php
// Sistema Integrado de Control de Medicamentos | Solicitud de Recuperación de Credencial
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/auditoria.php';
require_once __DIR__ . '/helpers/configuracion.php';
require_once __DIR__ . '/helpers/mailer.php';

$pdo = getDB();
enviarCabecerasNoCache();
$configInst = obtenerConfiguracionInstitucional($pdo);

// Si ya está autenticado, enviar directamente al entorno de trabajo
if (obtenerUsuarioSesion() !== null) {
    header('Location: index.php');
    exit;
}

$error = null;
$msg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = inputStr($_POST, 'csrf_token');
    if (!validarCsrfToken($csrfToken)) {
        $error = 'La sesión del formulario ha expirado. Por favor intente nuevamente.';
    } else {
        $email = strtolower(trim(inputStr($_POST, 'email')));

        if ($email === '') {
            $error = 'Por favor ingrese su correo institucional.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Ingrese un formato de correo electrónico válido.';
        } else {
            // Respuesta neutra anti-enumeración de cuentas para mitigar ataques de reconocimiento
            $msg = 'Si la dirección ingresada corresponde a un funcionario activo, se ha enviado un enlace de recuperación.';

            // Session-level rate limiting: 30s per email and max 5 requests per 10-minute window
            $ahora = time();
            $reqTimestamps = array_values(array_filter(
                (array)($_SESSION['fp_requests'] ?? []),
                static fn($ts): bool => is_int($ts) && ($ahora - $ts) < 600
            ));
            $ultimoPorEmail = (int)($_SESSION['fp_last_by_email'][$email] ?? 0);
            $enCooldown = (($ahora - $ultimoPorEmail) < 30) || (count($reqTimestamps) >= 5);

            if (!$enCooldown) {
                $reqTimestamps[] = $ahora;
                $_SESSION['fp_requests'] = $reqTimestamps;
                $_SESSION['fp_last_by_email'][$email] = $ahora;
            try {
                $stmt = $pdo->prepare("
                    SELECT id, nombre, email, activo 
                    FROM usuarios 
                    WHERE LOWER(TRIM(email)) = :email 
                    LIMIT 1
                ");
                $stmt->execute([':email' => $email]);
                $usuario = $stmt->fetch();

                if ($usuario && (int)$usuario['activo'] === 1) {
                    $usuarioId = (int)$usuario['id'];
                    $ipSolicitud = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

                    // Invalidar tokens previos de recuperación no utilizados
                    $stmtInv = $pdo->prepare("
                        UPDATE tokens_seguridad 
                        SET usado = 1 
                        WHERE usuario_id = :uid AND tipo_token = 'RECUPERACION_PASS' AND usado = 0
                    ");
                    $stmtInv->execute([':uid' => $usuarioId]);

                    // Generar token criptográficamente seguro de 32 bytes con validez de 30 minutos
                    $tokenPlano = bin2hex(random_bytes(32));
                    $tokenHash  = hash('sha256', $tokenPlano);

                    $stmtToken = $pdo->prepare("
                        INSERT INTO tokens_seguridad (usuario_id, token_hash, tipo_token, expiracion, usado, ip_solicitud)
                        VALUES (:uid, :thash, 'RECUPERACION_PASS', DATE_ADD(NOW(), INTERVAL 30 MINUTE), 0, :ip)
                    ");
                    $stmtToken->execute([
                        ':uid'   => $usuarioId,
                        ':thash' => $tokenHash,
                        ':ip'    => $ipSolicitud
                    ]);

                    $configMailer = obtenerConfiguracionMailer();
                    $appUrl = $configMailer['appUrl'];
                    $enlaceReset = $appUrl . '/reset_password.php?token=' . $tokenPlano;

                    $asunto = 'Recuperación de Contraseña - SICM';
                    $nombreFuncionario = (string)$usuario['nombre'];

                    $cuerpoHtml = "<p>Estimado(a) <strong>" . htmlspecialchars($nombreFuncionario, ENT_QUOTES, 'UTF-8') . "</strong>,</p>"
                        . "<p>Hemos recibido una solicitud para restablecer la contraseña de su cuenta en el <strong>Sistema Integrado de Control de Medicamentos (SICM)</strong>.</p>"
                        . "<p>Para definir una nueva contraseña, presione el siguiente botón de acción. Por estrictas razones de seguridad institucional, este enlace es de uso único y <strong>expira en 30 minutos</strong>.</p>";

                    $notaPie = "Si usted no solicitó este cambio, desestime este mensaje. Su contraseña actual permanece segura y sin modificaciones.";

                    $htmlCompleto = generarPlantillaCorreoInstitucional(
                        'Restablecimiento de Credencial de Acceso',
                        $cuerpoHtml,
                        'Restablecer Contraseña',
                        $enlaceReset,
                        $notaPie
                    );

                    enviarCorreoTransaccional($usuario['email'], $nombreFuncionario, $asunto, $htmlCompleto, $enlaceReset);

                    registrarAuditoria($pdo, $usuarioId, 'SOLICITAR_RECUPERACION_PASS', 'usuarios', $usuarioId, [
                        'evento' => 'Solicitud de recuperación de contraseña generada',
                        'email'  => $email
                    ]);
                }
            } catch (Throwable $e) {
                error_log('[FORGOT_PASSWORD ERROR]: ' . $e->getMessage());
                // Mantenemos el mensaje neutro ante excepciones para evitar fugas de información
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
    <title>Recuperación de Contraseña - <?= htmlspecialchars($configInst['siglas_sistema']) ?></title>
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

    <div class="auth-card">
        <!-- Identidad Institucional -->
        <div class="text-center mb-3">
            <?php if (!empty($configInst['logotipo_ruta'])): ?>
                <img src="<?= htmlspecialchars($configInst['logotipo_ruta']) ?>" alt="Logotipo Institucional" style="max-height: 52px; max-width: 100%; object-fit: contain;" class="mb-2">
            <?php else: ?>
                <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary bg-opacity-10 text-primary border border-primary border-opacity-20 p-2 mb-2" style="width: 50px; height: 50px;">
                    <i class="bi bi-shield-lock fs-2"></i>
                </div>
            <?php endif; ?>
        </div>

        <div class="d-flex align-items-center justify-content-between mb-1">
            <h1 class="auth-title mb-0">Recuperación de Contraseña</h1>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace ms-2"><?= htmlspecialchars($configInst['siglas_sistema']) ?></span>
        </div>
        <div class="auth-subtitle">Restablecimiento seguro de credencial de acceso</div>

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

        <form id="form-forgot" action="forgot_password.php" method="POST" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">

            <div class="mb-3">
                <label for="email" class="form-label">Correo institucional</label>
                <input type="email" class="form-control" id="email" name="email" 
                    placeholder="operador@salud.prueba.ve" required autocomplete="email"
                    value="<?= htmlspecialchars(inputStr($_POST, 'email')) ?>">
                <div class="form-text text-muted" style="font-size: 0.75rem;">
                    Ingrese la dirección de correo asociada a su expediente de funcionario.
                </div>
            </div>

            <button type="submit" class="btn btn-submit mb-3">
                Solicitar Enlace de Recuperación
            </button>

            <div class="text-center">
                <a href="login.php" class="small text-secondary text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Regresar al inicio de sesión
                </a>
            </div>
        </form>
    </div>

</body>
</html>
