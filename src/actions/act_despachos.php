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
        // Forzar el periodo mensual vigente en el servidor para evitar omitir el bloqueo desde el cliente
        $periodo = date('Y-m');
        $observacionesRaw = trim(inputStr($_POST, 'observaciones'));
        $qRetorno = trim(inputStr($_POST, 'q_paciente_retorno'));

        // Captura estructurada de receptor (Titular vs Familiar/Autorizado)
        $tipoReceptor = trim(inputStr($_POST, 'tipo_receptor', 'TITULAR'));
        $receptorCedula = strtoupper(trim(inputStr($_POST, 'receptor_cedula')));
        $receptorNombre = trim(inputStr($_POST, 'receptor_nombre'));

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

        // Inyección de contexto de sesión SQL antes de la invocación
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

    case 'procesar_despacho_multiple':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=despachos');
            exit;
        }

        $tratamientoIds = $_POST['tratamiento_id'] ?? [];
        $loteIds = $_POST['lote_id'] ?? [];
        $cantidades = $_POST['cantidad'] ?? [];
        if (!is_array($tratamientoIds)) {
            $tratamientoIds = [$tratamientoIds];
        }
        if (!is_array($loteIds)) {
            $loteIds = [$loteIds];
        }
        if (!is_array($cantidades)) {
            $cantidades = [$cantidades];
        }

        $centroIdInput = filter_input(INPUT_POST, 'centro_salud_id', FILTER_VALIDATE_INT);
        $periodo = date('Y-m');
        $observacionesRaw = trim(inputStr($_POST, 'observaciones'));
        $qRetorno = trim(inputStr($_POST, 'q_paciente_retorno'));
        $urlRetorno = 'index.php?tab=despachos' . ($qRetorno !== '' ? '&q_paciente=' . urlencode($qRetorno) : '');

        $centroSaludId = puedeSupervisarTodaLaRed()
            ? ($centroIdInput ?: (int) $usuario['centro_salud_id'])
            : (int) $usuario['centro_salud_id'];

        if (!$centroSaludId || $centroSaludId <= 0) {
            establecerMensajeError('No se ha determinado el ambulatorio operativo para el despacho.');
            header("Location: {$urlRetorno}");
            exit;
        }

        $lineas = [];
        $seenTratamientos = [];
        $n = count($tratamientoIds);
        if ($n === 0 || $n !== count($loteIds) || $n !== count($cantidades)) {
            establecerMensajeError('Debe seleccionar al menos un medicamento válido para despachar.');
            header("Location: {$urlRetorno}");
            exit;
        }

        for ($i = 0; $i < $n; $i++) {
            $tId = (int) ($tratamientoIds[$i] ?? 0);
            $lId = (int) ($loteIds[$i] ?? 0);
            $cant = (int) ($cantidades[$i] ?? 0);
            if ($tId <= 0 || $lId <= 0 || $cant <= 0) {
                establecerMensajeError('Todos los medicamentos seleccionados deben tener lote y cantidad positiva (> 0).');
                header("Location: {$urlRetorno}");
                exit;
            }
            if (isset($seenTratamientos[$tId])) {
                establecerMensajeError('No puede duplicar el mismo tratamiento en una sola acta de entrega.');
                header("Location: {$urlRetorno}");
                exit;
            }
            $seenTratamientos[$tId] = true;
            $lineas[] = [
                'tratamiento_id' => $tId,
                'lote_id'        => $lId,
                'cantidad'       => $cant,
            ];
        }

        // Consultar datos del paciente y tratamientos para validación y comprobante
        $phTrat = implode(',', array_fill(0, count($lineas), '?'));
        $stmtMeta = $pdo->prepare("
            SELECT t.id AS tratamiento_id, t.paciente_id,
                   p.cedula AS paciente_cedula, p.nombre_completo AS paciente_nombre,
                   td.codigo AS tipo_doc_codigo,
                   m.nombre_generico, m.concentracion
            FROM tratamientos_autorizados t
            JOIN pacientes p ON t.paciente_id = p.id
            LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
            JOIN medicamentos m ON t.medicamento_id = m.id
            WHERE t.id IN ({$phTrat})
        ");
        $stmtMeta->execute(array_column($lineas, 'tratamiento_id'));
        $metaRows = [];
        foreach ($stmtMeta->fetchAll(PDO::FETCH_ASSOC) as $mr) {
            $metaRows[(int) $mr['tratamiento_id']] = $mr;
        }

        if (count($metaRows) !== count($lineas)) {
            establecerMensajeError('Uno o más tratamientos seleccionados no existen en el sistema.');
            header("Location: {$urlRetorno}");
            exit;
        }

        $firstMeta = reset($metaRows);
        $pacienteIdRef = (int) $firstMeta['paciente_id'];
        foreach ($metaRows as $mr) {
            if ((int) $mr['paciente_id'] !== $pacienteIdRef) {
                establecerMensajeError('Todos los medicamentos de un acta de entrega deben pertenecer al mismo paciente.');
                header("Location: {$urlRetorno}");
                exit;
            }
        }

        // Validar receptor
        $tipoReceptor = trim(inputStr($_POST, 'tipo_receptor', 'TITULAR'));
        $receptorCedula = strtoupper(trim(inputStr($_POST, 'receptor_cedula')));
        $receptorNombre = trim(inputStr($_POST, 'receptor_nombre'));
        $receptorCedulaDb = null;
        $receptorNombreDb = null;

        if ($tipoReceptor === 'AUTORIZADO') {
            if (preg_match('/^([VE])-?(\d{5,9})$/i', $receptorCedula, $mRecCed)) {
                $receptorCedula = strtoupper($mRecCed[1]) . '-' . $mRecCed[2];
                $recDigits = $mRecCed[2];
            } else {
                establecerMensajeError('La cédula de la persona autorizada debe tener un formato válido (ej. V-12345678).');
                header("Location: {$urlRetorno}");
                exit;
            }
            $pacDigits = preg_replace('/\D/', '', (string) $firstMeta['paciente_cedula']);
            if ($recDigits === $pacDigits) {
                establecerMensajeError('La cédula del receptor autorizado no puede ser igual a la cédula del paciente titular.');
                header("Location: {$urlRetorno}");
                exit;
            }
            $lenRecNombre = mb_strlen($receptorNombre, 'UTF-8');
            if ($lenRecNombre < 3 || $lenRecNombre > 120) {
                establecerMensajeError('El nombre de la persona autorizada debe tener entre 3 y 120 caracteres.');
                header("Location: {$urlRetorno}");
                exit;
            }
            $receptorCedulaDb = $receptorCedula;
            $receptorNombreDb = $receptorNombre;
            $prefijoReceptor = "[Receptor: Autorizado {$receptorCedula} - {$receptorNombre}] ";
        } else {
            $tipoReceptor = 'TITULAR';
            $prefijoReceptor = "[Receptor: Titular] ";
        }

        $observacionesFinal = mb_substr($prefijoReceptor . $observacionesRaw, 0, 255);
        $codigoActa = 'ACT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

        $stmtCentroNom = $pdo->prepare("SELECT nombre FROM centros_salud WHERE id = :id");
        $stmtCentroNom->execute([':id' => $centroSaludId]);
        $centroNombre = (string) ($stmtCentroNom->fetchColumn() ?: 'Centro de Salud');

        $stmtLoteInfo = $pdo->prepare("SELECT numero_lote, fecha_vencimiento FROM lotes_inventario WHERE id = :id");

        $itemsComprobante = [];
        $currentMedLabel = '';

        try {
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
            }

            establecerContextoAuditoriaSQL(
                $pdo,
                $usuarioSesionId,
                $_SESSION['sesion_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null),
                $_SESSION['sesion_user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null)
            );

            $stmtSpLinea = $pdo->prepare("
                CALL sp_procesar_despacho_fefo_linea(
                    :tratamiento_id,
                    :centro_id,
                    :usuario_id,
                    :lote_id,
                    :cantidad,
                    :periodo,
                    :obs,
                    :rec_cedula,
                    :rec_nombre,
                    :codigo_acta,
                    @despacho_id,
                    @codigo_resultado,
                    @mensaje_resultado
                )
            ");

            foreach ($lineas as $linea) {
                $meta = $metaRows[$linea['tratamiento_id']];
                $currentMedLabel = trim($meta['nombre_generico'] . ' ' . $meta['concentracion']);

                $stmtSpLinea->execute([
                    ':tratamiento_id' => $linea['tratamiento_id'],
                    ':centro_id'      => $centroSaludId,
                    ':usuario_id'     => $usuarioSesionId,
                    ':lote_id'        => $linea['lote_id'],
                    ':cantidad'       => $linea['cantidad'],
                    ':periodo'        => $periodo,
                    ':obs'            => $observacionesFinal,
                    ':rec_cedula'     => $receptorCedulaDb,
                    ':rec_nombre'     => $receptorNombreDb,
                    ':codigo_acta'    => $codigoActa,
                ]);
                $stmtSpLinea->closeCursor();

                $resOut = $pdo->query("SELECT @despacho_id AS despacho_id, @codigo_resultado AS codigo, @mensaje_resultado AS mensaje")->fetch(PDO::FETCH_ASSOC);
                $nuevoDespachoId = (int) ($resOut['despacho_id'] ?? 0);
                $codigoResultado = trim((string) ($resOut['codigo'] ?? ''));
                $mensajeProc = trim((string) ($resOut['mensaje'] ?? ''));

                if ($codigoResultado === 'ERROR' || $nuevoDespachoId <= 0) {
                    throw new RuntimeException($mensajeProc !== '' ? $mensajeProc : 'Error al procesar línea de despacho.');
                }

                $stmtLoteInfo->execute([':id' => $linea['lote_id']]);
                $loteRow = $stmtLoteInfo->fetch(PDO::FETCH_ASSOC) ?: ['numero_lote' => 'N/A', 'fecha_vencimiento' => ''];

                $itemsComprobante[] = [
                    'despacho_id' => $nuevoDespachoId,
                    'medicamento' => $currentMedLabel,
                    'lote'        => $loteRow['numero_lote'],
                    'vencimiento' => !empty($loteRow['fecha_vencimiento']) ? date('d/m/Y', strtotime($loteRow['fecha_vencimiento'])) : '',
                    'cantidad'    => $linea['cantidad'],
                ];
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $rawMsg = $e->getMessage();
            if (preg_match('/1644\s+(.*)$/s', $rawMsg, $mErr)) {
                $rawMsg = trim($mErr[1]);
            }
            $prefix = $currentMedLabel !== '' ? "Error al despachar {$currentMedLabel}: " : 'Error en despacho múltiple: ';
            establecerMensajeError($prefix . $rawMsg);
            header("Location: {$urlRetorno}");
            exit;
        }

        $_SESSION['ultimo_comprobante_despacho'] = [
            'codigo_acta'     => $codigoActa,
            'fecha_hora'      => date('d/m/Y H:i'),
            'periodo'         => $periodo,
            'centro_nombre'   => $centroNombre,
            'usuario_nombre'  => $usuario['nombre_completo'] ?? ($usuario['username'] ?? 'Operador'),
            'paciente_nombre' => $firstMeta['paciente_nombre'],
            'paciente_cedula' => ($firstMeta['tipo_doc_codigo'] ?? 'V') . '-' . $firstMeta['paciente_cedula'],
            'tipo_receptor'   => $tipoReceptor,
            'receptor_cedula' => $receptorCedulaDb,
            'receptor_nombre' => $receptorNombreDb,
            'observaciones'   => $observacionesRaw,
            'items'           => $itemsComprobante,
        ];

        $totalEntregados = count($itemsComprobante);
        establecerMensajeExito("Acta de entrega {$codigoActa} procesada exitosamente ({$totalEntregados} medicamento(s) despachados).");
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
        $motivoReverso = trim(inputStr($_POST, 'motivo_reverso'));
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

        // Preparar las consultas una sola vez antes de recorrer las líneas de reverso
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

        // Bitácora de auditoría del sistema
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
