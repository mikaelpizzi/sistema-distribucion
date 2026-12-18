<?php
// src/actions/act_recipes.php
// SICM | Action Handler: Récipes Médicos y Tratamientos Autorizados
declare(strict_types=1);

switch ($accion) {
    case 'guardar_recipe':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=recipes');
            exit;
        }

        $origen = trim(inputStr($_POST, 'origen'));
        $qPacienteRetorno = trim(inputStr($_POST, 'q_paciente_retorno'));
        $urlRetorno = ($origen === 'despachos' && $qPacienteRetorno !== '')
            ? 'index.php?tab=despachos&q_paciente=' . urlencode($qPacienteRetorno)
            : 'index.php?tab=recipes';

        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $pacienteId = (int) ($_POST['paciente_id'] ?? 0);
        $fechaEmision = trim(inputStr($_POST, 'fecha_emision_recipe'));
        $fechaVencimiento = trim(inputStr($_POST, 'fecha_vencimiento_recipe'));
        $medicoId = (int) ($_POST['medico_id'] ?? 0);
        $medicoPrescriptor = trim(inputStr($_POST, 'medico_prescriptor'));

        if ($pacienteId <= 0) {
            establecerMensajeError('Debe seleccionar un paciente registrado en el padrón.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!validarFechaIso($fechaEmision)) {
            establecerMensajeError('La fecha de emisión del récipe es inválida.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if (!validarFechaIso($fechaVencimiento)) {
            establecerMensajeError('La fecha de vencimiento del récipe es inválida.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if ($fechaVencimiento < $fechaEmision) {
            establecerMensajeError('La fecha de vencimiento no puede ser anterior a la fecha de emisión del récipe.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if ($medicoId <= 0 && empty($medicoPrescriptor)) {
            establecerMensajeError('Debe seleccionar un médico prescriptor acreditado en el padrón oficial.');
            header("Location: {$urlRetorno}");
            exit;
        }

        // Validar médico prescriptor activo y acreditado
        $medicoAcreditado = null;
        if ($medicoId > 0) {
            $stmtDoc = $pdo->prepare("SELECT id, nombres, apellidos, matricula_mpps, especialidad FROM medicos WHERE id = :id AND activo = 1");
            $stmtDoc->execute([':id' => $medicoId]);
            $medicoAcreditado = $stmtDoc->fetch(PDO::FETCH_ASSOC);
        } elseif (!empty($medicoPrescriptor)) {
            $stmtDoc = $pdo->prepare("SELECT id, nombres, apellidos, matricula_mpps, especialidad FROM medicos WHERE (matricula_mpps = :mpps OR CONCAT(nombres, ' ', apellidos) = :nom) AND activo = 1");
            $stmtDoc->execute([':mpps' => $medicoPrescriptor, ':nom' => $medicoPrescriptor]);
            $medicoAcreditado = $stmtDoc->fetch(PDO::FETCH_ASSOC);
        }

        if (!$medicoAcreditado) {
            establecerMensajeError('El médico prescriptor seleccionado no se encuentra acreditado o no está activo en el padrón oficial.');
            header("Location: {$urlRetorno}");
            exit;
        }

        $medicoId = (int) $medicoAcreditado['id'];
        $medicoPrescriptor = "Dr(a). {$medicoAcreditado['nombres']} {$medicoAcreditado['apellidos']} — Matrícula: {$medicoAcreditado['matricula_mpps']} ({$medicoAcreditado['especialidad']})";

        // Normalizar carga de una o varias filas (compatible con parámetros POST escalares)
        $rawMeds = $_POST['medicamento_id'] ?? [];
        $rawPats = $_POST['patologia_id'] ?? [];
        $rawDosis = $_POST['dosis_mensual'] ?? [];
        if (!is_array($rawMeds)) {
            $rawMeds = [$rawMeds];
        }
        if (!is_array($rawPats)) {
            $rawPats = [$rawPats];
        }
        if (!is_array($rawDosis)) {
            $rawDosis = [$rawDosis];
        }

        $items = [];
        $rowCount = max(count($rawMeds), count($rawPats), count($rawDosis));
        for ($i = 0; $i < $rowCount; $i++) {
            $mId = (int) ($rawMeds[$i] ?? 0);
            $pId = (int) ($rawPats[$i] ?? 0);
            $dVal = (int) ($rawDosis[$i] ?? 0);

            // Ignorar filas vacías finales agregadas automáticamente al crear un récipe múltiple
            if ($id === null && $rowCount > 1 && $mId <= 0 && $pId <= 0) {
                continue;
            }

            if ($mId <= 0) {
                establecerMensajeError('Debe seleccionar un medicamento válido del vademécum en todas las líneas.');
                header("Location: {$urlRetorno}");
                exit;
            }
            if ($pId <= 0) {
                establecerMensajeError('Debe seleccionar una patología CIE-10 válida en todas las líneas.');
                header("Location: {$urlRetorno}");
                exit;
            }
            if ($dVal < 1 || $dVal > 9999) {
                establecerMensajeError('La dosis mensual autorizada debe estar comprendida entre 1 y 9999 unidades.');
                header("Location: {$urlRetorno}");
                exit;
            }
            $items[] = [
                'medicamento_id' => $mId,
                'patologia_id'   => $pId,
                'dosis_mensual'  => $dVal,
            ];
        }

        if (empty($items)) {
            establecerMensajeError('Debe incluir al menos un medicamento en el récipe.');
            header("Location: {$urlRetorno}");
            exit;
        }

        if ($id === null) {
            $seenMeds = [];
            foreach ($items as $it) {
                if (isset($seenMeds[$it['medicamento_id']])) {
                    establecerMensajeError('No puede incluir el mismo medicamento más de una vez en el mismo récipe.');
                    header("Location: {$urlRetorno}");
                    exit;
                }
                $seenMeds[$it['medicamento_id']] = true;
            }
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

        // Validar que el paciente exista
        $stmtPac = $pdo->prepare("SELECT id, cedula, nombre_completo FROM pacientes WHERE id = :id");
        $stmtPac->execute([':id' => $pacienteId]);
        $paciente = $stmtPac->fetch(PDO::FETCH_ASSOC);
        if (!$paciente) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('El paciente seleccionado no existe en el sistema.');
            header("Location: {$urlRetorno}");
            exit;
        }

        // Validar que todos los medicamentos y patologías existan y estén activos
        $stmtMed = $pdo->prepare("SELECT id, nombre_generico, concentracion FROM medicamentos WHERE id = :id AND activo = 1");
        $stmtPat = $pdo->prepare("SELECT id, codigo_cie10, nombre FROM patologias WHERE id = :id AND activo = 1");
        $medMap = [];
        $patMap = [];
        foreach ($items as $it) {
            if (!isset($medMap[$it['medicamento_id']])) {
                $stmtMed->execute([':id' => $it['medicamento_id']]);
                $medRow = $stmtMed->fetch(PDO::FETCH_ASSOC);
                if (!$medRow) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    establecerMensajeError('Uno de los medicamentos seleccionados no está disponible en el vademécum.');
                    header("Location: {$urlRetorno}");
                    exit;
                }
                $medMap[$it['medicamento_id']] = $medRow;
            }
            if (!isset($patMap[$it['patologia_id']])) {
                $stmtPat->execute([':id' => $it['patologia_id']]);
                $patRow = $stmtPat->fetch(PDO::FETCH_ASSOC);
                if (!$patRow) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    establecerMensajeError('Una de las patologías CIE-10 seleccionadas no se encuentra activa.');
                    header("Location: {$urlRetorno}");
                    exit;
                }
                $patMap[$it['patologia_id']] = $patRow;
            }
        }

        if ($id === null) {
            // Validar que el paciente no tenga ya un récipe activo vigente para alguno de los medicamentos enviados
            $stmtActiveCheck = $pdo->prepare("
                SELECT id, codigo_recipe, fecha_vencimiento_recipe
                FROM tratamientos_autorizados
                WHERE paciente_id = :p_id
                  AND medicamento_id = :m_id
                  AND activo = 1
                  AND fecha_vencimiento_recipe >= CURDATE()
                LIMIT 1
            ");
            foreach ($items as $it) {
                $stmtActiveCheck->execute([
                    ':p_id' => $pacienteId,
                    ':m_id' => $it['medicamento_id'],
                ]);
                $dupActive = $stmtActiveCheck->fetch(PDO::FETCH_ASSOC);
                if ($dupActive) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $medInfo = $medMap[$it['medicamento_id']];
                    establecerMensajeError(
                        "El paciente '{$paciente['nombre_completo']}' ya posee un récipe activo y vigente hasta el " .
                        date('d/m/Y', strtotime($dupActive['fecha_vencimiento_recipe'])) .
                        " para {$medInfo['nombre_generico']} ({$medInfo['concentracion']})."
                    );
                    header("Location: {$urlRetorno}");
                    exit;
                }
            }

            $codigoRecipe = 'REC-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

            $sql = "INSERT INTO tratamientos_autorizados
                    (paciente_id, medicamento_id, patologia_id, medico_id, dosis_mensual, fecha_emision_recipe, fecha_vencimiento_recipe, medico_prescriptor, codigo_recipe, activo)
                    VALUES (:paciente_id, :medicamento_id, :patologia_id, :medico_id, :dosis_mensual, :fecha_emision, :fecha_vencimiento, :medico, :codigo_recipe, 1)";
            $stmt = $pdo->prepare($sql);

            $createdItems = [];
            $firstInsertedId = 0;
            foreach ($items as $it) {
                $stmt->execute([
                    ':paciente_id'       => $pacienteId,
                    ':medicamento_id'    => $it['medicamento_id'],
                    ':patologia_id'      => $it['patologia_id'],
                    ':medico_id'         => $medicoId,
                    ':dosis_mensual'     => $it['dosis_mensual'],
                    ':fecha_emision'     => $fechaEmision,
                    ':fecha_vencimiento' => $fechaVencimiento,
                    ':medico'            => $medicoPrescriptor,
                    ':codigo_recipe'     => $codigoRecipe,
                ]);
                $nuevoId = (int) $pdo->lastInsertId();
                if ($firstInsertedId === 0) {
                    $firstInsertedId = $nuevoId;
                }
                $medInfo = $medMap[$it['medicamento_id']];
                $patInfo = $patMap[$it['patologia_id']];
                $createdItems[] = [
                    'tratamiento_id' => $nuevoId,
                    'medicamento_id' => $it['medicamento_id'],
                    'medicamento'    => $medInfo['nombre_generico'] . ' ' . $medInfo['concentracion'],
                    'patologia_id'   => $it['patologia_id'],
                    'patologia'      => "[{$patInfo['codigo_cie10']}] {$patInfo['nombre']}",
                    'dosis_mensual'  => $it['dosis_mensual'],
                ];
            }

            registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_RECIPE', 'tratamientos_autorizados', $firstInsertedId, [
                'evento'             => 'Prescripción médica emitida y tratamientos autorizados registrados',
                'codigo_recipe'      => $codigoRecipe,
                'cantidad_items'     => count($createdItems),
                'paciente_id'        => $pacienteId,
                'paciente'           => $paciente['nombre_completo'],
                'cedula'             => $paciente['cedula'],
                'fecha_emision'      => $fechaEmision,
                'fecha_vencimiento'  => $fechaVencimiento,
                'medico_id'          => $medicoId,
                'medico_prescriptor' => $medicoPrescriptor,
                'items'              => $createdItems,
            ]);

            $pdo->commit();
            $totalLineas = count($createdItems);
            $msgExito = $totalLineas > 1
                ? "Récipe {$codigoRecipe} emitido exitosamente con {$totalLineas} medicamentos para '{$paciente['nombre_completo']}'."
                : "Récipe {$codigoRecipe} emitido exitosamente para '{$paciente['nombre_completo']}'.";
            establecerMensajeExito($msgExito);
            header("Location: {$urlRetorno}");
            exit;

        } else {
            // ACTUALIZAR (modo de edición de una sola fila)
            $medicamentoId = $items[0]['medicamento_id'];
            $patologiaId = $items[0]['patologia_id'];
            $dosisMensual = $items[0]['dosis_mensual'];
            $med = $medMap[$medicamentoId];
            $pat = $patMap[$patologiaId];

            $stmtPrev = $pdo->prepare("SELECT * FROM tratamientos_autorizados WHERE id = :id");
            $stmtPrev->execute([':id' => $id]);
            $prev = $stmtPrev->fetch(PDO::FETCH_ASSOC);

            if (!$prev) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                establecerMensajeError('El récipe médico especificado no existe en el sistema.');
                header("Location: {$urlRetorno}");
                exit;
            }

            $stmtDespCheck = $pdo->prepare("SELECT COUNT(*) FROM despachos WHERE tratamiento_id = :id");
            $stmtDespCheck->execute([':id' => $id]);
            if (((int) $stmtDespCheck->fetchColumn()) > 0 && ((int) $prev['paciente_id'] !== $pacienteId || (int) $prev['medicamento_id'] !== $medicamentoId)) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                establecerMensajeError('No se puede cambiar el paciente ni el medicamento de un récipe que ya registra despachos.');
                header("Location: {$urlRetorno}");
                exit;
            }

            $sql = "UPDATE tratamientos_autorizados
                    SET paciente_id = :paciente_id,
                        medicamento_id = :medicamento_id,
                        patologia_id = :patologia_id,
                        medico_id = :medico_id,
                        dosis_mensual = :dosis_mensual,
                        fecha_emision_recipe = :fecha_emision,
                        fecha_vencimiento_recipe = :fecha_vencimiento,
                        medico_prescriptor = :medico
                    WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':paciente_id'       => $pacienteId,
                ':medicamento_id'    => $medicamentoId,
                ':patologia_id'      => $patologiaId,
                ':medico_id'         => $medicoId,
                ':dosis_mensual'     => $dosisMensual,
                ':fecha_emision'     => $fechaEmision,
                ':fecha_vencimiento' => $fechaVencimiento,
                ':medico'            => $medicoPrescriptor,
                ':id'                => $id,
            ]);

            registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_RECIPE', 'tratamientos_autorizados', $id, [
                'evento'             => 'Actualización de prescripción médica y tratamiento autorizado',
                'paciente_id'        => $pacienteId,
                'paciente'           => $paciente['nombre_completo'],
                'medicamento_id'     => $medicamentoId,
                'medicamento'        => $med['nombre_generico'] . ' ' . $med['concentracion'],
                'patologia_id'       => $patologiaId,
                'patologia'          => "[{$pat['codigo_cie10']}] {$pat['nombre']}",
                'dosis_mensual'      => $dosisMensual,
                'fecha_emision'      => $fechaEmision,
                'fecha_vencimiento'  => $fechaVencimiento,
                'medico_id'          => $medicoId,
                'medico_prescriptor' => $medicoPrescriptor,
            ]);

            $pdo->commit();
            establecerMensajeExito("Récipe médico de '{$paciente['nombre_completo']}' ({$med['nombre_generico']}) actualizado exitosamente.");
            header("Location: {$urlRetorno}");
            exit;
        }

    case 'desactivar_recipe':
    case 'toggle_estado_recipe':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=recipes');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if (!$id) {
            establecerMensajeError('Identificador de récipe médico inválido.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmt = $pdo->prepare("
            SELECT t.id, t.paciente_id, t.medicamento_id, t.activo,
                   p.nombre_completo AS paciente_nombre, m.nombre_generico AS medicamento_nombre
            FROM tratamientos_autorizados t
            JOIN pacientes p ON p.id = t.paciente_id
            JOIN medicamentos m ON m.id = t.medicamento_id
            WHERE t.id = :id
        ");
        $stmt->execute([':id' => $id]);
        $rec = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$rec) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('Récipe médico no encontrado.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        $nuevoEstado = ((int) $rec['activo'] === 1) ? 0 : 1;
        $stmtUpd = $pdo->prepare("UPDATE tratamientos_autorizados SET activo = :activo WHERE id = :id");
        $stmtUpd->execute([':activo' => $nuevoEstado, ':id' => $id]);

        $accionLog = ($nuevoEstado === 1) ? 'ACTIVAR_RECIPE' : 'DESACTIVAR_RECIPE';
        registrarAuditoria($pdo, $usuarioSesionId, $accionLog, 'tratamientos_autorizados', $id, [
            'evento' => ($nuevoEstado === 1) ? 'Reactivación de prescripción médica' : 'Suspensión/desactivación de prescripción médica',
            'paciente_id' => $rec['paciente_id'],
            'medicamento_id' => $rec['medicamento_id'],
            'estado_anterior' => (int) $rec['activo'],
            'nuevo_estado' => $nuevoEstado
        ]);

        $pdo->commit();
        $msg = ($nuevoEstado === 1)
            ? "Récipe médico de '{$rec['paciente_nombre']}' ({$rec['medicamento_nombre']}) reactivado exitosamente."
            : "Récipe médico de '{$rec['paciente_nombre']}' ({$rec['medicamento_nombre']}) desactivado correctamente.";
        establecerMensajeExito($msg);
        header('Location: index.php?tab=recipes');
        exit;

    default:
        header('Location: index.php?tab=recipes');
        exit;
}
