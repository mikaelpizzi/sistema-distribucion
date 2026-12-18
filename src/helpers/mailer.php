<?php
// src/helpers/mailer.php
// Servicio de Notificacion Transaccional Hibrido (SMTP TLS Nativo + Fallback Local / Demostracion)
declare(strict_types=1);

// Sincronizar zona horaria de la aplicacion con la hora legal de Venezuela (UTC-4)
date_default_timezone_set('America/Caracas');

/**
 * Carga variables de entorno desde un archivo .env local si existen y no están definidas.
 */
function cargarEnvLocalMailer(): void
{
    static $cargado = false;
    if ($cargado) {
        return;
    }
    $cargado = true;

    $rutas = [
        dirname(__DIR__, 2) . '/.env',
        dirname(__DIR__) . '/.env',
    ];
    foreach ($rutas as $rutaEnv) {
        if (!is_file($rutaEnv) || !is_readable($rutaEnv)) {
            continue;
        }
        $lineas = @file($rutaEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lineas)) {
            continue;
        }
        foreach ($lineas as $linea) {
            $linea = trim($linea);
            if ($linea === '' || str_starts_with($linea, '#') || !str_contains($linea, '=')) {
                continue;
            }
            [$clave, $valor] = explode('=', $linea, 2);
            $clave = trim($clave);
            $valor = trim($valor, " \t\n\r\0\x0B\"'");
            if ($clave !== '' && getenv($clave) === false && !isset($_ENV[$clave])) {
                putenv("{$clave}={$valor}");
                $_ENV[$clave] = $valor;
            }
        }
        break;
    }
}

/**
 * Obtiene la configuracion activa del servicio de correo desde variables de entorno.
 *
 * @return array{
 *     smtpHost: string,
 *     smtpPort: int,
 *     smtpUser: string,
 *     smtpPass: string,
 *     senderEmail: string,
 *     senderName: string,
 *     driver: string,
 *     appUrl: string
 * }
 */
function obtenerConfiguracionMailer(): array
{
    cargarEnvLocalMailer();

    $smtpHost = trim((string)($_ENV['SMTP_HOST'] ?? $_SERVER['SMTP_HOST'] ?? (getenv('SMTP_HOST') ?: 'smtp.gmail.com')));
    $smtpPort = (int)($_ENV['SMTP_PORT'] ?? $_SERVER['SMTP_PORT'] ?? (getenv('SMTP_PORT') ?: 465));
    $smtpUser = trim((string)($_ENV['SMTP_USER'] ?? $_SERVER['SMTP_USER'] ?? (getenv('SMTP_USER') ?: '')));
    $smtpPass = trim((string)($_ENV['SMTP_PASS'] ?? $_SERVER['SMTP_PASS'] ?? (getenv('SMTP_PASS') ?: '')));
    $senderEmail = trim((string)($_ENV['SMTP_FROM_EMAIL'] ?? $_SERVER['SMTP_FROM_EMAIL'] ?? (getenv('SMTP_FROM_EMAIL') ?: ($smtpUser !== '' ? $smtpUser : 'no-reply@sicm.salud.ve'))));
    $senderName = trim((string)($_ENV['SMTP_FROM_NAME'] ?? $_SERVER['SMTP_FROM_NAME'] ?? (getenv('SMTP_FROM_NAME') ?: 'Sistema Integrado de Control de Medicamentos - SICM')));
    $driver = strtolower(trim((string)($_ENV['MAIL_DRIVER'] ?? $_SERVER['MAIL_DRIVER'] ?? (getenv('MAIL_DRIVER') ?: 'smtp'))));

    $appUrl = (string)($_ENV['APP_URL'] ?? $_SERVER['APP_URL'] ?? (getenv('APP_URL') ?: ''));
    if ($appUrl === '') {
        $rawHost = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $hostValido = null;

        // Validar HTTP_HOST contra una lista permitida para evitar inyección de cabecera Host en enlaces transaccionales
        if ($rawHost !== '' && preg_match('/^(\[[0-9a-fA-F:]+\]|[a-zA-Z0-9.-]+)(?::(\d{1,5}))?$/', $rawHost, $m)) {
            $hostOnly = strtolower($m[1]);
            $portNum = isset($m[2]) ? (int)$m[2] : null;
            $portOk = ($portNum === null) || ($portNum >= 1 && $portNum <= 65535);

            $serverName = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? '')));
            $esLoopback = in_array($hostOnly, ['localhost', '127.0.0.1', '[::1]'], true);
            $esIpPrivada = filter_var($hostOnly, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                && (str_starts_with($hostOnly, '10.')
                    || str_starts_with($hostOnly, '192.168.')
                    || preg_match('/^172\.(1[6-9]|2\d|3[0-1])\./', $hostOnly) === 1);
            $esServerName = ($serverName !== '' && $hostOnly === $serverName && preg_match('/^[a-z0-9.-]+$/', $serverName) === 1);

            if ($portOk && ($esLoopback || $esIpPrivada || $esServerName)) {
                $hostValido = $hostOnly . ($portNum !== null ? ':' . $portNum : '');
            }
        }

        if ($hostValido !== null) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            $scheme = $isHttps ? 'https' : 'http';
            $appUrl = $scheme . '://' . $hostValido;
        } else {
            $appUrl = 'http://localhost:8088';
        }
    }

    return [
        'smtpHost'    => $smtpHost !== '' ? $smtpHost : 'smtp.gmail.com',
        'smtpPort'    => $smtpPort > 0 ? $smtpPort : 465,
        'smtpUser'    => $smtpUser,
        'smtpPass'    => $smtpPass,
        'senderEmail' => $senderEmail,
        'senderName'  => $senderName,
        'driver'      => $driver,
        'appUrl'      => rtrim(trim($appUrl), '/'),
    ];
}

