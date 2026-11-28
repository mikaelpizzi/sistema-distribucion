<?php
declare(strict_types=1);

/**
 * Action Handler: Gestión de Almacén, Lotes e Inventario Farmacéutico
 * Sistema Integrado de Control de Medicamentos (SICM)
 */

if (!defined('SICM_CONTROLADOR')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

switch ($accion) {
    case 'registrar_entrada_lote':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=inventario');
            exit;
        }

        if (!tienePermiso('INV_REGISTRAR_LOTE') && !esRol('rol_admin') && !esRol('rol_farmaceuta')) {
            establecerMensajeError('No posee permisos para ingresar nuevos lotes al inventario.');
            header('Location: index.php?tab=inventario');
            exit;
        }

        $medicamentoId = filter_input(INPUT_POST, 'medicamento_id', FILTER_VALIDATE_INT);
        $centroIdInput = filter_input(INPUT_POST, 'centro_salud_id', FILTER_VALIDATE_INT);
        $numeroLote = strtoupper(trim((string) ($_POST['numero_lote'] ?? '')));
        $fechaVencimiento = trim(inputStr($_POST, 'fecha_vencimiento'));
        $cantidad = filter_input(INPUT_POST, 'cantidad', FILTER_VALIDATE_INT);
        $laboratorio = trim((string) ($_POST['laboratorio_proveedor'] ?? ''));
        $observaciones = trim((string) ($_POST['observaciones'] ?? ''));

        // Control de Jurisdicción Sanitaria
        $centroSaludId = puedeSupervisarTodaLaRed() ? ($centroIdInput ?: (int) $usuario['centro_salud_id']) : (int) $usuario['centro_salud_id'];
        $urlRetorno = 'index.php?tab=inventario' . ($centroSaludId > 0 ? '&centro_id=' . $centroSaludId : '');

        if (!$medicamentoId || $medicamentoId <= 0) {
            establecerMensajeError('Debe seleccionar un medicamento válido del vademécum.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!$centroSaludId || $centroSaludId <= 0) {
            establecerMensajeError('Ambulatorio de destino no válido.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (mb_strlen($numeroLote, 'UTF-8') < 2 || mb_strlen($numeroLote, 'UTF-8') > 30) {
            establecerMensajeError('El número de lote debe contener entre 2 y 30 caracteres.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!validarFechaIso($fechaVencimiento)) {
            establecerMensajeError('Formato de fecha de caducidad inválido.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if ($fechaVencimiento <= date('Y-m-d')) {
            establecerMensajeError('La fecha de vencimiento del lote debe ser posterior al día de hoy.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!$cantidad || $cantidad < 1 || $cantidad > 999999) {
            establecerMensajeError('La cantidad ingresada debe ser un número entero entre 1 y 999999 unidades.');
            header("Location: {$urlRetorno}");
            exit;
        }

        // Validar existencia de medicamento y compatibilidad de cadena de frío
        $stmtM = $pdo->prepare("SELECT id, nombre_generico, concentracion, requiere_cadena_frio FROM medicamentos WHERE id = :id AND activo = 1");
        $stmtM->execute([':id' => $medicamentoId]);
        $medInfo = $stmtM->fetch(PDO::FETCH_ASSOC);

        if (!$medInfo) {
            establecerMensajeError('El medicamento especificado no existe o no se encuentra activo en el vademécum.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if ((int) $medInfo['requiere_cadena_frio'] === 1) {
            $stmtFrio = $pdo->prepare("
                SELECT COUNT(*) FROM centro_recursos cr
                JOIN recursos_operativos ro ON cr.recurso_id = ro.id
                WHERE cr.centro_salud_id = :cid AND ro.codigo = 'CADENA_FRIO' AND cr.operativo = 1
            ");
            $stmtFrio->execute([':cid' => $centroSaludId]);
            if (((int) $stmtFrio->fetchColumn()) === 0) {
                establecerMensajeError('Violación sanitaria: El ambulatorio destino no cuenta con equipo operativo de Cadena de Frío para este medicamento.');
                header("Location: {$urlRetorno}");
                exit;
            }
        }

        // Obtener nombre del ambulatorio para logs
        $stmtC = $pdo->prepare("SELECT nombre, codigo_sicm FROM centros_salud WHERE id = :id");
        $stmtC->execute([':id' => $centroSaludId]);
        $centroInfo = $stmtC->fetch(PDO::FETCH_ASSOC);
        $centroNombre = $centroInfo['nombre'] ?? "Centro #{$centroSaludId}";

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        establecerContextoAuditoriaSQL(
            $pdo,
            $usuarioSesionId,
            $_SESSION['sesion_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null),
            $_SESSION['sesion_user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null)
        );

        $stmtExist = $pdo->prepare("
            SELECT id, cantidad_actual, fecha_vencimiento
            FROM lotes_inventario
            WHERE centro_salud_id = :cid AND medicamento_id = :mid AND numero_lote = :lote
            FOR UPDATE
        ");
        $stmtExist->execute([
            ':cid' => $centroSaludId,
            ':mid' => $medicamentoId,
            ':lote' => $numeroLote
        ]);
        $loteExistente = $stmtExist->fetch(PDO::FETCH_ASSOC);

        if ($loteExistente) {
            if ($loteExistente['fecha_vencimiento'] !== $fechaVencimiento) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                establecerMensajeError("El código de lote '{$numeroLote}' ya existe con otra fecha de vencimiento ({$loteExistente['fecha_vencimiento']}) y no debe mezclarse para preservar la trazabilidad FEFO.");
                header("Location: {$urlRetorno}");
                exit;
            }

            $loteId = (int) $loteExistente['id'];
            $cantidadAnterior = (int) $loteExistente['cantidad_actual'];
            $nuevaCantidad = $cantidadAnterior + $cantidad;

            $stmtUpd = $pdo->prepare("
                UPDATE lotes_inventario
                SET cantidad_actual = :cant,
                    laboratorio_proveedor = COALESCE(:lab, laboratorio_proveedor),
                    usuario_id = :uid
                WHERE id = :id
            ");
            $stmtUpd->execute([
                ':cant' => $nuevaCantidad,
                ':lab' => $laboratorio !== '' ? mb_substr($laboratorio, 0, 100) : null,
                ':uid' => $usuarioSesionId,
                ':id' => $loteId
            ]);

            $eventoLog = 'Entrada adicional de existencias a lote farmacéutico existente';
            $detallesAudit = [
                'evento' => $eventoLog,
                'ambulatorio' => $centroNombre,
                'medicamento' => $medInfo['nombre_generico'] . ' ' . $medInfo['concentracion'],
                'numero_lote' => $numeroLote,
                'cantidad_recibida' => $cantidad,
                'cantidad_previa' => $cantidadAnterior,
                'cantidad_total' => $nuevaCantidad,
                'fecha_vencimiento' => $fechaVencimiento,
                'laboratorio_proveedor' => $laboratorio !== '' ? $laboratorio : null,
                'observaciones' => $observaciones !== '' ? $observaciones : null
            ];
        } else {
            $stmtIns = $pdo->prepare("
                INSERT INTO lotes_inventario (
                    centro_salud_id, medicamento_id, numero_lote, fecha_vencimiento,
                    laboratorio_proveedor, cantidad_actual, usuario_id
                ) VALUES (
                    :cid, :mid, :lote, :venc, :lab, :cant, :uid
                )
            ");
            $stmtIns->execute([
                ':cid' => $centroSaludId,
                ':mid' => $medicamentoId,
                ':lote' => $numeroLote,
                ':venc' => $fechaVencimiento,
                ':lab' => $laboratorio !== '' ? mb_substr($laboratorio, 0, 100) : null,
                ':cant' => $cantidad,
                ':uid' => $usuarioSesionId
            ]);
            $loteId = (int) $pdo->lastInsertId();
            $nuevaCantidad = $cantidad;

            $eventoLog = 'Recepción y alta de nuevo lote farmacéutico en inventario FEFO';
            $detallesAudit = [
                'evento' => $eventoLog,
                'ambulatorio' => $centroNombre,
                'medicamento' => $medInfo['nombre_generico'] . ' ' . $medInfo['concentracion'],
                'numero_lote' => $numeroLote,
                'cantidad_ingresada' => $cantidad,
                'fecha_vencimiento' => $fechaVencimiento,
                'laboratorio_proveedor' => $laboratorio !== '' ? $laboratorio : null,
                'observaciones' => $observaciones !== '' ? $observaciones : null
            ];
        }

        // Asiento obligatorio de entrada en Kardex (movimientos_inventario)
        $motivoRef = "Recepción de lote: {$numeroLote}" . ($laboratorio !== '' ? " - {$laboratorio}" : '') . ($observaciones !== '' ? " ({$observaciones})" : '');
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
                'ENTRADA_LOTE',
                :cantidad,
                :saldo_resultante,
                NULL,
                :usuario_id,
                :motivo_referencia,
                NOW()
            )
        ");
        $stmtKardex->execute([
            ':centro_id' => $centroSaludId,
            ':lote_id' => $loteId,
            ':cantidad' => $cantidad,
            ':saldo_resultante' => $nuevaCantidad,
            ':usuario_id' => $usuarioSesionId,
            ':motivo_referencia' => mb_substr($motivoRef, 0, 255)
        ]);

        registrarAuditoria($pdo, $usuarioSesionId, 'REGISTRAR_ENTRADA_LOTE', 'lotes_inventario', $loteId, $detallesAudit);

        $pdo->commit();

        $msgExito = "Entrada de stock registrada: Lote '{$numeroLote}' ({$medInfo['nombre_generico']}) incorporó {$cantidad} unidades en {$centroNombre}.";
        establecerMensajeExito($msgExito);
        header("Location: {$urlRetorno}");
        exit;

    case 'ajustar_merma':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=inventario');
            exit;
        }

        if (!tienePermiso('INV_AJUSTAR') && !esRol('rol_admin') && !esRol('rol_farmaceuta')) {
            establecerMensajeError('No posee permisos para registrar mermas o ajustes de inventario.');
            header('Location: index.php?tab=inventario');
            exit;
        }

        $loteId = filter_input(INPUT_POST, 'lote_id', FILTER_VALIDATE_INT);
        $cantidadBaja = filter_input(INPUT_POST, 'cantidad_merma', FILTER_VALIDATE_INT);
        $tipoMerma = trim((string) ($_POST['tipo_merma'] ?? 'Avería'));
        $justificacion = trim((string) ($_POST['justificacion'] ?? ''));
        $centroIdRetorno = filter_input(INPUT_POST, 'centro_id_retorno', FILTER_VALIDATE_INT);

        $urlRetorno = 'index.php?tab=inventario' . ($centroIdRetorno ? '&centro_id=' . $centroIdRetorno : '');

        if (!$loteId || $loteId <= 0) {
            establecerMensajeError('Lote farmacéutico no especificado.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!$cantidadBaja || $cantidadBaja <= 0) {
            establecerMensajeError('La cantidad a dar de baja debe ser un número entero positivo mayor a cero.');
            header("Location: {$urlRetorno}");
            exit;
        }

        $tiposMermaValidos = [
            'Avería Física / Rotura',
            'Caducidad / Vencimiento',
            'Pérdida de Cadena de Frío',
            'Deterioro de Empaque Primario',
            'Merma Operativa Justificada'
        ];
        if (!in_array($tipoMerma, $tiposMermaValidos, true)) {
            establecerMensajeError('El tipo de merma seleccionado no es válido.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (mb_strlen($justificacion, 'UTF-8') < 5 || mb_strlen($justificacion, 'UTF-8') > 500) {
            establecerMensajeError('La justificación técnica o pericial de la merma debe tener entre 5 y 500 caracteres.');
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

        // Bloqueo pesimista del lote
        $stmtLote = $pdo->prepare("
            SELECT l.id, l.numero_lote, l.cantidad_actual, l.centro_salud_id,
                   m.nombre_generico, m.concentracion, cs.nombre AS centro_nombre
            FROM lotes_inventario l
            JOIN medicamentos m ON l.medicamento_id = m.id
            JOIN centros_salud cs ON l.centro_salud_id = cs.id
            WHERE l.id = :id
            FOR UPDATE
        ");
        $stmtLote->execute([':id' => $loteId]);
        $loteActual = $stmtLote->fetch(PDO::FETCH_ASSOC);

        if (!$loteActual) {
            $pdo->rollBack();
            establecerMensajeError('El lote seleccionado no existe en los registros.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!puedeSupervisarTodaLaRed() && (int) $loteActual['centro_salud_id'] !== (int) ($usuario['centro_salud_id'] ?? 0)) {
            $pdo->rollBack();
            registrarAuditoria($pdo, $usuarioSesionId, 'ACCESO_DENEGADO', 'lotes_inventario', $loteId, [
                'evento' => 'Intento de ajuste de merma fuera de jurisdicción territorial',
                'centro_lote_id' => (int) $loteActual['centro_salud_id'],
                'centro_usuario_id' => $usuario['centro_salud_id']
            ]);
            establecerMensajeError('Acceso denegado: No tiene jurisdicción territorial para ajustar lotes de otro ambulatorio.');
            header("Location: {$urlRetorno}");
            exit;
        }

        $stockDisponible = (int) $loteActual['cantidad_actual'];
        if ($cantidadBaja > $stockDisponible) {
            $pdo->rollBack();
            establecerMensajeError("La cantidad a dar de baja ({$cantidadBaja} unid.) supera el stock actual disponible en el lote ({$stockDisponible} unid.).");
            header("Location: {$urlRetorno}");
            exit;
        }

        $nuevoSaldo = $stockDisponible - $cantidadBaja;

        // Actualizar saldo de existencias en el lote
        $stmtUpd = $pdo->prepare("UPDATE lotes_inventario SET cantidad_actual = :cant WHERE id = :id");
        $stmtUpd->execute([':cant' => $nuevoSaldo, ':id' => $loteId]);

        // Registrar asiento inmutable de salida en Kardex
        $motivoKardex = "Baja por Merma ({$tipoMerma}): {$justificacion}";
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
                'AJUSTE_MERMA',
                :cantidad,
                :saldo_resultante,
                NULL,
                :usuario_id,
                :motivo_referencia,
                NOW()
            )
        ");
        $stmtKardex->execute([
            ':centro_id' => $loteActual['centro_salud_id'],
            ':lote_id' => $loteId,
            ':cantidad' => $cantidadBaja,
            ':saldo_resultante' => $nuevoSaldo,
            ':usuario_id' => $usuarioSesionId,
            ':motivo_referencia' => mb_substr($motivoKardex, 0, 255)
        ]);

        // Auditoría forense
        registrarAuditoria($pdo, $usuarioSesionId, 'AJUSTE_MERMA_LOTE', 'lotes_inventario', $loteId, [
            'lote' => $loteActual['numero_lote'],
            'medicamento' => $loteActual['nombre_generico'] . ' ' . $loteActual['concentracion'],
            'ambulatorio' => $loteActual['centro_nombre'],
            'cantidad_baja' => $cantidadBaja,
            'saldo_previo' => $stockDisponible,
            'saldo_resultante' => $nuevoSaldo,
            'tipo_merma' => $tipoMerma,
            'justificacion' => $justificacion
        ]);

        $pdo->commit();

        establecerMensajeExito("Baja por merma procesada: Se descargaron {$cantidadBaja} unidades del lote '{$loteActual['numero_lote']}' con trazabilidad inmutable.");
        header("Location: {$urlRetorno}");
        exit;

    default:
        header('Location: index.php?tab=inventario');
        exit;
}
