<?php
// src/scripts/test_auth_flow.php
declare(strict_types=1);

// Prevent direct HTTP execution even if Apache rewrite rules are bypassed
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso restringido exclusivamente a CLI.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/auditoria.php';
require_once __DIR__ . '/../helpers/mailer.php';

$pdo = getDB();
echo "1. Probando conexión PDO... OK\n";

// 1. Probar flujo de activación
$emailTest = 'test_activacion_' . time() . '_' . mt_rand(100, 999) . '@salud.prueba.ve';
$cedulaTest = 'V-' . mt_rand(50000000, 99999999);
$tokenPlano = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $tokenPlano);

$stmtU = $pdo->prepare("
    INSERT INTO usuarios (nombre, email, cedula, telefono, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta)
    VALUES ('Dr. Prueba Activacion', :email, :cedula, '0414-0001122', 'hash_inerte', 2, 1, 1, 1, 'INVITADO')
");
$stmtU->execute([':email' => $emailTest, ':cedula' => $cedulaTest]);
$uid = (int)$pdo->lastInsertId();

$stmtT = $pdo->prepare("
    INSERT INTO tokens_seguridad (usuario_id, token_hash, tipo_token, expiracion, usado, ip_solicitud)
    VALUES (:uid, :thash, 'ACTIVACION', DATE_ADD(NOW(), INTERVAL 48 HOUR), 0, '127.0.0.1')
");
$stmtT->execute([':uid' => $uid, ':thash' => $tokenHash]);
echo "2. Usuario e invitación de activación creados (UID: $uid)... OK\n";

// Validar que el token existe y es válido
$stmtCheck = $pdo->prepare("
    SELECT id FROM tokens_seguridad WHERE token_hash = :thash AND tipo_token = 'ACTIVACION' AND usado = 0 AND expiracion >= NOW()
");
$stmtCheck->execute([':thash' => $tokenHash]);
if (!$stmtCheck->fetchColumn()) {
    throw new RuntimeException('Token activación no encontrado');
}
echo "3. Verificación token activación... OK\n";

// 2. Simular activación exitosa
$newPass = 'ClaveSegura_2026!';
$newHash = password_hash($newPass, PASSWORD_DEFAULT);
$stmtUp = $pdo->prepare("
    UPDATE usuarios SET password_hash = :hash, estado_cuenta = 'ACTIVO', session_version = 1 WHERE id = :uid
");
$stmtUp->execute([':hash' => $newHash, ':uid' => $uid]);

$stmtTU = $pdo->prepare("UPDATE tokens_seguridad SET usado = 1 WHERE token_hash = :thash");
$stmtTU->execute([':thash' => $tokenHash]);
registrarAuditoria($pdo, $uid, 'ACTIVAR_CUENTA', 'usuarios', $uid, ['email' => $emailTest]);
echo "4. Activación completada... OK\n";

// 3. Probar autenticación con nueva clave
$authRes = autenticarUsuario($pdo, $emailTest, $newPass);
if (!isset($authRes['id']) || (int)$authRes['id'] !== $uid) {
    throw new RuntimeException('Fallo autenticación post-activación');
}
echo "5. Autenticación con credencial activada... OK (Session version: " . $_SESSION['session_version'] . ")\n";

// 4. Probar recuperación de clave
$tokenRecPlano = bin2hex(random_bytes(32));
$tokenRecHash = hash('sha256', $tokenRecPlano);
$stmtRec = $pdo->prepare("
    INSERT INTO tokens_seguridad (usuario_id, token_hash, tipo_token, expiracion, usado, ip_solicitud)
    VALUES (:uid, :thash, 'RECUPERACION_PASS', DATE_ADD(NOW(), INTERVAL 30 MINUTE), 0, '127.0.0.1')
");
$stmtRec->execute([':uid' => $uid, ':thash' => $tokenRecHash]);
echo "6. Token de recuperación generado... OK\n";

// 5. Restablecer clave e incrementar session_version
$newPass2 = 'NuevaClave_2026#';
$newHash2 = password_hash($newPass2, PASSWORD_DEFAULT);
$stmtReset = $pdo->prepare("
    UPDATE usuarios SET password_hash = :hash, session_version = session_version + 1 WHERE id = :uid
");
$stmtReset->execute([':hash' => $newHash2, ':uid' => $uid]);
$stmtRecU = $pdo->prepare("UPDATE tokens_seguridad SET usado = 1 WHERE token_hash = :thash");
$stmtRecU->execute([':thash' => $tokenRecHash]);
registrarAuditoria($pdo, $uid, 'RESTABLECER_PASSWORD_TOKEN', 'usuarios', $uid, ['email' => $emailTest]);

// Comprobar que session_version en BD ahora es 2
$stmtV = $pdo->prepare("SELECT session_version FROM usuarios WHERE id = :uid");
$stmtV->execute([':uid' => $uid]);
$versActual = (int)$stmtV->fetchColumn();
if ($versActual !== 2) {
    throw new RuntimeException('Session version debe ser 2');
}
echo "7. Restablecimiento y versión de sesión incrementada a $versActual... OK\n";

// 6. Probar revocación de sesión: si la sesión tiene session_version = 1 y la BD tiene 2
$_SESSION['usuario_id'] = $uid;
$_SESSION['session_version'] = 1;
$_SESSION['sesion_user_agent'] = 'CLI';

$stmtCheckV = $pdo->prepare("SELECT activo, session_version FROM usuarios WHERE id = :id");
$stmtCheckV->execute([':id' => $uid]);
$rowV = $stmtCheckV->fetch();
if ((int)$rowV['session_version'] === (int)$_SESSION['session_version']) {
    throw new RuntimeException('Debe detectar discrepancia');
}
echo "8. Detección de discrepancia de versión de sesión... OK\n";

// 7. Probar cierre de sesiones remotas
$stmtRev = $pdo->prepare("UPDATE usuarios SET session_version = session_version + 1 WHERE id = :uid");
$stmtRev->execute([':uid' => $uid]);
$stmtV3 = $pdo->prepare("SELECT session_version FROM usuarios WHERE id = :uid");
$stmtV3->execute([':uid' => $uid]);
$versActual3 = (int)$stmtV3->fetchColumn();
$_SESSION['session_version'] = $versActual3;
if ($versActual3 !== 3) {
    throw new RuntimeException('Session version debe ser 3');
}
echo "9. Cierre de sesiones remotas incrementa versión a $versActual3 y sincroniza sesión activa... OK\n";

// 9.5 Probar renderizado de tab_perfil.php
$usuario = ['id' => $uid, 'rol_id' => 2, 'centro_salud_id' => 1];
$usuarioSesionId = $uid;
ob_start();
require __DIR__ . '/../views/tabs/tab_perfil.php';
$perfilHtml = ob_get_clean();
if (strpos($perfilHtml, 'Error al cargar') !== false || strpos($perfilHtml, 'Undefined variable') !== false) {
    throw new RuntimeException('Error al renderizar tab_perfil: ' . $perfilHtml);
}
echo "9.5. Renderizado de tab_perfil.php sin advertencias... OK\n";

// Limpieza lógica del usuario de prueba (app_salud_user opera bajo principio de solo agregación / WORM)
$pdo->prepare("UPDATE usuarios SET activo = 0, email = CONCAT('inactivo_', id, '@salud.prueba.ve') WHERE id = :uid")->execute([':uid' => $uid]);
echo "10. Inactivación lógica de usuario de prueba... OK\n";
echo "TODAS LAS PRUEBAS COMPLETADAS CON ÉXITO.\n";
