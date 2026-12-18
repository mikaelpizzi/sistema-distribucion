<?php
// src/actions/act_auth.php
// Action Handler: Autenticación, Cierre de Sesión y Control de Contexto SQL
declare(strict_types=1);

if (!defined('SICM_CONTROLADOR')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

switch ($accion) {
    case 'logout':
        $usuario = obtenerUsuarioSesion();
        if ($usuario) {
            try {
                registrarAuditoria($pdo, $usuario['id'], 'CIERRE_SESION', 'usuarios', $usuario['id'], [
                    'evento' => 'Cierre de sesión seguro de operador',
                    'email'  => $usuario['email'],
                    'rol'    => $usuario['rol_nombre']
                ]);
            } catch (Throwable $e) {
                error_log('[AUDITORIA LOGOUT ERROR]: ' . $e->getMessage());
            }
        }

        // Limpiar de inmediato el contexto de auditoría en la sesión MySQL/MariaDB
        limpiarContextoAuditoriaSQL($pdo);

        cerrarSesion();
        establecerMensajeExito('Ha cerrado su sesión de forma segura.');
        header('Location: login.php');
        exit;

    default:
        header('Location: index.php');
        exit;
}
