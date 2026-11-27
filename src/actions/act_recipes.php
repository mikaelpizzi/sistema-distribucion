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

        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $pacienteId = (int) ($_POST['paciente_id'] ?? 0);
        $medicamentoId = (int) ($_POST['medicamento_id'] ?? 0);
        $patologiaId = (int) ($_POST['patologia_id'] ?? 0);
        $dosisMensual = (int) ($_POST['dosis_mensual'] ?? 0);
        $fechaEmision = trim((string) ($_POST['fecha_emision_recipe'] ?? ''));
        $fechaVencimiento = trim((string) ($_POST['fecha_vencimiento_recipe'] ?? ''));
        $medicoId = (int) ($_POST['medico_id'] ?? 0);
        $medicoPrescriptor = trim((string) ($_POST['medico_prescriptor'] ?? ''));

        if ($pacienteId <= 0) {
            establecerMensajeError('Debe seleccionar un paciente registrado en el padrón.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        if ($medicamentoId <= 0) {
            establecerMensajeError('Debe seleccionar un medicamento del vademécum.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        if ($patologiaId <= 0) {
            establecerMensajeError('Debe seleccionar una patología CIE-10 válida.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        if ($dosisMensual <= 0) {
            establecerMensajeError('La dosis mensual autorizada debe ser mayor a cero.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        if (empty($fechaEmision) || !DateTime::createFromFormat('Y-m-d', $fechaEmision)) {
            establecerMensajeError('La fecha de emisión del récipe es inválida.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        if (empty($fechaVencimiento) || !DateTime::createFromFormat('Y-m-d', $fechaVencimiento)) {
            establecerMensajeError('La fecha de vencimiento del récipe es inválida.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        if ($fechaVencimiento < $fechaEmision) {
            establecerMensajeError('La fecha de vencimiento no puede ser anterior a la fecha de emisión del récipe.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        if ($medicoId <= 0 && empty($medicoPrescriptor)) {
            establecerMensajeError('Debe seleccionar un médico prescriptor acreditado en el padrón oficial.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        // Validar que el médico seleccionado exista y esté activo en la base de datos (3FN estricta)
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
            header('Location: index.php?tab=recipes');
            exit;
        }

        $medicoId = (int) $medicoAcreditado['id'];
        $medicoPrescriptor = "Dr(a). {$medicoAcreditado['nombres']} {$medicoAcreditado['apellidos']} — Matrícula: {$medicoAcreditado['matricula_mpps']} ({$medicoAcreditado['especialidad']})";

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        // Validar paciente existente
        $stmtPac = $pdo->prepare("SELECT id, cedula, nombre_completo FROM pacientes WHERE id = :id");
        $stmtPac->execute([':id' => $pacienteId]);
        $paciente = $stmtPac->fetch(PDO::FETCH_ASSOC);
        if (!$paciente) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('El paciente seleccionado no existe en el sistema.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        // Validar medicamento existente y activo
        $stmtMed = $pdo->prepare("SELECT id, nombre_generico, concentracion FROM medicamentos WHERE id = :id AND activo = 1");
        $stmtMed->execute([':id' => $medicamentoId]);
        $med = $stmtMed->fetch(PDO::FETCH_ASSOC);
        if (!$med) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('El medicamento seleccionado no está disponible en el vademécum.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        // Validar patología existente y activa
        $stmtPat = $pdo->prepare("SELECT id, codigo_cie10, nombre FROM patologias WHERE id = :id AND activo = 1");
        $stmtPat->execute([':id' => $patologiaId]);
        $pat = $stmtPat->fetch(PDO::FETCH_ASSOC);
        if (!$pat) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('La patología CIE-10 seleccionada no se encuentra activa.');
            header('Location: index.php?tab=recipes');
            exit;
        }

        if ($id === null) {
            // Arquitectura Híbrida: Desactivar previamente cualquier prescripción activa y vigente del mismo fármaco
            // Esto garantiza continuidad asistencial limpia para ajustes de dosis o renovación de recetas
            $stmtDesactivar = $pdo->prepare("UPDATE tratamientos_autorizados 
                                            SET activo = 0 
                                            WHERE paciente_id = :p_id 
                                              AND medicamento_id = :m_id 
                                              AND activo = 1");
            $stmtDesactivar->execute([
                ':p_id' => $pacienteId,
                ':m_id' => $medicamentoId
            ]);

            // CREATE
            $sql = "INSERT INTO tratamientos_autorizados 
                    (paciente_id, medicamento_id, patologia_id, medico_id, dosis_mensual, fecha_emision_recipe, fecha_vencimiento_recipe, medico_prescriptor, activo)
                    VALUES (:paciente_id, :medicamento_id, :patologia_id, :medico_id, :dosis_mensual, :fecha_emision, :fecha_vencimiento, :medico, 1)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':paciente_id' => $pacienteId,
                ':medicamento_id' => $medicamentoId,
                ':patologia_id' => $patologiaId,
                ':medico_id' => $medicoId,
                ':dosis_mensual' => $dosisMensual,
                ':fecha_emision' => $fechaEmision,
                ':fecha_vencimiento' => $fechaVencimiento,
                ':medico' => $medicoPrescriptor
            ]);
            $nuevoId = (int) $pdo->lastInsertId();

            registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_RECIPE', 'tratamientos_autorizados', $nuevoId, [
                'evento' => 'Prescripción médica emitida y tratamiento autorizado registrado',
                'paciente_id' => $pacienteId,
                'paciente' => $paciente['nombre_completo'],
                'cedula' => $paciente['cedula'],
                'medicamento_id' => $medicamentoId,
                'medicamento' => $med['nombre_generico'] . ' ' . $med['concentracion'],
                'patologia_id' => $patologiaId,
                'patologia' => "[{$pat['codigo_cie10']}] {$pat['nombre']}",
                'dosis_mensual' => $dosisMensual,
                'fecha_emision' => $fechaEmision,
                'fecha_vencimiento' => $fechaVencimiento,
                'medico_id' => $medicoId,
                'medico_prescriptor' => $medicoPrescriptor
            ]);

            $pdo->commit();
            establecerMensajeExito("Récipe médico emitido exitosamente para '{$paciente['nombre_completo']}'.");
            header('Location: index.php?tab=recipes');
            exit;

        } else {
            // UPDATE
            $stmtPrev = $pdo->prepare("SELECT * FROM tratamientos_autorizados WHERE id = :id");
            $stmtPrev->execute([':id' => $id]);
            $prev = $stmtPrev->fetch(PDO::FETCH_ASSOC);

            if (!$prev) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                establecerMensajeError('El récipe médico especificado no existe en el sistema.');
                header('Location: index.php?tab=recipes');
                exit;
            }

            $stmtDespCheck = $pdo->prepare("SELECT COUNT(*) FROM despachos WHERE tratamiento_id = :id");
            $stmtDespCheck->execute([':id' => $id]);
            if (((int) $stmtDespCheck->fetchColumn()) > 0 && ((int) $prev['paciente_id'] !== $pacienteId || (int) $prev['medicamento_id'] !== $medicamentoId)) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                establecerMensajeError('No se puede cambiar el paciente ni el medicamento de un récipe que ya registra despachos.');
                header('Location: index.php?tab=recipes');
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
                ':paciente_id' => $pacienteId,
                ':medicamento_id' => $medicamentoId,
                ':patologia_id' => $patologiaId,
                ':medico_id' => $medicoId,
                ':dosis_mensual' => $dosisMensual,
                ':fecha_emision' => $fechaEmision,
                ':fecha_vencimiento' => $fechaVencimiento,
                ':medico' => $medicoPrescriptor,
                ':id' => $id
            ]);

            registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_RECIPE', 'tratamientos_autorizados', $id, [
                'evento' => 'Actualización de prescripción médica y tratamiento autorizado',
                'paciente_id' => $pacienteId,
                'paciente' => $paciente['nombre_completo'],
                'medicamento_id' => $medicamentoId,
                'medicamento' => $med['nombre_generico'] . ' ' . $med['concentracion'],
                'patologia_id' => $patologiaId,
                'patologia' => "[{$pat['codigo_cie10']}] {$pat['nombre']}",
                'dosis_mensual' => $dosisMensual,
                'fecha_emision' => $fechaEmision,
                'fecha_vencimiento' => $fechaVencimiento,
                'medico_id' => $medicoId,
                'medico_prescriptor' => $medicoPrescriptor
            ]);

            $pdo->commit();
            establecerMensajeExito("Récipe médico de '{$paciente['nombre_completo']}' ({$med['nombre_generico']}) actualizado exitosamente.");
            header('Location: index.php?tab=recipes');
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
