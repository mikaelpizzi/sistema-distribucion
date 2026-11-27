<?php
// src/views/tabs/tab_usuarios.php
// SICM | Módulo Autosuficiente: Operadores y Roles
declare(strict_types=1);

if (!tienePermiso('USR_VER')) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/../../helpers/mailer.php';

$moduloNombre = 'Operadores';
$seccionNombre = 'Administración Central';

$ultimoEnlaceInvitacion = obtenerUltimoEnlaceGenerado();

$filtroEstadoU = $_GET['estado_u'] ?? 'activos';
$filtroRolU = filter_input(INPUT_GET, 'rol_u', FILTER_VALIDATE_INT) ?: null;
$busquedaU = trim($_GET['q_u'] ?? '');
$condU = [];
$paramsU = [];

if ($filtroEstadoU === 'activos') {
    $condU[] = "(u.activo = 1 AND (u.estado_cuenta = 'ACTIVO' OR u.estado_cuenta IS NULL))";
} elseif ($filtroEstadoU === 'pendientes') {
    $condU[] = "(u.activo = 1 AND u.estado_cuenta = 'INVITADO')";
} elseif ($filtroEstadoU === 'suspendidos' || $filtroEstadoU === 'inactivos') {
    $condU[] = "(u.activo = 0 OR u.estado_cuenta = 'SUSPENDIDO')";
} elseif ($filtroEstadoU === 'todos') {
    // Sin restricción de estado
} else {
    $condU[] = "(u.activo = 1 AND (u.estado_cuenta = 'ACTIVO' OR u.estado_cuenta IS NULL))";
    $filtroEstadoU = 'activos';
}

if ($filtroRolU !== null && $filtroRolU > 0) {
    $condU[] = "u.rol_id = :rol_u";
    $paramsU[':rol_u'] = $filtroRolU;
}

if ($busquedaU !== '') {
    $condU[] = '(u.nombre LIKE :qu1 OR u.email LIKE :qu2 OR u.cedula LIKE :qu3 OR cs.nombre LIKE :qu4 OR cs.codigo_sicm LIKE :qu5)';
    $paramsU[':qu1'] = '%' . $busquedaU . '%';
    $paramsU[':qu2'] = '%' . $busquedaU . '%';
    $paramsU[':qu3'] = '%' . $busquedaU . '%';
    $paramsU[':qu4'] = '%' . $busquedaU . '%';
    $paramsU[':qu5'] = '%' . $busquedaU . '%';
}

$whereU = !empty($condU) ? 'WHERE ' . implode(' AND ', $condU) : '';

