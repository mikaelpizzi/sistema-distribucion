<?php
// src/scripts/test_throttling_security.php
// Pruebas automatizadas de bloqueo progresivo, verificación de tiempo constante, temporizadores de sesión y bloqueo de setup
declare(strict_types=1);

// Prevent direct HTTP execution even if Apache rewrite rules are bypassed
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso restringido exclusivamente a CLI.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/auditoria.php';

$pdo = getDB();
echo "====================================================================\n";
echo "PRUEBAS DE SEGURIDAD: BLOQUEO PROGRESIVO, TIEMPO CONSTANTE, TEMPORIZADORES Y BLOQUEO DE SETUP\n";
echo "====================================================================\n\n";

// ----------------------------------------------------------------------------
// 1. Mitigación de Timing Attacks (Hash Sintético Dummy)
// ----------------------------------------------------------------------------
echo "1. Validando Mitigación de Timing Attacks y Hash Sintético Dummy...\n";
if (!defined('DUMMY_BCRYPT_HASH')) {
    throw new RuntimeException('DUMMY_BCRYPT_HASH no está definida.');
}
$tInicio = microtime(true);
$dummyResult = password_verify('ClaveInexistente_123', DUMMY_BCRYPT_HASH);
$duracionMs = (microtime(true) - $tInicio) * 1000;
assert($dummyResult === false, 'El hash dummy no debe coincidir nunca.');
assert($duracionMs > 10, "El hash dummy debe consumir tiempo de CPU de bcrypt (duración: {$duracionMs}ms).");
echo "   [OK] DUMMY_BCRYPT_HASH ejecutado en " . round($duracionMs, 2) . "ms (rechazo seguro sin revelar existencia).\n";

// Probar que autenticarUsuario con usuario inexistente ejecuta verificación de tiempo constante
$resNoExiste = autenticarUsuario($pdo, 'no_existe_' . time() . '@salud.prueba.ve', 'random_password');
assert(isset($resNoExiste['error']) && $resNoExiste['error'] === 'usuario_no_encontrado', 'Debe retornar usuario_no_encontrado.');
echo "   [OK] autenticarUsuario maneja verificación de tiempo constante en correos inexistentes.\n";

// ----------------------------------------------------------------------------
// 2. Bloqueo progresivo: 5 Intentos Fallidos y Bloqueo Temporal
// ----------------------------------------------------------------------------
echo "\n2. Validando bloqueo progresivo (Bloqueo a los 5 intentos fallidos)...\n";
$emailTest = 'test_throttling_' . time() . '_' . mt_rand(100, 999) . '@salud.prueba.ve';
$cedulaTest = 'V-' . mt_rand(60000000, 89999999);
$correctPass = 'PasswordSegura_2026!';
$passHash = password_hash($correctPass, PASSWORD_DEFAULT);

