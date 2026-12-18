<?php
// src/actions/act_medicamentos.php
// SICM | Action Handler: Catálogo de Fármacos y Vademécum
declare(strict_types=1);

// Evita duplicar la consulta parametrizada IN (...) de atributos de cadena de frío entre creación y edición
$requiereFrioPorAtributos = static function (PDO $pdo, array $atributoIds): int {
    if (empty($atributoIds)) {
        return 0;
    }
    $placeholders = implode(',', array_fill(0, count($atributoIds), '?'));
    $stmtFrioAtr = $pdo->prepare("SELECT COUNT(*) FROM atributos_farmacologicos WHERE id IN ({$placeholders}) AND codigo = 'CADENA_FRIO'");
    $stmtFrioAtr->execute(array_values($atributoIds));
    return ((int) $stmtFrioAtr->fetchColumn()) > 0 ? 1 : 0;
};

switch ($accion) {
    case 'guardar_medicamento':
        if (!empty($_POST['id'])) {
            $accion = 'editar_medicamento';
        } else {
            $accion = 'crear_medicamento';
        }
        // Continuar hacia la rama correspondiente más abajo
        if ($accion === 'crear_medicamento') {
            goto handle_crear_medicamento;
        } else {
            goto handle_editar_medicamento;
        }

    case 'crear_medicamento':
        handle_crear_medicamento:
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $nombre = trim(inputStr($_POST, 'nombre_generico'));
        $concentracion = trim(inputStr($_POST, 'concentracion'));
        $formaFarmaceuticaId = (int) ($_POST['forma_farmaceutica_id'] ?? 0);
        $stockMinimo = (int) ($_POST['stock_minimo_sugerido'] ?? 20);
        if ($stockMinimo < 1 || $stockMinimo > 99999) {
            establecerMensajeError('El stock mínimo sugerido debe estar entre 1 y 99999 unidades.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $atributosInput = $_POST['atributos'] ?? [];
        if (!is_array($atributosInput)) {
            $atributosInput = [];
        }
        $atributoIds = array_values(array_unique(array_filter(array_map('intval', $atributosInput), fn($aid) => $aid > 0)));

        // Determinar soporte de cadena de frío automáticamente a partir de los atributos
        $requiereFrio = $requiereFrioPorAtributos($pdo, $atributoIds);
        if (!empty($_POST['requiere_cadena_frio'])) {
            $requiereFrio = 1;
        }

        if (mb_strlen($nombre, 'UTF-8') < 2 || mb_strlen($concentracion, 'UTF-8') < 1 || $formaFarmaceuticaId <= 0) {
            establecerMensajeError('Verifique los campos requeridos: Nombre Genérico, Concentración y Forma Farmacéutica.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }
        if (mb_strlen($nombre, 'UTF-8') > 120 || mb_strlen($concentracion, 'UTF-8') > 50) {
            establecerMensajeError('El nombre genérico (máx. 120) o la concentración (máx. 50) exceden la longitud permitida.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $stmtCheckF = $pdo->prepare("SELECT id, nombre FROM formas_farmaceuticas WHERE id = :id");
        $stmtCheckF->execute([':id' => $formaFarmaceuticaId]);
        $formaInfo = $stmtCheckF->fetch();
        if (!$formaInfo) {
            establecerMensajeError('La forma farmacéutica seleccionada no es válida.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO medicamentos (nombre_generico, concentracion, forma_farmaceutica_id, requiere_cadena_frio, stock_minimo_sugerido, activo)
            VALUES (:nombre, :conc, :forma_id, :frio, :stock, 1)
        ");
        $stmtIns->execute([
            ':nombre' => $nombre,
            ':conc' => $concentracion,
            ':forma_id' => $formaFarmaceuticaId,
            ':frio' => $requiereFrio,
            ':stock' => $stockMinimo
        ]);
        $nuevoId = (int) $pdo->lastInsertId();

        // Sincronizar atributos farmacológicos N:M
        $pdo->prepare("DELETE FROM medicamento_atributos WHERE medicamento_id = :mid")->execute([':mid' => $nuevoId]);
        if (!empty($atributoIds)) {
            $stmtInsAtr = $pdo->prepare("INSERT IGNORE INTO medicamento_atributos (medicamento_id, atributo_id) VALUES (:mid, :aid)");
            foreach ($atributoIds as $aid) {
                $stmtInsAtr->execute([':mid' => $nuevoId, ':aid' => $aid]);
            }
        }

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_MEDICAMENTO', 'medicamentos', $nuevoId, [
            'evento' => 'Alta de fármaco en Vademécum Institucional',
            'nombre_generico' => $nombre,
            'concentracion' => $concentracion,
            'forma_farmaceutica' => $formaInfo['nombre'],
            'requiere_cadena_frio' => $requiereFrio,
            'atributos_ids' => $atributoIds,
            'stock_minimo_sugerido' => $stockMinimo
        ]);

        $pdo->commit();
        establecerMensajeExito("Medicamento '{$nombre} ({$concentracion})' registrado exitosamente en el vademécum municipal.");
        header('Location: index.php?tab=medicamentos');
        exit;

    case 'editar_medicamento':
        handle_editar_medicamento:
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $nombre = trim(inputStr($_POST, 'nombre_generico'));
        $concentracion = trim(inputStr($_POST, 'concentracion'));
        $formaFarmaceuticaId = (int) ($_POST['forma_farmaceutica_id'] ?? 0);
        $stockMinimo = (int) ($_POST['stock_minimo_sugerido'] ?? 20);
        if ($stockMinimo < 1 || $stockMinimo > 99999) {
            establecerMensajeError('El stock mínimo sugerido debe estar entre 1 y 99999 unidades.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $atributosInput = $_POST['atributos'] ?? [];
        if (!is_array($atributosInput)) {
            $atributosInput = [];
        }
        $atributoIds = array_values(array_unique(array_filter(array_map('intval', $atributosInput), fn($aid) => $aid > 0)));

        $requiereFrio = $requiereFrioPorAtributos($pdo, $atributoIds);
        if (!empty($_POST['requiere_cadena_frio'])) {
            $requiereFrio = 1;
        }

        if (!$id || mb_strlen($nombre, 'UTF-8') < 2 || mb_strlen($concentracion, 'UTF-8') < 1 || $formaFarmaceuticaId <= 0) {
            establecerMensajeError('Verifique los campos requeridos: ID, Nombre Genérico, Concentración y Forma Farmacéutica.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }
        if (mb_strlen($nombre, 'UTF-8') > 120 || mb_strlen($concentracion, 'UTF-8') > 50) {
            establecerMensajeError('El nombre genérico (máx. 120) o la concentración (máx. 50) exceden la longitud permitida.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $stmtOld = $pdo->prepare("SELECT * FROM medicamentos WHERE id = :id");
        $stmtOld->execute([':id' => $id]);
        $antiguo = $stmtOld->fetch();
        if (!$antiguo) {
            establecerMensajeError('El medicamento especificado no existe.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $stmtCheckF = $pdo->prepare("SELECT id, nombre FROM formas_farmaceuticas WHERE id = :id");
        $stmtCheckF->execute([':id' => $formaFarmaceuticaId]);
        $formaInfo = $stmtCheckF->fetch();
        if (!$formaInfo) {
            establecerMensajeError('La forma farmacéutica seleccionada no es válida.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $delta = [];
        if ($antiguo['nombre_generico'] !== $nombre) {
            $delta['nombre_generico'] = ['antes' => $antiguo['nombre_generico'], 'despues' => $nombre];
        }
        if ($antiguo['concentracion'] !== $concentracion) {
            $delta['concentracion'] = ['antes' => $antiguo['concentracion'], 'despues' => $concentracion];
        }
        if ((int) $antiguo['forma_farmaceutica_id'] !== $formaFarmaceuticaId) {
            $delta['forma_farmaceutica_id'] = ['antes' => (int) $antiguo['forma_farmaceutica_id'], 'despues' => $formaFarmaceuticaId];
        }
        if ((int) $antiguo['requiere_cadena_frio'] !== $requiereFrio) {
            $delta['requiere_cadena_frio'] = ['antes' => (int) $antiguo['requiere_cadena_frio'], 'despues' => $requiereFrio];
        }
        if ((int) $antiguo['stock_minimo_sugerido'] !== $stockMinimo) {
            $delta['stock_minimo_sugerido'] = ['antes' => (int) $antiguo['stock_minimo_sugerido'], 'despues' => $stockMinimo];
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        // La actualización dispara automáticamente el trigger trg_medicamentos_audit_delta
        $stmtUpd = $pdo->prepare("
            UPDATE medicamentos
            SET nombre_generico = :nombre,
                concentracion = :conc,
                forma_farmaceutica_id = :forma_id,
                requiere_cadena_frio = :frio,
                stock_minimo_sugerido = :stock
            WHERE id = :id
        ");
        $stmtUpd->execute([
            ':nombre' => $nombre,
            ':conc' => $concentracion,
            ':forma_id' => $formaFarmaceuticaId,
            ':frio' => $requiereFrio,
            ':stock' => $stockMinimo,
            ':id' => $id
        ]);

        // Sincronizar atributos farmacológicos N:M
        $pdo->prepare("DELETE FROM medicamento_atributos WHERE medicamento_id = :mid")->execute([':mid' => $id]);
        if (!empty($atributoIds)) {
            $stmtInsAtr = $pdo->prepare("INSERT IGNORE INTO medicamento_atributos (medicamento_id, atributo_id) VALUES (:mid, :aid)");
            foreach ($atributoIds as $aid) {
                $stmtInsAtr->execute([':mid' => $id, ':aid' => $aid]);
            }
        }

        registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_MEDICAMENTO', 'medicamentos', $id, [
            'evento' => 'Actualización de especificaciones de fármaco en Vademécum',
            'nombre_generico' => $nombre,
            'delta' => !empty($delta) ? $delta : 'Sin modificaciones detectadas',
            'atributos_ids' => $atributoIds
        ]);

        $pdo->commit();
        establecerMensajeExito("Medicamento '{$nombre}' actualizado correctamente.");
        header('Location: index.php?tab=medicamentos');
        exit;

    case 'cambiar_estado_medicamento':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if (!$id) {
            establecerMensajeError('Identificador de fármaco inválido.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmt = $pdo->prepare("SELECT id, nombre_generico, concentracion, activo FROM medicamentos WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $med = $stmt->fetch();

        if (!$med) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('Fármaco no encontrado.');
            header('Location: index.php?tab=medicamentos');
            exit;
        }

        $nuevoEstado = ((int) $med['activo'] === 1) ? 0 : 1;
        $stmtUpd = $pdo->prepare("UPDATE medicamentos SET activo = :activo WHERE id = :id");
        $stmtUpd->execute([':activo' => $nuevoEstado, ':id' => $id]);

        $accionLog = ($nuevoEstado === 1) ? 'REACTIVAR_MEDICAMENTO' : 'DESACTIVAR_MEDICAMENTO';
        registrarAuditoria($pdo, $usuarioSesionId, $accionLog, 'medicamentos', $id, [
            'evento' => ($nuevoEstado === 1) ? 'Reactivación de fármaco en vademécum' : 'Descontinuación de fármaco en catálogo',
            'nombre_generico' => $med['nombre_generico'],
            'concentracion' => $med['concentracion'],
            'estado_anterior' => (int) $med['activo'],
            'nuevo_estado' => $nuevoEstado
        ]);

        $pdo->commit();
        $msg = ($nuevoEstado === 1)
            ? "Fármaco '{$med['nombre_generico']}' reactivado exitosamente en el vademécum."
            : "Fármaco '{$med['nombre_generico']}' descontinuado del vademécum operativo.";
        establecerMensajeExito($msg);
        header('Location: index.php?tab=medicamentos');
        exit;

    default:
        header('Location: index.php?tab=medicamentos');
        exit;
}
