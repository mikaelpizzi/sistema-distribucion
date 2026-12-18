<?php
declare(strict_types=1);

// Prevent direct HTTP execution even if Apache rewrite rules are bypassed
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso restringido exclusivamente a CLI.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/auditoria.php';
require_once __DIR__ . '/../helpers/mailer.php';

$pdo = getDB();

echo "=== INICIO DE PRUEBAS DE INVITACIÓN Y PROVISIÓN DE USUARIOS ===\n";

$randSuffix = (string) random_int(100000, 999999);
$testCedula = 'V-' . $randSuffix;
$testEmail = 'operador.' . $randSuffix . '@salud.prueba.ve';
$testNombre = 'Dra. Valentina Test ' . $randSuffix;
$testTelefono = '0424-9876543';
$testSacs = 'SACS-FAR-' . $randSuffix;
$testRolId = 2; // Farmaceuta
$testCentroId = 1;

// Simular el flujo de act_usuarios.php para guardar_usuario (id == null)
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_HOST'] = 'localhost:8080';

$tokenPlano = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $tokenPlano);
$hashInerte = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

$stmt = $pdo->prepare("
    INSERT INTO usuarios (nombre, email, cedula, telefono, matricula_sacs, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta)
    VALUES (:nombre, :email, :cedula, :telefono, :matricula_sacs, :pass, :rol, :centro, 1, 1, 'INVITADO')
");
$stmt->execute([
    ':nombre' => $testNombre,
    ':email' => $testEmail,
    ':cedula' => $testCedula,
    ':telefono' => $testTelefono,
    ':matricula_sacs' => $testSacs,
    ':pass' => $hashInerte,
    ':rol' => $testRolId,
    ':centro' => $testCentroId
]);
$testId = (int) $pdo->lastInsertId();

$stmtToken = $pdo->prepare("
    INSERT INTO tokens_seguridad (usuario_id, token_hash, tipo_token, expiracion, usado, ip_solicitud)
    VALUES (:uid, :thash, 'ACTIVACION', DATE_ADD(NOW(), INTERVAL 48 HOUR), 0, :ip)
");
$stmtToken->execute([
    ':uid' => $testId,
    ':thash' => $tokenHash,
    ':ip' => '127.0.0.1'
]);

$appUrl = 'http://localhost:8080';
$enlaceActivacion = $appUrl . '/activate.php?token=' . $tokenPlano;

$cuerpoHtml = "<p>Invitación de prueba para {$testNombre}</p>";
$cuerpoCompleto = generarPlantillaCorreoInstitucional(
    "Invitación de Acceso Institucional",
    $cuerpoHtml,
    "Activar Cuenta y Definir Contraseña",
    $enlaceActivacion,
    "Prueba técnica"
);

$resMail = enviarCorreoTransaccional($testEmail, $testNombre, "Invitación de Acceso Institucional - SICM", $cuerpoCompleto, $enlaceActivacion);

registrarAuditoria($pdo, 1, 'INVITAR_USUARIO', 'usuarios', $testId, [
    'evento' => 'Provisión e invitación de nuevo funcionario institucional',
    'nombre' => $testNombre,
    'email' => $testEmail,
    'cedula' => $testCedula,
    'rol_id' => $testRolId,
    'centro_salud_id' => $testCentroId,
    'mailer_status' => ($resMail['driver'] ?? 'local') . ' - ' . ($resMail['mensaje'] ?? 'OK')
]);

echo "[OK] Usuario insertado ID: {$testId}\n";

// Verificar estado_cuenta
$stmtCheck = $pdo->prepare("SELECT id, nombre, email, cedula, telefono, matricula_sacs, estado_cuenta, activo FROM usuarios WHERE id = :id");
$stmtCheck->execute([':id' => $testId]);
$usr = $stmtCheck->fetch();

assert($usr['estado_cuenta'] === 'INVITADO', "estado_cuenta debe ser INVITADO");
assert($usr['cedula'] === $testCedula, "cedula debe coincidir");
assert($usr['matricula_sacs'] === $testSacs, "matricula_sacs debe coincidir");
echo "[OK] Verificación de columnas de usuario: estado_cuenta='INVITADO', cedula='{$usr['cedula']}', matricula_sacs='{$usr['matricula_sacs']}'\n";

// Verificar tokens_seguridad
$stmtTCheck = $pdo->prepare("SELECT id, token_hash, tipo_token, usado FROM tokens_seguridad WHERE usuario_id = :uid AND tipo_token = 'ACTIVACION'");
$stmtTCheck->execute([':uid' => $testId]);
$tok = $stmtTCheck->fetch();

assert(!empty($tok), "Token de activación debe existir");
assert((int)$tok['usado'] === 0, "Token no debe estar usado");
echo "[OK] Token de activación registrado: ID #{$tok['id']}, usado=0\n";

// 2. Simular reenvío de invitación
// Invalidar tokens previos
$pdo->prepare("UPDATE tokens_seguridad SET usado = 1 WHERE usuario_id = :id AND tipo_token = 'ACTIVACION' AND usado = 0")->execute([':id' => $testId]);

$tokenPlano2 = bin2hex(random_bytes(32));
$tokenHash2 = hash('sha256', $tokenPlano2);
$pdo->prepare("INSERT INTO tokens_seguridad (usuario_id, token_hash, tipo_token, expiracion, usado, ip_solicitud) VALUES (:uid, :thash, 'ACTIVACION', DATE_ADD(NOW(), INTERVAL 48 HOUR), 0, :ip)")->execute([
    ':uid' => $testId,
    ':thash' => $tokenHash2,
    ':ip' => '127.0.0.1'
]);

$enlaceActivacion2 = $appUrl . '/activate.php?token=' . $tokenPlano2;
$resMail2 = enviarCorreoTransaccional($testEmail, $testNombre, "Reenvío de Invitación - SICM", $cuerpoCompleto, $enlaceActivacion2);

registrarAuditoria($pdo, 1, 'REENVIAR_INVITACION', 'usuarios', $testId, [
    'evento' => 'Reexpedición de token de invitación institucional',
    'nombre' => $testNombre,
    'email' => $testEmail,
    'mailer_status' => ($resMail2['driver'] ?? 'local') . ' - ' . ($resMail2['mensaje'] ?? 'OK')
]);

// Verificar que el token viejo está en 1 y el nuevo en 0
$stmtTokens = $pdo->prepare("SELECT id, usado, token_hash FROM tokens_seguridad WHERE usuario_id = :uid ORDER BY id ASC");
$stmtTokens->execute([':uid' => $testId]);
$todosTokens = $stmtTokens->fetchAll();

assert(count($todosTokens) === 2, "Deben existir 2 tokens");
assert((int)$todosTokens[0]['usado'] === 1, "Primer token debe estar usado=1");
assert((int)$todosTokens[1]['usado'] === 0, "Segundo token debe estar usado=0");
echo "[OK] Reenvío verificado: token #{$todosTokens[0]['id']} invalidado (usado=1), token #{$todosTokens[1]['id']} activo (usado=0)\n";

// Verificar log de mails
$mailsLog = __DIR__ . '/../storage/logs/mails.log';
assert(file_exists($mailsLog), "mails.log debe existir");
$logContent = file_get_contents($mailsLog);
assert(str_contains($logContent, $testEmail), "mails.log debe contener el correo de prueba");
echo "[OK] Archivo mails.log verificado con registros del destinatario.\n";

// Desactivar lógicamente usuario de prueba
$pdo->prepare("UPDATE usuarios SET activo = 0 WHERE id = :id")->execute([':id' => $testId]);
echo "[OK] Usuario de prueba desactivado lógicamente (soft delete).\n";

// Validar normalización estricta de números telefónicos
require_once __DIR__ . '/../helpers/auth.php';
assert(normalizarNumeroTelefonico('04141234567') === '0414-1234567', "Normalización 11 dígitos");
assert(normalizarNumeroTelefonico('4141234567') === '0414-1234567', "Normalización 10 dígitos sin cero");
assert(normalizarNumeroTelefonico('+58 412 987.65.43') === '0412-9876543', "Normalización internacional +58");
assert(normalizarNumeroTelefonico('0251-2345678') === '0251-2345678', "Normalización fijo Lara 0251");
assert(normalizarNumeroTelefonico('') === null, "Normalización nulo en blanco");
assert(normalizarNumeroTelefonico(null) === null, "Normalización nulo");

$rechazoTexto = false;
try {
    normalizarNumeroTelefonico('texto_invalido');
} catch (InvalidArgumentException $e) {
    $rechazoTexto = true;
}
assert($rechazoTexto, "Debe rechazar cadenas alfanuméricas inválidas");

$rechazoPrefijo = false;
try {
    normalizarNumeroTelefonico('03331234567');
} catch (InvalidArgumentException $e) {
    $rechazoPrefijo = true;
}
assert($rechazoPrefijo, "Debe rechazar códigos de área no asignados a Venezuela");
echo "[OK] Normalización y validación de números telefónicos verificada.\n";

// Validar restricciones de MariaDB a nivel de motor (triggers y check constraints)
$bloqueoTelDb = false;
try {
    $pdo->prepare("
        INSERT INTO usuarios (nombre, email, cedula, telefono, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta)
        VALUES ('Usuario Prueba', 'malicioso_tel@salud.ve', 'V-88888881', 'sdfasdfsdf', 'hash_test', 2, 1, 1, 1, 'INVITADO')
    ")->execute();
} catch (PDOException $e) {
    if (str_contains($e->getMessage(), '45000') || str_contains($e->getMessage(), 'SICM_ERROR') || str_contains($e->getMessage(), 'chk_usuarios_telefono')) {
        $bloqueoTelDb = true;
    }
}
assert($bloqueoTelDb, "MariaDB debe rechazar inserción de teléfono no numérico con SQLSTATE 45000 o CHECK constraint");
echo "[OK] Restricción MariaDB: rechazo directo de 'sdfasdfsdf' en BD verificado.\n";

$bloqueoCedDb = false;
try {
    $pdo->prepare("
        INSERT INTO usuarios (nombre, email, cedula, telefono, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta)
        VALUES ('Usuario Prueba', 'malicioso_ced@salud.ve', 'cedula_invalida', '0414-1234567', 'hash_test', 2, 1, 1, 1, 'INVITADO')
    ")->execute();
} catch (PDOException $e) {
    if (str_contains($e->getMessage(), '45000') || str_contains($e->getMessage(), 'SICM_ERROR') || str_contains($e->getMessage(), 'chk_usuarios_cedula')) {
        $bloqueoCedDb = true;
    }
}
assert($bloqueoCedDb, "MariaDB debe rechazar inserción de cédula inválida con SQLSTATE 45000 o CHECK constraint");
echo "[OK] Restricción MariaDB: rechazo directo de cédula no normalizada en BD verificado.\n";

echo "=== TODAS LAS PRUEBAS DE INVITACIÓN PASARON EXITOSAMENTE ===\n";