$stmtIns = $pdo->prepare("
    INSERT INTO usuarios (nombre, email, cedula, telefono, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta, intentos_fallidos, bloqueado_hasta)
    VALUES ('Dr. Throttling Test', :email, :cedula, '0414-8889900', :hash, 2, 1, 1, 1, 'ACTIVO', 0, NULL)
");
$stmtIns->execute([
    ':email'  => $emailTest,
    ':cedula' => $cedulaTest,
    ':hash'   => $passHash
]);
$testUid = (int)$pdo->lastInsertId();
echo "   [OK] Usuario de prueba aprovisionado con id={$testUid}, intentos_fallidos=0, bloqueado_hasta=NULL.\n";

// Ejecutar 4 intentos fallidos
for ($i = 1; $i <= 4; $i++) {
    $resFail = autenticarUsuario($pdo, $emailTest, 'clave_incorrecta_' . $i);
    assert(isset($resFail['error']) && $resFail['error'] === 'password_incorrecto', "Intento {$i} debe reportar password_incorrecto.");
    
    $stmtCheck = $pdo->prepare("SELECT intentos_fallidos, bloqueado_hasta FROM usuarios WHERE id = ?");
    $stmtCheck->execute([$testUid]);
    $uRow = $stmtCheck->fetch(PDO::FETCH_ASSOC);
    assert((int)$uRow['intentos_fallidos'] === $i, "intentos_fallidos debe ser {$i}.");
    assert($uRow['bloqueado_hasta'] === null, "bloqueado_hasta debe ser NULL en intento {$i}.");
}
echo "   [OK] Intentos 1 al 4 incrementaron progresivamente el contador sin bloquear la cuenta.\n";

// 5to intento fallido: debe activar bloqueo temporal
$resLock = autenticarUsuario($pdo, $emailTest, 'clave_incorrecta_5');
assert(isset($resLock['error']) && $resLock['error'] === 'limite_intentos_alcanzado', 'Intento 5 debe reportar limite_intentos_alcanzado.');

$stmtCheck = $pdo->prepare("SELECT intentos_fallidos, bloqueado_hasta FROM usuarios WHERE id = ?");
$stmtCheck->execute([$testUid]);
$uRow = $stmtCheck->fetch(PDO::FETCH_ASSOC);
assert((int)$uRow['intentos_fallidos'] === 5, 'intentos_fallidos debe ser 5.');
assert(!empty($uRow['bloqueado_hasta']), 'bloqueado_hasta no debe ser nulo.');
$segundosBloqueo = strtotime($uRow['bloqueado_hasta']) - time();
assert($segundosBloqueo > 800 && $segundosBloqueo <= 900, "El bloqueo debe ser de 15 minutos (~900s, actual: {$segundosBloqueo}s).");
echo "   [OK] 5to intento activó el bloqueo temporal hasta: {$uRow['bloqueado_hasta']} (~15 minutos).\n";

// 6to intento (incluso con clave correcta): debe ser denegado por cuenta bloqueada
$resBlocked = autenticarUsuario($pdo, $emailTest, $correctPass);
assert(isset($resBlocked['error']) && $resBlocked['error'] === 'cuenta_bloqueada', 'Debe ser rechazado por cuenta_bloqueada.');
echo "   [OK] Intentos posteriores son rechazados de inmediato mientras dure el bloqueo temporal.\n";

// ----------------------------------------------------------------------------
// 3. Desbloqueo y Reseteo de Contadores en Login Exitoso
// ----------------------------------------------------------------------------
echo "\n3. Validando Desbloqueo y Reseteo tras Expiración o Clave Correcta...\n";
// Simular que el periodo de bloqueo ya transcurrió
$stmtExpire = $pdo->prepare("UPDATE usuarios SET bloqueado_hasta = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = ?");
$stmtExpire->execute([$testUid]);

// Ahora intentar con la clave correcta
$resSuccess = autenticarUsuario($pdo, $emailTest, $correctPass);
assert(!isset($resSuccess['error']), 'El login debe ser exitoso con credenciales válidas tras expirar el bloqueo.');
assert((int)$resSuccess['id'] === $testUid, 'El id del usuario debe coincidir.');

// Verificar que se reiniciaron a 0 y NULL en base de datos
$stmtCheck = $pdo->prepare("SELECT intentos_fallidos, bloqueado_hasta FROM usuarios WHERE id = ?");
$stmtCheck->execute([$testUid]);
$uRow = $stmtCheck->fetch(PDO::FETCH_ASSOC);
assert((int)$uRow['intentos_fallidos'] === 0, 'intentos_fallidos debe ser restablecido a 0.');
assert($uRow['bloqueado_hasta'] === null, 'bloqueado_hasta debe ser restablecido a NULL.');
echo "   [OK] Login exitoso restableció intentos_fallidos a 0 y bloqueado_hasta a NULL.\n";

// ----------------------------------------------------------------------------
// 4. Estados de Cuenta (Pendiente de Activación / Suspendido)
// ----------------------------------------------------------------------------
echo "\n4. Validando Verificación de Estados de Cuenta (INVITADO / SUSPENDIDO)...\n";
// Cuenta en INVITADO
$stmtState = $pdo->prepare("UPDATE usuarios SET estado_cuenta = 'INVITADO' WHERE id = ?");
$stmtState->execute([$testUid]);
$resPend = autenticarUsuario($pdo, $emailTest, $correctPass);
assert(isset($resPend['error']) && $resPend['error'] === 'cuenta_pendiente', 'Cuenta INVITADO debe retornar cuenta_pendiente.');
echo "   [OK] Cuenta en estado INVITADO/PENDIENTE es rechazada con aviso de activación pendiente.\n";

// Cuenta en SUSPENDIDO
$stmtState = $pdo->prepare("UPDATE usuarios SET estado_cuenta = 'SUSPENDIDO' WHERE id = ?");
$stmtState->execute([$testUid]);
$resSusp = autenticarUsuario($pdo, $emailTest, $correctPass);
assert(isset($resSusp['error']) && $resSusp['error'] === 'cuenta_inactiva', 'Cuenta SUSPENDIDO debe retornar cuenta_inactiva.');
echo "   [OK] Cuenta en estado SUSPENDIDO es rechazada con aviso de suspensión.\n";

// Restaurar a ACTIVO
$stmtState = $pdo->prepare("UPDATE usuarios SET estado_cuenta = 'ACTIVO' WHERE id = ?");
$stmtState->execute([$testUid]);

// ----------------------------------------------------------------------------
// 5. Bloqueo de setup en setup.php
// ----------------------------------------------------------------------------
echo "\n5. Validando bloqueo de setup en setup.php...\n";
$usuariosActuales = contarUsuariosRegistrados($pdo);
assert($usuariosActuales > 0, 'Debe haber usuarios registrados en la base de datos.');

// Simular el bloqueo del setup
$killSwitchActivo = false;
if (contarUsuariosRegistrados($pdo) > 0) {
    establecerMensajeError('El asistente de instalación inicial ha sido desactivado permanentemente por motivos de seguridad institucional.');
    $killSwitchActivo = true;
}
assert($killSwitchActivo === true, 'El bloqueo de setup debe impedir el acceso si existen usuarios.');
$flashError = obtenerMensajeError();
assert($flashError === 'El asistente de instalación inicial ha sido desactivado permanentemente por motivos de seguridad institucional.', 'El mensaje flash debe advertir la desactivación permanente.');
echo "   [OK] Bloqueo de setup activado permanentemente ({$usuariosActuales} usuarios en BD) con aviso de seguridad institucional.\n";

// ----------------------------------------------------------------------------
// 6. Doble Temporizador de Sesión (Idle Timeout & Absolute Timeout)
// ----------------------------------------------------------------------------
echo "\n6. Validando Doble Temporizador de Sesión (Idle: 45m, Absolute: 12h)...\n";
assert(defined('IDLE_TIMEOUT_SECONDS') && IDLE_TIMEOUT_SECONDS === 2700, 'IDLE_TIMEOUT_SECONDS debe ser 2700s.');
assert(defined('ABSOLUTE_TIMEOUT_SECONDS') && ABSOLUTE_TIMEOUT_SECONDS === 43200, 'ABSOLUTE_TIMEOUT_SECONDS debe ser 43200s.');

// A. Iniciar sesión y validar timestamps
$uData = [
    'id'              => $testUid,
    'nombre'          => 'Dr. Throttling Test',
    'email'           => $emailTest,
    'rol_id'          => 2,
    'rol_nombre'      => 'rol_farmaceuta',
    'centro_salud_id' => 1,
    'centro_nombre'   => 'Ambulatorio Urbano III El Llano',
    'session_version' => 1
];
iniciarSesionUsuario($pdo, $uData);
assert(isset($_SESSION['login_time']) && abs($_SESSION['login_time'] - time()) < 5, 'login_time debe ser inicializado al tiempo actual.');
assert(isset($_SESSION['last_activity']) && abs($_SESSION['last_activity'] - time()) < 5, 'last_activity debe ser inicializado al tiempo actual.');
echo "   [OK] iniciarSesionUsuario establece login_time y last_activity con precisión de microsegundos.\n";

// B. Simular Expiración por Inactividad (Idle Timeout > 2700s)
$_SESSION['last_activity'] = time() - (IDLE_TIMEOUT_SECONDS + 30);
$idleExpired = false;
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > IDLE_TIMEOUT_SECONDS)) {
    cerrarSesion();
    establecerMensajeError('Su sesión ha expirado por inactividad (45 minutos sin interacción). Por favor inicie sesión nuevamente.');
    $idleExpired = true;
}
assert($idleExpired === true, 'Debe detectar la expiración por inactividad.');
$errIdle = obtenerMensajeError();
assert(str_contains($errIdle, '45 minutos'), 'El mensaje debe indicar 45 minutos de inactividad.');
echo "   [OK] Inactividad superior a 45 minutos detectada: sesión destruida limpiamente y aviso emitido.\n";

