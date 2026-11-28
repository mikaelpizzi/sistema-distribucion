<?php
declare(strict_types=1);

/**
 * Action Handler: Dispensación Asistencial, Despachos FEFO y Reverso Contable
 * Sistema Integrado de Control de Medicamentos (SICM)
 */

if (!defined('SICM_CONTROLADOR')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

switch ($accion) {
    case 'procesar_despacho_fefo':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=despachos');
            exit;
        }

        $tratamientoId = filter_input(INPUT_POST, 'tratamiento_id', FILTER_VALIDATE_INT);
        $loteId = filter_input(INPUT_POST, 'lote_id', FILTER_VALIDATE_INT);
        $cantidad = filter_input(INPUT_POST, 'cantidad', FILTER_VALIDATE_INT);
        $centroIdInput = filter_input(INPUT_POST, 'centro_salud_id', FILTER_VALIDATE_INT);
        // Enforce server-side current billing period to prevent client-side monthly lock bypass
        $periodo = date('Y-m');
        $observacionesRaw = trim((string) ($_POST['observaciones'] ?? ''));
        $qRetorno = trim((string) ($_POST['q_paciente_retorno'] ?? ''));

        // Captura estructurada de receptor (Titular vs Familiar/Autorizado)
        $tipoReceptor = trim((string) ($_POST['tipo_receptor'] ?? 'TITULAR'));
        $receptorCedula = strtoupper(trim((string) ($_POST['receptor_cedula'] ?? '')));
        $receptorNombre = trim((string) ($_POST['receptor_nombre'] ?? ''));

        $prefijoReceptor = '';
        if ($tipoReceptor === 'AUTORIZADO') {
            $urlRetornoAutorizado = 'index.php?tab=despachos' . ($qRetorno !== '' ? '&q_paciente=' . urlencode($qRetorno) : '');
            if (preg_match('/^([VE])-?(\d{5,9})$/i', $receptorCedula, $mRecCed)) {
                $receptorCedula = strtoupper($mRecCed[1]) . '-' . $mRecCed[2];
            } else {
                establecerMensajeError('La cédula de la persona autorizada debe tener un formato válido (ej. V-12345678).');
                header("Location: {$urlRetornoAutorizado}");
                exit;
            }
            $lenRecNombre = mb_strlen($receptorNombre, 'UTF-8');
            if ($lenRecNombre < 3 || $lenRecNombre > 80) {
                establecerMensajeError('El nombre de la persona autorizada debe tener entre 3 y 80 caracteres.');
                header("Location: {$urlRetornoAutorizado}");
                exit;
            }
            $prefijoReceptor = "[Receptor: Autorizado {$receptorCedula} - {$receptorNombre}] ";
        } else {
            $prefijoReceptor = "[Receptor: Titular] ";
        }

        $observacionesFinal = mb_substr($prefijoReceptor . $observacionesRaw, 0, 255);
        $urlRetorno = 'index.php?tab=despachos' . ($qRetorno !== '' ? '&q_paciente=' . urlencode($qRetorno) : '');

        // Control de Jurisdicción Sanitaria
        $centroSaludId = puedeSupervisarTodaLaRed() ? ($centroIdInput ?: (int) $usuario['centro_salud_id']) : (int) $usuario['centro_salud_id'];

        if (!$tratamientoId || $tratamientoId <= 0) {
            establecerMensajeError('Tratamiento o récipe médico inválido.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!$loteId || $loteId <= 0) {
            establecerMensajeError('Debe seleccionar un lote válido de inventario FEFO.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!$cantidad || $cantidad <= 0) {
            establecerMensajeError('La cantidad a dispensar debe ser un valor entero positivo mayor a cero.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!$centroSaludId || $centroSaludId <= 0) {
            establecerMensajeError('No se ha determinado el ambulatorio operativo para el despacho.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/', $periodo)) {
            $periodo = date('Y-m');
        }

        // Inyección de contexto forense SQL antes de la invocación
        establecerContextoAuditoriaSQL(
            $pdo,
            $usuarioSesionId,
            $_SESSION['sesion_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null),
            $_SESSION['sesion_user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null)
        );

        // Invocación del Stored Procedure transaccional
        $stmtSp = $pdo->prepare("
            CALL sp_procesar_despacho_fefo(
                :tratamiento_id,
                :centro_id,
                :usuario_id,
                :lote_id,
                :cantidad,
                :periodo,
                :obs,
                @despacho_id,
                @codigo_resultado,
                @mensaje_resultado
            )
        ");

        $stmtSp->execute([
            ':tratamiento_id' => $tratamientoId,
            ':centro_id' => $centroSaludId,
            ':usuario_id' => $usuarioSesionId,
            ':lote_id' => $loteId,
            ':cantidad' => $cantidad,
            ':periodo' => $periodo,
            ':obs' => $observacionesFinal
        ]);
        $stmtSp->closeCursor();

        // Rescate de parámetros OUT del Stored Procedure
        $resOut = $pdo->query("SELECT @despacho_id AS despacho_id, @codigo_resultado AS codigo, @mensaje_resultado AS mensaje")->fetch(PDO::FETCH_ASSOC);

        $nuevoDespachoId = (int) ($resOut['despacho_id'] ?? 0);
        $codigoResultado = trim((string) ($resOut['codigo'] ?? ''));
        $mensajeProc = trim((string) ($resOut['mensaje'] ?? ''));

        if ($codigoResultado === 'ERROR' || $nuevoDespachoId <= 0) {
            $errorMsg = $mensajeProc !== '' ? $mensajeProc : 'No fue posible completar el despacho en el motor de base de datos.';
            establecerMensajeError($errorMsg);
            header("Location: {$urlRetorno}");
            exit;
        }

        $comprobanteCorrelativo = sprintf('DSP-%s-%05d', str_replace('-', '', $periodo), $nuevoDespachoId);
        $exitoMsg = "Dispensación Asistencial procesada satisfactoriamente con comprobante {$comprobanteCorrelativo} (Periodo {$periodo}).";
        establecerMensajeExito($exitoMsg);
        header("Location: {$urlRetorno}");
        exit;

    case 'reversar_despacho':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=despachos&subtab=historial');
            exit;
        }

        if (!tienePermiso('INV_AJUSTAR') && !tienePermiso('DESP_PROCESAR') && !esRol('rol_admin')) {
            establecerMensajeError('No posee permisos para efectuar reversos contables de despachos.');
            header('Location: index.php?tab=despachos&subtab=historial');
            exit;
        }

        $despachoId = filter_input(INPUT_POST, 'despacho_id', FILTER_VALIDATE_INT);
        $motivoReverso = trim((string) ($_POST['motivo_reverso'] ?? ''));
        $centroIdRetorno = filter_input(INPUT_POST, 'centro_id_retorno', FILTER_VALIDATE_INT);

        $urlRetorno = 'index.php?tab=despachos&subtab=historial' . ($centroIdRetorno ? '&centro_id=' . $centroIdRetorno : '');

        if (!$despachoId || $despachoId <= 0) {
            establecerMensajeError('Comprobante de despacho no especificado.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (mb_strlen($motivoReverso, 'UTF-8') < 5) {
            establecerMensajeError('Debe ingresar un motivo o justificación clara del reverso contable (mínimo 5 caracteres).');
            header("Location: {$urlRetorno}");
            exit;
        }

        // Consultar el despacho y verificar que exista
        $stmtD = $pdo->prepare("
            SELECT d.id, d.centro_salud_id, d.periodo_mes_anio, d.fecha_hora,
                   cs.nombre AS centro_nombre, p.cedula AS paciente_cedula, p.nombre_completo AS paciente_nombre
            FROM despachos d
            JOIN centros_salud cs ON d.centro_salud_id = cs.id
            JOIN tratamientos_autorizados t ON d.tratamiento_id = t.id
            JOIN pacientes p ON t.paciente_id = p.id
            WHERE d.id = :id
        ");
        $stmtD->execute([':id' => $despachoId]);
        $despacho = $stmtD->fetch(PDO::FETCH_ASSOC);

        if (!$despacho) {
            establecerMensajeError('El comprobante de despacho solicitado no fue localizado en los registros.');
            header("Location: {$urlRetorno}");
            exit;
        }

        $comprobanteCorrelativo = sprintf('DSP-%s-%05d', str_replace('-', '', $despacho['periodo_mes_anio']), $despachoId);

        if (!puedeSupervisarTodaLaRed() && (int) $despacho['centro_salud_id'] !== (int) ($usuario['centro_salud_id'] ?? 0)) {
            registrarAuditoria($pdo, $usuarioSesionId, 'ACCESO_DENEGADO', 'despachos', $despachoId, [
                'evento' => 'Intento de reverso contable fuera de jurisdicción territorial',
                'centro_despacho_id' => (int) $despacho['centro_salud_id'],
                'centro_usuario_id' => $usuario['centro_salud_id']
            ]);
            establecerMensajeError('Acceso denegado: No tiene jurisdicción territorial para reversar despachos de otro ambulatorio.');
            header("Location: {$urlRetorno}");
            exit;
        }

        // Verificar si ya fue revertido en Kardex
        $stmtRevExist = $pdo->prepare("
            SELECT COUNT(*) FROM movimientos_inventario
            WHERE despacho_id = :id AND tipo_movimiento = 'REVERSO_CONTABLE'
        ");
        $stmtRevExist->execute([':id' => $despachoId]);
        if (((int) $stmtRevExist->fetchColumn()) > 0) {
            establecerMensajeError("El comprobante {$comprobanteCorrelativo} ya cuenta con un contra-asiento de reverso contable registrado previamente.");
            header("Location: {$urlRetorno}");
            exit;
        }

        // Consultar los detalles de despacho para reintegrar el stock físico
        $stmtDet = $pdo->prepare("
            SELECT dd.id, dd.lote_id, dd.cantidad_entregada, l.numero_lote, l.cantidad_actual,
                   m.nombre_generico, m.concentracion
            FROM despacho_detalles dd
            JOIN lotes_inventario l ON dd.lote_id = l.id
            JOIN medicamentos m ON l.medicamento_id = m.id
            WHERE dd.despacho_id = :id
        ");
        $stmtDet->execute([':id' => $despachoId]);
        $detalles = $stmtDet->fetchAll(PDO::FETCH_ASSOC);

        if (empty($detalles)) {
            establecerMensajeError('No se encontraron líneas de fármacos asociadas a este despacho.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        establecerContextoAuditoriaSQL(
            $pdo,
            $usuarioSesionId,
            $_SESSION['sesion_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null),
            $_SESSION['sesion_user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null)
        );

        // Prepare statements once before iterating reversal detail lines
        $stmtUpdLote = $pdo->prepare("
            UPDATE lotes_inventario
            SET cantidad_actual = cantidad_actual + :cant
            WHERE id = :id
        ");
        $stmtSaldo = $pdo->prepare("SELECT cantidad_actual FROM lotes_inventario WHERE id = :id");
        $stmtKardex = $pdo->prepare("
            INSERT INTO movimientos_inventario (
                centro_salud_id,
                lote_id,
                tipo_movimiento,
                cantidad,
                saldo_resultante,
                despacho_id,
                usuario_id,
                motivo_referencia,
                created_at
            ) VALUES (
                :centro_id,
                :lote_id,
                'REVERSO_CONTABLE',
                :cantidad,
                :saldo_resultante,
                :despacho_id,
                :usuario_id,
                :motivo_referencia,
                NOW()
            )
        ");

        $motivoKardex = "Reverso Contable {$comprobanteCorrelativo}: {$motivoReverso}";
        $motivoKardexRecortado = mb_substr($motivoKardex, 0, 255);

        foreach ($detalles as $det) {
            $loteId = (int) $det['lote_id'];
            $cantReintegrar = (int) $det['cantidad_entregada'];

            $stmtUpdLote->execute([':cant' => $cantReintegrar, ':id' => $loteId]);

            $stmtSaldo->execute([':id' => $loteId]);
            $saldoResultante = (int) $stmtSaldo->fetchColumn();

            $stmtKardex->execute([
                ':centro_id' => (int) $despacho['centro_salud_id'],
                ':lote_id' => $loteId,
                ':cantidad' => $cantReintegrar,
                ':saldo_resultante' => $saldoResultante,
                ':despacho_id' => $despachoId,
                ':usuario_id' => $usuarioSesionId,
                ':motivo_referencia' => $motivoKardexRecortado
            ]);
        }

        // Bitácora de auditoría forense inmutable
        registrarAuditoria($pdo, $usuarioSesionId, 'REVERSO_CONTABLE_DESPACHO', 'despachos', $despachoId, [
            'comprobante' => $comprobanteCorrelativo,
            'paciente' => $despacho['paciente_nombre'] . ' (' . $despacho['paciente_cedula'] . ')',
            'ambulatorio' => $despacho['centro_nombre'],
            'motivo_reverso' => $motivoReverso,
            'lineas_revertidas' => count($detalles)
        ]);

        $pdo->commit();

        establecerMensajeExito("Reverso contable registrado para el comprobante {$comprobanteCorrelativo}. Se restituyeron las existencias físicas en Kardex sin alterar la inmutabilidad histórica.");
        header("Location: {$urlRetorno}");
        exit;

    default:
        header('Location: index.php?tab=despachos');
        exit;
}
