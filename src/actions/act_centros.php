<?php
// src/actions/act_centros.php
// SICM | Action Handler: Ambulatorios y Red Asistencial
declare(strict_types=1);

switch ($accion) {
    case 'guardar_centro':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=centros');
            exit;
        }

        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $codigo = strtoupper(trim(inputStr($_POST, 'codigo_sicm')));
        $nombre = trim(inputStr($_POST, 'nombre'));
        $tipoId = (int) ($_POST['tipo_centro_id'] ?? 0);
        $medicoDirector = trim(inputStr($_POST, 'medico_director'));
        $horarioAtencion = trim(inputStr($_POST, 'horario_atencion'));
        $direccion = trim(inputStr($_POST, 'direccion'));
        $telefono = trim(inputStr($_POST, 'telefono_principal'));
        $recursos = isset($_POST['recursos']) && is_array($_POST['recursos'])
            ? array_values(array_unique(array_filter(array_map('intval', $_POST['recursos']), fn($r) => $r > 0)))
            : [];

        if (mb_strlen($codigo, 'UTF-8') < 3 || mb_strlen($nombre, 'UTF-8') < 4 || $tipoId <= 0 || mb_strlen($direccion, 'UTF-8') < 6) {
            establecerMensajeError('Verifique los campos requeridos: Código SICM, Nombre, Clasificación y Dirección.');
            header('Location: index.php?tab=centros');
            exit;
        }

        if (
            mb_strlen($codigo, 'UTF-8') > 30
            || mb_strlen($nombre, 'UTF-8') > 120
            || mb_strlen($medicoDirector, 'UTF-8') > 120
            || mb_strlen($horarioAtencion, 'UTF-8') > 100
            || mb_strlen($direccion, 'UTF-8') > 255
        ) {
            establecerMensajeError('Uno o más campos exceden la longitud máxima permitida (Código <= 30, Nombre/Director <= 120, Horario <= 100, Dirección <= 255).');
            header('Location: index.php?tab=centros');
            exit;
        }

        $stmtTipoC = $pdo->prepare("SELECT id FROM tipos_centro_salud WHERE id = :tid AND activo = 1");
        $stmtTipoC->execute([':tid' => $tipoId]);
        if (!$stmtTipoC->fetch()) {
            establecerMensajeError('La clasificación asistencial seleccionada no existe o se encuentra inactiva.');
            header('Location: index.php?tab=centros');
            exit;
        }

        if ($telefono !== '') {
            try {
                $telefono = normalizarNumeroTelefonico($telefono) ?? '';
            } catch (InvalidArgumentException $e) {
                establecerMensajeError($e->getMessage());
                header('Location: index.php?tab=centros' . ($id !== null ? '&editar_id=' . $id : ''));
                exit;
            }
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        if ($id === null) {
            // CREATE
            $sql = "INSERT INTO centros_salud (codigo_sicm, nombre, tipo_centro_id, medico_director, horario_atencion, direccion, telefono_principal, activo)
                    VALUES (:codigo, :nombre, :tipo_id, :director, :horario, :direccion, :telefono, 1)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':codigo' => $codigo,
                ':nombre' => $nombre,
                ':tipo_id' => $tipoId,
                ':director' => $medicoDirector !== '' ? $medicoDirector : null,
                ':horario' => $horarioAtencion !== '' ? $horarioAtencion : null,
                ':direccion' => $direccion,
                ':telefono' => $telefono !== '' ? $telefono : null
            ]);
            $nuevoId = (int) $pdo->lastInsertId();

            // Sincronizar Relación N:M
            if (!empty($recursos)) {
                $stmtRec = $pdo->prepare("INSERT INTO centro_recursos (centro_salud_id, recurso_id, operativo) VALUES (:c, :r, 1)");
                foreach ($recursos as $rId) {
                    $stmtRec->execute([':c' => $nuevoId, ':r' => $rId]);
                }
            }

            registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_CENTRO', 'centros_salud', $nuevoId, [
                'evento' => 'Registro de ambulatorio en la red municipal',
                'codigo_sicm' => $codigo,
                'nombre' => $nombre,
                'recursos_ids' => $recursos
            ]);

            $pdo->commit();
            establecerMensajeExito("Ambulatorio '{$nombre}' ({$codigo}) registrado exitosamente.");
            header('Location: index.php?tab=centros');
            exit;

        } else {
            // UPDATE con registro de cambios por campo
            $stmtPrev = $pdo->prepare("SELECT * FROM centros_salud WHERE id = :id");
            $stmtPrev->execute([':id' => $id]);
            $prev = $stmtPrev->fetch();

            if (!$prev) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                establecerMensajeError('El ambulatorio no existe.');
                header('Location: index.php?tab=centros');
                exit;
            }

            $stmtRecPrev = $pdo->prepare("SELECT recurso_id FROM centro_recursos WHERE centro_salud_id = :id");
            $stmtRecPrev->execute([':id' => $id]);
            $recursosPrevios = array_map('intval', $stmtRecPrev->fetchAll(PDO::FETCH_COLUMN));

            $sql = "UPDATE centros_salud 
                    SET codigo_sicm = :codigo, nombre = :nombre, tipo_centro_id = :tipo_id, 
                        medico_director = :director, horario_atencion = :horario,
                        direccion = :direccion, telefono_principal = :telefono
                    WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':codigo' => $codigo,
                ':nombre' => $nombre,
                ':tipo_id' => $tipoId,
                ':director' => $medicoDirector !== '' ? $medicoDirector : null,
                ':horario' => $horarioAtencion !== '' ? $horarioAtencion : null,
                ':direccion' => $direccion,
                ':telefono' => $telefono !== '' ? $telefono : null,
                ':id' => $id
            ]);

            // Syncing telefonos_centro_salud on telefono_principal change is handled automatically by trg_centros_salud_sync_telefono_update

            $pdo->prepare("DELETE FROM centro_recursos WHERE centro_salud_id = :id")->execute([':id' => $id]);
            if (!empty($recursos)) {
                $stmtRec = $pdo->prepare("INSERT INTO centro_recursos (centro_salud_id, recurso_id, operativo) VALUES (:c, :r, 1)");
                foreach ($recursos as $rId) {
                    $stmtRec->execute([':c' => $id, ':r' => $rId]);
                }
            }

            // Cálculo de Campos Alterados
            $antes = [
                'codigo_sicm' => $prev['codigo_sicm'],
                'nombre' => $prev['nombre'],
                'tipo_centro_id' => (int) $prev['tipo_centro_id'],
                'medico_director' => $prev['medico_director'],
                'horario' => $prev['horario_atencion'],
                'direccion' => $prev['direccion'],
                'telefono' => $prev['telefono_principal'],
                'recursos_ids' => $recursosPrevios
            ];
            $despues = [
                'codigo_sicm' => $codigo,
                'nombre' => $nombre,
                'tipo_centro_id' => $tipoId,
                'medico_director' => $medicoDirector !== '' ? $medicoDirector : null,
                'horario' => $horarioAtencion !== '' ? $horarioAtencion : null,
                'direccion' => $direccion,
                'telefono' => $telefono !== '' ? $telefono : null,
                'recursos_ids' => $recursos
            ];

            $delta = [];
            foreach ($despues as $k => $v) {
                if ($antes[$k] != $v) {
                    $delta[$k] = ['antes' => $antes[$k], 'despues' => $v];
                }
            }

            registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_CENTRO', 'centros_salud', $id, [
                'evento' => 'Actualización de ficha operativa de ambulatorio',
                'nombre' => $nombre,
                'codigo_sicm' => $codigo,
                'campos_alterados' => array_keys($delta),
                'delta' => $delta
            ]);

            $pdo->commit();
            establecerMensajeExito("Ambulatorio '{$nombre}' ({$codigo}) actualizado.");
            header('Location: index.php?tab=centros');
            exit;
        }

    case 'cambiar_estado_centro':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=centros');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $nuevoEstado = isset($_POST['estado']) ? (int) $_POST['estado'] : null;

        if (!$id || ($nuevoEstado !== 0 && $nuevoEstado !== 1)) {
            establecerMensajeError('Solicitud inválida.');
            header('Location: index.php?tab=centros');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }
        $stmt = $pdo->prepare("SELECT codigo_sicm, nombre FROM centros_salud WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $centro = $stmt->fetch();

        if (!$centro) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('Ambulatorio no encontrado.');
            header('Location: index.php?tab=centros');
            exit;
        }

        $pdo->prepare("UPDATE centros_salud SET activo = :st WHERE id = :id")->execute([':st' => $nuevoEstado, ':id' => $id]);

        $accionLog = ($nuevoEstado === 1) ? 'REACTIVAR_CENTRO' : 'DESACTIVAR_CENTRO';
        registrarAuditoria($pdo, $usuarioSesionId, $accionLog, 'centros_salud', $id, [
            'evento' => ($nuevoEstado === 1) ? 'Reactivación en red' : 'Desactivación en catálogo',
            'codigo_sicm' => $centro['codigo_sicm'],
            'nombre' => $centro['nombre']
        ]);

        $pdo->commit();
        $msg = ($nuevoEstado === 1)
            ? "Ambulatorio '{$centro['nombre']}' reactivado exitosamente."
            : "Ambulatorio '{$centro['nombre']}' desactivado en el catálogo.";
        establecerMensajeExito($msg);
        header('Location: index.php?tab=centros');
        exit;

    default:
        header('Location: index.php?tab=centros');
        exit;
}
