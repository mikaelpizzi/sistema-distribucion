<?php
// src/logout.php
// Cierre seguro de sesión de operador
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/auditoria.php';

$usuario = obtenerUsuarioSesion();

// Exigir POST y token CSRF válido para evitar cierres de sesión forzados vía CSRF/GET
$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validarCsrfToken($csrfToken)) {
    header('Location: ' . ($usuario ? 'index.php' : 'login.php'));
    exit;
}

if ($usuario) {
    try {
        $pdo = getDB();
        registrarAuditoria($pdo, $usuario['id'], 'CIERRE_SESION', 'usuarios', $usuario['id'], [
            'evento' => 'Cierre de sesión seguro de operador',
            'email'  => $usuario['email'],
            'rol'    => $usuario['rol_nombre']
        ]);
        limpiarContextoAuditoriaSQL($pdo);
    } catch (Throwable $e) {}
}

cerrarSesion();
establecerMensajeExito('Ha cerrado su sesión de forma segura.');
header('Location: login.php');
exit;

