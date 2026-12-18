<?php
// src/config/database.php
// Conexión nativa a MariaDB/MySQL mediante PDO sin librerías externas
declare(strict_types=1);

// Sincronizar zona horaria de la aplicación con la hora legal de Venezuela (UTC-4)
date_default_timezone_set('America/Caracas');

/**
 * Establece las variables de contexto de sesión SQL (@app_user_id, @app_client_ip, @app_user_agent)
 * en la conexión PDO activa para que los triggers de auditoría registren al operador web real.
 */
function establecerContextoAuditoriaSQL(
    PDO $pdo,
    ?int $usuarioId = null,
    ?string $ip = null,
    ?string $userAgent = null,
    bool $resetCache = false
): void {
    static $ultimaFirma = null;

    if ($resetCache) {
        $ultimaFirma = null;
        return;
    }

    try {
        $ip = $ip ?? ($_SESSION['sesion_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
        $userAgent = $userAgent ?? ($_SESSION['sesion_user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'CLI'));

        $ipNorm = $ip !== null ? substr($ip, 0, 45) : null;
        $uaNorm = $userAgent !== null ? substr($userAgent, 0, 255) : null;
        $firma = spl_object_id($pdo) . '|' . ($usuarioId ?? 'NULL') . '|' . ($ipNorm ?? 'NULL') . '|' . ($uaNorm ?? 'NULL');

        // Omitir sentencias SET redundantes si la conexión y el contexto del operador no cambiaron en esta solicitud
        if ($ultimaFirma === $firma) {
            return;
        }

        $usrSql = $usuarioId !== null ? (int)$usuarioId : 'NULL';
        $ipSql  = $ipNorm !== null ? $pdo->quote($ipNorm) : 'NULL';
        $uaSql  = $uaNorm !== null ? $pdo->quote($uaNorm) : 'NULL';

        $pdo->exec("SET @app_user_id = {$usrSql}, @app_client_ip = {$ipSql}, @app_user_agent = {$uaSql};");
        $ultimaFirma = $firma;
    } catch (Throwable $e) {
        error_log('[AUDITORIA SQL CONTEXT ERROR]: ' . $e->getMessage());
    }
}

/**
 * Limpia las variables de contexto de sesión SQL en la conexión PDO activa.
 */
function limpiarContextoAuditoriaSQL(PDO $pdo): void
{
    try {
        $pdo->exec("SET @app_user_id = NULL, @app_client_ip = NULL, @app_user_agent = NULL;");
        establecerContextoAuditoriaSQL($pdo, null, null, null, true);
    } catch (Throwable $e) {
        error_log('[AUDITORIA SQL CONTEXT CLEAN ERROR]: ' . $e->getMessage());
    }
}

function getDB(bool $cerrar = false): ?PDO
{
    static $pdo = null;

    if ($cerrar) {
        if ($pdo instanceof PDO) {
            try {
                // Revertir transacciones sin confirmar antes de cerrar para evitar bloqueos y transacciones huérfanas
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (Throwable $e) {
                // Ignorar errores de rollback durante el cierre del proceso
            }
            $pdo = null;
        }
        return null;
    }

    if ($pdo === null) {
        // En el contenedor único y ejecución local, el host por defecto es '127.0.0.1'.
        $host = $_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? (getenv('DB_HOST') ?: 'db');
        $db   = $_ENV['DB_NAME'] ?? $_SERVER['DB_NAME'] ?? (getenv('DB_NAME') ?: 'control_medicamentos_red');
        $user = $_ENV['DB_USER'] ?? $_SERVER['DB_USER'] ?? (getenv('DB_USER') ?: 'app_salud_user');
        $pass = $_ENV['DB_PASS'] ?? $_SERVER['DB_PASS'] ?? (getenv('DB_PASS') ?: 'app_password_seguro_2026');

        $opciones = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Excepciones ante fallos de integridad SQL
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Arreglos asociativos planos
            PDO::ATTR_EMULATE_PREPARES   => false,                  // Prepared statements reales en el motor
        ];

        // Intentar conectar con la configuración principal
        $dsn = "mysql:host={$host};dbname={$db};charset=utf8mb4";
        try {
            $pdo = new PDO($dsn, $user, $pass, $opciones);
        } catch (PDOException $e) {
            // Reintento con fallback a 127.0.0.1 si se ejecuta localmente fuera de Docker
            try {
                $dsnLocal = "mysql:host=127.0.0.1;dbname={$db};charset=utf8mb4";
                $pdo = new PDO($dsnLocal, $user, $pass, $opciones);
            } catch (PDOException $e2) {
                // Reintento con fallback a control_medicamentos_salud si aplica
                try {
                    $dsnSalud = "mysql:host={$host};dbname=control_medicamentos_salud;charset=utf8mb4";
                    $pdo = new PDO($dsnSalud, $user, $pass, $opciones);
                } catch (PDOException $e3) {
                    error_log('[SICM DB CONNECTION ERROR]: Primary=' . $e->getMessage() . ' | Final=' . $e3->getMessage());
                    http_response_code(500);
                    die("Error de Infraestructura: No fue posible conectar con la base de datos institucional. Contacte al administrador del sistema.");
                }
            }
        }

        // Forzar zona horaria de MariaDB a UTC-4 (America/Caracas)
        try {
            $pdo->exec("SET time_zone = '-04:00';");
        } catch (Throwable $tzErr) {
            // Continuar si la directiva ya viene configurada por el servidor
        }

        // Si la sesión PHP ya está iniciada con un usuario activo, sincronizar variables SQL en la conexión
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['usuario_id'])) {
            establecerContextoAuditoriaSQL(
                $pdo,
                (int)$_SESSION['usuario_id'],
                $_SESSION['sesion_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null),
                $_SESSION['sesion_user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null)
            );
        }
    }

    return $pdo;
}

/**
 * Libera de forma segura la conexión PDO activa y revierte cualquier transacción pendiente.
 * Libera de inmediato la memoria en el servidor MySQL/MariaDB.
 */
function cerrarConexionDB(): void
{
    getDB(true);
}

// Cerrar automáticamente la conexión PDO y revertir transacciones pendientes al finalizar la solicitud
register_shutdown_function(function (): void {
    cerrarConexionDB();
});