/**
 * Inicia la sesion de forma segura si no esta activa y no se han enviado cabeceras HTTP.
 */
function asegurarSesionIniciada(): void
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
}

/**
 * Retorna y consume de la sesion el ultimo enlace transaccional generado.
 * Util para mostrar en la interfaz web un boton de copiado rapido o acceso directo en modo demostracion.
 *
 * @return string|null El enlace generado o null si no existe.
 */
function obtenerUltimoEnlaceGenerado(): ?string
{
    asegurarSesionIniciada();
    if (isset($_SESSION['ultimo_enlace_generado']) && is_string($_SESSION['ultimo_enlace_generado'])) {
        $enlace = $_SESSION['ultimo_enlace_generado'];
        unset($_SESSION['ultimo_enlace_generado']);
        return $enlace;
    }
    return null;
}

/**
 * Registra un evento de envio de correo en el archivo de log estructurado.
 *
 * @param string      $driver               Identificador del driver utilizado ('smtp', 'local', 'error').
 * @param string      $destinatario         Direccion de correo electronico destino.
 * @param string      $nombreDestinatario   Nombre formal del destinatario.
 * @param string      $asunto               Asunto del correo.
 * @param string|null $enlace               Enlace directo asociado a la accion (opcional).
 * @param string      $mensaje              Descripcion del resultado de la operacion.
 * @param array       $detallesAdicionales  Metadatos tecnicos adicionales (opcional).
 */
