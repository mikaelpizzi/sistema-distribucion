<?php
// src/views/tabs/tab_usuarios.php
// SICM | Módulo Autosuficiente: Operadores y Roles
declare(strict_types=1);

if (!tienePermiso('USR_VER')) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/../../helpers/mailer.php';

$moduloNombre = 'Operadores y Roles';
$seccionNombre = 'Seguridad y Control';

$ultimoEnlaceInvitacion = obtenerUltimoEnlaceGenerado();

$filtroEstadoU = $_GET['estado_u'] ?? 'activos';
$filtroRolU = filter_input(INPUT_GET, 'rol_u', FILTER_VALIDATE_INT) ?: null;
$busquedaU = trim($_GET['q_u'] ?? '');
$condU = [];
$paramsU = [];

if ($filtroEstadoU === 'activos') {
    $condU[] = "(u.activo = 1 AND (u.estado_cuenta = 'ACTIVO' OR u.estado_cuenta IS NULL))";
} elseif ($filtroEstadoU === 'pendientes') {
    $condU[] = "u.estado_cuenta = 'INVITADO'";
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
");
$stmtUsers->execute($paramsU);
$listaUsuarios = $stmtUsers->fetchAll();

// Conteos globales para los filtros segmentados
$conteoActivos = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE activo = 1 AND (estado_cuenta = 'ACTIVO' OR estado_cuenta IS NULL)")->fetchColumn();
$conteoPendientes = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE estado_cuenta = 'INVITADO'")->fetchColumn();
$conteoSuspendidos = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE activo = 0 OR estado_cuenta = 'SUSPENDIDO'")->fetchColumn();
$conteoTodos = (int) $pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();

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
.btn-filter-group .btn {
    font-size: 0.78rem;
    font-weight: 500;
}
.sicm-table th {
    font-weight: 600;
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

        <!-- Barra Superior de Control Unificada -->
        <div class="card-sicm shadow-sm mb-3">
            <div class="p-3">
                <form method="GET" action="index.php" id="form-filtro-usuarios" class="d-flex flex-wrap align-items-center justify-content-between gap-3 m-0">
                    <input type="hidden" name="tab" value="usuarios">
                    <input type="hidden" name="estado_u" id="filtro_estado_u" value="<?= htmlspecialchars($filtroEstadoU) ?>">

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <!-- Filtros de estado segmentados tipo pill -->
                        <div class="btn-group btn-group-sm btn-filter-group" role="group" aria-label="Filtro de Estado">
                            <button type="button" class="btn btn-outline-secondary <?= $filtroEstadoU === 'activos' ? 'active' : '' ?>" onclick="cambiarFiltroEstado('activos')">
                                Activos <span class="badge bg-secondary-subtle text-secondary ms-1 font-monospace"><?= $conteoActivos ?></span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary <?= $filtroEstadoU === 'pendientes' ? 'active' : '' ?>" onclick="cambiarFiltroEstado('pendientes')">
                                Pendientes <span class="badge bg-secondary-subtle text-secondary ms-1 font-monospace"><?= $conteoPendientes ?></span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary <?= $filtroEstadoU === 'suspendidos' ? 'active' : '' ?>" onclick="cambiarFiltroEstado('suspendidos')">
                                Suspendidos <span class="badge bg-secondary-subtle text-secondary ms-1 font-monospace"><?= $conteoSuspendidos ?></span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary <?= $filtroEstadoU === 'todos' ? 'active' : '' ?>" onclick="cambiarFiltroEstado('todos')">
                                Todos <span class="badge bg-secondary-subtle text-secondary ms-1 font-monospace"><?= $conteoTodos ?></span>
                            </button>
                        </div>

                        <!-- Selector compacto de filtro por Rol -->
                        <div style="min-width: 175px;">
                            <select name="rol_u" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="">Todos los Roles</option>
                                <?php foreach ($rolesCatalogo as $ro): ?>
                                    <?php
                                    $rolOpt = presenterRol((int)$ro['id'], $ro['nombre']);
                                    ?>
                                    <option value="<?= (int) $ro['id'] ?>" <?= ($filtroRolU === (int) $ro['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($rolOpt['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Buscador con lupa -->
                        <div class="input-group input-group-sm" style="width: 250px;">
                            <span class="input-group-text bg-light text-muted border-end-0">
                                <i class="bi bi-search"></i>
                            </span>
                            <input type="text" name="q_u" class="form-control border-start-0" placeholder="Nombre, cédula o correo..." value="<?= htmlspecialchars($busquedaU) ?>">
                            <?php if ($busquedaU !== ''): ?>
                                <a href="index.php?tab=usuarios&estado_u=<?= htmlspecialchars($filtroEstadoU) ?><?= $filtroRolU ? '&rol_u=' . (int)$filtroRolU : '' ?>" class="btn btn-outline-secondary" title="Limpiar búsqueda">✕</a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Botón principal de acción -->
                    <?php if (tienePermiso('USR_GESTIONAR')): ?>
                        <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold d-inline-flex align-items-center gap-1.5 shadow-sm" data-bs-toggle="modal" data-bs-target="#modal-nuevo-usuario">
                            <i class="bi bi-person-plus"></i> Invitar Funcionario
                        </button>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- Tabla de Padrón de Operadores al 100% de Ancho -->
        <div class="card-sicm shadow-sm">
            <div class="card-header-sicm d-flex flex-wrap justify-content-between align-items-center py-2 px-3 gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold text-dark">Padrón de Operadores y Seguridad</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace" style="font-size: 0.74rem;">
                        <?= count($listaUsuarios) ?> <?= count($listaUsuarios) === 1 ? 'operador' : 'operadores' ?>
                    </span>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 sicm-table" style="font-size: 0.82rem;">
                    <thead class="table-light text-secondary text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.03em;">
                        <tr>
                            <th style="min-width: 220px;">Funcionario</th>
                            <th style="min-width: 210px;">Contacto</th>
                            <th style="min-width: 170px;">Rol</th>
                            <th style="min-width: 240px;">Jurisdicción / Sede</th>
                            <th style="min-width: 140px;">Estado</th>
                            <th style="min-width: 120px;" class="text-end pe-3">Acciones</th>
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
                                $esInactivo = ((int) $u['activo'] === 0 || ($u['estado_cuenta'] ?? '') === 'SUSPENDIDO');
                                $esInvitado = (!$esInactivo && ($u['estado_cuenta'] ?? '') === 'INVITADO');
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
                                        <div class="text-dark font-monospace text-truncate" style="max-width: 220px; font-size: 0.78rem;" title="<?= htmlspecialchars($u['email']) ?>">
                                            <?= htmlspecialchars($u['email']) ?>
                                        </div>
                                        <?php if (!empty($u['telefono'])): ?>
                                            <div class="text-secondary font-monospace" style="font-size: 0.74rem;">
                                                <i class="bi bi-telephone text-muted me-1"></i><?= htmlspecialchars((string) $u['telefono']) ?>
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
                                        <?php if ($esInactivo): ?>
                                            <span class="d-inline-flex align-items-center gap-1.5 text-secondary" style="font-size: 0.78rem;">
                                                <span class="rounded-circle bg-secondary" style="width: 7px; height: 7px; display: inline-block;"></span>
                                                <span>Suspendido</span>
                                            </span>
                                        <?php elseif ($esInvitado): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle d-inline-flex align-items-center gap-1.5" style="font-size: 0.74rem; font-weight: 500;">
                                                <span class="rounded-circle bg-warning" style="width: 7px; height: 7px; display: inline-block;"></span>
                                                <span>Invitación Pendiente</span>
                                            </span>
                                        <?php else: ?>
                                            <span class="d-inline-flex align-items-center gap-1.5 text-success" style="font-size: 0.78rem;">
                                                <span class="rounded-circle bg-success" style="width: 7px; height: 7px; display: inline-block;"></span>
                                                <span class="fw-semibold">Activo</span>
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Columna 6: Acciones -->
                                    <td class="text-end pe-3">
                                        <div class="d-flex justify-content-end align-items-center gap-1">
                                            <?php if (tienePermiso('USR_GESTIONAR')): ?>
                                                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-editar-usuario"
                                                    style="font-size: 0.75rem;"
                                                    data-id="<?= (int) $u['id'] ?>"
                                                    data-cedula="<?= htmlspecialchars($u['cedula'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                    data-nombre="<?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-email="<?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-telefono="<?= htmlspecialchars($u['telefono'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                    data-rol-id="<?= (int) $u['rol_id'] ?>"
                                                    data-centro-id="<?= (int) ($u['centro_salud_id'] ?? 0) ?>"
                                                    data-matricula-sacs="<?= htmlspecialchars($u['matricula_sacs'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                                    Editar
                                                </button>
                                            <?php endif; ?>

                                            <div class="dropdown d-inline-block">
                                                <button class="btn btn-outline-secondary btn-sm py-0 px-1 dropdown-toggle dropdown-toggle-no-caret"
                                                    type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Más opciones"
                                                    style="font-size: 0.75rem; line-height: 1.5;">
                                                    <i class="bi bi-three-dots"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end shadow-sm border" style="font-size: 0.80rem;">
                                                    <?php if (tienePermiso('USR_GESTIONAR') && $esInvitado): ?>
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
                                                        <?php if (!$esInactivo): ?>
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
        </div>

    </div>
</div>

<?php if (tienePermiso('USR_GESTIONAR')): ?>
    <!-- Modal 1: Invitar Nuevo Funcionario -->
    <div class="modal fade" id="modal-nuevo-usuario" tabindex="-1" aria-labelledby="modalNuevoUsuarioLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <form id="form-nuevo-usuario" action="procesar.php" method="POST" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="guardar_usuario">

                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark" id="modalNuevoUsuarioLabel">
                            <i class="bi bi-person-plus me-1 text-primary"></i> Invitar Funcionario al Sistema
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>

                    <div class="modal-body p-3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="inv_cedula" class="form-label small fw-semibold mb-1">Cédula de Identidad <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm font-monospace" id="inv_cedula"
                                    name="cedula" placeholder="V-12345678" required maxlength="12"
                                    pattern="^[VE]-\d{5,9}$"
                                    title="Formato de cédula válido con prefijo V- o E- (ej. V-12345678)"
                                    autocomplete="off">
                            </div>

                            <div class="col-md-6">
                                <label for="inv_nombre" class="form-label small fw-semibold mb-1">Nombre Completo del Funcionario <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="inv_nombre"
                                    name="nombre" placeholder="Ej: Dra. María Rivas" required maxlength="80">
                            </div>

                            <div class="col-md-6">
                                <label for="inv_email" class="form-label small fw-semibold mb-1">Correo Institucional Oficial <span class="text-danger">*</span></label>
                                <input type="email" class="form-control form-control-sm" id="inv_email"
                                    name="email" placeholder="ej: mrivas@salud.prueba.ve" required maxlength="120">
                            </div>

                            <div class="col-md-6">
                                <label for="inv_telefono" class="form-label small fw-semibold mb-1">Número Telefónico <span class="text-muted fw-normal">(Opcional)</span></label>
                                <input type="tel" class="form-control form-control-sm font-monospace" id="inv_telefono"
                                    name="telefono" placeholder="Ej: 0414-1234567" maxlength="12"
                                    pattern="^0(2\d{2}|4(12|14|16|24|26))-\d{7}$"
                                    title="Formato nacional de 11 dígitos con operadora (ej. 0414-1234567 o 0251-1234567)"
                                    inputmode="numeric" autocomplete="off">
                                <div class="text-muted" style="font-size: 0.70rem;">Formato nacional (ej: 0414-1234567 o 0251-1234567)</div>
                            </div>

                            <div class="col-md-6">
                                <label for="inv_rol_id" class="form-label small fw-semibold mb-1">Rol Operativo <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" id="inv_rol_id" name="rol_id" required>
                                    <option value="">-- Seleccionar Rol --</option>
                                    <?php foreach ($rolesCatalogo as $ro): ?>
                                        <option value="<?= (int) $ro['id'] ?>">
                                            <?php
                                            if ((int) $ro['id'] === 1) {
                                                echo 'Administrador Central (Acceso Global)';
                                            } elseif ((int) $ro['id'] === 2) {
                                                echo 'Farmacéutico Operador (Dispensación Sectorial)';
                                            } elseif ((int) $ro['id'] === 3) {
                                                echo 'Auditor Sanitario (Control Forense)';
                                            } else {
                                                echo htmlspecialchars($ro['nombre']) . (!empty($ro['descripcion']) ? ' - ' . htmlspecialchars($ro['descripcion']) : ' [Personalizado]');
                                            }
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6" id="wrap_inv_centro_salud" style="display: none;">
                                <label for="inv_centro_salud_id" class="form-label small fw-semibold mb-1">
                                    Ambulatorio de Adscripción <span class="text-danger">*</span>
                                </label>
                                <select class="form-select form-select-sm" id="inv_centro_salud_id" name="centro_salud_id">
                                    <option value="">-- Seleccionar Ambulatorio --</option>
                                    <?php foreach ($centrosDisponibles as $cs): ?>
                                        <option value="<?= (int) $cs['id'] ?>">
                                            <?= htmlspecialchars($cs['nombre']) ?> (<?= htmlspecialchars($cs['codigo_sicm']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="text-muted" style="font-size: 0.70rem;">
                                    Delimita la visibilidad estricta de inventario y dispensación del farmaceuta.
                                </div>
                            </div>

                            <div class="col-md-6" id="wrap_inv_matricula_sacs" style="display: none;">
                                <label for="inv_matricula_sacs" class="form-label small fw-semibold mb-1">
                                    Matrícula SACS / MPPS <span class="text-muted fw-normal">(Facultativo)</span>
                                </label>
                                <input type="text" class="form-control form-control-sm font-monospace" id="inv_matricula_sacs"
                                    name="matricula_sacs" placeholder="SACS-FAR-00000" maxlength="50">
                                <div class="text-muted" style="font-size: 0.70rem;">
                                    Registro sanitario oficial para profesionales farmacéuticos y médicos.
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-light border border-secondary-subtle py-2 px-3 mt-3 mb-0" style="font-size: 0.74rem;">
                            <i class="bi bi-shield-check text-primary me-1"></i>
                            El sistema generará una credencial efímera de activación válida por 48 horas sin requerir que el administrador conozca la contraseña personal del funcionario.
                        </div>
                    </div>

                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                            <i class="bi bi-person-plus me-1"></i> Invitar Funcionario y Generar Acceso
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal 2: Editar Funcionario -->
    <div class="modal fade" id="modal-editar-usuario" tabindex="-1" aria-labelledby="modalEditarUsuarioLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <form id="form-editar-usuario" action="procesar.php" method="POST" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="guardar_usuario">
                    <input type="hidden" id="edit_u_id" name="id" value="<?= $usuarioEdicion ? (int) $usuarioEdicion['id'] : '' ?>">

                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark" id="modalEditarUsuarioLabel">
                            <i class="bi bi-pencil-square me-1 text-primary"></i> Editar Datos del Funcionario
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>

                    <div class="modal-body p-3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="edit_u_cedula" class="form-label small fw-semibold mb-1">Cédula de Identidad <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm font-monospace" id="edit_u_cedula"
                                    name="cedula" placeholder="V-12345678" required maxlength="12"
                                    pattern="^[VE]-\d{5,9}$"
                                    title="Formato de cédula válido con prefijo V- o E- (ej. V-12345678)"
                                    autocomplete="off"
                                    value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['cedula'] ?? '') : '' ?>">
                            </div>

                            <div class="col-md-6">
                                <label for="edit_u_nombre" class="form-label small fw-semibold mb-1">Nombre Completo del Funcionario <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="edit_u_nombre"
                                    name="nombre" placeholder="Ej: Dra. María Rivas" required maxlength="80"
                                    value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['nombre']) : '' ?>">
                            </div>

                            <div class="col-md-6">
                                <label for="edit_u_email" class="form-label small fw-semibold mb-1">Correo Institucional Oficial <span class="text-danger">*</span></label>
                                <input type="email" class="form-control form-control-sm" id="edit_u_email"
                                    name="email" placeholder="ej: mrivas@salud.prueba.ve" required maxlength="120"
                                    value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['email']) : '' ?>">
                            </div>

                            <div class="col-md-6">
                                <label for="edit_u_telefono" class="form-label small fw-semibold mb-1">Número Telefónico <span class="text-muted fw-normal">(Opcional)</span></label>
                                <input type="tel" class="form-control form-control-sm font-monospace" id="edit_u_telefono"
                                    name="telefono" placeholder="Ej: 0414-1234567" maxlength="12"
                                    pattern="^0(2\d{2}|4(12|14|16|24|26))-\d{7}$"
                                    title="Formato nacional de 11 dígitos con operadora (ej. 0414-1234567 o 0251-1234567)"
                                    inputmode="numeric" autocomplete="off"
                                    value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['telefono'] ?? '') : '' ?>">
                                <div class="text-muted" style="font-size: 0.70rem;">Formato nacional (ej: 0414-1234567 o 0251-1234567)</div>
                            </div>

                            <div class="col-md-6">
                                <label for="edit_u_rol_id" class="form-label small fw-semibold mb-1">Rol Operativo <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" id="edit_u_rol_id" name="rol_id" required>
                                    <option value="">-- Seleccionar Rol --</option>
                                    <?php foreach ($rolesCatalogo as $ro): ?>
                                        <?php $selR = ($usuarioEdicion && (int) $usuarioEdicion['rol_id'] === (int) $ro['id']) ? 'selected' : ''; ?>
                                        <option value="<?= (int) $ro['id'] ?>" <?= $selR ?>>
                                            <?php
                                            if ((int) $ro['id'] === 1) {
                                                echo 'Administrador Central (Acceso Global)';
                                            } elseif ((int) $ro['id'] === 2) {
                                                echo 'Farmacéutico Operador (Dispensación Sectorial)';
                                            } elseif ((int) $ro['id'] === 3) {
                                                echo 'Auditor Sanitario (Control Forense)';
                                            } else {
                                                echo htmlspecialchars($ro['nombre']) . (!empty($ro['descripcion']) ? ' - ' . htmlspecialchars($ro['descripcion']) : ' [Personalizado]');
                                            }
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6" id="wrap_edit_centro_salud" style="display: none;">
                                <label for="edit_u_centro_salud_id" class="form-label small fw-semibold mb-1">
                                    Ambulatorio de Adscripción <span class="text-danger">*</span>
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
                                <div class="text-muted" style="font-size: 0.70rem;">
                                    Delimita la visibilidad estricta de inventario y dispensación del farmaceuta.
                                </div>
                            </div>

                            <div class="col-md-6" id="wrap_edit_matricula_sacs" style="display: none;">
                                <label for="edit_u_matricula_sacs" class="form-label small fw-semibold mb-1">
                                    Matrícula SACS / MPPS <span class="text-muted fw-normal">(Facultativo)</span>
                                </label>
                                <input type="text" class="form-control form-control-sm font-monospace" id="edit_u_matricula_sacs"
                                    name="matricula_sacs" placeholder="SACS-FAR-00000" maxlength="50"
                                    value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['matricula_sacs'] ?? '') : '' ?>">
                                <div class="text-muted" style="font-size: 0.70rem;">
                                    Registro sanitario oficial para profesionales farmacéuticos y médicos.
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label for="edit_u_password" class="form-label small fw-semibold mb-1">
                                    Contraseña <span class="text-muted fw-normal">(Opcional / Forzar nueva clave)</span>
                                </label>
                                <input type="password" class="form-control form-control-sm" id="edit_u_password"
                                    name="password" placeholder="Dejar en blanco para conservar clave actual" maxlength="72">
                                <div class="text-muted" style="font-size: 0.70rem;">
                                    Solo modifique este campo si requiere restablecer administrativamente la credencial.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                            <i class="bi bi-save me-1"></i> Guardar Cambios
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Vinculación de campos dinámicos de rol/ambulatorio/SACS
    function vincularCamposDinamicos(rolSelectId, wrapCentroId, centroSelectId, wrapSacsId) {
        const rolSelect = document.getElementById(rolSelectId);
        const wrapCentro = document.getElementById(wrapCentroId);
        const centroSelect = document.getElementById(centroSelectId);
        const wrapSacs = document.getElementById(wrapSacsId);

        function actualizar() {
            if (!rolSelect) return;
            const rolVal = parseInt(rolSelect.value, 10);
            const optText = rolSelect.options[rolSelect.selectedIndex]?.text.toLowerCase() || '';
            const esFacultativo = (rolVal === 2) || optText.includes('farmac') || optText.includes('médic') || optText.includes('facultativ');

            if (wrapCentro && centroSelect) {
                if (rolVal === 2) {
                    wrapCentro.style.display = 'block';
                    centroSelect.setAttribute('required', 'required');
                } else {
                    wrapCentro.style.display = 'none';
                    centroSelect.removeAttribute('required');
                }
            }

            if (wrapSacs) {
                if (esFacultativo) {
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

    const actualizarCamposInv = vincularCamposDinamicos('inv_rol_id', 'wrap_inv_centro_salud', 'inv_centro_salud_id', 'wrap_inv_matricula_sacs');
    const actualizarCamposEdit = vincularCamposDinamicos('edit_u_rol_id', 'wrap_edit_centro_salud', 'edit_u_centro_salud_id', 'wrap_edit_matricula_sacs');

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

            const editId = document.getElementById('edit_u_id');
            const editCed = document.getElementById('edit_u_cedula');
            const editNom = document.getElementById('edit_u_nombre');
            const editEmail = document.getElementById('edit_u_email');
            const editTel = document.getElementById('edit_u_telefono');
            const editRol = document.getElementById('edit_u_rol_id');
            const editCentro = document.getElementById('edit_u_centro_salud_id');
            const editMat = document.getElementById('edit_u_matricula_sacs');
            const editPass = document.getElementById('edit_u_password');

            if (editId) editId.value = id;
            if (editCed) editCed.value = cedula;
            if (editNom) editNom.value = nombre;
            if (editEmail) editEmail.value = email;
            if (editTel) editTel.value = telefono;
            if (editRol) editRol.value = rolId;
            if (editCentro) editCentro.value = centroId;
            if (editMat) editMat.value = matricula;
            if (editPass) editPass.value = '';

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
