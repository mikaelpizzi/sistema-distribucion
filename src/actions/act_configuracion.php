<?php
declare(strict_types=1);

/**
 * Action Handler: Configuración Institucional y Respaldo de Base de Datos
 * Sistema Integrado de Control de Medicamentos (SICM)
 */

if (!defined('SICM_CONTROLADOR')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

switch ($accion) {
    case 'descargar_respaldo':
        set_time_limit(0);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            establecerMensajeError('Método HTTP no permitido para generar respaldos.');
            header('Location: index.php?tab=configuracion');
            exit;
        }

        if (!validarCsrfToken($_POST['csrf_token'] ?? '')) {
            establecerMensajeError('Sesión expirada o token CSRF inválido.');
            header('Location: index.php?tab=configuracion');
            exit;
        }

        if (!tienePermiso('SISTEMA_RESPALDO')) {
            establecerMensajeError('Acceso denegado: Se requieren permisos de Respaldo de Base de Datos.');
            header('Location: index.php?tab=configuracion');
            exit;
        }

        // 1. Trazabilidad Obligatoria en Auditoría
        registrarAuditoria($pdo, $usuarioSesionId, 'EXPORTAR_RESPALDO_BD', 'CONTROL_SISTEMA', null, [
            'evento' => 'Descarga manual bajo demanda de copia de seguridad caliente (Full Dump)',
            'metodo' => 'mariadb-dump con compresión gzip',
            'ip_remota' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'CLI / Local'
        ]);

        // 2. Limpieza de cualquier búfer de salida activo para prevenir corrupción binaria
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        // 3. Parámetros de conexión desde entorno o defaults (usuario dedicado de solo respaldo)
        $host = $_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? (getenv('DB_HOST') ?: '127.0.0.1');
        $db = $_ENV['DB_NAME'] ?? $_SERVER['DB_NAME'] ?? (getenv('DB_NAME') ?: 'control_medicamentos_red');
        $user = $_ENV['DB_BACKUP_USER'] ?? $_SERVER['DB_BACKUP_USER'] ?? (getenv('DB_BACKUP_USER') ?: 'backup_salud_user');
        $pass = $_ENV['DB_BACKUP_PASS'] ?? $_SERVER['DB_BACKUP_PASS'] ?? (getenv('DB_BACKUP_PASS') ?: 'backup_password_seguro_2026');

        $fecha = date('Ymd_His');
        $filename = "respaldo_sicm_{$fecha}.sql.gz";

        // 4. Encabezados HTTP RFC 1952 / RFC 2616 para descarga binaria directa
        header('Content-Type: application/gzip');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        header('Content-Transfer-Encoding: binary');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Expires: 0');

        // 5. Invocación segura de mariadb-dump con compresión gzip directa
        $dumpCmd = 'mariadb-dump -h ' . escapeshellarg($host) . ' -u ' . escapeshellarg($user)
            . ' --single-transaction --quick --routines --triggers --events --hex-blob --default-character-set=utf8mb4 '
            . escapeshellarg($db) . ' | gzip -c -9';

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'], // stdout
            2 => ['pipe', 'w']  // stderr
        ];

        $env = [
            'MYSQL_PWD' => $pass,
            'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'
        ];

        $process = proc_open(
            ['bash', '-c', 'set -o pipefail; ' . $dumpCmd],
            $descriptors,
            $pipes,
            null,
            $env
        );

        if (is_resource($process)) {
            fclose($pipes[0]);
            fpassthru($pipes[1]);
            fclose($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);

            if ($exitCode !== 0 && !empty($stderr)) {
                error_log("SICM Backup Error: " . $stderr);
            }
        } else {
            http_response_code(500);
            echo "Error interno de servidor: No se pudo invocar el proceso de volcado.";
        }
        exit;

    case 'guardar_identidad_institucional':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=configuracion');
            exit;
        }

        $actual = obtenerConfiguracionInstitucional($pdo);

        $nombreSistema = array_key_exists('nombre_sistema', $_POST) ? trim(inputStr($_POST, 'nombre_sistema')) : (string)($actual['nombre_sistema'] ?? '');
        $siglasSistema = array_key_exists('siglas_sistema', $_POST) ? strtoupper(trim(inputStr($_POST, 'siglas_sistema'))) : (string)($actual['siglas_sistema'] ?? '');
        $enteRector = array_key_exists('ente_rector', $_POST) ? trim(inputStr($_POST, 'ente_rector')) : (string)($actual['ente_rector'] ?? '');
        $municipio = array_key_exists('municipio', $_POST) ? trim(inputStr($_POST, 'municipio')) : (string)($actual['municipio'] ?? '');
        $diasFefo = array_key_exists('dias_alerta_fefo', $_POST) ? (int)$_POST['dias_alerta_fefo'] : (int)($actual['dias_alerta_fefo'] ?? 60);
        $eliminarLogo = !empty($_POST['eliminar_logo']);
        $logotipoRuta = trim(inputStr($_POST, 'logotipo_ruta'));

        if (mb_strlen($nombreSistema, 'UTF-8') < 3 || mb_strlen($siglasSistema, 'UTF-8') < 2 || mb_strlen($enteRector, 'UTF-8') < 3) {
            establecerMensajeError('Los campos Nombre del Sistema, Siglas y Ente Rector son obligatorios.');
            header('Location: index.php?tab=configuracion');
            exit;
        }
        if (
            mb_strlen($siglasSistema, 'UTF-8') > 20
            || mb_strlen($nombreSistema, 'UTF-8') > 120
            || mb_strlen($enteRector, 'UTF-8') > 150
            || mb_strlen($municipio, 'UTF-8') > 100
        ) {
            establecerMensajeError('Uno o más campos exceden la longitud máxima permitida (Siglas <= 20, Nombre <= 120, Ente Rector <= 150, Municipio <= 100).');
            header('Location: index.php?tab=configuracion');
            exit;
        }

        if ($diasFefo < 1 || $diasFefo > 365) {
            establecerMensajeError('El umbral de alerta FEFO debe situarse entre 1 y 365 días.');
            header('Location: index.php?tab=configuracion');
            exit;
        }

        $rutaFinalLogo = $actual['logotipo_ruta'];
        $rutaLogoAnteriorABorrar = null;

        if ($eliminarLogo) {
            if (!empty($actual['logotipo_ruta']) && str_starts_with($actual['logotipo_ruta'], 'public/img/logo_institucional_')) {
                $rutaLogoAnteriorABorrar = __DIR__ . '/../' . $actual['logotipo_ruta'];
            }
            $rutaFinalLogo = null;
        }

        // Procesar carga de archivo de imagen (Drag & Drop / Selector de Archivos)
        if (isset($_FILES['logotipo_archivo']) && $_FILES['logotipo_archivo']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['logotipo_archivo']['error'] !== UPLOAD_ERR_OK) {
                establecerMensajeError('Error al subir el archivo de logotipo (código ' . (int)$_FILES['logotipo_archivo']['error'] . ').');
                header('Location: index.php?tab=configuracion');
                exit;
            }
            $file = $_FILES['logotipo_archivo'];
            $maxBytes = 2 * 1024 * 1024; // 2 MB
            if ($file['size'] > $maxBytes) {
                establecerMensajeError('El archivo de imagen no debe superar los 2 MB.');
                header('Location: index.php?tab=configuracion');
                exit;
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            $permitidos = [
                'image/png' => 'png',
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp'
            ];

            if (!isset($permitidos[$mime])) {
                establecerMensajeError('Formato de imagen no permitido. Admite exclusivamente PNG, JPG y WEBP.');
                header('Location: index.php?tab=configuracion');
                exit;
            }

            $uploadDir = __DIR__ . '/../public/img';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }

            $ext = $permitidos[$mime];
            $destName = 'logo_institucional_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $destPath = $uploadDir . '/' . $destName;

            if (move_uploaded_file($file['tmp_name'], $destPath)) {
                // Guardar la ruta subida para que procesar.php la elimine si falla el commit en BD
                $archivoSubidoRuta = $destPath;
                if (!empty($actual['logotipo_ruta']) && str_starts_with($actual['logotipo_ruta'], 'public/img/logo_institucional_')) {
                    $rutaLogoAnteriorABorrar = __DIR__ . '/../' . $actual['logotipo_ruta'];
                }
                $rutaFinalLogo = 'public/img/' . $destName;
            } else {
                establecerMensajeError('Error interno al almacenar el archivo de logotipo en el servidor.');
                header('Location: index.php?tab=configuracion');
                exit;
            }
        } elseif ($logotipoRuta !== '') {
            $rutaNormalizada = str_replace('\\', '/', $logotipoRuta);
            if (
                str_contains($rutaNormalizada, '..')
                || preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $rutaNormalizada)
                || !preg_match('#^public/img/[A-Za-z0-9_./-]+\.(png|jpe?g|webp)$#i', $rutaNormalizada)
            ) {
                establecerMensajeError('La ruta de logotipo proporcionada no es válida o no pertenece al directorio autorizado.');
                header('Location: index.php?tab=configuracion');
                exit;
            }
            $rutaFinalLogo = $rutaNormalizada;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmt = $pdo->prepare("
            UPDATE configuracion_institucional
            SET nombre_sistema = :nombre,
                siglas_sistema = :siglas,
                ente_rector = :ente,
                municipio = :municipio,
                logotipo_ruta = :logo,
                dias_alerta_fefo = :dias
            WHERE id = 1
        ");
        $stmt->execute([
            ':nombre' => $nombreSistema,
            ':siglas' => $siglasSistema,
            ':ente' => $enteRector,
            ':municipio' => $municipio,
            ':logo' => $rutaFinalLogo,
            ':dias' => $diasFefo
        ]);

        // Auditoría del cambio con delta detallado
        registrarAuditoria($pdo, $usuarioSesionId, 'ACTUALIZAR_IDENTIDAD_INSTITUCIONAL', 'configuracion_institucional', 1, [
            'evento' => 'Actualización de Identidad Institucional y Parametrización FEFO',
            'delta' => [
                'nombre_sistema' => ['antes' => $actual['nombre_sistema'], 'despues' => $nombreSistema],
                'siglas_sistema' => ['antes' => $actual['siglas_sistema'], 'despues' => $siglasSistema],
                'ente_rector' => ['antes' => $actual['ente_rector'], 'despues' => $enteRector],
                'municipio' => ['antes' => $actual['municipio'], 'despues' => $municipio],
                'dias_alerta_fefo' => ['antes' => $actual['dias_alerta_fefo'], 'despues' => $diasFefo],
                'logotipo_ruta' => ['antes' => $actual['logotipo_ruta'], 'despues' => $rutaFinalLogo]
            ]
        ]);

        $pdo->commit();
        // Eliminar el logotipo anterior solo después de confirmar el commit en BD
        if ($rutaLogoAnteriorABorrar !== null && file_exists($rutaLogoAnteriorABorrar)) {
            @unlink($rutaLogoAnteriorABorrar);
        }
        establecerMensajeExito('Identidad institucional y parámetros actualizados exitosamente.');
        header('Location: index.php?tab=configuracion');
        exit;

    default:
        header('Location: index.php?tab=configuracion');
        exit;
}