function registrarLogCorreo(
    string $driver,
    string $destinatario,
    string $nombreDestinatario,
    string $asunto,
    ?string $enlace,
    string $mensaje,
    array $detallesAdicionales = []
): void {
    $dirLogs = __DIR__ . '/../storage/logs';
    if (!is_dir($dirLogs)) {
        @mkdir($dirLogs, 0775, true);
    }

    $logFile = $dirLogs . '/mails.log';
    $timestamp = date('Y-m-d H:i:s');
    // Eliminar bytes CR/LF/NUL para evitar inyección de líneas en el archivo de registro
    $sanitizarLinea = static fn(string $v): string => str_replace(["\r", "\n", "\0"], ' ', $v);
    $nombreSanitizado = trim($sanitizarLinea($nombreDestinatario)) !== '' ? trim($sanitizarLinea($nombreDestinatario)) : 'Sin nombre';
    $enlaceTxt = ($enlace !== null && $enlace !== '') ? $sanitizarLinea($enlace) : 'N/A';

    $linea = sprintf(
        "[%s] [DRIVER: %s] TO: %s <%s> | SUBJECT: \"%s\" | LINK: %s | STATUS: %s",
        $timestamp,
        strtoupper($sanitizarLinea($driver)),
        $nombreSanitizado,
        $sanitizarLinea($destinatario),
        $sanitizarLinea($asunto),
        $enlaceTxt,
        $sanitizarLinea($mensaje)
    );

    if (!empty($detallesAdicionales)) {
        $linea .= ' | DETAILS: ' . json_encode($detallesAdicionales, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $linea .= PHP_EOL;

    @file_put_contents($logFile, $linea, FILE_APPEND | LOCK_EX);
}

/**
 * Genera el marcado HTML de un correo institucional con diseño responsivo y estilos inline.
 * Cumple con los estandares de accesibilidad y compatibilidad de clientes de correo.
 *
 * @param string      $titulo        Titulo principal o encabezado del correo.
 * @param string      $cuerpoHtml    Contenido del mensaje en formato HTML.
 * @param string|null $textoBoton    Etiqueta del boton de accion principal (opcional).
 * @param string|null $urlBoton      Enlace de destino del boton (opcional).
 * @param string|null $notaPie       Nota secundaria o advertencia tecnica (opcional).
 * @return string                    Codigo HTML listo para despacho transaccional.
 */
function generarPlantillaCorreoInstitucional(
    string $titulo,
    string $cuerpoHtml,
    ?string $textoBoton = null,
    ?string $urlBoton = null,
    ?string $notaPie = null
): string {
    $anio = date('Y');
    $tituloSeguro = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');

    $seccionBoton = '';
    if ($textoBoton !== null && $urlBoton !== null && trim($textoBoton) !== '' && trim($urlBoton) !== '') {
        $textoBotonSeguro = htmlspecialchars($textoBoton, ENT_QUOTES, 'UTF-8');
        $urlBotonSeguro = htmlspecialchars($urlBoton, ENT_QUOTES, 'UTF-8');

        $seccionBoton = <<<HTML
        <table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 28px 0; width: 100%;">
            <tr>
                <td align="center">
                    <a href="{$urlBotonSeguro}" target="_blank" rel="noopener noreferrer" style="background-color: #2563eb; color: #ffffff; text-decoration: none; padding: 13px 26px; border-radius: 4px; display: inline-block; font-weight: 600; font-size: 14px; letter-spacing: 0.2px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
                        {$textoBotonSeguro}
                    </a>
                </td>
            </tr>
            <tr>
                <td align="center" style="padding-top: 14px;">
                    <p style="margin: 0; font-size: 12px; color: #64748b; line-height: 1.4; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
                        Si el boton no funciona, copie y pegue el siguiente enlace en su navegador:<br>
                        <span style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; color: #2563eb; word-break: break-all; font-size: 11px;">{$urlBotonSeguro}</span>
                    </p>
                </td>
            </tr>
        </table>
HTML;
    }

    $seccionNotaPie = '';
    if ($notaPie !== null && trim($notaPie) !== '') {
        $notaPieSegura = nl2br(htmlspecialchars($notaPie, ENT_QUOTES, 'UTF-8'));
        $seccionNotaPie = <<<HTML
        <div style="margin-top: 24px; padding: 14px 16px; background-color: #f1f5f9; border-left: 3px solid #64748b; border-radius: 2px;">
            <p style="margin: 0; font-size: 12px; color: #475569; line-height: 1.5; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
                {$notaPieSegura}
            </p>
        </div>
HTML;
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$tituloSeguro}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #0f172a; -webkit-font-smoothing: antialiased;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f8fafc; padding: 32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 580px; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden; box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.05);">
                    <!-- Header Institucional -->
                    <tr>
                        <td style="background-color: #0f172a; padding: 20px 28px;">
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                                <tr>
                                    <td>
                                        <span style="font-size: 16px; font-weight: 700; color: #ffffff; letter-spacing: 0.5px;">SICM</span>
                                        <span style="font-size: 12px; color: #94a3b8; margin-left: 8px;">Sistema Integrado de Control de Medicamentos</span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <!-- Contenido Central -->
                    <tr>
                        <td style="padding: 32px 28px 24px 28px;">
                            <h2 style="margin: 0 0 16px 0; font-size: 20px; font-weight: 600; color: #0f172a; line-height: 1.3;">
                                {$tituloSeguro}
                            </h2>
                            <div style="font-size: 14px; line-height: 1.6; color: #334155;">
                                {$cuerpoHtml}
                            </div>
                            {$seccionBoton}
                            {$seccionNotaPie}
                        </td>
                    </tr>
                    <!-- Footer Institucional -->
                    <tr>
                        <td style="padding: 20px 28px; background-color: #f8fafc; border-top: 1px solid #e2e8f0;">
                            <p style="margin: 0 0 6px 0; font-size: 11px; color: #64748b; line-height: 1.4;">
                                Mensaje transaccional emitido automaticamente por el Sistema Integrado de Control de Medicamentos (SICM). Por favor no responda a este remitente.
                            </p>
                            <p style="margin: 0; font-size: 11px; color: #94a3b8;">
                                Red de Salud Municipal &copy; {$anio}. Todos los derechos reservados.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
}

/**
 * Lee una respuesta multilinea del servidor SMTP y retorna [codigo, texto].
 *
 * @param resource $socket
 * @return array{0: int, 1: string}
 */
function leerRespuestaSmtp($socket): array
{
    $respuesta = '';
    $codigo = 0;

    while (($linea = fgets($socket, 2048)) !== false) {
        $respuesta .= $linea;
        if (preg_match('/^(\d{3})([ -])/', $linea, $m)) {
            $codigo = (int)$m[1];
            if ($m[2] === ' ') {
                break;
            }
        } else {
            break;
        }
    }

    return [$codigo, trim($respuesta)];
}

/**
 * Envia un comando SMTP y valida que el codigo de respuesta coincida con los esperados.
 *
 * @param resource   $socket
 * @param string     $comando
 * @param int|int[]  $codigosEsperados
 */
function enviarComandoSmtp($socket, string $comando, int|array $codigosEsperados): void
{
    fwrite($socket, $comando . "\r\n");
    [$codigo, $texto] = leerRespuestaSmtp($socket);
    $esperados = is_array($codigosEsperados) ? $codigosEsperados : [$codigosEsperados];
    if (!in_array($codigo, $esperados, true)) {
        throw new RuntimeException("SMTP error ({$codigo}): {$texto}");
    }
}

/**
 * Despacha un correo HTML mediante SMTP nativo sobre TLS/SSL (puerto 465 o STARTTLS 587).
 *
 * @param array<string, mixed> $config
 */
function enviarViaSmtpNativo(
    array $config,
    string $destinatario,
    string $nombreDestinatario,
    string $asunto,
    string $htmlBody
): void {
    $host = (string)$config['smtpHost'];
    $port = (int)$config['smtpPort'];
    $user = (string)$config['smtpUser'];
    $pass = (string)$config['smtpPass'];
    $senderEmail = str_replace(["\r", "\n", "\0"], '', (string)$config['senderEmail']);
    $senderName = str_replace(["\r", "\n", "\0"], '', (string)$config['senderName']);
    $destLimpio = str_replace(["\r", "\n", "\0"], '', $destinatario);
    $nombreLimpio = str_replace(["\r", "\n", "\0"], '', $nombreDestinatario);
    $asuntoLimpio = str_replace(["\r", "\n", "\0"], '', $asunto);

    $contexto = stream_context_create([
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
            'allow_self_signed'=> false,
        ],
    ]);

    $scheme = ($port === 465) ? 'ssl://' : 'tcp://';
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client(
        $scheme . $host . ':' . $port,
        $errno,
        $errstr,
        5,
        STREAM_CLIENT_CONNECT,
        $contexto
    );

    if ($socket === false) {
        throw new RuntimeException("No fue posible conectar a {$host}:{$port} ({$errno}: {$errstr})");
    }

    stream_set_timeout($socket, 5);

    try {
        [$codigoBanner, $textoBanner] = leerRespuestaSmtp($socket);
        if ($codigoBanner !== 220) {
            throw new RuntimeException("Banner SMTP inesperado ({$codigoBanner}): {$textoBanner}");
        }

        enviarComandoSmtp($socket, 'EHLO sicm.local', 250);

        if ($port !== 465) {
            enviarComandoSmtp($socket, 'STARTTLS', 220);
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo negociar cifrado STARTTLS con el servidor SMTP.');
            }
            enviarComandoSmtp($socket, 'EHLO sicm.local', 250);
        }

        enviarComandoSmtp($socket, 'AUTH LOGIN', 334);
        enviarComandoSmtp($socket, base64_encode($user), 334);
        enviarComandoSmtp($socket, base64_encode($pass), 235);

        enviarComandoSmtp($socket, 'MAIL FROM:<' . $senderEmail . '>', 250);
        enviarComandoSmtp($socket, 'RCPT TO:<' . $destLimpio . '>', [250, 251]);
        enviarComandoSmtp($socket, 'DATA', 354);

        $fromHeader = $senderName !== ''
            ? '=?UTF-8?B?' . base64_encode($senderName) . '?= <' . $senderEmail . '>'
            : '<' . $senderEmail . '>';
        $toHeader = $nombreLimpio !== ''
            ? '=?UTF-8?B?' . base64_encode($nombreLimpio) . '?= <' . $destLimpio . '>'
            : '<' . $destLimpio . '>';

        $dominioMsgId = str_contains($senderEmail, '@') ? substr($senderEmail, strpos($senderEmail, '@') + 1) : 'sicm.local';
        $cabeceras = [
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $dominioMsgId . '>',
            'From: ' . $fromHeader,
            'To: ' . $toHeader,
            'Subject: =?UTF-8?B?' . base64_encode($asuntoLimpio) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];

        $cuerpoBase64 = rtrim(chunk_split(base64_encode($htmlBody), 76, "\r\n"));
        $mensajeCompleto = implode("\r\n", $cabeceras) . "\r\n\r\n" . $cuerpoBase64 . "\r\n.";

        enviarComandoSmtp($socket, $mensajeCompleto, 250);
        @fwrite($socket, "QUIT\r\n");
    } finally {
        fclose($socket);
    }
}

