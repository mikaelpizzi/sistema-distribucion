<?php
// src/helpers/mailer.php
// Servicio de Notificacion Transaccional Hibrido (Brevo API REST + Fallback Local / Demostracion)
declare(strict_types=1);

// Sincronizar zona horaria de la aplicacion con la hora legal de Venezuela (UTC-4)
date_default_timezone_set('America/Caracas');

/**
 * Obtiene la configuracion activa del servicio de correo desde variables de entorno.
 *
 * @return array{
 *     apiKey: string,
 *     senderEmail: string,
 *     senderName: string,
 *     driver: string,
 *     appUrl: string
 * }
 */
function obtenerConfiguracionMailer(): array
{
    $apiKey = (string)($_ENV['BREVO_API_KEY'] ?? $_SERVER['BREVO_API_KEY'] ?? (getenv('BREVO_API_KEY') ?: ''));
    $senderEmail = (string)($_ENV['BREVO_SENDER_EMAIL'] ?? $_SERVER['BREVO_SENDER_EMAIL'] ?? (getenv('BREVO_SENDER_EMAIL') ?: 'no-reply@sicm.salud.ve'));
    $senderName = (string)($_ENV['BREVO_SENDER_NAME'] ?? $_SERVER['BREVO_SENDER_NAME'] ?? (getenv('BREVO_SENDER_NAME') ?: 'Sistema Integrado de Control de Medicamentos - SICM'));
    $driver = strtolower(trim((string)($_ENV['MAIL_DRIVER'] ?? $_SERVER['MAIL_DRIVER'] ?? (getenv('MAIL_DRIVER') ?: 'brevo'))));

    $appUrl = (string)($_ENV['APP_URL'] ?? $_SERVER['APP_URL'] ?? (getenv('APP_URL') ?: ''));
    if ($appUrl === '') {
        $rawHost = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $hostValido = null;

        // Validate HTTP_HOST against an allowlist to prevent Host Header Injection in transactional links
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
            $appUrl = 'http://localhost:8080';
        }
    }

    return [
        'apiKey'      => trim($apiKey),
        'senderEmail' => trim($senderEmail),
        'senderName'  => trim($senderName),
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
 * @param string      $driver               Identificador del driver utilizado ('brevo', 'local', 'error').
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
    // Strip CR/LF/NUL bytes to prevent log injection across single-line log entries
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
 * Despacha un correo transaccional utilizando la API REST de Brevo con fallback local automatico.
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

    // Verificacion de modo local explicito o ausencia de credenciales de Brevo
    if ($config['driver'] === 'local' || $config['apiKey'] === '') {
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

    // Preparacion de llamada a Brevo API v3
    $payload = [
        'sender' => [
            'name'  => $config['senderName'],
            'email' => $config['senderEmail'],
        ],
        'to' => [
            [
                'email' => $destinatarioLimpio,
                'name'  => $nombreLimpio !== '' ? $nombreLimpio : $destinatarioLimpio,
            ],
        ],
        'subject'     => $asuntoLimpio,
        'htmlContent' => $htmlBody,
    ];

    $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($payloadJson === false) {
        // Fallback local por falla de codificacion
        registrarLogCorreo(
            'local',
            $destinatarioLimpio,
            $nombreLimpio,
            $asuntoLimpio,
            $enlaceDirecto,
            'Error al codificar payload JSON para Brevo. Fallback local activado.'
        );
        return [
            'enviado' => true,
            'driver'  => 'local',
            'enlace'  => $enlaceDirecto,
            'mensaje' => 'Correo registrado en log local (modo offline/demostración).'
        ];
    }

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    if ($ch === false) {
        // Fallback local si no se pudo inicializar cURL
        registrarLogCorreo(
            'local',
            $destinatarioLimpio,
            $nombreLimpio,
            $asuntoLimpio,
            $enlaceDirecto,
            'No fue posible inicializar recurso cURL. Fallback local activado.'
        );
        return [
            'enviado' => true,
            'driver'  => 'local',
            'enlace'  => $enlaceDirecto,
            'mensaje' => 'Correo registrado en log local (modo offline/demostración).'
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payloadJson,
        CURLOPT_HTTPHEADER     => [
            'api-key: ' . $config['apiKey'],
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    try {
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError !== '' || $httpCode !== 201) {
            $motivo = $curlError !== '' ? "Error cURL: {$curlError}" : "Respuesta HTTP Brevo: {$httpCode}";
            registrarLogCorreo(
                'local',
                $destinatarioLimpio,
                $nombreLimpio,
                $asuntoLimpio,
                $enlaceDirecto,
                "Falla despacho Brevo ({$motivo}). Fallback local activado.",
                ['http_code' => $httpCode, 'response' => substr((string)$response, 0, 500)]
            );

            return [
                'enviado' => true,
                'driver'  => 'local',
                'enlace'  => $enlaceDirecto,
                'mensaje' => 'Correo registrado en log local (modo offline/demostración).'
            ];
        }

        // Exito con Brevo (HTTP 201)
        registrarLogCorreo(
            'brevo',
            $destinatarioLimpio,
            $nombreLimpio,
            $asuntoLimpio,
            $enlaceDirecto,
            'Correo transaccional despachado exitosamente mediante Brevo API.',
            ['http_code' => $httpCode]
        );

        return [
            'enviado' => true,
            'driver'  => 'brevo',
            'enlace'  => $enlaceDirecto,
            'mensaje' => 'Correo transaccional despachado exitosamente a la bandeja del destinatario.'
        ];
    } catch (Throwable $e) {
        if (is_resource($ch)) {
            curl_close($ch);
        }

        registrarLogCorreo(
            'local',
            $destinatarioLimpio,
            $nombreLimpio,
            $asuntoLimpio,
            $enlaceDirecto,
            'Excepcion durante la ejecucion cURL: ' . $e->getMessage() . '. Fallback local activado.'
        );

        return [
            'enviado' => true,
            'driver'  => 'local',
            'enlace'  => $enlaceDirecto,
            'mensaje' => 'Correo registrado en log local (modo offline/demostración).'
        ];
    }
}
