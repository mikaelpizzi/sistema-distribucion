<?php
// src/helpers/auth.php
// Módulo de Autenticación, Control de Acceso Basado en Roles (RBAC) y Seguridad de Sesión
declare(strict_types=1);

// Sincronizar zona horaria de la aplicación con la hora legal de Venezuela (UTC-4)
date_default_timezone_set('America/Caracas');

require_once __DIR__ . '/../config/database.php';

// Constantes de seguridad y temporizadores de sesión
if (!defined('IDLE_TIMEOUT_SECONDS')) {
    define('IDLE_TIMEOUT_SECONDS', 2700); // 45 minutos de inactividad
}
if (!defined('ABSOLUTE_TIMEOUT_SECONDS')) {
    define('ABSOLUTE_TIMEOUT_SECONDS', 43200); // 12 horas de duración absoluta de turno
}
if (!defined('DUMMY_BCRYPT_HASH')) {
    define('DUMMY_BCRYPT_HASH', '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012');
}

/**
 * Emits defensive HTTP security headers (fallback when Apache mod_headers is unavailable).
 */
function enviarCabecerasSeguridad(): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self';");
    }
}

/**
 * Prevents browsers and proxies from caching sensitive clinical or authentication views.
 */
function enviarCabecerasNoCache(): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

enviarCabecerasSeguridad();