/**
 * Despacha un correo transaccional utilizando SMTP nativo con fallback local automatico.
 *
 * @param string      $destinatario       Direccion de correo electronico destino.
 * @param string      $nombreDestinatario Nombre formal del destinatario.
 * @param string      $asunto             Asunto del correo.
 * @param string      $htmlBody           Cuerpo HTML del correo.
 * @param string|null $enlaceDirecto      Enlace directo opcional para registro en sesion y logs.
 * @return array{
 *     enviado: bool,
 *     driver: string,
 *     enlace: ?string,
 *     mensaje: string
 * }
 */
function enviarCorreoTransaccional(
    string $destinatario,
    string $nombreDestinatario,
    string $asunto,
    string $htmlBody,
    ?string $enlaceDirecto = null
): array {
    $destinatarioLimpio = trim($destinatario);
    $nombreLimpio = trim($nombreDestinatario);
    $asuntoLimpio = trim($asunto);

    // Si hay un enlace directo, guardarlo en la sesion para soporte de la UI web
    if ($enlaceDirecto !== null && $enlaceDirecto !== '') {
        asegurarSesionIniciada();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['ultimo_enlace_generado'] = $enlaceDirecto;
        }
    }

    // Validacion de sintaxis de correo
    if (!filter_var($destinatarioLimpio, FILTER_VALIDATE_EMAIL)) {
        registrarLogCorreo(
            'error',
            $destinatarioLimpio,
            $nombreLimpio,
            $asuntoLimpio,
            $enlaceDirecto,
            'Direccion de correo electronico no valida'
        );
        return [
            'enviado' => false,
            'driver'  => 'none',
            'enlace'  => $enlaceDirecto,
            'mensaje' => 'La direccion de correo electronico del destinatario no es valida.'
        ];
    }

    $config = obtenerConfiguracionMailer();

    // Verificacion de modo local explicito o ausencia de credenciales SMTP
    if ($config['driver'] === 'local' || $config['smtpUser'] === '' || $config['smtpPass'] === '') {
        registrarLogCorreo(
            'local',
            $destinatarioLimpio,
            $nombreLimpio,
            $asuntoLimpio,
            $enlaceDirecto,
            'Correo registrado en log local (modo offline/demostracion).'
        );

        return [
            'enviado' => true,
            'driver'  => 'local',
            'enlace'  => $enlaceDirecto,
            'mensaje' => 'Correo registrado en log local (modo offline/demostración).'
        ];
    }

    try {
        enviarViaSmtpNativo($config, $destinatarioLimpio, $nombreLimpio, $asuntoLimpio, $htmlBody);

        registrarLogCorreo(
            'smtp',
            $destinatarioLimpio,
            $nombreLimpio,
            $asuntoLimpio,
            $enlaceDirecto,
            'Correo transaccional despachado exitosamente mediante SMTP TLS.',
            ['host' => $config['smtpHost'], 'port' => $config['smtpPort']]
        );

        return [
            'enviado' => true,
            'driver'  => 'smtp',
            'enlace'  => $enlaceDirecto,
            'mensaje' => 'Correo transaccional despachado exitosamente a la bandeja del destinatario.'
        ];
    } catch (Throwable $e) {
        registrarLogCorreo(
            'local',
            $destinatarioLimpio,
            $nombreLimpio,
            $asuntoLimpio,
            $enlaceDirecto,
            'Falla despacho SMTP (' . $e->getMessage() . '). Fallback local activado.'
        );

        return [
            'enviado' => true,
            'driver'  => 'local',
            'enlace'  => $enlaceDirecto,
            'mensaje' => 'Correo registrado en log local (modo offline/demostración).'
        ];
    }
}
