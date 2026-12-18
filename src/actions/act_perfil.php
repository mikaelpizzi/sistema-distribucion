<?php
// src/actions/act_perfil.php
// Action Handler: Gestión de Perfil Institucional y Revocación de Sesiones
declare(strict_types=1);

if (!defined('SICM_CONTROLADOR')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

switch ($accion) {
    case 'actualizar_telefono':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=perfil');
            exit;
        }

        $telefonoValor = null;
        $telRaw = inputStr($_POST, 'telefono');
        if ($telRaw !== '') {
            try {
                $telefonoValor = normalizarNumeroTelefonico($telRaw);
            } catch (InvalidArgumentException $e) {
                // Solo se muestran excepciones de validación de dominio; los errores internos se propagan a procesar.php
                establecerMensajeError($e->getMessage());
                header('Location: index.php?tab=perfil');
                exit;
            }
        }

        // Consultar teléfono previo para auditoría delta
        $stmtPrev = $pdo->prepare("SELECT telefono FROM usuarios WHERE id = :uid");
        $stmtPrev->execute([':uid' => $usuarioSesionId]);
        $telPrevio = $stmtPrev->fetchColumn();

        $stmtUp = $pdo->prepare("UPDATE usuarios SET telefono = :tel WHERE id = :uid");
        $stmtUp->execute([
            ':tel' => $telefonoValor,
            ':uid' => $usuarioSesionId
        ]);

        registrarAuditoria($pdo, $usuarioSesionId, 'ACTUALIZAR_TELEFONO_PERFIL', 'usuarios', $usuarioSesionId, [
            'evento'            => 'Actualización de teléfono institucional de contacto',
            'telefono_anterior' => $telPrevio,
            'telefono_nuevo'    => $telefonoValor
        ]);

        establecerMensajeExito('Número telefónico de contacto actualizado exitosamente.');
        header('Location: index.php?tab=perfil');
        exit;

    case 'cambiar_password_propia':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=perfil');
            exit;
        }

        $passActual  = inputStr($_POST, 'password_actual');
        $passNueva   = inputStr($_POST, 'password_nueva');
        $passConfirm = inputStr($_POST, 'password_confirm');

        if ($passActual === '' || $passNueva === '' || $passConfirm === '') {
            establecerMensajeError('Todos los campos de contraseña son obligatorios.');
            header('Location: index.php?tab=perfil');
            exit;
        }

        // Obtener credencial actual del usuario
        $stmtU = $pdo->prepare("SELECT password_hash, email FROM usuarios WHERE id = :uid");
        $stmtU->execute([':uid' => $usuarioSesionId]);
        $usrRow = $stmtU->fetch();

        if (!$usrRow || !verificarPassword($passActual, (string)$usrRow['password_hash'])) {
            establecerMensajeError('La contraseña actual ingresada es incorrecta.');
            header('Location: index.php?tab=perfil');
            exit;
        }

        // Validación de complejidad de nueva contraseña
        $len = strlen($passNueva);
        if ($len < 8 || $len > 72) {
            establecerMensajeError('La nueva contraseña debe contener entre 8 y 72 caracteres.');
            header('Location: index.php?tab=perfil');
            exit;
        }
        if (!preg_match('/[A-Z]/', $passNueva)) {
            establecerMensajeError('La nueva contraseña debe incluir al menos una letra mayúscula (A-Z).');
            header('Location: index.php?tab=perfil');
            exit;
        }
        if (!preg_match('/[a-z]/', $passNueva)) {
            establecerMensajeError('La nueva contraseña debe incluir al menos una letra minúscula (a-z).');
            header('Location: index.php?tab=perfil');
            exit;
        }
        if (!preg_match('/[0-9]/', $passNueva)) {
            establecerMensajeError('La nueva contraseña debe incluir al menos un número (0-9).');
            header('Location: index.php?tab=perfil');
            exit;
        }
        if (!preg_match('/[^a-zA-Z0-9]/', $passNueva)) {
            establecerMensajeError('La nueva contraseña debe incluir al menos un símbolo o carácter especial (!@#$%^&*...).');
            header('Location: index.php?tab=perfil');
            exit;
        }
        if ($passNueva !== $passConfirm) {
            establecerMensajeError('La confirmación de la nueva contraseña no coincide.');
            header('Location: index.php?tab=perfil');
            exit;
        }
        if ($passActual === $passNueva) {
            establecerMensajeError('La nueva contraseña no puede ser idéntica a su contraseña actual.');
            header('Location: index.php?tab=perfil');
            exit;
        }

        $hashBcrypt = password_hash($passNueva, PASSWORD_DEFAULT);

        // Actualizar hash e incrementar session_version
        $stmtPass = $pdo->prepare("
            UPDATE usuarios 
            SET password_hash = :hash,
                session_version = session_version + 1,
                intentos_fallidos = 0,
                bloqueado_hasta = NULL
            WHERE id = :uid
        ");
        $stmtPass->execute([
            ':hash' => $hashBcrypt,
            ':uid'  => $usuarioSesionId
        ]);

        // Sincronizar session_version en la sesión activa para no auto-revocar esta sesión
        $stmtVers = $pdo->prepare("SELECT session_version FROM usuarios WHERE id = :uid");
        $stmtVers->execute([':uid' => $usuarioSesionId]);
        $nuevaVersion = (int)$stmtVers->fetchColumn();
        $_SESSION['session_version'] = $nuevaVersion;

        registrarAuditoria($pdo, $usuarioSesionId, 'CAMBIO_PASSWORD_PROPIA', 'usuarios', $usuarioSesionId, [
            'evento'          => 'Cambio de contraseña personal de acceso',
            'session_version' => $nuevaVersion,
            'email'           => $usrRow['email']
        ]);

        establecerMensajeExito('Contraseña actualizada exitosamente. Las demás sesiones abiertas en otros dispositivos han sido revocadas.');
        header('Location: index.php?tab=perfil');
        exit;

    case 'cerrar_sesiones_remotas':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=perfil');
            exit;
        }

        // Incrementar session_version en base de datos
        $stmtRev = $pdo->prepare("UPDATE usuarios SET session_version = session_version + 1 WHERE id = :uid");
        $stmtRev->execute([':uid' => $usuarioSesionId]);

        // Mantener la sesión activa sincronizada con la nueva versión
        $stmtVers2 = $pdo->prepare("SELECT session_version FROM usuarios WHERE id = :uid");
        $stmtVers2->execute([':uid' => $usuarioSesionId]);
        $nuevaVersion2 = (int)$stmtVers2->fetchColumn();
        $_SESSION['session_version'] = $nuevaVersion2;

        registrarAuditoria($pdo, $usuarioSesionId, 'REVOCAR_SESIONES_REMOTAS', 'usuarios', $usuarioSesionId, [
            'evento'          => 'Revocación remota de sesiones en otros dispositivos',
            'session_version' => $nuevaVersion2
        ]);

        establecerMensajeExito('Se han cerrado todas las sesiones activas en otros equipos.');
        header('Location: index.php?tab=perfil');
        exit;

    default:
        header('Location: index.php?tab=perfil');
        exit;
}