// Ampliar la vida de la sesión PHP a 24 horas para evitar expiraciones prematuras
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    @ini_set('session.gc_maxlifetime', '86400');
    session_set_cookie_params([
        'lifetime' => 86400,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

/**
 * Cuenta cuántos usuarios existen en el sistema para determinar si procede el setup inicial.
 */
function contarUsuariosRegistrados(PDO $pdo): int
{
    try {
        return (int)$pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Obtiene los datos del usuario en la sesión activa, o null si no está autenticado.
 */
function obtenerUsuarioSesion(): ?array
{
    if (empty($_SESSION['usuario_id'])) {
        return null;
    }

    return [
        'id'              => (int)$_SESSION['usuario_id'],
        'nombre'          => (string)($_SESSION['usuario_nombre'] ?? ''),
        'email'           => (string)($_SESSION['usuario_email'] ?? ''),
        'rol_id'          => (int)($_SESSION['rol_id'] ?? 0),
        'rol_nombre'      => (string)($_SESSION['rol_nombre'] ?? ''),
        'centro_salud_id' => isset($_SESSION['centro_salud_id']) && $_SESSION['centro_salud_id'] !== null ? (int)$_SESSION['centro_salud_id'] : null,
        'centro_nombre'   => (string)($_SESSION['centro_nombre'] ?? 'Red Municipal Central'),
        'session_version' => (int)($_SESSION['session_version'] ?? 1),
        'permisos'        => (array)($_SESSION['usuario_permisos'] ?? [])
    ];
}

/**
 * Consulta los códigos de permisos asociados al rol del usuario en la base de datos.
 *
 * @param PDO $pdo
 * @param int $rolId
 * @return array<string> Lista de códigos de permiso atómicos
 */
function cargarPermisosRol(PDO $pdo, int $rolId): array
{
    try {
        $stmt = $pdo->prepare("
            SELECT p.codigo
            FROM permisos p
            INNER JOIN rol_permisos rp ON rp.permiso_id = p.id
            WHERE rp.rol_id = :rol_id
        ");
        $stmt->execute([':rol_id' => $rolId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Valida si el usuario activo cuenta con un permiso atómico específico.
 */
function tienePermiso(string $permiso): bool
{
    if (!isset($_SESSION['usuario_permisos']) || !is_array($_SESSION['usuario_permisos'])) {
        if (!empty($_SESSION['rol_id'])) {
            try {
                $pdo = getDB();
                $_SESSION['usuario_permisos'] = cargarPermisosRol($pdo, (int)$_SESSION['rol_id']);
            } catch (Throwable $e) {
                $_SESSION['usuario_permisos'] = [];
            }
        } else {
            $_SESSION['usuario_permisos'] = [];
        }
    }
    return in_array($permiso, $_SESSION['usuario_permisos'], true);
}

/**
 * Valida si el rol del usuario autenticado coincide con el nombre de rol especificado.
 */
function esRol(string $nombreRol): bool
{
    return isset($_SESSION['rol_nombre']) && $_SESSION['rol_nombre'] === $nombreRol;
}

/**
 * Determina si el usuario tiene alcance para supervisar todos los ambulatorios de la red.
 */
function puedeSupervisarTodaLaRed(): bool
{
    return tienePermiso('CENTROS_VER_GLOBAL') || (!isset($_SESSION['centro_salud_id']) || $_SESSION['centro_salud_id'] === null);
}

/**
 * Verifica contraseñas contra hash Bcrypt/Argon2 o SHA-256 legacy de la base de datos.
 */
function verificarPassword(string $password, string $hashAlmacenado): bool
{
    // 1. Compatibilidad con SHA-256 nativo de seeders iniciales (64 caracteres hexadecimales)
    if (strlen($hashAlmacenado) === 64 && ctype_xdigit($hashAlmacenado)) {
        return hash_equals(hash('sha256', $password), $hashAlmacenado);
    }

    // 2. Hash estándar nativo de PHP (Bcrypt / Argon2id)
    return password_verify($password, $hashAlmacenado);
}

/**
 * Intenta autenticar un usuario por email y contraseña.
 */
function autenticarUsuario(PDO $pdo, string $email, string $password): ?array
{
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
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuario) {
        // Mitigación de Timing Attacks: consumir tiempo de cómputo bcrypt
        password_verify($password, DUMMY_BCRYPT_HASH);
        return ['error' => 'usuario_no_encontrado'];
    }

    if (in_array($usuario['estado_cuenta'], ['PENDIENTE_ACTIVACION', 'INVITADO'], true)) {
        return ['error' => 'cuenta_pendiente'];
    }

    if ((int)$usuario['activo'] !== 1 || $usuario['estado_cuenta'] === 'SUSPENDIDO') {
        return ['error' => 'cuenta_inactiva'];
    }

    // Verificar Bloqueo Temporal
    if (!empty($usuario['bloqueado_hasta']) && strtotime($usuario['bloqueado_hasta']) > time()) {
        $minutos = (int)ceil((strtotime($usuario['bloqueado_hasta']) - time()) / 60);
        return [
            'error'           => 'cuenta_bloqueada',
            'bloqueado_hasta' => $usuario['bloqueado_hasta'],
            'minutos'         => $minutos
        ];
    }

    if (!verificarPassword($password, $usuario['password_hash'])) {
        $intentosPrevios = (int)($usuario['intentos_fallidos'] ?? 0);
        if (!empty($usuario['bloqueado_hasta']) && strtotime($usuario['bloqueado_hasta']) <= time()) {
            $intentosPrevios = 0;
        }
        $nuevosIntentos = $intentosPrevios + 1;

        if ($nuevosIntentos >= 5) {
            $bloqueoHasta = date('Y-m-d H:i:s', time() + (15 * 60));
            $stmtUp = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = ?, bloqueado_hasta = ? WHERE id = ?");
            $stmtUp->execute([$nuevosIntentos, $bloqueoHasta, $usuario['id']]);
            return [
                'error'           => 'limite_intentos_alcanzado',
                'intentos'        => $nuevosIntentos,
                'bloqueado_hasta' => $bloqueoHasta
            ];
        } else {
            $stmtUp = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = ? WHERE id = ?");
            $stmtUp->execute([$nuevosIntentos, $usuario['id']]);
            return [
                'error'    => 'password_incorrecto',
                'intentos' => $nuevosIntentos
            ];
        }
    }

    // Login exitoso: restablecer contadores de seguridad
    $stmtReset = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?");
    $stmtReset->execute([$usuario['id']]);
    $usuario['intentos_fallidos'] = 0;
    $usuario['bloqueado_hasta'] = null;

    iniciarSesionUsuario($pdo, $usuario);

    return $usuario;
}

/**
 * Inicializa la sesión PHP con los datos del usuario autenticado y sincroniza el contexto SQL de auditoría.
 */
function iniciarSesionUsuario($pdoOrUser, ?array $usuario = null): void
{
    if (is_array($pdoOrUser)) {
        $usuario = $pdoOrUser;
        $pdo = getDB();
    } else {
        $pdo = $pdoOrUser instanceof PDO ? $pdoOrUser : getDB();
    }

    // Iniciar sesión y regenerar ID para prevenir fijación de sesión
    if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    $ahora = time();
    $_SESSION['login_time']        = $ahora;
    $_SESSION['last_activity']     = $ahora;
    $_SESSION['ultimo_acceso']     = $ahora;
    $_SESSION['usuario_id']        = (int)$usuario['id'];
    $_SESSION['usuario_nombre']    = $usuario['nombre'];
    $_SESSION['usuario_email']     = $usuario['email'];
    $_SESSION['rol_id']            = (int)$usuario['rol_id'];
    $_SESSION['rol_nombre']        = $usuario['rol_nombre'] ?? '';
    $_SESSION['centro_salud_id']   = isset($usuario['centro_salud_id']) && $usuario['centro_salud_id'] !== null ? (int)$usuario['centro_salud_id'] : null;
    $_SESSION['centro_nombre']     = $usuario['centro_nombre'] ?? 'Red Municipal Central';
    $_SESSION['session_version']   = (int)($usuario['session_version'] ?? 1);
    $_SESSION['sesion_user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? 'CLI';
    $_SESSION['sesion_ip']         = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $_SESSION['usuario_permisos']  = cargarPermisosRol($pdo, (int)$usuario['rol_id']);
    $_SESSION['permisos_sync_at']  = $ahora;
    // Rotate CSRF token on authentication to prevent pre-auth token fixation
    $_SESSION['csrf_token']        = bin2hex(random_bytes(32));

    establecerContextoAuditoriaSQL(
        $pdo,
        (int)$usuario['id'],
        $_SESSION['sesion_ip'],
        $_SESSION['sesion_user_agent']
    );
}

/**
 * Guardián de seguridad: Requiere autenticación obligatoria.
 * Redirige a setup.php si la base de datos está vacía, o a login.php si no hay sesión.
 */
function requerirAutenticacion(PDO $pdo): array
{
    enviarCabecerasNoCache();

    // 1. Si no hay usuarios en la BD, forzar el asistente de primer arranque (Setup)
    if (contarUsuariosRegistrados($pdo) === 0) {
        header('Location: setup.php');
        exit;
    }

    // 2. Si no hay sesión iniciada, enviar a login con aviso informativo
    $usuario = obtenerUsuarioSesion();
    if (!$usuario) {
        establecerMensajeExito('Su sesión ha expirado o requiere autenticación para ingresar.');
        header('Location: login.php');
        exit;
    }

    // Doble Temporizador de Seguridad de Sesión
    // A. Verificar Inactividad (Idle Timeout: 45 min)
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > IDLE_TIMEOUT_SECONDS)) {
        cerrarSesion();
        establecerMensajeError('Su sesión ha expirado por inactividad (45 minutos sin interacción). Por favor inicie sesión nuevamente.');
        header('Location: login.php');
        exit;
    }

    // B. Verificar Tiempo Absoluto (Absolute Timeout: 12 horas)
    if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time'] > ABSOLUTE_TIMEOUT_SECONDS)) {
        cerrarSesion();
        establecerMensajeError('Su turno de sesión ha concluido (límite de 12 horas alcanzado). Por favor inicie sesión nuevamente.');
        header('Location: login.php');
        exit;
    }

    // Sesión vigente: actualizar marcas temporales de actividad
    $_SESSION['last_activity'] = time();
    $_SESSION['ultimo_acceso'] = time();

    // Recargar permisos preventivamente si no existen en sesión activa
    if (!isset($_SESSION['usuario_permisos']) || !is_array($_SESSION['usuario_permisos'])) {
        $_SESSION['usuario_permisos'] = cargarPermisosRol($pdo, (int)$usuario['rol_id']);
        $usuario['permisos'] = $_SESSION['usuario_permisos'];
    }

    // 3. Verificación de integridad de sesión del cliente
    $uaActual = $_SERVER['HTTP_USER_AGENT'] ?? 'CLI';
    $uaPrevio = $_SESSION['sesion_user_agent'] ?? null;
    if ($uaPrevio !== null && $uaPrevio !== $uaActual) {
        cerrarSesion();
        establecerMensajeError('Sesión finalizada: Se detectó un cambio de navegador o dispositivo. Por seguridad, inicie sesión nuevamente.');
        header('Location: login.php');
        exit;
    }

    // Mantener la IP sincronizada sin invalidar la sesión (previene falsos positivos en redes móviles o puentes Docker)
    $ipActual = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    if (!empty($_SESSION['sesion_ip']) && $_SESSION['sesion_ip'] !== $ipActual) {
        $_SESSION['sesion_ip'] = $ipActual;
    }

    // 4. Verify account status, session_version, and live role/center/permissions sync
    $stmt = $pdo->prepare("
        SELECT u.activo, u.estado_cuenta, u.rol_id, r.nombre AS rol_nombre,
               u.centro_salud_id, cs.nombre AS centro_nombre, u.session_version
        FROM usuarios u
        INNER JOIN roles r ON r.id = u.rol_id
        LEFT JOIN centros_salud cs ON cs.id = u.centro_salud_id
        WHERE u.id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $usuario['id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || (int)$row['activo'] !== 1 || $row['estado_cuenta'] !== 'ACTIVO') {
        cerrarSesion();
        establecerMensajeError('Su cuenta ha sido desactivada o suspendida. Comuníquese con el administrador.');
        header('Location: login.php');
        exit;
    }

    if (isset($_SESSION['session_version']) && (int)$row['session_version'] !== (int)$_SESSION['session_version']) {
        cerrarSesion();
        establecerMensajeError('Su sesión ha sido revocada debido a un cambio de seguridad o cierre remoto.');
        header('Location: login.php');
        exit;
    }

    $rolDb = (int)$row['rol_id'];
    $centroDb = $row['centro_salud_id'] !== null ? (int)$row['centro_salud_id'] : null;
    $rolCambio = $rolDb !== (int)($_SESSION['rol_id'] ?? 0);
    $centroCambio = $centroDb !== (isset($_SESSION['centro_salud_id']) && $_SESSION['centro_salud_id'] !== null ? (int)$_SESSION['centro_salud_id'] : null);
    $syncVencido = (time() - (int)($_SESSION['permisos_sync_at'] ?? 0)) > 60;

    if ($rolCambio || $centroCambio || $syncVencido) {
        $_SESSION['rol_id'] = $rolDb;
        $_SESSION['rol_nombre'] = (string)$row['rol_nombre'];
        $_SESSION['centro_salud_id'] = $centroDb;
        $_SESSION['centro_nombre'] = $row['centro_nombre'] ?? 'Red Municipal Central';
        $_SESSION['usuario_permisos'] = cargarPermisosRol($pdo, $rolDb);
        $_SESSION['permisos_sync_at'] = time();

        $usuario['rol_id'] = $_SESSION['rol_id'];
        $usuario['rol_nombre'] = $_SESSION['rol_nombre'];
        $usuario['centro_salud_id'] = $_SESSION['centro_salud_id'];
        $usuario['centro_nombre'] = $_SESSION['centro_nombre'];
        $usuario['permisos'] = $_SESSION['usuario_permisos'];
    }

    // Sincronizar contexto de auditoría con la conexión SQL para disparadores automáticos
    establecerContextoAuditoriaSQL(
        $pdo,
        (int)$usuario['id'],
        $_SESSION['sesion_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null),
        $_SESSION['sesion_user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null)
    );

    return $usuario;
}

/**
 * Cierra la sesión activa destruyendo tokens y cookies.
 */
function cerrarSesion(): void
{
    $_SESSION = [];
    if (!headers_sent() && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Obtiene o inicializa el token CSRF para la sesión activa.
 */
function obtenerCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Valida un token CSRF provisto contra el token de la sesión activa.
 */
function validarCsrfToken(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Almacena un mensaje de éxito en la sesión flash.
 */
function establecerMensajeExito(string $mensaje): void
{
    if (!headers_sent() && session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['mensaje_exito'] = $mensaje;
}

/**
 * Almacena un mensaje de error en la sesión flash.
 */
function establecerMensajeError(string $mensaje): void
{
    if (!headers_sent() && session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['mensaje_error'] = $mensaje;
}

/**
 * Recupera y consume el mensaje de éxito de la sesión flash.
 */
function obtenerMensajeExito(): ?string
{
    if (!headers_sent() && session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $mensaje = $_SESSION['mensaje_exito'] ?? null;
    unset($_SESSION['mensaje_exito']);
    return $mensaje !== null ? (string)$mensaje : null;
}

/**
 * Recupera y consume el mensaje de error de la sesión flash.
 */
function obtenerMensajeError(): ?string
{
    if (!headers_sent() && session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $mensaje = $_SESSION['mensaje_error'] ?? null;
    unset($_SESSION['mensaje_error']);
    return $mensaje !== null ? (string)$mensaje : null;
}

/**
 * Valida y normaliza un número telefónico venezolano al estándar interoperable.
 *
 * Formatos aceptados:
 * - 11 dígitos nacionales: 04141234567, 0414-1234567, (0414) 123.4567
 * - 10 dígitos sin cero inicial: 4141234567 -> 0414-1234567
 * - 12 dígitos con código de país +58: +584141234567, 58-414-1234567 -> 0414-1234567
 *
 * @param string|null $val Cadena original ingresada
 * @return string|null Cadena normalizada con formato '04XX-XXXXXXX' o null si está vacía
 * @throws InvalidArgumentException Si el formato numérico o código de área no es válido
 */
function normalizarNumeroTelefonico(?string $val): ?string
{
    if ($val === null) {
        return null;
    }
    $trimmed = trim($val);
    if ($trimmed === '') {
        return null;
    }

    // Extraer únicamente dígitos numéricos
    $digits = preg_replace('/\D/', '', $trimmed);
    $len = strlen($digits);

    // Manejo de prefijo internacional +58 (12 dígitos)
    if ($len === 12 && str_starts_with($digits, '58')) {
        $digits = '0' . substr($digits, 2);
        $len = 11;
    }

    // Manejo de 10 dígitos sin cero inicial
    if ($len === 10 && $digits[0] !== '0') {
        $digits = '0' . $digits;
        $len = 11;
    }

    if ($len !== 11 || $digits[0] !== '0') {
        throw new InvalidArgumentException("El número telefónico debe contener 11 dígitos numéricos con código de área u operadora (ej: 0414-1234567).");
    }

    // Validar código de área u operadora nacional venezolano (02xx fijos, 0412/0414/0416/0424/0426 móviles)
    $codigoArea = substr($digits, 0, 4);
    if (!preg_match('/^0(2\d{2}|4(12|14|16|24|26))$/', $codigoArea)) {
        throw new InvalidArgumentException("El código u operadora '{$codigoArea}' no es válido en el territorio nacional.");
    }

    return substr($digits, 0, 4) . '-' . substr($digits, 4);
}

/**
 * Safely extracts a scalar string from an input array, preventing TypeError when an array is supplied.
 */
function inputStr(array $source, string $key, string $default = ''): string
{
    return isset($source[$key]) && is_string($source[$key]) ? $source[$key] : $default;
}

/**
 * Validates that a date string strictly matches YYYY-MM-DD and represents a real calendar date.
 */
function validarFechaIso(string $fecha): bool
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
        return false;
    }
    $d = DateTime::createFromFormat('Y-m-d', $fecha);
    return $d !== false && $d->format('Y-m-d') === $fecha;
}

/**
 * Escapes LIKE wildcard characters so user-supplied search terms are matched literally.
 */
function escapeLike(string $term): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
}