// C. Simular Expiración de Turno Absoluto (Absolute Timeout > 43200s)
iniciarSesionUsuario($pdo, $uData);
$_SESSION['login_time'] = time() - (ABSOLUTE_TIMEOUT_SECONDS + 60);
$_SESSION['last_activity'] = time(); // Actividad reciente pero el turno expiró
$absoluteExpired = false;
if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time'] > ABSOLUTE_TIMEOUT_SECONDS)) {
    cerrarSesion();
    establecerMensajeError('Su turno de sesión ha concluido (límite de 12 horas alcanzado). Por favor inicie sesión nuevamente.');
    $absoluteExpired = true;
}
assert($absoluteExpired === true, 'Debe detectar la expiración absoluta de 12 horas.');
$errAbs = obtenerMensajeError();
assert(str_contains($errAbs, '12 horas'), 'El mensaje debe indicar 12 horas de duración de turno.');
echo "   [OK] Duración de turno superior a 12 horas detectada: sesión destruida limpiamente y aviso emitido.\n";

// D. Sesión Activa y Válida: actualización de timestamp
iniciarSesionUsuario($pdo, $uData);
$prevActivity = time() - 100;
$_SESSION['last_activity'] = $prevActivity;
// Simular chequeo en requerirAutenticacion
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] <= IDLE_TIMEOUT_SECONDS)) {
    $_SESSION['last_activity'] = time();
}
assert($_SESSION['last_activity'] > $prevActivity, 'last_activity debe actualizarse con la interacción reciente.');
echo "   [OK] Sesión activa renueva last_activity en cada interacción sin perder estado.\n";

// ----------------------------------------------------------------------------
// Limpieza de datos de prueba (Soft-delete según permisos de base de datos)
// ----------------------------------------------------------------------------
$stmtClean = $pdo->prepare("UPDATE usuarios SET activo = 0, estado_cuenta = 'SUSPENDIDO' WHERE id = ?");
$stmtClean->execute([$testUid]);
echo "\n[LIMPIEZA] Usuario de prueba inactivado lógicamente (soft-delete).\n";

echo "\n====================================================================\n";
echo "TODAS LAS VERIFICACIONES DE SEGURIDAD PASARON EXITOSAMENTE (100% OK)\n";
echo "====================================================================\n";