$stmtCountUsers = $pdo->prepare("
    SELECT COUNT(*)
    FROM usuarios u
    INNER JOIN roles r ON r.id = u.rol_id
    LEFT JOIN centros_salud cs ON cs.id = u.centro_salud_id
    {$whereU}
");
$stmtCountUsers->execute($paramsU);
$totalUsrFiltrados = (int) $stmtCountUsers->fetchColumn();

$limiteUsr = 20;
$paginaUsr = max(1, (int) ($_GET['p_usr'] ?? 1));
$totalPaginasUsr = max(1, (int) ceil($totalUsrFiltrados / $limiteUsr));
$paginaUsr = min($paginaUsr, $totalPaginasUsr);
$offsetUsr = ($paginaUsr - 1) * $limiteUsr;

$stmtUsers = $pdo->prepare("
    SELECT u.id, u.nombre, u.email, u.cedula, u.telefono, u.matricula_sacs, u.estado_cuenta,
           u.rol_id, r.nombre AS rol_nombre, 
           u.centro_salud_id, cs.nombre AS centro_nombre, cs.codigo_sicm AS centro_codigo, 
           u.activo, u.created_at, u.updated_at
    FROM usuarios u
    INNER JOIN roles r ON r.id = u.rol_id
    LEFT JOIN centros_salud cs ON cs.id = u.centro_salud_id
    {$whereU}
    ORDER BY u.id ASC
    LIMIT :lim OFFSET :off
");
foreach ($paramsU as $k => $v) {
    $stmtUsers->bindValue($k, $v);
}
$stmtUsers->bindValue(':lim', $limiteUsr, PDO::PARAM_INT);
$stmtUsers->bindValue(':off', $offsetUsr, PDO::PARAM_INT);
$stmtUsers->execute();
$listaUsuarios = $stmtUsers->fetchAll();

// Conteos globales para los filtros segmentados (consolidados en 1 consulta)
$kpiUsr = $pdo->query("
    SELECT COUNT(*) AS todos,
           SUM(CASE WHEN activo = 1 AND (estado_cuenta = 'ACTIVO' OR estado_cuenta IS NULL) THEN 1 ELSE 0 END) AS activos,
           SUM(CASE WHEN activo = 1 AND estado_cuenta = 'INVITADO' THEN 1 ELSE 0 END) AS pendientes,
           SUM(CASE WHEN activo = 0 OR estado_cuenta = 'SUSPENDIDO' THEN 1 ELSE 0 END) AS suspendidos
    FROM usuarios
")->fetch(PDO::FETCH_ASSOC) ?: [];
$conteoActivos = (int) ($kpiUsr['activos'] ?? 0);
$conteoPendientes = (int) ($kpiUsr['pendientes'] ?? 0);
$conteoSuspendidos = (int) ($kpiUsr['suspendidos'] ?? 0);
$conteoTodos = (int) ($kpiUsr['todos'] ?? 0);

// Catálogos para formularios de usuarios
$rolesCatalogo = $pdo->query("SELECT id, nombre, descripcion, es_personalizado FROM roles ORDER BY id ASC")->fetchAll();
$centrosDisponibles = $pdo->query("SELECT id, codigo_sicm, nombre FROM centros_salud WHERE activo = 1 ORDER BY nombre ASC")->fetchAll();

// Soporte de precarga si se ingresa con ?editar_u=ID
$usuarioEdicion = null;
$editarUId = filter_input(INPUT_GET, 'editar_u', FILTER_VALIDATE_INT);
if ($editarUId) {
    $stmtUEd = $pdo->prepare("SELECT id, nombre, email, cedula, telefono, matricula_sacs, rol_id, centro_salud_id, activo, estado_cuenta FROM usuarios WHERE id = :id");
    $stmtUEd->execute([':id' => $editarUId]);
    $usuarioEdicion = $stmtUEd->fetch() ?: null;
}

/**
 * Función View Presenter para normalizar nombres y estilos de roles sin jerga interna
 */
function presenterRol(int $rolId, string $rolNombre): array
{
    return match ($rolId) {
        1 => [
            'nombre' => 'Administrador Central',
            'badge' => 'bg-primary-subtle text-primary border border-primary-subtle'
        ],
        2 => [
            'nombre' => 'Farmacéutico Operador',
            'badge' => 'bg-success-subtle text-success border border-success-subtle'
        ],
        3 => [
            'nombre' => 'Auditor Sanitario',
            'badge' => 'bg-secondary-subtle text-secondary border border-secondary-subtle'
        ],
        default => [
            'nombre' => htmlspecialchars($rolNombre),
            'badge' => 'bg-info-subtle text-info border border-info-subtle'
        ]
    };
}
?>

<style>
.dropdown-toggle-no-caret::after {
    display: none !important;
}
.tab-underline-item {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.625rem 0.85rem;
    font-size: 0.915rem;
    color: #475569;
    text-decoration: none;
    background: transparent;
    border: none;
    border-bottom: 2px solid transparent;
    cursor: pointer;
    white-space: nowrap;
    transition: color 0.15s ease, border-color 0.15s ease;
}
.tab-underline-item:hover {
    color: #0f172a;
}
.tab-underline-item.active {
    color: #2563EB;
    font-weight: 600;
    border-bottom: 2px solid #2563EB;
}
.tab-underline-item .badge-tab {
    font-size: 0.72rem;
    padding: 0.15rem 0.5rem;
    border-radius: 9999px;
    background-color: #f1f5f9;
    color: #475569;
    font-family: var(--bs-font-monospace);
    font-weight: 500;
}
.tab-underline-item.active .badge-tab {
    background-color: #EFF6FF;
    color: #2563EB;
}
.btn-primary-institucional {
    background-color: #0F172A;
    color: #FFFFFF;
    border: 1px solid #0F172A;
    font-size: 0.8125rem;
    font-weight: 500;
    height: 36px;
    padding: 0 14px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}
.btn-primary-institucional:hover {
    background-color: #1E293B;
    border-color: #1E293B;
    color: #FFFFFF;
}
.btn-ghost-action {
    background: transparent;
    border: 1px solid transparent;
    color: #475569;
    border-radius: 4px;
    padding: 3px 8px;
    font-size: 0.80rem;
    font-weight: 500;
    line-height: 1.4;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.btn-ghost-action:hover, tr:hover .btn-ghost-action:hover {
    background-color: #F1F5F9;
    border-color: #E2E8F0;
    color: #0F172A;
}
.sicm-table th {
    background-color: #FFFFFF !important;
    color: #64748B !important;
    font-size: 0.6875rem !important;
    letter-spacing: 0.04em !important;
    font-weight: 600 !important;
    text-transform: uppercase;
    border-bottom: 1px solid #E2E8F0 !important;
    border-top: none !important;
    padding-top: 10px;
    padding-bottom: 10px;
}
.sicm-table td {
    border-bottom: 1px solid #F1F5F9;
    border-top: none;
    padding-top: 11px;
    padding-bottom: 11px;
}
.sicm-table tbody tr:last-child td {
    border-bottom: none;
}
</style>

<div class="row g-3">
    <div class="col-12">

        <?php if (!empty($ultimoEnlaceInvitacion)): ?>
            <div class="alert alert-success border border-success-subtle d-flex flex-column flex-md-row align-items-md-center justify-content-between p-3 mb-3 gap-3 shadow-sm rounded-3" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-check-circle-fill text-success fs-5"></i>
                    <div>
                        <div class="fw-bold text-dark small">Invitación de acceso institucional generada:</div>
                        <div class="text-muted" style="font-size: 0.76rem;">Credencial efímera de activación válida por 48 horas. Entregue este enlace al funcionario para completar su onboarding.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-grow-1 flex-md-grow-0" style="min-width: 320px; max-width: 520px;">
                    <input type="text" class="form-control form-control-sm font-monospace bg-white" id="input_enlace_invitacion" readonly value="<?= htmlspecialchars($ultimoEnlaceInvitacion, ENT_QUOTES, 'UTF-8') ?>">
                    <button type="button" class="btn btn-success btn-sm px-3 text-nowrap fw-semibold d-inline-flex align-items-center gap-1.5" onclick="copiarEnlaceInvitacion(this)">
                        <i class="bi bi-clipboard"></i> Copiar Enlace Directo
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Tarjeta Unificada de Padrón y Filtros -->
        <div class="card border-light-subtle shadow-sm bg-white">
            <!-- Fila 1: Cabecera Principal -->
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <h5 class="fw-bold text-dark m-0" style="font-size: 1.05rem;">Padrón de Operadores y Seguridad</h5>
                <?php if (tienePermiso('USR_GESTIONAR')): ?>
                    <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modal-nuevo-usuario">
                        + Invitar funcionario
                    </button>
                <?php endif; ?>
            </div>

            <!-- Fila 2: Barra de Pestañas Underline y Controles -->
            <div class="px-3 bg-white border-bottom">
                <form method="GET" action="index.php" id="form-filtro-usuarios" class="d-flex flex-wrap align-items-center justify-content-between gap-2 m-0">
                    <input type="hidden" name="tab" value="usuarios">
                    <input type="hidden" name="estado_u" id="filtro_estado_u" value="<?= htmlspecialchars($filtroEstadoU) ?>">

                    <!-- Pestañas Underline a la izquierda -->
                    <div class="d-flex align-items-center gap-1 overflow-auto">
                        <button type="button" class="tab-underline-item <?= $filtroEstadoU === 'activos' ? 'active' : '' ?>" onclick="cambiarFiltroEstado('activos')">
                            Activos <span class="badge-tab"><?= $conteoActivos ?></span>
                        </button>
                        <button type="button" class="tab-underline-item <?= $filtroEstadoU === 'pendientes' ? 'active' : '' ?>" onclick="cambiarFiltroEstado('pendientes')">
                            Pendientes <span class="badge-tab"><?= $conteoPendientes ?></span>
                        </button>
                        <button type="button" class="tab-underline-item <?= $filtroEstadoU === 'suspendidos' ? 'active' : '' ?>" onclick="cambiarFiltroEstado('suspendidos')">
                            Suspendidos <span class="badge-tab"><?= $conteoSuspendidos ?></span>
                        </button>
                        <button type="button" class="tab-underline-item <?= $filtroEstadoU === 'todos' ? 'active' : '' ?>" onclick="cambiarFiltroEstado('todos')">
                            Todos <span class="badge-tab"><?= $conteoTodos ?></span>
                        </button>
                    </div>

                    <!-- Controles de filtro a la derecha -->
                    <div class="d-flex flex-wrap align-items-center gap-2 py-2">
                        <select name="rol_u" class="form-select form-select-sm" style="width: 170px;" onchange="this.form.submit()">
                            <option value="">Todos los Roles</option>
                            <?php foreach ($rolesCatalogo as $ro): ?>
                                <?php $rolOpt = presenterRol((int)$ro['id'], $ro['nombre']); ?>
                                <option value="<?= (int) $ro['id'] ?>" <?= ($filtroRolU === (int) $ro['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($rolOpt['nombre']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <div class="input-group input-group-sm" style="width: 260px;">
                            <span class="input-group-text bg-white text-muted border-end-0">
                                <i class="bi bi-search"></i>
                            </span>
                            <input type="text" name="q_u" class="form-control form-control-sm border-start-0" placeholder="Buscar por nombre, cédula o email..." value="<?= htmlspecialchars($busquedaU) ?>">
                            <?php if ($busquedaU !== ''): ?>
                                <a href="index.php?tab=usuarios&estado_u=<?= htmlspecialchars($filtroEstadoU) ?><?= $filtroRolU ? '&rol_u=' . (int)$filtroRolU : '' ?>" class="btn btn-outline-secondary btn-sm" title="Limpiar búsqueda">✕</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 sicm-table" style="font-size: 0.82rem;">
                    <thead class="bg-white text-uppercase">
                        <tr>
                            <th style="min-width: 170px;">Funcionario</th>
                            <th style="min-width: 180px;">Contacto</th>
                            <th style="min-width: 130px;">Rol</th>
                            <th style="min-width: 170px;">Jurisdicción / Sede</th>
                            <th style="width: 120px;">Estado</th>
                            <th style="width: 95px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($listaUsuarios)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-5">
                                    <i class="bi bi-person-slash fs-2 d-block text-secondary mb-2"></i>
                                    <span>No se encontraron operadores registrados con el criterio especificado.</span>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($listaUsuarios as $u): ?>
                                <?php
                                $esUsuarioActual = ((int) $u['id'] === (int) $usuario['id']);
                                $esSuspendido = ((int) $u['activo'] === 0 || ($u['estado_cuenta'] ?? '') === 'SUSPENDIDO');
                                $esPendiente  = (!$esSuspendido && ($u['estado_cuenta'] ?? '') === 'INVITADO');
                                $esActivo     = (!$esSuspendido && !$esPendiente);
                                $rolInfo = presenterRol((int) $u['rol_id'], $u['rol_nombre'] ?? '');
                                ?>
                                <tr>
                                    <!-- Columna 1: Funcionario -->
                                    <td>
                                        <div class="d-flex align-items-center gap-1.5 flex-wrap">
                                            <span class="text-dark fw-bold"><?= htmlspecialchars($u['nombre']) ?></span>
                                            <?php if ($esUsuarioActual): ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.68rem;">(Tú)</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="font-monospace text-secondary" style="font-size: 0.76rem;">
                                            <?= !empty($u['cedula']) ? htmlspecialchars($u['cedula']) : '—' ?>
                                        </div>
                                    </td>

                                    <!-- Columna 2: Contacto -->
                                    <td>
                                        <div class="text-dark font-monospace text-truncate" style="max-width: 200px; font-size: 0.78rem;" title="<?= htmlspecialchars($u['email']) ?>">
                                            <?= htmlspecialchars($u['email']) ?>
                                        </div>
                                        <?php if (!empty($u['telefono'])): ?>
                                            <div class="text-secondary font-monospace" style="font-size: 0.74rem;">
                                                <?= htmlspecialchars((string) $u['telefono']) ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-muted" style="font-size: 0.74rem;">—</div>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Columna 3: Rol -->
                                    <td>
                                        <span class="badge <?= $rolInfo['badge'] ?>" style="font-size: 0.74rem; font-weight: 500;">
                                            <?= $rolInfo['nombre'] ?>
                                        </span>
                                    </td>

                                    <!-- Columna 4: Jurisdicción / Sede -->
                                    <td>
                                        <?php if (empty($u['centro_salud_id'])): ?>
                                            <div class="text-dark fw-medium" style="font-size: 0.80rem;">Red Municipal Completa</div>
                                        <?php else: ?>
                                            <div class="text-dark fw-medium" style="font-size: 0.80rem;">
                                                <?= htmlspecialchars($u['centro_nombre'] ?? 'Ambulatorio') ?>
                                                <?php if (!empty($u['centro_codigo'])): ?>
                                                    <span class="text-muted font-monospace" style="font-size: 0.72rem;">(<?= htmlspecialchars($u['centro_codigo']) ?>)</span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($u['matricula_sacs'])): ?>
                                            <div class="text-secondary font-monospace" style="font-size: 0.72rem;">
                                                Matrícula: <?= htmlspecialchars($u['matricula_sacs']) ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-muted" style="font-size: 0.72rem;">—</div>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Columna 5: Estado -->
                                    <td>
                                        <?php if ($esSuspendido): ?>
                                            <span class="d-inline-flex align-items-center text-secondary" style="gap: 6px; font-size: 0.78rem;">
                                                <span class="rounded-circle bg-secondary" style="width: 7px; height: 7px; display: inline-block;"></span>
                                                <span>Suspendido</span>
                                            </span>
                                        <?php elseif ($esPendiente): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle d-inline-flex align-items-center" style="gap: 6px; font-size: 0.74rem; font-weight: 500;">
                                                <span class="rounded-circle bg-warning" style="width: 7px; height: 7px; display: inline-block;"></span>
                                                <span>Invitación pendiente</span>
                                            </span>
                                        <?php else: ?>
                                            <span class="d-inline-flex align-items-center text-success" style="gap: 6px; font-size: 0.78rem;">
                                                <span class="rounded-circle bg-success" style="width: 7px; height: 7px; display: inline-block;"></span>
                                                <span class="fw-semibold">Activo</span>
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Columna 6: Acciones -->
                                    <td class="text-end pe-3">
                                        <div class="d-flex justify-content-end align-items-center gap-1">
                                            <?php if (tienePermiso('USR_GESTIONAR')): ?>
                                                <button type="button" class="btn btn-ghost-action btn-editar-usuario"
                                                    data-id="<?= (int) $u['id'] ?>"
                                                    data-cedula="<?= htmlspecialchars($u['cedula'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                    data-nombre="<?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-email="<?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-telefono="<?= htmlspecialchars($u['telefono'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                    data-rol-id="<?= (int) $u['rol_id'] ?>"
                                                    data-centro-id="<?= (int) ($u['centro_salud_id'] ?? 0) ?>"
                                                    data-matricula-sacs="<?= htmlspecialchars($u['matricula_sacs'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                    data-estado="<?= $esActivo ? 'Activo' : ($esPendiente ? 'Invitación pendiente' : 'Suspendido') ?>"
                                                    data-es-propio="<?= $esUsuarioActual ? '1' : '0' ?>">
                                                    Editar
                                                </button>
                                            <?php endif; ?>

                                            <div class="dropdown d-inline-block">
                                                <button class="btn btn-action-trigger dropdown-toggle"
                                                    type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Más opciones">
                                                    <i class="bi bi-three-dots-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end dropdown-menu-sicm shadow-sm" style="font-size: 0.80rem;">
                                                    <?php if (tienePermiso('USR_GESTIONAR') && $esPendiente): ?>
                                                        <li>
                                                            <form method="POST" action="procesar.php" class="m-0"
                                                                onsubmit="return confirm('¿Reenviar invitación de acceso institucional a <?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?>?');">
                                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                                <input type="hidden" name="accion" value="reenviar_invitacion">
                                                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                                <button type="submit" class="dropdown-item py-1.5 text-warning-emphasis">
                                                                    <i class="bi bi-send me-2"></i>Reenviar Invitación
                                                                </button>
                                                            </form>
                                                        </li>
                                                    <?php endif; ?>

                                                    <?php if (tienePermiso('USR_GESTIONAR') && !$esSuspendido): ?>
                                                        <li>
                                                            <form method="POST" action="procesar.php" class="m-0"
                                                                onsubmit="return confirm('¿Despachar enlace de restablecimiento de contraseña al operador <?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>?');">
                                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                                <input type="hidden" name="accion" value="enviar_recuperacion_usuario">
                                                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                                <button type="submit" class="dropdown-item py-1.5 text-primary">
                                                                    <i class="bi bi-key me-2"></i>Enviar enlace de restablecimiento
                                                                </button>
                                                            </form>
                                                        </li>
                                                    <?php endif; ?>

                                                    <?php if (tienePermiso('AUDIT_VER')): ?>
                                                        <li>
                                                            <a class="dropdown-item py-1.5 text-secondary"
                                                                href="index.php?tab=auditoria&subtab=deltas&tabla=usuarios&registro_id=<?= (int) $u['id'] ?>">
                                                                <i class="bi bi-clock-history me-2"></i>Ver Auditoría
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>

                                                    <?php if (tienePermiso('USR_GESTIONAR') && !$esUsuarioActual): ?>
                                                        <li><hr class="dropdown-divider my-1"></li>
                                                        <?php if (!$esSuspendido): ?>
                                                            <li>
                                                                <form method="POST" action="procesar.php" class="m-0"
                                                                    onsubmit="return confirm('¿Está seguro de suspender el acceso institucional al operador <?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>?');">
                                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                                    <input type="hidden" name="accion" value="cambiar_estado_usuario">
                                                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                                    <input type="hidden" name="estado" value="0">
                                                                    <button type="submit" class="dropdown-item py-1.5 text-danger">
                                                                        <i class="bi bi-slash-circle me-2"></i>Suspender Acceso
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        <?php else: ?>
                                                            <li>
                                                                <form method="POST" action="procesar.php" class="m-0"
                                                                    onsubmit="return confirm('¿Reactivar cuenta de acceso institucional para <?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>?');">
                                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                                    <input type="hidden" name="accion" value="cambiar_estado_usuario">
                                                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                                    <input type="hidden" name="estado" value="1">
                                                                    <button type="submit" class="dropdown-item py-1.5 text-success">
                                                                        <i class="bi bi-check-circle me-2"></i>Reactivar Cuenta
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?= renderPaginacionSICM(
                $paginaUsr,
                $totalPaginasUsr,
                $totalUsrFiltrados,
                'p_usr',
                [
                    'tab'      => 'usuarios',
                    'estado_u' => $filtroEstadoU,
                    'rol_u'    => $filtroRolU,
                    'q_u'      => $busquedaU,
                ],
                'operadores'
            ) ?>
        </div>

    </div>
</div>

<?php if (tienePermiso('USR_GESTIONAR')): ?>
    <!-- Modal 1: Invitar Nuevo Funcionario -->
    <div class="modal fade" id="modal-nuevo-usuario" tabindex="-1" aria-labelledby="modalNuevoUsuarioLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">
            <div class="modal-content border-0 shadow">
                <form id="form-nuevo-usuario" action="procesar.php" method="POST" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="guardar_usuario">

                    <div class="modal-header bg-white py-2.5 px-3 border-bottom">
                        <div>
                            <h6 class="modal-title fw-bold text-dark mb-0" id="modalNuevoUsuarioLabel">
                                Invitar funcionario
                            </h6>
                            <div class="text-muted" style="font-size: 0.75rem;">
                                Acceso temporal de activación válido por 48 horas
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>

                    <div class="modal-body p-3">
                        <!-- Bloque 1: Identidad y Contacto -->
                        <div class="d-flex flex-column gap-2">
                            <div>
                                <label for="inv_nombre" class="form-label small fw-semibold mb-1 text-dark">Nombre completo</label>
                                <input type="text" class="form-control form-control-sm" id="inv_nombre"
                                    name="nombre" placeholder="Ej: Dra. María Rivas" required maxlength="80">
                            </div>

                            <div>
                                <label for="inv_email" class="form-label small fw-semibold mb-1 text-dark">Correo institucional</label>
                                <input type="email" class="form-control form-control-sm" id="inv_email"
                                    name="email" placeholder="operador@salud.prueba.ve" required maxlength="120">
                            </div>

                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="inv_cedula" class="form-label small fw-semibold mb-1 text-dark">Cédula de identidad</label>
                                    <input type="text" class="form-control form-control-sm font-monospace" id="inv_cedula"
                                        name="cedula" placeholder="V-12345678" required maxlength="12"
                                        pattern="^[VE]-\d{5,9}$"
                                        title="Formato de cédula válido con prefijo V- o E- (ej. V-12345678)"
                                        autocomplete="off">
                                </div>
                                <div class="col-6">
                                    <label for="inv_telefono" class="form-label small fw-semibold mb-1 text-dark">Teléfono <span class="text-muted fw-normal">(opcional)</span></label>
                                    <input type="tel" class="form-control form-control-sm font-monospace" id="inv_telefono"
                                        name="telefono" placeholder="0414-1234567" maxlength="12"
                                        pattern="^0(2\d{2}|4(12|14|16|24|26))-\d{7}$"
                                        title="Formato nacional de 11 dígitos con operadora (ej. 0414-1234567 o 0251-1234567)"
                                        inputmode="numeric" autocomplete="off">
                                </div>
                            </div>
                        </div>

                        <!-- Divisor sutil -->
                        <div class="border-top my-3"></div>

                        <!-- Bloque 2: Asignación Sanitaria -->
                        <div class="d-flex flex-column gap-2">
                            <div>
                                <label for="inv_rol_id" class="form-label small fw-semibold mb-1 text-dark">Rol en el sistema</label>
                                <select class="form-select form-select-sm" id="inv_rol_id" name="rol_id" required>
                                    <option value="" disabled class="text-muted">Selecciona un rol operativo...</option>
                                    <?php foreach ($rolesCatalogo as $ro): ?>
                                        <option value="<?= (int) $ro['id'] ?>" <?= ((int)$ro['id'] === 2) ? 'selected' : '' ?>>
                                            <?php
                                            if ((int) $ro['id'] === 1) {
                                                echo 'Administrador Central';
                                            } elseif ((int) $ro['id'] === 2) {
                                                echo 'Farmacéutico Operador';
                                            } elseif ((int) $ro['id'] === 3) {
                                                echo 'Auditor Sanitario';
                                            } else {
                                                echo htmlspecialchars($ro['nombre']);
                                            }
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div id="wrap_inv_scope_global" style="display: none;">
                                <div class="text-secondary small bg-light p-2 rounded border border-light-subtle">
                                    Jurisdicción: Red Municipal Completa (Acceso Global)
                                </div>
                            </div>

                            <div id="wrap_inv_centro_salud" style="display: none;">
                                <label for="inv_centro_salud_id" class="form-label small fw-semibold mb-1 text-dark">
                                    Ambulatorio de adscripción
                                </label>
                                <select class="form-select form-select-sm" id="inv_centro_salud_id" name="centro_salud_id">
                                    <option value="">-- Seleccionar Ambulatorio --</option>
                                    <?php foreach ($centrosDisponibles as $cs): ?>
                                        <option value="<?= (int) $cs['id'] ?>">
                                            <?= htmlspecialchars($cs['nombre']) ?> (<?= htmlspecialchars($cs['codigo_sicm']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div id="wrap_inv_matricula_sacs" style="display: none;">
                                <label for="inv_matricula_sacs" class="form-label small fw-semibold mb-1 text-dark">
                                    Matrícula Sanitaria (SACS / MPPS)
                                </label>
                                <input type="text" class="form-control form-control-sm font-monospace" id="inv_matricula_sacs"
                                    name="matricula_sacs" placeholder="SACS-FAR-00000" maxlength="50">
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-white py-2 px-3 border-top d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-link text-secondary text-decoration-none btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary-institucional">
                            Invitar funcionario
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal 2: Editar Funcionario -->
    <div class="modal fade" id="modal-editar-usuario" tabindex="-1" aria-labelledby="modalEditarUsuarioLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">
            <div class="modal-content border-0 shadow">
                <form id="form-editar-usuario" action="procesar.php" method="POST" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="guardar_usuario">
                    <input type="hidden" id="edit_u_id" name="id" value="<?= $usuarioEdicion ? (int) $usuarioEdicion['id'] : '' ?>">

                    <div class="modal-header bg-white py-2.5 px-3 border-bottom">
                        <div>
                            <h6 class="modal-title fw-bold text-dark mb-0" id="modalEditarUsuarioLabel">
                                Editar funcionario
                            </h6>
                            <div class="text-muted" style="font-size: 0.75rem;" id="edit_u_subtitulo">
                                <?php if ($usuarioEdicion): ?>
                                    Estado: <?= ((int)$usuarioEdicion['activo'] === 1 && ($usuarioEdicion['estado_cuenta'] ?? '') === 'INVITADO') ? 'Invitación pendiente' : (((int)$usuarioEdicion['activo'] === 1) ? 'Activo' : 'Suspendido') ?> · <?= htmlspecialchars($usuarioEdicion['email'] ?? '') ?>
                                <?php else: ?>
                                    Actualización de expediente institucional
                                <?php endif; ?>
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>

                    <div class="modal-body p-3">
                        <!-- Bloque 1: Identidad y Contacto -->
                        <div class="d-flex flex-column gap-2">
                            <div>
                                <label for="edit_u_nombre" class="form-label small fw-semibold mb-1 text-dark">Nombre completo</label>
                                <input type="text" class="form-control form-control-sm" id="edit_u_nombre"
                                    name="nombre" placeholder="Ej: Dra. María Rivas" required maxlength="80"
                                    value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['nombre']) : '' ?>">
                            </div>

                            <div>
                                <label for="edit_u_email" class="form-label small fw-semibold mb-1 text-dark">Correo institucional</label>
                                <input type="email" class="form-control form-control-sm" id="edit_u_email"
                                    name="email" placeholder="operador@salud.prueba.ve" required maxlength="120"
                                    value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['email']) : '' ?>">
                            </div>

                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="edit_u_cedula" class="form-label small fw-semibold mb-1 text-dark">Cédula de identidad</label>
                                    <input type="text" class="form-control form-control-sm font-monospace" id="edit_u_cedula"
                                        name="cedula" placeholder="V-12345678" required maxlength="12"
                                        pattern="^[VE]-\d{5,9}$"
                                        title="Formato de cédula válido con prefijo V- o E- (ej. V-12345678)"
                                        autocomplete="off"
                                        value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['cedula'] ?? '') : '' ?>">
                                </div>
                                <div class="col-6">
                                    <label for="edit_u_telefono" class="form-label small fw-semibold mb-1 text-dark">Teléfono <span class="text-muted fw-normal">(opcional)</span></label>
                                    <input type="tel" class="form-control form-control-sm font-monospace" id="edit_u_telefono"
                                        name="telefono" placeholder="0414-1234567" maxlength="12"
                                        pattern="^0(2\d{2}|4(12|14|16|24|26))-\d{7}$"
                                        title="Formato nacional de 11 dígitos con operadora (ej. 0414-1234567 o 0251-1234567)"
                                        inputmode="numeric" autocomplete="off"
                                        value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['telefono'] ?? '') : '' ?>">
                                </div>
                            </div>
                        </div>

                        <!-- Divisor sutil -->
                        <div class="border-top my-3"></div>

                        <!-- Bloque 2: Asignación Sanitaria -->
                        <div class="d-flex flex-column gap-2">
                            <div>
                                <label for="edit_u_rol_id" class="form-label small fw-semibold mb-1 text-dark">Rol en el sistema</label>
                                <input type="hidden" id="edit_u_rol_id_hidden" name="rol_id" value="<?= $usuarioEdicion ? (int)$usuarioEdicion['rol_id'] : '' ?>" <?= ($usuarioEdicion && (int)$usuarioEdicion['id'] === (int)$usuario['id']) ? '' : 'disabled' ?>>
                                <select class="form-select form-select-sm" id="edit_u_rol_id" name="rol_id" required <?= ($usuarioEdicion && (int)$usuarioEdicion['id'] === (int)$usuario['id']) ? 'disabled' : '' ?>>
                                    <option value="" disabled class="text-muted">Selecciona un rol operativo...</option>
                                    <?php foreach ($rolesCatalogo as $ro): ?>
                                        <?php $selR = ($usuarioEdicion && (int) $usuarioEdicion['rol_id'] === (int) $ro['id']) ? 'selected' : ''; ?>
                                        <option value="<?= (int) $ro['id'] ?>" <?= $selR ?>>
                                            <?php
                                            if ((int) $ro['id'] === 1) {
                                                echo 'Administrador Central';
                                            } elseif ((int) $ro['id'] === 2) {
                                                echo 'Farmacéutico Operador';
                                            } elseif ((int) $ro['id'] === 3) {
                                                echo 'Auditor Sanitario';
                                            } else {
                                                echo htmlspecialchars($ro['nombre']);
                                            }
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div id="wrap_edit_rol_bloqueado" class="text-secondary small bg-light p-2 rounded border border-light-subtle mt-1" style="<?= ($usuarioEdicion && (int)$usuarioEdicion['id'] === (int)$usuario['id']) ? 'display: block;' : 'display: none;' ?>">
                                    Rol institucional protegido contra auto-degradación (Anti-Lockout).
                                </div>
                            </div>

                            <div id="wrap_edit_scope_global" style="display: none;">
                                <div class="text-secondary small bg-light p-2 rounded border border-light-subtle">
                                    Jurisdicción: Red Municipal Completa (Acceso Global)
                                </div>
                            </div>

                            <div id="wrap_edit_centro_salud" style="display: none;">
                                <label for="edit_u_centro_salud_id" class="form-label small fw-semibold mb-1 text-dark">
                                    Ambulatorio de adscripción
                                </label>
                                <select class="form-select form-select-sm" id="edit_u_centro_salud_id" name="centro_salud_id">
                                    <option value="">-- Seleccionar Ambulatorio --</option>
                                    <?php foreach ($centrosDisponibles as $cs): ?>
                                        <?php $selC = ($usuarioEdicion && (int) $usuarioEdicion['centro_salud_id'] === (int) $cs['id']) ? 'selected' : ''; ?>
                                        <option value="<?= (int) $cs['id'] ?>" <?= $selC ?>>
                                            <?= htmlspecialchars($cs['nombre']) ?> (<?= htmlspecialchars($cs['codigo_sicm']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div id="wrap_edit_matricula_sacs" style="display: none;">
                                <label for="edit_u_matricula_sacs" class="form-label small fw-semibold mb-1 text-dark">
                                    Matrícula Sanitaria (SACS / MPPS)
                                </label>
                                <input type="text" class="form-control form-control-sm font-monospace" id="edit_u_matricula_sacs"
                                    name="matricula_sacs" placeholder="SACS-FAR-00000" maxlength="50"
                                    value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['matricula_sacs'] ?? '') : '' ?>">
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-white py-2 px-3 border-top d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-link text-secondary text-decoration-none btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary-institucional">
                            Guardar cambios
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Vinculación de campos dinámicos de rol/ambulatorio/SACS y Jurisdicción
    function vincularCamposDinamicos(rolSelectId, wrapCentroId, centroSelectId, wrapSacsId, wrapGlobalId) {
        const rolSelect = document.getElementById(rolSelectId);
        const wrapCentro = document.getElementById(wrapCentroId);
        const centroSelect = document.getElementById(centroSelectId);
        const wrapSacs = document.getElementById(wrapSacsId);
        const wrapGlobal = document.getElementById(wrapGlobalId);

        function actualizar() {
            if (!rolSelect) return;
            const rolVal = parseInt(rolSelect.value, 10);
            const esFarmaceutico = (rolVal === 2);
            const esGlobal = (rolVal === 1 || rolVal === 3);

            if (wrapGlobal) {
                wrapGlobal.style.display = esGlobal ? 'block' : 'none';
            }

            if (wrapCentro && centroSelect) {
                if (esFarmaceutico) {
                    wrapCentro.style.display = 'block';
                    centroSelect.setAttribute('required', 'required');
                } else {
                    wrapCentro.style.display = 'none';
                    centroSelect.removeAttribute('required');
                    centroSelect.value = '';
                }
            }

            if (wrapSacs) {
                if (esFarmaceutico) {
                    wrapSacs.style.display = 'block';
                } else {
                    wrapSacs.style.display = 'none';
                }
            }
        }

        if (rolSelect) {
            rolSelect.addEventListener('change', actualizar);
            actualizar();
        }

        return actualizar;
    }

    const actualizarCamposInv = vincularCamposDinamicos('inv_rol_id', 'wrap_inv_centro_salud', 'inv_centro_salud_id', 'wrap_inv_matricula_sacs', 'wrap_inv_scope_global');
    const actualizarCamposEdit = vincularCamposDinamicos('edit_u_rol_id', 'wrap_edit_centro_salud', 'edit_u_centro_salud_id', 'wrap_edit_matricula_sacs', 'wrap_edit_scope_global');

    // 2. Máscaras de entrada para número telefónico
    function aplicarMascaraTelefono(inputTelId) {
        const inputTel = document.getElementById(inputTelId);
        if (!inputTel) return;

        inputTel.addEventListener('keydown', function (e) {
            const allowed = ['Backspace', 'Delete', 'ArrowLeft', 'ArrowRight', 'Tab', 'Home', 'End'];
            if (allowed.includes(e.key) || e.ctrlKey || e.metaKey) {
                return;
            }
            if (!/[0-9]/.test(e.key)) {
                e.preventDefault();
            }
        });

        inputTel.addEventListener('input', function (e) {
            let digits = e.target.value.replace(/\D/g, '');
            if (digits.startsWith('58')) {
                digits = '0' + digits.substring(2);
            }
            digits = digits.substring(0, 11);
            if (digits.length > 4) {
                e.target.value = digits.substring(0, 4) + '-' + digits.substring(4);
            } else {
                e.target.value = digits;
            }
        });
    }

    aplicarMascaraTelefono('inv_telefono');
    aplicarMascaraTelefono('edit_u_telefono');

    // 3. Máscaras de entrada para cédula de identidad
    function aplicarMascaraCedula(inputCedId) {
        const inputCed = document.getElementById(inputCedId);
        if (!inputCed) return;

        inputCed.addEventListener('input', function (e) {
            let raw = e.target.value.toUpperCase();
            let prefix = 'V-';
            if (raw.startsWith('E')) {
                prefix = 'E-';
            }
            let digits = raw.replace(/\D/g, '').substring(0, 9);
            if (digits.length > 0) {
                e.target.value = prefix + digits;
            } else if (raw === 'E' || raw === 'E-' || raw === 'V' || raw === 'V-') {
                e.target.value = prefix;
            } else {
                e.target.value = '';
            }
        });
    }

    aplicarMascaraCedula('inv_cedula');
    aplicarMascaraCedula('edit_u_cedula');

    // 4. Validación pre-submit contra valores truncados o incompletos
    function aplicarValidacionFormulario(formId, inputTelId, inputCedId) {
        const form = document.getElementById(formId);
        const inputTel = document.getElementById(inputTelId);
        const inputCed = document.getElementById(inputCedId);
        if (!form) return;

        form.addEventListener('submit', function (e) {
            if (inputTel && inputTel.value.trim() !== '') {
                const regexTel = /^0(2\d{2}|4(12|14|16|24|26))-\d{7}$/;
                if (!regexTel.test(inputTel.value.trim())) {
                    e.preventDefault();
                    alert('El número telefónico ingresado no es válido. Debe contener 11 dígitos y código nacional (ej. 0414-1234567 o 0251-1234567).');
                    inputTel.focus();
                    return false;
                }
            }
            if (inputCed && inputCed.value.trim() !== '') {
                const regexCed = /^[VE]-\d{5,9}$/;
                if (!regexCed.test(inputCed.value.trim())) {
                    e.preventDefault();
                    alert('La cédula de identidad debe tener formato V-12345678 o E-12345678.');
                    inputCed.focus();
                    return false;
                }
            }
        });
    }

    aplicarValidacionFormulario('form-nuevo-usuario', 'inv_telefono', 'inv_cedula');
    aplicarValidacionFormulario('form-editar-usuario', 'edit_u_telefono', 'edit_u_cedula');

    // 5. Precarga reactiva de datos al pulsar botón "Editar" en la tabla
    document.querySelectorAll('.btn-editar-usuario').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const cedula = this.getAttribute('data-cedula') || '';
            const nombre = this.getAttribute('data-nombre') || '';
            const email = this.getAttribute('data-email') || '';
            const telefono = this.getAttribute('data-telefono') || '';
            const rolId = this.getAttribute('data-rol-id') || '';
            const centroId = this.getAttribute('data-centro-id') || '';
            const matricula = this.getAttribute('data-matricula-sacs') || '';
            const estado = this.getAttribute('data-estado') || '';
            const esPropio = (this.getAttribute('data-es-propio') === '1');

            const editId = document.getElementById('edit_u_id');
            const editCed = document.getElementById('edit_u_cedula');
            const editNom = document.getElementById('edit_u_nombre');
            const editEmail = document.getElementById('edit_u_email');
            const editTel = document.getElementById('edit_u_telefono');
            const editRol = document.getElementById('edit_u_rol_id');
            const editRolHidden = document.getElementById('edit_u_rol_id_hidden');
            const wrapRolBloqueado = document.getElementById('wrap_edit_rol_bloqueado');
            const editCentro = document.getElementById('edit_u_centro_salud_id');
            const editMat = document.getElementById('edit_u_matricula_sacs');
            const editSubtitulo = document.getElementById('edit_u_subtitulo');

            if (editId) editId.value = id;
            if (editCed) editCed.value = cedula;
            if (editNom) editNom.value = nombre;
            if (editEmail) editEmail.value = email;
            if (editTel) editTel.value = telefono;
            if (editRolHidden) {
                editRolHidden.value = rolId;
                editRolHidden.disabled = !esPropio;
            }
            if (editRol) {
                editRol.value = rolId;
                editRol.disabled = esPropio;
            }
            if (wrapRolBloqueado) {
                wrapRolBloqueado.style.display = esPropio ? 'block' : 'none';
            }
            if (editCentro) editCentro.value = centroId;
            if (editMat) editMat.value = matricula;
            if (editSubtitulo) {
                editSubtitulo.textContent = 'Estado: ' + estado + (email ? ' · ' + email : '');
            }

            if (typeof actualizarCamposEdit === 'function') {
                actualizarCamposEdit();
            }

            const modalEl = document.getElementById('modal-editar-usuario');
            if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        });
    });

    // 6. Si se solicitó edición por parámetro GET (?editar_u=ID), abrir modal automáticamente
    <?php if ($usuarioEdicion): ?>
    const modalEditarEl = document.getElementById('modal-editar-usuario');
    if (modalEditarEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEditarEl).show();
    }
    <?php endif; ?>
});

// Función para cambiar filtro de estado
function cambiarFiltroEstado(nuevoEstado) {
    const inputFiltro = document.getElementById('filtro_estado_u');
    if (inputFiltro) {
        inputFiltro.value = nuevoEstado;
        document.getElementById('form-filtro-usuarios').submit();
    }
}

// Función para copiar enlace de invitación al portapapeles
function copiarEnlaceInvitacion(btn) {
    const inp = document.getElementById('input_enlace_invitacion');
    if (!inp) return;
    navigator.clipboard.writeText(inp.value).then(function () {
        const txtOriginal = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2"></i> Enlace Copiado';
        btn.classList.replace('btn-success', 'btn-outline-success');
        setTimeout(function () {
            btn.innerHTML = txtOriginal;
            btn.classList.replace('btn-outline-success', 'btn-success');
        }, 2000);
    }).catch(function () {
        inp.select();
        document.execCommand('copy');
    });
}
</script>
