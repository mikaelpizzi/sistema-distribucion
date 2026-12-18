<?php
declare(strict_types=1);

/**
 * Action Handler: Gestión de Operadores y Usuarios
 * Sistema Integrado de Control de Medicamentos (SICM)
 */

if (!defined('SICM_CONTROLADOR')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

require_once __DIR__ . '/../helpers/mailer.php';

switch ($accion) {
    case 'guardar_usuario':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=usuarios');
            exit;
        }

        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $nombre = trim(inputStr($_POST, 'nombre'));
        $email = strtolower(trim(inputStr($_POST, 'email')));
        $cedula = strtoupper(trim(inputStr($_POST, 'cedula')));
        $telefono = trim(inputStr($_POST, 'telefono'));
        $matriculaSacs = trim(inputStr($_POST, 'matricula_sacs'));
        $pass = inputStr($_POST, 'password');
        $rolId = (int) ($_POST['rol_id'] ?? 0);
        $centroId = !empty($_POST['centro_salud_id']) ? (int) $_POST['centro_salud_id'] : null;

        // Normalizar formato de cédula si viene sin guión (ej. V12345678 -> V-12345678)
        if (preg_match('/^([VE])-?(\d{5,9})$/i', $cedula, $mCed)) {
            $cedula = strtoupper($mCed[1]) . '-' . $mCed[2];
        }

        // Prevent privilege escalation to rol_admin by non-admin operators
        if ($rolId === 1 && !esRol('rol_admin')) {
            registrarAuditoria($pdo, $usuarioSesionId, 'ACCESO_DENEGADO', 'seguridad', $id, [
                'evento' => 'Intento de asignación de rol_admin sin privilegios de administrador'
            ]);
            establecerMensajeError('Acceso denegado: Solo un Administrador puede asignar el rol de Administrador.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        // Regla de Negocio: Administrador tiene jurisdicción global (NULL).
        // Farmaceuta DEBE estar adscrito a un ambulatorio específico.
        if ($rolId === 1) {
            $centroId = null;
        } elseif ($rolId === 2) {
            if ($centroId === null || $centroId <= 0) {
                establecerMensajeError('El rol farmaceuta requiere obligatoriamente un ambulatorio de adscripción.');
                header('Location: index.php?tab=usuarios');
                exit;
            }
        }

        $telRaw = inputStr($_POST, 'telefono');
        $redirigirErrorGuardar = static function (string $mensaje) use ($id, $nombre, $email, $cedula, $telRaw, $matriculaSacs, $rolId, $centroId): never {
            if ($id === null) {
                $_SESSION['old_invitar_usuario'] = [
                    'nombre'         => $nombre,
                    'email'          => $email,
                    'cedula'         => $cedula,
                    'telefono'       => $telRaw,
                    'rol_id'         => $rolId,
                    'centro_salud_id'=> $centroId,
                    'matricula_sacs' => $matriculaSacs,
                    'error'          => $mensaje,
                ];
            }
            establecerMensajeError($mensaje);
            header('Location: index.php?tab=usuarios' . ($id !== null ? '&editar_u=' . $id : ''));
            exit;
        };

        if ($id !== $usuarioSesionId) {
            $stmtRolCheck = $pdo->prepare("SELECT id FROM roles WHERE id = :rid");
            $stmtRolCheck->execute([':rid' => $rolId]);
            if (!$stmtRolCheck->fetch()) {
                $redirigirErrorGuardar('El rol seleccionado no es válido.');
            }
        }

        if (mb_strlen($nombre, 'UTF-8') < 4 || mb_strlen($nombre, 'UTF-8') > 80 || !preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s\.\-]{4,80}$/u', $nombre)) {
            $redirigirErrorGuardar('El nombre debe tener entre 4 y 80 caracteres (solo letras y espacios).');
        }
        if (mb_strlen($email, 'UTF-8') < 5 || mb_strlen($email, 'UTF-8') > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $redirigirErrorGuardar('Debe ingresar un correo institucional válido (ej. operador@salud.prueba.ve).');
        }
        if (!preg_match('/^[VE]-\d{5,9}$/', $cedula)) {
            $redirigirErrorGuardar('La cédula de identidad debe tener un formato válido con prefijo V- o E- (ej. V-12345678).');
        }

        $telefono = null;
        if ($telRaw !== '') {
            try {
                $telefono = normalizarNumeroTelefonico($telRaw);
            } catch (InvalidArgumentException $e) {
                // Only domain validation exceptions are surfaced; internal errors bubble up to procesar.php
                $redirigirErrorGuardar($e->getMessage());
            }
        }

        $matriculaSacs = ($matriculaSacs !== '') ? $matriculaSacs : null;
        if ($matriculaSacs !== null && mb_strlen($matriculaSacs, 'UTF-8') > 50) {
            $redirigirErrorGuardar('La matrícula SACS no puede exceder 50 caracteres.');
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        if ($id === null) {
            // Verificar unicidad de cédula y email
            $stmtUniq = $pdo->prepare("SELECT id, email, cedula FROM usuarios WHERE email = :email OR cedula = :cedula LIMIT 1");
            $stmtUniq->execute([':email' => $email, ':cedula' => $cedula]);
            $existente = $stmtUniq->fetch();
            if ($existente) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($existente['email'] === $email) {
                    $redirigirErrorGuardar("El correo institucional '{$email}' ya se encuentra registrado por otro funcionario.");
                } else {
                    $redirigirErrorGuardar("La cédula de identidad '{$cedula}' ya se encuentra registrada en el padrón de funcionarios.");
                }
            }

            // Principio de No Repudio: Administrador nunca define la contraseña del usuario
            $tokenPlano = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $tokenPlano);
            $hashInerte = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("
                INSERT INTO usuarios (nombre, email, cedula, telefono, matricula_sacs, password_hash, rol_id, centro_salud_id, activo, session_version, estado_cuenta)
                VALUES (:nombre, :email, :cedula, :telefono, :matricula_sacs, :pass, :rol, :centro, 1, 1, 'INVITADO')
            ");
            $stmt->execute([
                ':nombre' => $nombre,
                ':email' => $email,
                ':cedula' => $cedula,
                ':telefono' => $telefono,
                ':matricula_sacs' => $matriculaSacs,
                ':pass' => $hashInerte,
                ':rol' => $rolId,
                ':centro' => $centroId
            ]);
            $nuevoUsuarioId = (int) $pdo->lastInsertId();

            $stmtToken = $pdo->prepare("
                INSERT INTO tokens_seguridad (usuario_id, token_hash, tipo_token, expiracion, usado, ip_solicitud)
                VALUES (:uid, :thash, 'ACTIVACION', DATE_ADD(NOW(), INTERVAL 48 HOUR), 0, :ip)
            ");
            $stmtToken->execute([
                ':uid' => $nuevoUsuarioId,
                ':thash' => $tokenHash,
                ':ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
            ]);

            $appUrl = obtenerConfiguracionMailer()['appUrl'];
            $enlaceActivacion = $appUrl . '/activate.php?token=' . $tokenPlano;

            $stmtRol = $pdo->prepare("SELECT nombre FROM roles WHERE id = :id");
            $stmtRol->execute([':id' => $rolId]);
            $rolNombre = $stmtRol->fetchColumn() ?: 'Operador Sanitario';

            $centroNombre = 'Acceso Global / Red Municipal Completa';
            if ($centroId !== null) {
                $stmtC = $pdo->prepare("SELECT nombre, codigo_sicm FROM centros_salud WHERE id = :id");
                $stmtC->execute([':id' => $centroId]);
                if ($cRow = $stmtC->fetch()) {
                    $centroNombre = $cRow['nombre'] . ' (' . $cRow['codigo_sicm'] . ')';
                }
            }

            $asunto = "Invitación de Acceso Institucional - SICM";
            $cuerpoHtml = "<p>Estimado(a) <strong>" . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . "</strong>,</p>"
                . "<p>Ha sido registrado en el <strong>Sistema Integrado de Control de Medicamentos (SICM)</strong> con el rol institucional de <strong>" . htmlspecialchars($rolNombre, ENT_QUOTES, 'UTF-8') . "</strong>.</p>"
                . "<p><strong>Jurisdicción asignada:</strong> " . htmlspecialchars($centroNombre, ENT_QUOTES, 'UTF-8') . "</p>"
                . "<p>Para formalizar su ingreso al sistema y establecer su credencial personal y secreta de acceso, utilice el botón adjunto. Por estrictas razones de seguridad y principio de no repudio, este enlace es personal e intransferible y <strong>expira en 48 horas</strong>.</p>";

            $notaPie = "Si usted no esperaba esta invitación o considera que se trata de un error, comuníquese de inmediato con la Dirección de Salud Municipal.";
            $cuerpoCompleto = generarPlantillaCorreoInstitucional(
                "Invitación de Acceso Institucional",
                $cuerpoHtml,
                "Activar Cuenta y Definir Contraseña",
                $enlaceActivacion,
                $notaPie
            );

            $resMail = enviarCorreoTransaccional($email, $nombre, $asunto, $cuerpoCompleto, $enlaceActivacion);

            registrarAuditoria($pdo, $usuarioSesionId, 'INVITAR_USUARIO', 'usuarios', $nuevoUsuarioId, [
                'evento' => 'Provisión e invitación de nuevo funcionario institucional',
                'nombre' => $nombre,
                'email' => $email,
                'cedula' => $cedula,
                'telefono' => $telefono,
                'matricula_sacs' => $matriculaSacs,
                'rol_id' => $rolId,
                'rol_nombre' => $rolNombre,
                'centro_salud_id' => $centroId,
                'centro_salud' => $centroNombre,
                'mailer_status' => ($resMail['driver'] ?? 'local') . ' - ' . ($resMail['mensaje'] ?? 'OK')
            ]);

            $pdo->commit();
            establecerMensajeExito("Invitación generada exitosamente para {$nombre}. El funcionario debe activar su cuenta mediante el enlace enviado.");
            header('Location: index.php?tab=usuarios&estado_u=pendientes');
            exit;

        } else {
            // UPDATE OPERADOR con registro de cambios por campo
            $stmtPrev = $pdo->prepare("SELECT id, nombre, email, cedula, telefono, matricula_sacs, rol_id, centro_salud_id FROM usuarios WHERE id = :id");
            $stmtPrev->execute([':id' => $id]);
            $prev = $stmtPrev->fetch();

            if (!$prev) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                establecerMensajeError('El operador especificado no existe.');
                header('Location: index.php?tab=usuarios');
                exit;
            }

            // Prevent self-role modification via DevTools manipulation
            if ($id === $usuarioSesionId) {
                $rolId = (int) $prev['rol_id'];
                if ($rolId === 1) {
                    $centroId = null;
                }
            }

            // Verificar unicidad de cédula y email excluyendo este registro
            $stmtUniq = $pdo->prepare("SELECT id, email, cedula FROM usuarios WHERE (email = :email OR cedula = :cedula) AND id != :id LIMIT 1");
            $stmtUniq->execute([':email' => $email, ':cedula' => $cedula, ':id' => $id]);
            $existente = $stmtUniq->fetch();
            if ($existente) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($existente['email'] === $email) {
                    establecerMensajeError("El correo institucional '{$email}' ya se encuentra registrado por otro funcionario.");
                } else {
                    establecerMensajeError("La cédula de identidad '{$cedula}' ya se encuentra registrada por otro funcionario.");
                }
                header('Location: index.php?tab=usuarios');
                exit;
            }

            $params = [
                ':nombre' => $nombre,
                ':email' => $email,
                ':cedula' => $cedula,
                ':telefono' => $telefono,
                ':matricula_sacs' => $matriculaSacs,
                ':rol' => $rolId,
                ':centro' => $centroId,
                ':id' => $id
            ];

            $sql = "UPDATE usuarios 
                    SET nombre = :nombre, email = :email, cedula = :cedula, telefono = :telefono, matricula_sacs = :matricula_sacs, rol_id = :rol, centro_salud_id = :centro
                    WHERE id = :id";
            $pdo->prepare($sql)->execute($params);

            $delta = [];
            if ($prev['nombre'] !== $nombre)
                $delta['nombre'] = ['antes' => $prev['nombre'], 'despues' => $nombre];
            if ($prev['email'] !== $email)
                $delta['email'] = ['antes' => $prev['email'], 'despues' => $email];
            if (($prev['cedula'] ?? '') !== $cedula)
                $delta['cedula'] = ['antes' => $prev['cedula'], 'despues' => $cedula];
            if (($prev['telefono'] ?? '') !== ($telefono ?? ''))
                $delta['telefono'] = ['antes' => $prev['telefono'], 'despues' => $telefono];
            if (($prev['matricula_sacs'] ?? '') !== ($matriculaSacs ?? ''))
                $delta['matricula_sacs'] = ['antes' => $prev['matricula_sacs'], 'despues' => $matriculaSacs];
            if ((int) $prev['rol_id'] !== $rolId)
                $delta['rol_id'] = ['antes' => (int) $prev['rol_id'], 'despues' => $rolId];
            if ($prev['centro_salud_id'] != $centroId)
                $delta['centro_salud_id'] = ['antes' => $prev['centro_salud_id'], 'despues' => $centroId];

            registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_USUARIO', 'usuarios', $id, [
                'evento' => 'Actualización de perfil de operador',
                'nombre' => $nombre,
                'campos_alterados' => array_keys($delta),
                'delta' => $delta
            ]);

            $pdo->commit();
            establecerMensajeExito("Perfil del operador '{$nombre}' actualizado.");
            header('Location: index.php?tab=usuarios');
            exit;
        }

    case 'reenviar_invitacion':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=usuarios');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if (!$id) {
            establecerMensajeError('Operador no válido para reenvío de invitación.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmt = $pdo->prepare("
            SELECT u.id, u.nombre, u.email, u.estado_cuenta, u.rol_id, r.nombre AS rol_nombre,
                   u.centro_salud_id, cs.nombre AS centro_nombre, cs.codigo_sicm
            FROM usuarios u
            INNER JOIN roles r ON r.id = u.rol_id
            LEFT JOIN centros_salud cs ON cs.id = u.centro_salud_id
            WHERE u.id = :id
        ");
        $stmt->execute([':id' => $id]);
        $uRow = $stmt->fetch();

        if (!$uRow) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('Operador no encontrado.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        if ($uRow['estado_cuenta'] !== 'INVITADO') {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('La cuenta ya se encuentra activa o no está en estado INVITADO.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        // Invalidar tokens previos de activación
        $stmtInvalidar = $pdo->prepare("
            UPDATE tokens_seguridad 
            SET usado = 1 
            WHERE usuario_id = :id AND tipo_token = 'ACTIVACION' AND usado = 0
        ");
        $stmtInvalidar->execute([':id' => $id]);

        // Generar nuevo token seguro
        $tokenPlano = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $tokenPlano);

        $stmtToken = $pdo->prepare("
            INSERT INTO tokens_seguridad (usuario_id, token_hash, tipo_token, expiracion, usado, ip_solicitud)
            VALUES (:uid, :thash, 'ACTIVACION', DATE_ADD(NOW(), INTERVAL 48 HOUR), 0, :ip)
        ");
        $stmtToken->execute([
            ':uid' => $id,
            ':thash' => $tokenHash,
            ':ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        ]);

        $appUrl = obtenerConfiguracionMailer()['appUrl'];
        $enlaceActivacion = $appUrl . '/activate.php?token=' . $tokenPlano;

        $rolNombre = $uRow['rol_nombre'] ?? 'Operador Sanitario';
        $centroNombre = $uRow['centro_nombre'] ? ($uRow['centro_nombre'] . ' (' . $uRow['codigo_sicm'] . ')') : 'Acceso Global / Red Municipal Completa';

        $asunto = "Reenvío de Invitación de Acceso Institucional - SICM";
        $cuerpoHtml = "<p>Estimado(a) <strong>" . htmlspecialchars($uRow['nombre'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>"
            . "<p>Se ha generado una nueva credencial de invitación para su acceso al <strong>Sistema Integrado de Control de Medicamentos (SICM)</strong> con el rol institucional de <strong>" . htmlspecialchars($rolNombre, ENT_QUOTES, 'UTF-8') . "</strong>.</p>"
            . "<p><strong>Jurisdicción asignada:</strong> " . htmlspecialchars($centroNombre, ENT_QUOTES, 'UTF-8') . "</p>"
            . "<p>Cualquier enlace anterior ha sido revocado. Para activar su cuenta y configurar su contraseña confidencial, haga clic en el botón siguiente. Este enlace <strong>expira en 48 horas</strong>.</p>";

        $notaPie = "Si usted no solicitó este reenvío, comuníquese con el Administrador Central de Salud.";
        $cuerpoCompleto = generarPlantillaCorreoInstitucional(
            "Reenvío de Invitación de Acceso Institucional",
            $cuerpoHtml,
            "Activar Cuenta y Definir Contraseña",
            $enlaceActivacion,
            $notaPie
        );

        $resMail = enviarCorreoTransaccional($uRow['email'], $uRow['nombre'], $asunto, $cuerpoCompleto, $enlaceActivacion);

        registrarAuditoria($pdo, $usuarioSesionId, 'REENVIAR_INVITACION', 'usuarios', $id, [
            'evento' => 'Reexpedición de token de invitación institucional',
            'nombre' => $uRow['nombre'],
            'email' => $uRow['email'],
            'mailer_status' => ($resMail['driver'] ?? 'local') . ' - ' . ($resMail['mensaje'] ?? 'OK')
        ]);

        $pdo->commit();
        establecerMensajeExito("Invitación reenviada exitosamente a {$uRow['email']}.");
        header('Location: index.php?tab=usuarios&estado_u=pendientes');
        exit;

    case 'cambiar_estado_usuario':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=usuarios');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $nuevoEstado = isset($_POST['estado']) ? (int) $_POST['estado'] : null;

        if (!$id || ($nuevoEstado !== 0 && $nuevoEstado !== 1)) {
            establecerMensajeError('Solicitud inválida.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        if ($id === $usuarioSesionId) {
            establecerMensajeError('Por seguridad, no puede desactivar su propia cuenta activa.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }
        $stmt = $pdo->prepare("SELECT nombre, email FROM usuarios WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $uRow = $stmt->fetch();

        if (!$uRow) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('Operador no encontrado.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        $pdo->prepare("UPDATE usuarios SET activo = :st WHERE id = :id")->execute([':st' => $nuevoEstado, ':id' => $id]);

        $accionLog = ($nuevoEstado === 1) ? 'REACTIVAR_USUARIO' : 'DESACTIVAR_USUARIO';
        registrarAuditoria($pdo, $usuarioSesionId, $accionLog, 'usuarios', $id, [
            'evento' => ($nuevoEstado === 1) ? 'Reactivación de cuenta de operador' : 'Desactivación de cuenta de operador',
            'nombre' => $uRow['nombre'],
            'email' => $uRow['email']
        ]);

        $pdo->commit();
        $msg = ($nuevoEstado === 1)
            ? "Operador '{$uRow['nombre']}' reactivado exitosamente."
            : "Operador '{$uRow['nombre']}' desactivado en el catálogo.";
        establecerMensajeExito($msg);
        header('Location: index.php?tab=usuarios');
        exit;

    case 'enviar_recuperacion_usuario':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=usuarios');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if (!$id) {
            establecerMensajeError('Operador no válido para restablecimiento de contraseña.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmt = $pdo->prepare("
            SELECT u.id, u.nombre, u.email, u.activo, u.estado_cuenta, u.rol_id, r.nombre AS rol_nombre
            FROM usuarios u
            INNER JOIN roles r ON r.id = u.rol_id
            WHERE u.id = :id
        ");
        $stmt->execute([':id' => $id]);
        $uRow = $stmt->fetch();

        if (!$uRow) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('Operador no encontrado.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        if ((int) $uRow['activo'] === 0 || $uRow['estado_cuenta'] === 'SUSPENDIDO') {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('No es posible enviar enlace de restablecimiento a un operador suspendido.');
            header('Location: index.php?tab=usuarios');
            exit;
        }

        // Invalidar tokens previos de recuperación para este usuario
        $stmtInvalidar = $pdo->prepare("
            UPDATE tokens_seguridad 
            SET usado = 1 
            WHERE usuario_id = :id AND tipo_token = 'RECUPERACION_PASS' AND usado = 0
        ");
        $stmtInvalidar->execute([':id' => $id]);

        // Generar token criptográfico seguro de 30 minutos
        $tokenPlano = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $tokenPlano);

        $stmtToken = $pdo->prepare("
            INSERT INTO tokens_seguridad (usuario_id, token_hash, tipo_token, expiracion, usado, ip_solicitud)
            VALUES (:uid, :thash, 'RECUPERACION_PASS', DATE_ADD(NOW(), INTERVAL 30 MINUTE), 0, :ip)
        ");
        $stmtToken->execute([
            ':uid' => $id,
            ':thash' => $tokenHash,
            ':ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        ]);

        $appUrl = obtenerConfiguracionMailer()['appUrl'];
        $enlaceRecuperacion = $appUrl . '/reset_password.php?token=' . $tokenPlano;

        $rolNombre = $uRow['rol_nombre'] ?? 'Operador Sanitario';

        $asunto = "Restablecimiento de Contraseña Institucional - SICM";
        $cuerpoHtml = "<p>Estimado(a) <strong>" . htmlspecialchars($uRow['nombre'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>"
            . "<p>Se ha generado una solicitud administrativa para el restablecimiento de su credencial de acceso al <strong>Sistema Integrado de Control de Medicamentos (SICM)</strong>.</p>"
            . "<p>Para establecer una nueva contraseña confidencial, haga clic en el botón siguiente. Por estrictas normas de seguridad y principio de no repudio, este enlace es personal e intransferible y <strong>expira en 30 minutos</strong>.</p>";

        $notaPie = "Si usted no solicitó este restablecimiento, comuníquese de inmediato con la Dirección de Seguridad.";
        $cuerpoCompleto = generarPlantillaCorreoInstitucional(
            "Restablecimiento de Contraseña",
            $cuerpoHtml,
            "Restablecer Contraseña",
            $enlaceRecuperacion,
            $notaPie
        );

        $resMail = enviarCorreoTransaccional($uRow['email'], $uRow['nombre'], $asunto, $cuerpoCompleto, $enlaceRecuperacion);

        registrarAuditoria($pdo, $usuarioSesionId, 'SOLICITAR_RECUPERACION_PASS', 'usuarios', $id, [
            'evento' => 'Despacho administrativo de token de restablecimiento de contraseña',
            'nombre' => $uRow['nombre'],
            'email' => $uRow['email'],
            'mailer_status' => ($resMail['driver'] ?? 'local') . ' - ' . ($resMail['mensaje'] ?? 'OK')
        ]);

        $pdo->commit();
        establecerMensajeExito("Enlace de restablecimiento despachado al correo institucional de {$uRow['nombre']}.");
        header('Location: index.php?tab=usuarios');
        exit;

    default:
        header('Location: index.php?tab=usuarios');
        exit;
}
