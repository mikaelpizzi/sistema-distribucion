<?php
// src/actions/act_maestras.php
// SICM | Action Handler: Catálogos Maestros, Matriz RBAC, Formas y Patologías
declare(strict_types=1);

if (!defined('SICM_CONTROLADOR')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

// Enforce VARCHAR column max lengths to avoid PDO "Data too long" exceptions
$validarLongitudes = static function (array $reglas, string $redirectUrl): void {
    foreach ($reglas as [$etiqueta, $valor, $max]) {
        if ($valor !== null && mb_strlen((string)$valor, 'UTF-8') > $max) {
            establecerMensajeError("El campo '{$etiqueta}' excede el máximo de {$max} caracteres permitidos.");
            header("Location: {$redirectUrl}");
            exit;
        }
    }
};

switch ($accion) {
    case 'crear_tipo_centro':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-tipos-centro');
            exit;
        }

        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));
        $desc = trim(inputStr($_POST, 'descripcion'));

        if (mb_strlen($codigo, 'UTF-8') < 2 || mb_strlen($nombre, 'UTF-8') < 3) {
            establecerMensajeError('Código (mínimo 2 caracteres) y Denominación son obligatorios.');
            header('Location: index.php?tab=maestras#sec-tipos-centro');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 30], ['Denominación', $nombre, 80], ['Descripción', $desc, 255]], 'index.php?tab=maestras#sec-tipos-centro');

        $stmt = $pdo->prepare("INSERT INTO tipos_centro_salud (codigo, nombre, descripcion) VALUES (:c, :n, :d)");
        $stmt->execute([':c' => $codigo, ':n' => $nombre, ':d' => $desc !== '' ? $desc : null]);
        $nuevoId = (int) $pdo->lastInsertId();

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_TIPO_CENTRO', 'tipos_centro_salud', $nuevoId, [
            'evento' => 'Nueva clasificación asistencial parametrizada en 3FN',
            'codigo' => $codigo,
            'nombre' => $nombre
        ]);

        establecerMensajeExito("Clasificación '{$nombre}' registrada en catálogo maestro.");
        header('Location: index.php?tab=maestras#sec-tipos-centro');
        exit;

    case 'editar_tipo_centro':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-tipos-centro');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));
        $desc = trim(inputStr($_POST, 'descripcion'));

        if (!$id || mb_strlen($codigo, 'UTF-8') < 2 || mb_strlen($nombre, 'UTF-8') < 3) {
            establecerMensajeError('Código (mínimo 2) y Denominación (mínimo 3) son obligatorios.');
            header('Location: index.php?tab=maestras#sec-tipos-centro');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 30], ['Denominación', $nombre, 80], ['Descripción', $desc, 255]], 'index.php?tab=maestras#sec-tipos-centro');

        $stmtCheck = $pdo->prepare("SELECT id FROM tipos_centro_salud WHERE codigo = :c AND id != :id");
        $stmtCheck->execute([':c' => $codigo, ':id' => $id]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("El código '{$codigo}' ya está en uso por otro tipo de centro.");
            header('Location: index.php?tab=maestras#sec-tipos-centro');
            exit;
        }

        $stmtPrev = $pdo->prepare("SELECT codigo, nombre, descripcion FROM tipos_centro_salud WHERE id = :id");
        $stmtPrev->execute([':id' => $id]);
        $prevData = $stmtPrev->fetch(PDO::FETCH_ASSOC);
        if (!$prevData) {
            establecerMensajeError('Tipo de centro asistencial no encontrado.');
            header('Location: index.php?tab=maestras#sec-tipos-centro');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtUpd = $pdo->prepare("UPDATE tipos_centro_salud SET codigo = :c, nombre = :n, descripcion = :d WHERE id = :id");
        $stmtUpd->execute([
            ':c' => $codigo,
            ':n' => $nombre,
            ':d' => $desc !== '' ? $desc : null,
            ':id' => $id
        ]);

        registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_TIPO_CENTRO', 'tipos_centro_salud', $id, [
            'evento' => 'Modificación de especificaciones de tipo de centro asistencial',
            'anterior' => $prevData,
            'nuevo' => ['codigo' => $codigo, 'nombre' => $nombre, 'descripcion' => $desc]
        ]);

        $pdo->commit();
        establecerMensajeExito("Tipo de centro '{$nombre}' actualizado con éxito.");
        header('Location: index.php?tab=maestras#sec-tipos-centro');
        exit;

    case 'toggle_tipo_centro':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-tipos-centro');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $st = isset($_POST['estado']) ? (int) $_POST['estado'] : null;

        if (!$id || ($st !== 0 && $st !== 1)) {
            establecerMensajeError('Parámetros inválidos.');
            header('Location: index.php?tab=maestras#sec-tipos-centro');
            exit;
        }

        $stmtT = $pdo->prepare("SELECT nombre, codigo FROM tipos_centro_salud WHERE id = :id");
        $stmtT->execute([':id' => $id]);
        $tipoInfo = $stmtT->fetch(PDO::FETCH_ASSOC);
        if (!$tipoInfo) {
            establecerMensajeError('Tipo de centro asistencial no encontrado.');
            header('Location: index.php?tab=maestras#sec-tipos-centro');
            exit;
        }
        $tipoNombre = $tipoInfo['nombre'];
        $tipoCodigo = $tipoInfo['codigo'];

        $pdo->prepare("UPDATE tipos_centro_salud SET activo = :st WHERE id = :id")->execute([':st' => $st, ':id' => $id]);
        registrarAuditoria($pdo, $usuarioSesionId, 'CONMUTAR_TIPO_CENTRO', 'tipos_centro_salud', $id, [
            'evento' => 'Conmutación de vigencia de clasificación asistencial',
            'nombre' => $tipoNombre,
            'codigo' => $tipoCodigo,
            'nuevo_estado' => $st
        ]);

        establecerMensajeExito("Vigencia de clasificación '{$tipoNombre}' actualizada.");
        header('Location: index.php?tab=maestras#sec-tipos-centro');
        exit;

    case 'crear_recurso':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-equipamiento');
            exit;
        }

        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));
        $desc = trim(inputStr($_POST, 'descripcion'));

        if (mb_strlen($codigo, 'UTF-8') < 2 || mb_strlen($nombre, 'UTF-8') < 3) {
            establecerMensajeError('Código y Nombre del recurso son obligatorios.');
            header('Location: index.php?tab=maestras#sec-equipamiento');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 30], ['Nombre', $nombre, 80], ['Descripción', $desc, 255]], 'index.php?tab=maestras#sec-equipamiento');

        $stmt = $pdo->prepare("INSERT INTO recursos_operativos (codigo, nombre, descripcion, activo) VALUES (:c, :n, :d, 1)");
        $stmt->execute([':c' => $codigo, ':n' => $nombre, ':d' => $desc !== '' ? $desc : null]);
        $nuevoId = (int) $pdo->lastInsertId();

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_RECURSO', 'recursos_operativos', $nuevoId, [
            'evento' => 'Nueva capacidad/equipamiento añadido a catálogo N:M',
            'codigo' => $codigo,
            'nombre' => $nombre
        ]);

        establecerMensajeExito("Equipamiento '{$nombre}' añadido al catálogo.");
        header('Location: index.php?tab=maestras#sec-equipamiento');
        exit;

    case 'editar_recurso':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-equipamiento');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));
        $desc = trim(inputStr($_POST, 'descripcion'));

        if (!$id || mb_strlen($codigo, 'UTF-8') < 2 || mb_strlen($nombre, 'UTF-8') < 3) {
            establecerMensajeError('Código y Nombre del recurso son obligatorios.');
            header('Location: index.php?tab=maestras#sec-equipamiento');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 30], ['Nombre', $nombre, 80], ['Descripción', $desc, 255]], 'index.php?tab=maestras#sec-equipamiento');

        $stmtCheck = $pdo->prepare("SELECT id FROM recursos_operativos WHERE codigo = :c AND id != :id");
        $stmtCheck->execute([':c' => $codigo, ':id' => $id]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("El código '{$codigo}' ya está en uso por otro equipamiento/recurso.");
            header('Location: index.php?tab=maestras#sec-equipamiento');
            exit;
        }

        $stmtPrev = $pdo->prepare("SELECT codigo, nombre, descripcion FROM recursos_operativos WHERE id = :id");
        $stmtPrev->execute([':id' => $id]);
        $prevData = $stmtPrev->fetch(PDO::FETCH_ASSOC);
        if (!$prevData) {
            establecerMensajeError('Recurso operativo no encontrado.');
            header('Location: index.php?tab=maestras#sec-equipamiento');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtUpd = $pdo->prepare("UPDATE recursos_operativos SET codigo = :c, nombre = :n, descripcion = :d WHERE id = :id");
        $stmtUpd->execute([
            ':c' => $codigo,
            ':n' => $nombre,
            ':d' => $desc !== '' ? $desc : null,
            ':id' => $id
        ]);

        registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_RECURSO', 'recursos_operativos', $id, [
            'evento' => 'Modificación de capacidad/equipamiento en catálogo operativo',
            'anterior' => $prevData,
            'nuevo' => ['codigo' => $codigo, 'nombre' => $nombre, 'descripcion' => $desc]
        ]);

        $pdo->commit();
        establecerMensajeExito("Equipamiento '{$nombre}' actualizado con éxito.");
        header('Location: index.php?tab=maestras#sec-equipamiento');
        exit;

    case 'toggle_recurso':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-equipamiento');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $st = isset($_POST['estado']) ? (int) $_POST['estado'] : null;

        if (!$id || ($st !== 0 && $st !== 1)) {
            establecerMensajeError('Parámetros inválidos.');
            header('Location: index.php?tab=maestras#sec-equipamiento');
            exit;
        }

        $stmtR = $pdo->prepare("SELECT nombre, codigo FROM recursos_operativos WHERE id = :id");
        $stmtR->execute([':id' => $id]);
        $recInfo = $stmtR->fetch(PDO::FETCH_ASSOC);
        if (!$recInfo) {
            establecerMensajeError('Recurso operativo no encontrado.');
            header('Location: index.php?tab=maestras#sec-equipamiento');
            exit;
        }
        $recNombre = $recInfo['nombre'];
        $recCodigo = $recInfo['codigo'];

        $pdo->prepare("UPDATE recursos_operativos SET activo = :st WHERE id = :id")->execute([':st' => $st, ':id' => $id]);
        registrarAuditoria($pdo, $usuarioSesionId, 'CONMUTAR_RECURSO', 'recursos_operativos', $id, [
            'evento' => 'Conmutación de disponibilidad de recurso',
            'nombre' => $recNombre,
            'codigo' => $recCodigo,
            'nuevo_estado' => $st
        ]);

        establecerMensajeExito('Disponibilidad de equipamiento actualizada.');
        header('Location: index.php?tab=maestras#sec-equipamiento');
        exit;

    case 'crear_rol':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        $rawNombre = trim(inputStr($_POST, 'nombre'));
        $descripcion = trim(inputStr($_POST, 'descripcion'));

        // Normalización automática: si el nombre no inicia con rol_, convertir a slug con prefijo rol_
        $slug = mb_strtolower($rawNombre, 'UTF-8');
        $mapAcentos = [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ä' => 'a', 'ë' => 'e', 'ï' => 'i', 'ö' => 'o', 'ü' => 'u',
            'ñ' => 'n'
        ];
        $slug = strtr($slug, $mapAcentos);
        $slug = preg_replace('/[^a-z0-9]+/', '_', $slug);
        $slug = trim($slug, '_');

        if (str_starts_with($slug, 'rol_')) {
            $nombreRol = $slug;
        } else {
            $nombreRol = 'rol_' . $slug;
        }
        $validarLongitudes([['Nombre del rol', $nombreRol, 50], ['Descripción', $descripcion, 255]], 'index.php?tab=maestras#sec-roles');

        if (strlen($nombreRol) <= 4 || mb_strlen($descripcion, 'UTF-8') < 3) {
            establecerMensajeError('Nombre del rol y Descripción institucional son obligatorios.');
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        // Validar unicidad en la base de datos
        $stmtCheck = $pdo->prepare("SELECT id FROM roles WHERE nombre = :n");
        $stmtCheck->execute([':n' => $nombreRol]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("El rol '{$nombreRol}' ya se encuentra registrado en el sistema.");
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        $permisosSeleccionados = $_POST['permisos'] ?? [];
        if (!is_array($permisosSeleccionados)) {
            $permisosSeleccionados = [];
        }
        $permisosSeleccionadosInt = array_unique(array_filter(array_map('intval', $permisosSeleccionados), fn($p) => $p > 0));

        // Prevención de escalada de privilegios en RBAC: un usuario no-admin no puede asignar permisos que no posee
        if (!$esAdmin) {
            $stmtMisPerms = $pdo->prepare("SELECT permiso_id FROM rol_permisos WHERE rol_id = :rid");
            $stmtMisPerms->execute([':rid' => (int) $usuario['rol_id']]);
            $misPermisosIds = array_map('intval', $stmtMisPerms->fetchAll(PDO::FETCH_COLUMN));

            $permisosNoAutorizados = array_diff($permisosSeleccionadosInt, $misPermisosIds);
            if (!empty($permisosNoAutorizados)) {
                $inPh = implode(',', array_fill(0, count($permisosNoAutorizados), '?'));
                $stmtCodigos = $pdo->prepare("SELECT codigo FROM permisos WHERE id IN ($inPh)");
                $stmtCodigos->execute(array_values($permisosNoAutorizados));
                $codigosNoAutorizados = $stmtCodigos->fetchAll(PDO::FETCH_COLUMN);

                registrarAuditoria($pdo, $usuarioSesionId, 'INTENTO_ESCALADA_PRIVILEGIOS', 'roles', null, [
                    'evento' => 'Intento de delegar permisos no asignados al propio operador durante creación de rol',
                    'nombre_rol' => $nombreRol,
                    'permisos_no_autorizados' => $codigosNoAutorizados,
                    'permisos_ids' => array_values($permisosNoAutorizados)
                ]);

                establecerMensajeError('Operación denegada: No tiene autorización para delegar permisos que no posee en su propio perfil.');
                header('Location: index.php?tab=maestras#sec-roles');
                exit;
            }
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }
        $stmtInsRol = $pdo->prepare("INSERT INTO roles (nombre, es_personalizado, descripcion) VALUES (:n, 1, :d)");
        $stmtInsRol->execute([':n' => $nombreRol, ':d' => $descripcion]);
        $nuevoRolId = (int) $pdo->lastInsertId();

        $totalAsignados = 0;
        if (!empty($permisosSeleccionadosInt)) {
            $stmtInsPerm = $pdo->prepare("INSERT INTO rol_permisos (rol_id, permiso_id) VALUES (:r, :p)");
            foreach ($permisosSeleccionadosInt as $pId) {
                $stmtInsPerm->execute([':r' => $nuevoRolId, ':p' => $pId]);
                $totalAsignados++;
            }
        }
        $pdo->commit();

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_ROL_RBAC', 'roles', $nuevoRolId, [
            'evento' => 'Creación de nuevo rol institucional parametrizable en 3FN',
            'nombre' => $nombreRol,
            'descripcion' => $descripcion,
            'total_permisos_asignados' => $totalAsignados
        ]);

        establecerMensajeExito("Rol '{$nombreRol}' registrado exitosamente con {$totalAsignados} permiso(s) asignado(s).");
        header('Location: index.php?tab=maestras#sec-roles');
        exit;

    case 'actualizar_rol_permisos':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        $rolId = filter_input(INPUT_POST, 'rol_id', FILTER_VALIDATE_INT);
        $descripcion = trim(inputStr($_POST, 'descripcion'));

        if (!$rolId || mb_strlen($descripcion, 'UTF-8') < 3) {
            establecerMensajeError('Identificador de rol y Descripción institucional son requeridos.');
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }
        $validarLongitudes([['Descripción', $descripcion, 255]], 'index.php?tab=maestras#sec-roles');

        $stmtR = $pdo->prepare("SELECT id, nombre, es_personalizado, descripcion FROM roles WHERE id = :id");
        $stmtR->execute([':id' => $rolId]);
        $rol = $stmtR->fetch();

        if (!$rol) {
            establecerMensajeError('El rol solicitado no existe.');
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        $permisosSeleccionados = $_POST['permisos'] ?? [];
        if (!is_array($permisosSeleccionados)) {
            $permisosSeleccionados = [];
        }
        $permisosSeleccionadosInt = array_unique(array_filter(array_map('intval', $permisosSeleccionados), fn($p) => $p > 0));

        // Blindaje estricto: un usuario no-admin no puede modificar el rol_admin (id=1)
        if (!$esAdmin && (int) $rolId === 1) {
            registrarAuditoria($pdo, $usuarioSesionId, 'INTENTO_ESCALADA_PRIVILEGIOS', 'roles', 1, [
                'evento' => 'Intento de modificar la matriz de permisos del Administrador Central por un usuario no-admin',
                'rol_objetivo' => 1
            ]);
            establecerMensajeError('Operación rechazada: Solo el Administrador Central puede modificar los privilegios del rol principal.');
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        // Prevención de escalada de privilegios en RBAC al actualizar roles
        if (!$esAdmin) {
            $stmtMisPerms = $pdo->prepare("SELECT permiso_id FROM rol_permisos WHERE rol_id = :rid");
            $stmtMisPerms->execute([':rid' => (int) $usuario['rol_id']]);
            $misPermisosIds = array_map('intval', $stmtMisPerms->fetchAll(PDO::FETCH_COLUMN));

            $permisosNoAutorizados = array_diff($permisosSeleccionadosInt, $misPermisosIds);
            if (!empty($permisosNoAutorizados)) {
                $inPh = implode(',', array_fill(0, count($permisosNoAutorizados), '?'));
                $stmtCodigos = $pdo->prepare("SELECT codigo FROM permisos WHERE id IN ($inPh)");
                $stmtCodigos->execute(array_values($permisosNoAutorizados));
                $codigosNoAutorizados = $stmtCodigos->fetchAll(PDO::FETCH_COLUMN);

                registrarAuditoria($pdo, $usuarioSesionId, 'INTENTO_ESCALADA_PRIVILEGIOS', 'roles', $rolId, [
                    'evento' => 'Intento de delegar permisos no asignados al propio operador durante actualización de rol',
                    'rol_id' => $rolId,
                    'nombre_rol' => $rol['nombre'],
                    'permisos_no_autorizados' => $codigosNoAutorizados,
                    'permisos_ids' => array_values($permisosNoAutorizados)
                ]);

                establecerMensajeError('Operación denegada: No tiene autorización para delegar permisos que no posee en su propio perfil.');
                header('Location: index.php?tab=maestras#sec-roles');
                exit;
            }

            // Preservar los permisos previos del rol que el usuario no-admin no posee (estaban deshabilitados en UI)
            $stmtRolePerms = $pdo->prepare("SELECT permiso_id FROM rol_permisos WHERE rol_id = :id");
            $stmtRolePerms->execute([':id' => $rolId]);
            $permisosActualesRol = array_map('intval', $stmtRolePerms->fetchAll(PDO::FETCH_COLUMN));
            $permisosInmodificables = array_diff($permisosActualesRol, $misPermisosIds);
            $permisosSeleccionadosInt = array_unique(array_merge($permisosSeleccionadosInt, $permisosInmodificables));
        }

        // Blindaje de seguridad para rol_admin (id=1): nunca debe quedar sin permisos de administración
        if ((int) $rolId === 1 && empty($permisosSeleccionadosInt)) {
            $todosPermisos = $pdo->query("SELECT id FROM permisos")->fetchAll(PDO::FETCH_COLUMN);
            $permisosSeleccionadosInt = array_map('intval', $todosPermisos);
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }
        // Actualizar descripción
        $stmtUpd = $pdo->prepare("UPDATE roles SET descripcion = :d WHERE id = :id");
        $stmtUpd->execute([':d' => $descripcion, ':id' => $rolId]);

        // Reemplazar asignación atómica de permisos
        $stmtDel = $pdo->prepare("DELETE FROM rol_permisos WHERE rol_id = :id");
        $stmtDel->execute([':id' => $rolId]);

        $totalAsignados = 0;
        if (!empty($permisosSeleccionadosInt)) {
            $stmtIns = $pdo->prepare("INSERT INTO rol_permisos (rol_id, permiso_id) VALUES (:r, :p)");
            foreach ($permisosSeleccionadosInt as $pId) {
                $stmtIns->execute([':r' => $rolId, ':p' => $pId]);
                $totalAsignados++;
            }
        }
        $pdo->commit();

        // Si el usuario activo pertenece a este rol, refrescar de inmediato sus permisos en sesión
        if ((int) $usuario['rol_id'] === (int) $rolId) {
            $_SESSION['usuario_permisos'] = cargarPermisosRol($pdo, (int) $rolId);
        }

        registrarAuditoria($pdo, $usuarioSesionId, 'ACTUALIZAR_ROL_PERMISOS', 'roles', $rolId, [
            'evento' => 'Actualización de matriz RBAC y alcance funcional de rol',
            'nombre' => $rol['nombre'],
            'descripcion' => $descripcion,
            'total_permisos_asignados' => $totalAsignados
        ]);

        establecerMensajeExito("Matriz de permisos de '{$rol['nombre']}' sincronizada exitosamente ({$totalAsignados} permisos asignados).");
        header('Location: index.php?tab=maestras#sec-roles');
        exit;

    case 'eliminar_rol':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        $rolId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if (!$rolId) {
            establecerMensajeError('Identificador de rol no válido.');
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        $stmtR = $pdo->prepare("SELECT id, nombre, es_personalizado FROM roles WHERE id = :id");
        $stmtR->execute([':id' => $rolId]);
        $rol = $stmtR->fetch();

        if (!$rol) {
            establecerMensajeError('El rol solicitado no existe.');
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        if ((int) $rol['es_personalizado'] !== 1) {
            establecerMensajeError("Los roles base del sistema ('{$rol['nombre']}') forman parte del núcleo y no pueden ser eliminados.");
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        // Validar que no tenga usuarios asignados
        $stmtU = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE rol_id = :id");
        $stmtU->execute([':id' => $rolId]);
        $numUsuarios = (int) $stmtU->fetchColumn();

        if ($numUsuarios > 0) {
            establecerMensajeError("No se puede eliminar el rol '{$rol['nombre']}' porque tiene {$numUsuarios} operador(es) asignado(s). Reasigne primero a los funcionarios.");
            header('Location: index.php?tab=maestras#sec-roles');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }
        $pdo->prepare("DELETE FROM rol_permisos WHERE rol_id = :id")->execute([':id' => $rolId]);
        $pdo->prepare("DELETE FROM roles WHERE id = :id")->execute([':id' => $rolId]);
        $pdo->commit();

        registrarAuditoria($pdo, $usuarioSesionId, 'ELIMINAR_ROL_RBAC', 'roles', $rolId, [
            'evento' => 'Eliminación definitiva de rol personalizado sin operadores activos',
            'nombre' => $rol['nombre']
        ]);

        establecerMensajeExito("Rol personalizado '{$rol['nombre']}' eliminado exitosamente.");
        header('Location: index.php?tab=maestras#sec-roles');
        exit;

    case 'crear_patologia':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $codigo = strtoupper(trim(inputStr($_POST, 'codigo_cie10')));
        $codigo = preg_replace('/[^A-Z0-9\.\-]/', '', $codigo);
        if ($codigo === '') {
            $codigo = null;
        }

        $nombre = trim(inputStr($_POST, 'nombre'));
        $clasificacionId = filter_input(INPUT_POST, 'clasificacion_id', FILTER_VALIDATE_INT) ?: null;
        $descripcion = trim(inputStr($_POST, 'descripcion'));

        if ($clasificacionId) {
            $stmtClas = $pdo->prepare("SELECT es_recurrente_mensual FROM clasificaciones_patologia WHERE id = :id AND activo = 1");
            $stmtClas->execute([':id' => $clasificacionId]);
            $rowClas = $stmtClas->fetch(PDO::FETCH_ASSOC);
            if (!$rowClas) {
                establecerMensajeError('La clasificación de patología seleccionada no existe o se encuentra inactiva.');
                header('Location: index.php?tab=maestras#sec-patologias');
                exit;
            }
            $cronica = (int) $rowClas['es_recurrente_mensual'];
        } else {
            $cronica = !empty($_POST['cronica']) ? 1 : 0;
        }

        if (mb_strlen($nombre, 'UTF-8') < 3) {
            establecerMensajeError('El diagnóstico/nombre de la patología es obligatorio (mínimo 3 caracteres).');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }
        $validarLongitudes([['Código CIE-10', $codigo, 10], ['Nombre', $nombre, 120], ['Descripción', $descripcion, 255]], 'index.php?tab=maestras#sec-patologias');

        // Enforce uniqueness constraints upfront to guarantee clinical data consistency before transaction
        if ($codigo !== null) {
            $stmtCheckC = $pdo->prepare("SELECT id FROM patologias WHERE codigo_cie10 = :c");
            $stmtCheckC->execute([':c' => $codigo]);
            if ($stmtCheckC->fetch()) {
                establecerMensajeError("El código CIE-10 '{$codigo}' ya está asignado a otra patología.");
                header('Location: index.php?tab=maestras#sec-patologias');
                exit;
            }
        }

        $stmtCheckN = $pdo->prepare("SELECT id FROM patologias WHERE nombre = :n");
        $stmtCheckN->execute([':n' => $nombre]);
        if ($stmtCheckN->fetch()) {
            establecerMensajeError("La patología '{$nombre}' ya existe en el catálogo.");
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo)
            VALUES (:codigo, :nombre, :clas_id, :cronica, :descripcion, 1)
        ");
        $stmtIns->execute([
            ':codigo' => $codigo,
            ':nombre' => $nombre,
            ':clas_id' => $clasificacionId,
            ':cronica' => $cronica,
            ':descripcion' => $descripcion !== '' ? $descripcion : null
        ]);
        $nuevoId = (int) $pdo->lastInsertId();

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_PATOLOGIA', 'patologias', $nuevoId, [
            'evento' => 'Registro de patología diagnóstica en catálogo CIE-10',
            'codigo_cie10' => $codigo,
            'nombre' => $nombre,
            'clasificacion_id' => $clasificacionId,
            'cronica' => $cronica,
            'descripcion' => $descripcion !== '' ? $descripcion : null
        ]);

        $pdo->commit();
        establecerMensajeExito("Patología CIE-10 '{$nombre}' registrada satisfactoriamente.");
        header('Location: index.php?tab=maestras#sec-patologias');
        exit;

    case 'editar_patologia':
    case 'guardar_patologia':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $codigo = strtoupper(trim(inputStr($_POST, 'codigo_cie10')));
        $codigo = preg_replace('/[^A-Z0-9\.\-]/', '', $codigo);
        if ($codigo === '') {
            $codigo = null;
        }

        $nombre = trim(inputStr($_POST, 'nombre'));
        $clasificacionId = filter_input(INPUT_POST, 'clasificacion_id', FILTER_VALIDATE_INT) ?: null;
        $descripcion = trim(inputStr($_POST, 'descripcion'));

        if (!$id || mb_strlen($nombre, 'UTF-8') < 3) {
            establecerMensajeError('Identificador y nombre de patología (mínimo 3 caracteres) son obligatorios.');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }
        $validarLongitudes([['Código CIE-10', $codigo, 10], ['Nombre', $nombre, 120], ['Descripción', $descripcion, 255]], 'index.php?tab=maestras#sec-patologias');

        if ($codigo !== null) {
            $stmtCheckC = $pdo->prepare("SELECT id FROM patologias WHERE codigo_cie10 = :c AND id != :id");
            $stmtCheckC->execute([':c' => $codigo, ':id' => $id]);
            if ($stmtCheckC->fetch()) {
                establecerMensajeError("El código CIE-10 '{$codigo}' ya está asignado a otra patología.");
                header('Location: index.php?tab=maestras#sec-patologias');
                exit;
            }
        }

        $stmtCheckN = $pdo->prepare("SELECT id FROM patologias WHERE nombre = :n AND id != :id");
        $stmtCheckN->execute([':n' => $nombre, ':id' => $id]);
        if ($stmtCheckN->fetch()) {
            establecerMensajeError("El diagnóstico '{$nombre}' ya está registrado con otro identificador.");
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $stmtPrev = $pdo->prepare("SELECT id, codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo FROM patologias WHERE id = :id");
        $stmtPrev->execute([':id' => $id]);
        $prevData = $stmtPrev->fetch(PDO::FETCH_ASSOC);

        if (!$prevData) {
            establecerMensajeError('Patología no encontrada para editar.');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        if ($clasificacionId) {
            $stmtClas = $pdo->prepare("SELECT es_recurrente_mensual FROM clasificaciones_patologia WHERE id = :id AND activo = 1");
            $stmtClas->execute([':id' => $clasificacionId]);
            $rowClas = $stmtClas->fetch(PDO::FETCH_ASSOC);
            if (!$rowClas) {
                establecerMensajeError('La clasificación de patología seleccionada no existe o se encuentra inactiva.');
                header('Location: index.php?tab=maestras#sec-patologias');
                exit;
            }
            $cronica = (int) $rowClas['es_recurrente_mensual'];
        } else {
            $cronica = !empty($_POST['cronica']) ? 1 : 0;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtUpd = $pdo->prepare("
            UPDATE patologias
            SET codigo_cie10 = :codigo, nombre = :nombre, clasificacion_id = :clas_id, cronica = :cronica, descripcion = :descripcion
            WHERE id = :id
        ");
        $stmtUpd->execute([
            ':codigo' => $codigo,
            ':nombre' => $nombre,
            ':clas_id' => $clasificacionId,
            ':cronica' => $cronica,
            ':descripcion' => $descripcion !== '' ? $descripcion : null,
            ':id' => $id
        ]);

        registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_PATOLOGIA', 'patologias', $id, [
            'evento' => 'Modificación de parámetros clínicos de patología CIE-10',
            'anterior' => $prevData,
            'nuevo' => [
                'codigo_cie10' => $codigo,
                'nombre' => $nombre,
                'clasificacion_id' => $clasificacionId,
                'cronica' => $cronica,
                'descripcion' => $descripcion !== '' ? $descripcion : null
            ]
        ]);

        $pdo->commit();
        establecerMensajeExito("Patología '{$nombre}' actualizada satisfactoriamente.");
        header('Location: index.php?tab=maestras#sec-patologias');
        exit;

    case 'cambiar_estado_patologia':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if (!$id) {
            establecerMensajeError('Identificador de patología inválido.');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmt = $pdo->prepare("SELECT id, codigo_cie10, nombre, activo FROM patologias WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $pat = $stmt->fetch();

        if (!$pat) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            establecerMensajeError('Patología no encontrada.');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $nuevoEstado = ((int) $pat['activo'] === 1) ? 0 : 1;
        $stmtUpd = $pdo->prepare("UPDATE patologias SET activo = :activo WHERE id = :id");
        $stmtUpd->execute([':activo' => $nuevoEstado, ':id' => $id]);

        $accionLog = ($nuevoEstado === 1) ? 'REACTIVAR_PATOLOGIA' : 'DESACTIVAR_PATOLOGIA';
        registrarAuditoria($pdo, $usuarioSesionId, $accionLog, 'patologias', $id, [
            'evento' => ($nuevoEstado === 1) ? 'Reactivación de patología en catálogo clínico' : 'Desactivación lógica de patología',
            'codigo_cie10' => $pat['codigo_cie10'],
            'nombre' => $pat['nombre'],
            'nuevo_estado' => $nuevoEstado
        ]);

        $pdo->commit();
        $msg = ($nuevoEstado === 1)
            ? "Patología '{$pat['nombre']}' reactivada exitosamente."
            : "Patología '{$pat['nombre']}' desactivada del catálogo clínico.";
        establecerMensajeExito($msg);
        header('Location: index.php?tab=maestras#sec-patologias');
        exit;

    case 'crear_forma_farmaceutica':
    case 'guardar_forma':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-formas');
            exit;
        }

        $nombre = trim(inputStr($_POST, 'nombre'));
        if (mb_strlen($nombre, 'UTF-8') < 2) {
            establecerMensajeError('La denominación de la forma farmacéutica es obligatoria (mínimo 2 caracteres).');
            header('Location: index.php?tab=maestras#sec-formas');
            exit;
        }
        $validarLongitudes([['Forma farmacéutica', $nombre, 60]], 'index.php?tab=maestras#sec-formas');

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtIns = $pdo->prepare("INSERT INTO formas_farmaceuticas (nombre) VALUES (:nombre)");
        $stmtIns->execute([':nombre' => $nombre]);
        $nuevoId = (int) $pdo->lastInsertId();

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_FORMA_FARMACEUTICA', 'formas_farmaceuticas', $nuevoId, [
            'evento' => 'Alta de presentación farmacéutica en catálogo',
            'nombre' => $nombre
        ]);

        $pdo->commit();
        establecerMensajeExito("Forma farmacéutica '{$nombre}' incorporada exitosamente.");
        header('Location: index.php?tab=maestras#sec-formas');
        exit;

    case 'editar_forma_farmaceutica':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-formas');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $nombre = trim(inputStr($_POST, 'nombre'));

        if (!$id || mb_strlen($nombre, 'UTF-8') < 2) {
            establecerMensajeError('La denominación de la forma farmacéutica es obligatoria (mínimo 2 caracteres).');
            header('Location: index.php?tab=maestras#sec-formas');
            exit;
        }
        $validarLongitudes([['Forma farmacéutica', $nombre, 60]], 'index.php?tab=maestras#sec-formas');

        $stmtOld = $pdo->prepare("SELECT id, nombre FROM formas_farmaceuticas WHERE id = :id");
        $stmtOld->execute([':id' => $id]);
        $antiguo = $stmtOld->fetch();
        if (!$antiguo) {
            establecerMensajeError('Forma farmacéutica no encontrada.');
            header('Location: index.php?tab=maestras#sec-formas');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtUpd = $pdo->prepare("UPDATE formas_farmaceuticas SET nombre = :nombre WHERE id = :id");
        $stmtUpd->execute([':nombre' => $nombre, ':id' => $id]);

        registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_FORMA_FARMACEUTICA', 'formas_farmaceuticas', $id, [
            'evento' => 'Modificación de presentación farmacéutica',
            'delta' => ['nombre' => ['antes' => $antiguo['nombre'], 'despues' => $nombre]]
        ]);

        $pdo->commit();
        establecerMensajeExito("Forma farmacéutica '{$nombre}' actualizada correctamente.");
        header('Location: index.php?tab=maestras#sec-formas');
        exit;

    // =========================================================================
    // 3. TIPOS DE DOCUMENTO DE IDENTIDAD (CATÁLOGO MAESTRO)
    // =========================================================================
    case 'crear_tipo_documento':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }

        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));

        if (mb_strlen($codigo, 'UTF-8') < 1 || mb_strlen($codigo, 'UTF-8') > 10 || mb_strlen($nombre, 'UTF-8') < 2) {
            establecerMensajeError('Código (1-10 caracteres) y Nombre (mínimo 2 caracteres) son obligatorios.');
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 10], ['Nombre', $nombre, 40]], 'index.php?tab=maestras#sec-documentos');

        // Validar duplicidad
        $stmtCheck = $pdo->prepare("SELECT id FROM tipos_documento WHERE codigo = :c");
        $stmtCheck->execute([':c' => $codigo]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("El código de documento '{$codigo}' ya se encuentra registrado.");
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtIns = $pdo->prepare("INSERT INTO tipos_documento (codigo, nombre, activo) VALUES (:c, :n, 1)");
        $stmtIns->execute([':c' => $codigo, ':n' => $nombre]);
        $nuevoId = (int) $pdo->lastInsertId();

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_TIPO_DOCUMENTO', 'tipos_documento', $nuevoId, [
            'evento' => 'Alta de nuevo tipo de documento de identidad oficial',
            'codigo' => $codigo,
            'nombre' => $nombre
        ]);

        $pdo->commit();
        establecerMensajeExito("Tipo de documento '{$codigo} - {$nombre}' creado exitosamente.");
        header('Location: index.php?tab=maestras#sec-documentos');
        exit;

    case 'editar_tipo_documento':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));

        if (!$id || mb_strlen($codigo, 'UTF-8') < 1 || mb_strlen($codigo, 'UTF-8') > 10 || mb_strlen($nombre, 'UTF-8') < 2) {
            establecerMensajeError('Parámetros inválidos para edición de tipo de documento.');
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 10], ['Nombre', $nombre, 40]], 'index.php?tab=maestras#sec-documentos');

        $stmtCheck = $pdo->prepare("SELECT id FROM tipos_documento WHERE codigo = :c AND id != :id");
        $stmtCheck->execute([':c' => $codigo, ':id' => $id]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("El código de documento '{$codigo}' ya está en uso por otro registro.");
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }

        $stmtPrev = $pdo->prepare("SELECT codigo, nombre FROM tipos_documento WHERE id = :id");
        $stmtPrev->execute([':id' => $id]);
        $prevDoc = $stmtPrev->fetch(PDO::FETCH_ASSOC);
        if (!$prevDoc) {
            establecerMensajeError('Tipo de documento no encontrado.');
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtUpd = $pdo->prepare("UPDATE tipos_documento SET codigo = :c, nombre = :n WHERE id = :id");
        $stmtUpd->execute([':c' => $codigo, ':n' => $nombre, ':id' => $id]);

        registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_TIPO_DOCUMENTO', 'tipos_documento', $id, [
            'evento' => 'Modificación de especificaciones de tipo de documento',
            'anterior' => $prevDoc,
            'nuevo' => ['codigo' => $codigo, 'nombre' => $nombre]
        ]);

        $pdo->commit();
        establecerMensajeExito("Tipo de documento '{$codigo}' actualizado con éxito.");
        header('Location: index.php?tab=maestras#sec-documentos');
        exit;

    case 'toggle_tipo_documento':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $st = isset($_POST['estado']) ? (int) $_POST['estado'] : null;

        if (!$id || ($st !== 0 && $st !== 1)) {
            establecerMensajeError('Parámetros inválidos para conmutar estado.');
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }

        $stmtD = $pdo->prepare("SELECT codigo, nombre FROM tipos_documento WHERE id = :id");
        $stmtD->execute([':id' => $id]);
        $docInfo = $stmtD->fetch(PDO::FETCH_ASSOC);
        if (!$docInfo) {
            establecerMensajeError('Tipo de documento no encontrado.');
            header('Location: index.php?tab=maestras#sec-documentos');
            exit;
        }
        $docNombre = $docInfo['nombre'];
        $docCodigo = $docInfo['codigo'];

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $pdo->prepare("UPDATE tipos_documento SET activo = :st WHERE id = :id")->execute([':st' => $st, ':id' => $id]);

        registrarAuditoria($pdo, $usuarioSesionId, 'CONMUTAR_TIPO_DOCUMENTO', 'tipos_documento', $id, [
            'evento' => 'Conmutación de vigencia de tipo de documento',
            'codigo' => $docCodigo,
            'nombre' => $docNombre,
            'nuevo_estado' => $st
        ]);

        $pdo->commit();
        establecerMensajeExito("Estado de documento '{$docCodigo}' actualizado.");
        header('Location: index.php?tab=maestras#sec-documentos');
        exit;

    // =========================================================================
    // 4. ATRIBUTOS FARMACOLÓGICOS (3FN - N:M)
    // =========================================================================
    case 'crear_atributo_farmacologico':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }

        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));
        $descripcion = trim(inputStr($_POST, 'descripcion'));
        $icono = trim(inputStr($_POST, 'icono', 'bi-capsule'));
        if ($icono === '') {
            $icono = 'bi-capsule';
        } elseif (!preg_match('/^bi-[a-z0-9-]+$/', $icono)) {
            establecerMensajeError('El icono del atributo debe tener formato Bootstrap Icons válido (ej. bi-capsule).');
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }
        $colorBadge = trim(inputStr($_POST, 'color_badge', 'primary'));

        $coloresValidos = ['primary', 'info', 'success', 'warning', 'danger', 'purple', 'indigo', 'orange', 'dark', 'secondary'];
        if (!in_array($colorBadge, $coloresValidos, true)) {
            $colorBadge = 'primary';
        }

        if (mb_strlen($codigo, 'UTF-8') < 2 || mb_strlen($nombre, 'UTF-8') < 2) {
            establecerMensajeError('Código (mínimo 2 caracteres) y Denominación son obligatorios.');
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 30], ['Denominación', $nombre, 80], ['Descripción', $descripcion, 255], ['Icono', $icono, 40]], 'index.php?tab=maestras#sec-atributos');

        $stmtCheck = $pdo->prepare("SELECT id FROM atributos_farmacologicos WHERE codigo = :c");
        $stmtCheck->execute([':c' => $codigo]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("El atributo '{$codigo}' ya se encuentra registrado.");
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO atributos_farmacologicos (codigo, nombre, descripcion, icono, color_badge, activo)
            VALUES (:c, :n, :d, :ico, :color, 1)
        ");
        $stmtIns->execute([
            ':c' => $codigo,
            ':n' => $nombre,
            ':d' => $descripcion !== '' ? $descripcion : null,
            ':ico' => $icono !== '' ? $icono : 'bi-capsule',
            ':color' => $colorBadge
        ]);
        $nuevoId = (int) $pdo->lastInsertId();

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_ATRIBUTO_FARMACOLOGICO', 'atributos_farmacologicos', $nuevoId, [
            'evento' => 'Alta de atributo farmacológico en catálogo 3FN',
            'codigo' => $codigo,
            'nombre' => $nombre,
            'color_badge' => $colorBadge
        ]);

        $pdo->commit();
        establecerMensajeExito("Atributo farmacológico '{$nombre}' incorporado exitosamente.");
        header('Location: index.php?tab=maestras#sec-atributos');
        exit;

    case 'editar_atributo_farmacologico':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));
        $descripcion = trim(inputStr($_POST, 'descripcion'));
        $icono = trim(inputStr($_POST, 'icono', 'bi-capsule'));
        if ($icono === '') {
            $icono = 'bi-capsule';
        } elseif (!preg_match('/^bi-[a-z0-9-]+$/', $icono)) {
            establecerMensajeError('El icono del atributo debe tener formato Bootstrap Icons válido (ej. bi-capsule).');
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }
        $colorBadge = trim(inputStr($_POST, 'color_badge', 'primary'));

        $coloresValidos = ['primary', 'info', 'success', 'warning', 'danger', 'purple', 'indigo', 'orange', 'dark', 'secondary'];
        if (!in_array($colorBadge, $coloresValidos, true)) {
            $colorBadge = 'primary';
        }

        if (!$id || mb_strlen($codigo, 'UTF-8') < 2 || mb_strlen($nombre, 'UTF-8') < 2) {
            establecerMensajeError('Código (mínimo 2 caracteres) y Denominación son obligatorios.');
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 30], ['Denominación', $nombre, 80], ['Descripción', $descripcion, 255], ['Icono', $icono, 40]], 'index.php?tab=maestras#sec-atributos');

        $stmtCheck = $pdo->prepare("SELECT id FROM atributos_farmacologicos WHERE codigo = :c AND id != :id");
        $stmtCheck->execute([':c' => $codigo, ':id' => $id]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("El código '{$codigo}' ya está en uso por otro atributo farmacológico.");
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }

        $stmtPrev = $pdo->prepare("SELECT codigo, nombre, descripcion, icono, color_badge FROM atributos_farmacologicos WHERE id = :id");
        $stmtPrev->execute([':id' => $id]);
        $prevData = $stmtPrev->fetch(PDO::FETCH_ASSOC);
        if (!$prevData) {
            establecerMensajeError('Atributo farmacológico no encontrado.');
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtUpd = $pdo->prepare("
            UPDATE atributos_farmacologicos
            SET codigo = :c, nombre = :n, descripcion = :d, icono = :ico, color_badge = :color
            WHERE id = :id
        ");
        $stmtUpd->execute([
            ':c' => $codigo,
            ':n' => $nombre,
            ':d' => $descripcion !== '' ? $descripcion : null,
            ':ico' => $icono !== '' ? $icono : 'bi-capsule',
            ':color' => $colorBadge,
            ':id' => $id
        ]);

        registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_ATRIBUTO_FARMACOLOGICO', 'atributos_farmacologicos', $id, [
            'evento' => 'Modificación de atributo farmacológico en catálogo 3FN',
            'anterior' => $prevData,
            'nuevo' => [
                'codigo' => $codigo,
                'nombre' => $nombre,
                'descripcion' => $descripcion,
                'icono' => $icono,
                'color_badge' => $colorBadge
            ]
        ]);

        $pdo->commit();
        establecerMensajeExito("Atributo farmacológico '{$nombre}' actualizado con éxito.");
        header('Location: index.php?tab=maestras#sec-atributos');
        exit;

    case 'toggle_atributo_farmacologico':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $st = isset($_POST['estado']) ? (int) $_POST['estado'] : null;

        if (!$id || ($st !== 0 && $st !== 1)) {
            establecerMensajeError('Parámetros inválidos.');
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }

        $stmtA = $pdo->prepare("SELECT codigo, nombre FROM atributos_farmacologicos WHERE id = :id");
        $stmtA->execute([':id' => $id]);
        $atrInfo = $stmtA->fetch(PDO::FETCH_ASSOC);
        if (!$atrInfo) {
            establecerMensajeError('Atributo farmacológico no encontrado.');
            header('Location: index.php?tab=maestras#sec-atributos');
            exit;
        }
        $atrNombre = $atrInfo['nombre'];

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $pdo->prepare("UPDATE atributos_farmacologicos SET activo = :st WHERE id = :id")->execute([':st' => $st, ':id' => $id]);

        registrarAuditoria($pdo, $usuarioSesionId, 'CONMUTAR_ATRIBUTO_FARMACOLOGICO', 'atributos_farmacologicos', $id, [
            'evento' => 'Conmutación de vigencia de atributo farmacológico',
            'nombre' => $atrNombre,
            'nuevo_estado' => $st
        ]);

        $pdo->commit();
        establecerMensajeExito("Estado de atributo '{$atrNombre}' actualizado.");
        header('Location: index.php?tab=maestras#sec-atributos');
        exit;

    // =========================================================================
    // 5. CLASIFICACIONES DE PATOLOGÍAS (3FN)
    // =========================================================================
    case 'crear_clasificacion_patologia':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));
        $descripcion = trim(inputStr($_POST, 'descripcion'));
        $esRecurrente = !empty($_POST['es_recurrente_mensual']) ? 1 : 0;

        if (mb_strlen($codigo, 'UTF-8') < 2 || mb_strlen($nombre, 'UTF-8') < 2) {
            establecerMensajeError('Código (mínimo 2 caracteres) y Denominación son obligatorios.');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 30], ['Denominación', $nombre, 80], ['Descripción', $descripcion, 255]], 'index.php?tab=maestras#sec-patologias');

        $stmtCheck = $pdo->prepare("SELECT id FROM clasificaciones_patologia WHERE codigo = :c");
        $stmtCheck->execute([':c' => $codigo]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("La clasificación '{$codigo}' ya se encuentra registrada.");
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO clasificaciones_patologia (codigo, nombre, descripcion, es_recurrente_mensual, activo)
            VALUES (:c, :n, :d, :rec, 1)
        ");
        $stmtIns->execute([
            ':c' => $codigo,
            ':n' => $nombre,
            ':d' => $descripcion !== '' ? $descripcion : null,
            ':rec' => $esRecurrente
        ]);
        $nuevoId = (int) $pdo->lastInsertId();

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_CLASIFICACION_PATOLOGIA', 'clasificaciones_patologia', $nuevoId, [
            'evento' => 'Alta de clasificación nosológica de patología en 3FN',
            'codigo' => $codigo,
            'nombre' => $nombre,
            'es_recurrente_mensual' => $esRecurrente
        ]);

        $pdo->commit();
        establecerMensajeExito("Clasificación '{$nombre}' incorporada exitosamente.");
        header('Location: index.php?tab=maestras#sec-patologias');
        exit;

    case 'editar_clasificacion_patologia':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $codigo = strtoupper(trim(inputStr($_POST, 'codigo')));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        $nombre = trim(inputStr($_POST, 'nombre'));
        $descripcion = trim(inputStr($_POST, 'descripcion'));
        $esRecurrente = !empty($_POST['es_recurrente_mensual']) ? 1 : 0;

        if (!$id || mb_strlen($codigo, 'UTF-8') < 2 || mb_strlen($nombre, 'UTF-8') < 2) {
            establecerMensajeError('Código (mínimo 2 caracteres) y Denominación son obligatorios.');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }
        $validarLongitudes([['Código', $codigo, 30], ['Denominación', $nombre, 80], ['Descripción', $descripcion, 255]], 'index.php?tab=maestras#sec-patologias');

        $stmtCheck = $pdo->prepare("SELECT id FROM clasificaciones_patologia WHERE codigo = :c AND id != :id");
        $stmtCheck->execute([':c' => $codigo, ':id' => $id]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("La clasificación '{$codigo}' ya está en uso por otro registro.");
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $stmtPrev = $pdo->prepare("SELECT codigo, nombre, descripcion, es_recurrente_mensual FROM clasificaciones_patologia WHERE id = :id");
        $stmtPrev->execute([':id' => $id]);
        $prevData = $stmtPrev->fetch(PDO::FETCH_ASSOC);
        if (!$prevData) {
            establecerMensajeError('Clasificación de patología no encontrada.');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $stmtUpd = $pdo->prepare("
            UPDATE clasificaciones_patologia
            SET codigo = :c, nombre = :n, descripcion = :d, es_recurrente_mensual = :rec
            WHERE id = :id
        ");
        $stmtUpd->execute([
            ':c' => $codigo,
            ':n' => $nombre,
            ':d' => $descripcion !== '' ? $descripcion : null,
            ':rec' => $esRecurrente,
            ':id' => $id
        ]);

        registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_CLASIFICACION_PATOLOGIA', 'clasificaciones_patologia', $id, [
            'evento' => 'Modificación de clasificación nosológica de patología',
            'anterior' => $prevData,
            'nuevo' => [
                'codigo' => $codigo,
                'nombre' => $nombre,
                'descripcion' => $descripcion,
                'es_recurrente_mensual' => $esRecurrente
            ]
        ]);

        $pdo->commit();
        establecerMensajeExito("Clasificación '{$nombre}' actualizada con éxito.");
        header('Location: index.php?tab=maestras#sec-patologias');
        exit;

    case 'toggle_clasificacion_patologia':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $st = isset($_POST['estado']) ? (int) $_POST['estado'] : null;

        if (!$id || ($st !== 0 && $st !== 1)) {
            establecerMensajeError('Parámetros inválidos.');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }

        $stmtCp = $pdo->prepare("SELECT codigo, nombre FROM clasificaciones_patologia WHERE id = :id");
        $stmtCp->execute([':id' => $id]);
        $cpInfo = $stmtCp->fetch(PDO::FETCH_ASSOC);
        if (!$cpInfo) {
            establecerMensajeError('Clasificación de patología no encontrada.');
            header('Location: index.php?tab=maestras#sec-patologias');
            exit;
        }
        $cpNombre = $cpInfo['nombre'];

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $pdo->prepare("UPDATE clasificaciones_patologia SET activo = :st WHERE id = :id")->execute([':st' => $st, ':id' => $id]);

        registrarAuditoria($pdo, $usuarioSesionId, 'CONMUTAR_CLASIFICACION_PATOLOGIA', 'clasificaciones_patologia', $id, [
            'evento' => 'Conmutación de vigencia de clasificación de patología',
            'nombre' => $cpNombre,
            'nuevo_estado' => $st
        ]);

        $pdo->commit();
        establecerMensajeExito("Estado de clasificación '{$cpNombre}' actualizado.");
        header('Location: index.php?tab=maestras#sec-patologias');
        exit;

    case 'crear_medico':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }

        $nombres = trim(inputStr($_POST, 'nombres'));
        $apellidos = trim(inputStr($_POST, 'apellidos'));
        $matriculaMpps = trim(inputStr($_POST, 'matricula_mpps'));
        $especialidad = trim(inputStr($_POST, 'especialidad'));
        $telefono = trim(inputStr($_POST, 'telefono'));

        if (mb_strlen($nombres) < 2 || mb_strlen($apellidos) < 2 || mb_strlen($matriculaMpps) < 3 || mb_strlen($especialidad) < 3) {
            establecerMensajeError('Nombres, Apellidos, Matrícula MPPS y Especialidad son obligatorios.');
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }
        $validarLongitudes([['Nombres', $nombres, 100], ['Apellidos', $apellidos, 100], ['Matrícula MPPS', $matriculaMpps, 50], ['Especialidad', $especialidad, 100], ['Teléfono', $telefono, 50]], 'index.php?tab=maestras#sec-medicos');
        if ($telefono !== '') {
            try {
                $telefono = normalizarNumeroTelefonico($telefono) ?? '';
            } catch (InvalidArgumentException $e) {
                establecerMensajeError($e->getMessage());
                header('Location: index.php?tab=maestras#sec-medicos');
                exit;
            }
        }

        // Validar unicidad de matrícula sanitaria
        $stmtCheck = $pdo->prepare("SELECT id FROM medicos WHERE matricula_mpps = :mpps");
        $stmtCheck->execute([':mpps' => $matriculaMpps]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("La matrícula sanitaria '{$matriculaMpps}' ya se encuentra registrada en el padrón de médicos.");
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $sql = "INSERT INTO medicos (nombres, apellidos, matricula_mpps, especialidad, telefono, activo)
                VALUES (:nombres, :apellidos, :mpps, :esp, :tel, 1)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':nombres' => $nombres,
            ':apellidos' => $apellidos,
            ':mpps' => $matriculaMpps,
            ':esp' => $especialidad,
            ':tel' => $telefono !== '' ? $telefono : null
        ]);
        $nuevoId = (int) $pdo->lastInsertId();

        registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_MEDICO', 'medicos', $nuevoId, [
            'evento' => 'Registro de médico prescriptor en padrón acreditado',
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'matricula_mpps' => $matriculaMpps,
            'especialidad' => $especialidad,
            'telefono' => $telefono
        ]);

        $pdo->commit();
        establecerMensajeExito("Médico prescriptor 'Dr(a). {$nombres} {$apellidos}' registrado exitosamente en el padrón.");
        header('Location: index.php?tab=maestras#sec-medicos');
        exit;

    case 'editar_medico':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $nombres = trim(inputStr($_POST, 'nombres'));
        $apellidos = trim(inputStr($_POST, 'apellidos'));
        $matriculaMpps = trim(inputStr($_POST, 'matricula_mpps'));
        $especialidad = trim(inputStr($_POST, 'especialidad'));
        $telefono = trim(inputStr($_POST, 'telefono'));

        if (!$id || mb_strlen($nombres) < 2 || mb_strlen($apellidos) < 2 || mb_strlen($matriculaMpps) < 3 || mb_strlen($especialidad) < 3) {
            establecerMensajeError('Datos incompletos para actualizar el médico prescriptor.');
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }
        $validarLongitudes([['Nombres', $nombres, 100], ['Apellidos', $apellidos, 100], ['Matrícula MPPS', $matriculaMpps, 50], ['Especialidad', $especialidad, 100], ['Teléfono', $telefono, 50]], 'index.php?tab=maestras#sec-medicos');
        if ($telefono !== '') {
            try {
                $telefono = normalizarNumeroTelefonico($telefono) ?? '';
            } catch (InvalidArgumentException $e) {
                establecerMensajeError($e->getMessage());
                header('Location: index.php?tab=maestras#sec-medicos');
                exit;
            }
        }

        $stmtPrev = $pdo->prepare("SELECT * FROM medicos WHERE id = :id");
        $stmtPrev->execute([':id' => $id]);
        $medPrev = $stmtPrev->fetch(PDO::FETCH_ASSOC);
        if (!$medPrev) {
            establecerMensajeError('El médico prescriptor no existe en el sistema.');
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }

        $stmtCheck = $pdo->prepare("SELECT id FROM medicos WHERE matricula_mpps = :mpps AND id != :id");
        $stmtCheck->execute([':mpps' => $matriculaMpps, ':id' => $id]);
        if ($stmtCheck->fetch()) {
            establecerMensajeError("La matrícula sanitaria '{$matriculaMpps}' ya pertenece a otro profesional médico.");
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $sql = "UPDATE medicos 
                SET nombres = :nombres,
                    apellidos = :apellidos,
                    matricula_mpps = :mpps,
                    especialidad = :esp,
                    telefono = :tel
                WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':nombres' => $nombres,
            ':apellidos' => $apellidos,
            ':mpps' => $matriculaMpps,
            ':esp' => $especialidad,
            ':tel' => $telefono !== '' ? $telefono : null,
            ':id' => $id
        ]);

        $nuevoTextoMedico = mb_substr("Dr(a). {$nombres} {$apellidos} — Matrícula: {$matriculaMpps} ({$especialidad})", 0, 120, 'UTF-8');
        $stmtSyncTa = $pdo->prepare("UPDATE tratamientos_autorizados SET medico_prescriptor = :txt WHERE medico_id = :mid");
        $stmtSyncTa->execute([':txt' => $nuevoTextoMedico, ':mid' => $id]);

        registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_MEDICO', 'medicos', $id, [
            'evento' => 'Actualización de credenciales y datos de médico prescriptor',
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'matricula_mpps' => $matriculaMpps,
            'especialidad' => $especialidad,
            'telefono' => $telefono
        ]);

        $pdo->commit();
        establecerMensajeExito("Ficha médica de 'Dr(a). {$nombres} {$apellidos}' actualizada con éxito.");
        header('Location: index.php?tab=maestras#sec-medicos');
        exit;

    case 'toggle_medico':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $st = isset($_POST['estado']) ? (int) $_POST['estado'] : null;

        if (!$id || ($st !== 0 && $st !== 1)) {
            establecerMensajeError('Parámetros inválidos.');
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }

        $stmtMed = $pdo->prepare("SELECT nombres, apellidos, matricula_mpps FROM medicos WHERE id = :id");
        $stmtMed->execute([':id' => $id]);
        $medInfo = $stmtMed->fetch(PDO::FETCH_ASSOC);
        if (!$medInfo) {
            establecerMensajeError('El médico prescriptor no existe en el sistema.');
            header('Location: index.php?tab=maestras#sec-medicos');
            exit;
        }
        $docNom = "Dr(a). {$medInfo['nombres']} {$medInfo['apellidos']}";

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        $pdo->prepare("UPDATE medicos SET activo = :st WHERE id = :id")->execute([':st' => $st, ':id' => $id]);

        registrarAuditoria($pdo, $usuarioSesionId, 'CONMUTAR_ESTADO_MEDICO', 'medicos', $id, [
            'evento' => 'Conmutación de acreditación y vigencia de médico prescriptor',
            'medico' => $docNom,
            'matricula_mpps' => $medInfo['matricula_mpps'] ?? '',
            'nuevo_estado' => $st
        ]);

        $pdo->commit();
        establecerMensajeExito("Vigencia facultativa de '{$docNom}' actualizada.");
        header('Location: index.php?tab=maestras#sec-medicos');
        exit;

    default:
        header('Location: index.php?tab=maestras#sec-roles');
        exit;
}
