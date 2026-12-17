<?php
// src/views/tabs/tab_centros.php
// SICM | Módulo Autosuficiente: Red de Ambulatorios
declare(strict_types=1);

$moduloNombre = $puedeVerTodaLaRed ? 'Red de Ambulatorios' : 'Mi Ambulatorio';
$seccionNombre = 'Farmacia y Sedes';

$filtroEstado = inputStr($_GET, 'estado', 'activos');
$busqueda = trim(inputStr($_GET, 'q'));
$filtroTipoCentroId = filter_input(INPUT_GET, 'tipo_centro_id', FILTER_VALIDATE_INT);

// Conteo total consolidado para badges de cabecera
$kpiCentros = $pdo->query("
    SELECT SUM(CASE WHEN activo = 1 THEN 1 ELSE 0 END) AS total_operativos,
           SUM(CASE WHEN activo = 0 THEN 1 ELSE 0 END) AS total_inactivos
    FROM centros_salud
")->fetch(PDO::FETCH_ASSOC) ?: [];
$totalOperativos = (int) ($kpiCentros['total_operativos'] ?? 0);
$totalInactivos = (int) ($kpiCentros['total_inactivos'] ?? 0);

$condiciones = [];
$params = [];

// Política de Lectura: Jurisdicción asistencial central o ambulatorio asignado
if (!$puedeVerTodaLaRed) {
    $condiciones[] = 'c.id = :mi_centro_id';
    $params[':mi_centro_id'] = $centroUsuarioId;
} else {
    if ($filtroEstado === 'inactivos') {
        $condiciones[] = 'c.activo = 0';
    } elseif ($filtroEstado === 'todos') {
        // Sin restricción de estado
    } else {
        $condiciones[] = 'c.activo = 1';
    }
}

if ($filtroTipoCentroId) {
    $condiciones[] = 'c.tipo_centro_id = :tipo_id';
    $params[':tipo_id'] = $filtroTipoCentroId;
}

if ($busqueda !== '') {
    $likeCentro = '%' . escapeLike($busqueda) . '%';
    $condiciones[] = '(c.nombre LIKE :q1 OR c.codigo_sicm LIKE :q2 OR c.direccion LIKE :q3 OR c.medico_director LIKE :q4)';
    $params[':q1'] = $likeCentro;
    $params[':q2'] = $likeCentro;
    $params[':q3'] = $likeCentro;
    $params[':q4'] = $likeCentro;
}

$whereSql = !empty($condiciones) ? 'WHERE ' . implode(' AND ', $condiciones) : '';
$stmtCountCentros = $pdo->prepare("SELECT COUNT(*) FROM vw_centros_salud c {$whereSql}");
$stmtCountCentros->execute($params);
$totalCentrosFiltrados = (int) $stmtCountCentros->fetchColumn();

$limiteCentros = 20;
$paginaCentro = max(1, (int) ($_GET['p_centro'] ?? 1));
$totalPaginasCentros = max(1, (int) ceil($totalCentrosFiltrados / $limiteCentros));
$paginaCentro = min($paginaCentro, $totalPaginasCentros);
$offsetCentros = ($paginaCentro - 1) * $limiteCentros;

$stmtCentros = $pdo->prepare("SELECT c.id, c.codigo_sicm, c.nombre, c.tipo_centro_id, c.tipo_nombre, c.tipo_codigo,
                                     c.medico_director, c.horario_atencion, c.direccion, c.telefono_principal, c.activo
                              FROM vw_centros_salud c {$whereSql} ORDER BY c.id DESC LIMIT :lim OFFSET :off");
foreach ($params as $k => $v) {
    $stmtCentros->bindValue($k, $v);
}
$stmtCentros->bindValue(':lim', $limiteCentros, PDO::PARAM_INT);
$stmtCentros->bindValue(':off', $offsetCentros, PDO::PARAM_INT);
$stmtCentros->execute();
$centros = $stmtCentros->fetchAll();

// Recursos asignados por centro (N:M)
$recursosPorCentro = [];
if (!empty($centros)) {
    $centroIds = array_map(fn($c) => (int) $c['id'], $centros);
    $placeholders = implode(',', array_fill(0, count($centroIds), '?'));
    $stmtRA = $pdo->prepare("SELECT cr.centro_salud_id, ro.nombre, ro.codigo
                             FROM centro_recursos cr
                             INNER JOIN recursos_operativos ro ON ro.id = cr.recurso_id
                             WHERE cr.operativo = 1 AND cr.centro_salud_id IN ({$placeholders})
                             ORDER BY ro.id ASC");
    $stmtRA->execute($centroIds);
    while ($r = $stmtRA->fetch()) {
        $recursosPorCentro[(int) $r['centro_salud_id']][] = [
            'nombre' => $r['nombre'],
            'codigo' => $r['codigo'] ?? ''
        ];
    }
}

// Catálogos para el formulario
$tiposCentro = $pdo->query("SELECT id, codigo, nombre FROM tipos_centro_salud WHERE activo = 1 ORDER BY id ASC")->fetchAll();
$catalogoRecursosActivos = $pdo->query("SELECT id, nombre, descripcion, codigo FROM recursos_operativos WHERE activo = 1 ORDER BY id ASC")->fetchAll();

// Modo Edición
$centroEdicion = null;
$recursosEdicionIds = [];
$editarId = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
if ($editarId) {
    $stmtEd = $pdo->prepare("SELECT * FROM centros_salud WHERE id = :id");
    $stmtEd->execute([':id' => $editarId]);
    $centroEdicion = $stmtEd->fetch();
    if ($centroEdicion) {
        $stmtRecEd = $pdo->prepare("SELECT recurso_id FROM centro_recursos WHERE centro_salud_id = :id");
        $stmtRecEd->execute([':id' => $editarId]);
        $recursosEdicionIds = array_map('intval', $stmtRecEd->fetchAll(PDO::FETCH_COLUMN));
    }
}
?>

<?php if (!$puedeVerTodaLaRed): ?>
    <?php $miCentro = $centros[0] ?? null; ?>
    <!-- Ficha de Jurisdicción para Operador Local -->
    <div class="card-sicm border rounded bg-white shadow-xs mb-3">
        <div class="card-header-sicm bg-white border-bottom p-3 d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark"><i class="bi bi-geo-alt-fill text-primary me-1"></i> Jurisdicción
                Asignada</span>
            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle font-monospace"
                style="font-size:0.72rem;"><?= htmlspecialchars((string) ($usuario['rol_nombre'] ?? 'Operador Sanitario Local')) ?></span>
        </div>
        <div class="p-3">
            <div class="row g-3">
                <div class="col-md-4">
                    <span class="text-muted small">Ambulatorio Asignado:</span>
                    <div class="fw-bold text-dark fs-6">
                        <?= htmlspecialchars($miCentro['nombre'] ?? ($usuario['centro_nombre'] ?? 'No asignado')) ?></div>
                    <?php if ($miCentro): ?>
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                            <span class="badge bg-dark-subtle text-dark border font-monospace"
                                style="font-size: 0.7rem;"><?= htmlspecialchars((string) $miCentro['codigo_sicm']) ?></span>
                            <span
                                class="text-muted small"><?= htmlspecialchars((string) ($miCentro['tipo_centro_nombre'] ?? '')) ?></span>
                        </div>
                        <div class="text-muted small mt-2">
                            <i
                                class="bi bi-geo-alt me-1"></i><?= htmlspecialchars((string) ($miCentro['direccion'] ?? 'Sin dirección registrada')) ?>
                        </div>
                        <?php if (!empty($miCentro['telefono_principal'])): ?>
                            <div class="text-muted small mt-1">
                                <i class="bi bi-telephone me-1"></i><?= htmlspecialchars((string) $miCentro['telefono_principal']) ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <span class="text-muted small">Funcionario Responsable:</span>
                    <div class="fw-semibold text-dark"><?= htmlspecialchars($usuario['nombre']) ?></div>
                    <div class="text-muted small font-monospace"><?= htmlspecialchars($usuario['email']) ?></div>
                    <?php if ($miCentro && (!empty($miCentro['director_medico']) || !empty($miCentro['horario_atencion']))): ?>
                        <div class="mt-2 pt-2 border-top">
                            <?php if (!empty($miCentro['director_medico'])): ?>
                                <div class="small text-dark">
                                    <span class="text-muted">Director Médico:</span>
                                    <?= htmlspecialchars((string) $miCentro['director_medico']) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($miCentro['horario_atencion'])): ?>
                                <div class="small text-muted"><?= htmlspecialchars((string) $miCentro['horario_atencion']) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <div class="p-2 bg-light border rounded small text-secondary" style="font-size: 0.74rem;">
                        <strong>Alcance Operativo:</strong>
                        <ul class="mb-0 ps-3 mt-1">
                            <li>Consulta de lotes e inventario de su sede.</li>
                            <li>Recepción de insumos por caducidad.</li>
                            <li>Dispensación controlada a pacientes.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- Contenedor Principal Blanco de Diseño Limpio (1 Sola Vista) -->
    <div class="card-sicm border rounded bg-white shadow-xs">
        <!-- Cabecera Superior con Pestañas Blancas Institucionales (15px, borde inferior activo) -->
        <div class="px-3 pt-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2 bg-white">
            <ul class="card-sicm-tabs-nav">
                <li>
                    <a href="index.php?tab=centros&estado=activos<?= $busqueda !== '' ? '&q=' . urlencode($busqueda) : '' ?><?= $filtroTipoCentroId ? '&tipo_centro_id=' . (int) $filtroTipoCentroId : '' ?>"
                        class="card-sicm-tab-link <?= $filtroEstado === 'activos' ? 'active' : '' ?>">
                        Ambulatorios Activos <span class="card-sicm-tab-badge"><?= number_format($totalOperativos) ?></span>
                    </a>
                </li>
                <li>
                    <a href="index.php?tab=centros&estado=inactivos<?= $busqueda !== '' ? '&q=' . urlencode($busqueda) : '' ?><?= $filtroTipoCentroId ? '&tipo_centro_id=' . (int) $filtroTipoCentroId : '' ?>"
                        class="card-sicm-tab-link <?= $filtroEstado === 'inactivos' ? 'active' : '' ?>">
                        Inactivos <span class="card-sicm-tab-badge"><?= number_format($totalInactivos) ?></span>
                    </a>
                </li>
            </ul>
            <div class="pb-2">
                <?php if (tienePermiso('CENTROS_CREAR')): ?>
                    <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal"
                        data-bs-target="#modalCentro">
                        <i class="bi bi-plus-lg"></i> Nuevo Ambulatorio
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Barra de Filtros en 1 Sola Fila Horizontal Limpia -->
        <div class="px-3 py-2 bg-light-subtle border-bottom">
            <form method="GET" action="index.php" class="d-flex flex-wrap align-items-center gap-2 m-0">
                <input type="hidden" name="tab" value="centros">
                <input type="hidden" name="estado" value="<?= htmlspecialchars($filtroEstado) ?>">

                <div class="input-group input-group-sm sicm-search-box">
                    <span class="input-group-text bg-white text-muted border-end-0"><i class="bi bi-search"></i></span>
                    <input type="text" name="q" class="form-control border-start-0"
                        placeholder="Buscar ambulatorio, código, director..." value="<?= htmlspecialchars($busqueda) ?>">
                    <button type="submit" class="btn btn-outline-secondary border-start-0 bg-white text-secondary"
                        title="Buscar"><i class="bi bi-arrow-return-left"></i></button>
                </div>

                <select name="tipo_centro_id" class="form-select form-select-sm"
                    style="flex: 1 1 190px; min-width: 0; max-width: 260px;" onchange="this.form.submit()">
                    <option value="">Todas las clasificaciones</option>
                    <?php foreach ($tiposCentro as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= ($filtroTipoCentroId === (int) $t['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($t['nombre']) ?> (<?= htmlspecialchars($t['codigo']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>

                <?php if ($busqueda !== '' || $filtroTipoCentroId): ?>
                    <a href="index.php?tab=centros&estado=<?= htmlspecialchars($filtroEstado) ?>"
                        class="text-secondary small text-decoration-none d-inline-flex align-items-center gap-1 ms-1">
                        <i class="bi bi-x-circle"></i> Limpiar filtros
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Tabla Homogénea de Ambulatorios -->
        <div class="table-responsive">
            <table class="table table-hover table-sm sicm-table mb-0 align-middle">
                <thead>
                    <tr>
                        <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">AMBULATORIO / CLASIFICACIÓN
                        </th>
                        <th
                            style="font-size: 11px; color: #64748B; text-transform: uppercase; min-width: 180px; max-width: 220px;">
                            DIRECCIÓN Y CONTACTO</th>
                        <th
                            style="font-size: 11px; color: #64748B; text-transform: uppercase; min-width: 170px; max-width: 220px;">
                            DIRECTOR MÉDICO</th>
                        <th style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 190px;">EQUIPAMIENTO /
                            RECURSOS</th>
                        <th class="text-center"
                            style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 105px;">ESTADO</th>
                        <th class="text-end pe-3"
                            style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 95px;">ACCIONES</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($centros)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No se encontraron ambulatorios con los criterios
                                indicados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($centros as $c): ?>
                            <?php
                            $recs = $recursosPorCentro[(int) $c['id']] ?? [];
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($c['nombre']) ?></div>
                                    <div class="mt-0.5">
                                        <span
                                            class="badge bg-light text-dark border font-monospace me-1"><?= htmlspecialchars($c['codigo_sicm']) ?></span>
                                        <span class="text-muted small"><?= htmlspecialchars($c['tipo_nombre']) ?></span>
                                    </div>
                                </td>
                                <td style="min-width: 180px; max-width: 220px;">
                                    <div class="text-dark small"
                                        style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.3;"
                                        title="<?= htmlspecialchars($c['direccion']) ?>">
                                        <?= htmlspecialchars($c['direccion']) ?>
                                    </div>
                                    <?php if (!empty($c['telefono_principal'])): ?>
                                        <div class="text-muted small font-monospace mt-0.5" style="font-size: 0.72rem;">
                                            <i class="bi bi-telephone me-1"></i><?= htmlspecialchars($c['telefono_principal']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="min-width: 170px; max-width: 220px;">
                                    <div class="fw-semibold text-dark text-truncate small"
                                        title="<?= htmlspecialchars($c['medico_director'] ?: 'No asignado') ?>">
                                        <?= htmlspecialchars($c['medico_director'] ?: 'No asignado') ?>
                                    </div>
                                    <div class="text-muted font-monospace small" style="font-size: 0.70rem;">
                                        <?= htmlspecialchars($c['horario_atencion'] ?: 'Horario regular') ?>
                                    </div>
                                </td>
                                <td style="width: 210px;">
                                    <?php if (empty($recs)): ?>
                                        <span class="text-muted small fst-italic" style="font-size: 0.72rem;">Sin equipamiento
                                            registrado</span>
                                    <?php else: ?>
                                        <?php
                                        $primerRecurso = $recs[0];
                                        $restantesRec = array_slice($recs, 1);
                                        $titulosRestantes = implode(', ', array_map(fn($item) => $item['nombre'], $restantesRec));
                                        ?>
                                        <div class="d-flex flex-wrap align-items-center gap-1">
                                            <span
                                                class="badge bg-light text-secondary border font-monospace text-truncate d-inline-block"
                                                style="max-width: 145px; font-size: 0.70rem;"
                                                title="<?= htmlspecialchars($primerRecurso['nombre']) ?>">
                                                <?= htmlspecialchars($primerRecurso['nombre']) ?>
                                            </span>
                                            <?php if (!empty($restantesRec)): ?>
                                                <button type="button"
                                                    class="badge bg-light text-primary border border-primary-subtle text-nowrap btn-toggle-recursos"
                                                    style="font-size: 0.70rem; cursor: pointer;"
                                                    title="<?= htmlspecialchars($titulosRestantes) ?>"
                                                    data-count="<?= count($restantesRec) ?>"
                                                    onclick="const extra = this.parentElement.nextElementSibling; const open = extra.classList.toggle('d-none'); this.textContent = open ? '+<?= count($restantesRec) ?> más ▾' : 'Ocultar ▴';">
                                                    +<?= count($restantesRec) ?> más ▾
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($restantesRec)): ?>
                                            <div class="d-none d-flex flex-wrap gap-1 mt-1">
                                                <?php foreach ($restantesRec as $recExtra): ?>
                                                    <span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.68rem;">
                                                        <?= htmlspecialchars($recExtra['nombre']) ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center" style="width: 105px;">
                                    <?php if ((int) $c['activo'] === 1): ?>
                                        <span class="badge badge-status-active">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-status-inactive">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3" style="width: 95px;">
                                    <div class="d-flex justify-content-end align-items-center gap-1">
                                        <?php if (tienePermiso('CENTROS_EDITAR')): ?>
                                            <a href="index.php?tab=centros&editar=<?= (int) $c['id'] ?>&estado=<?= htmlspecialchars($filtroEstado) ?>"
                                                class="btn-ghost-action text-primary" style="font-size: 0.76rem;"
                                                title="Editar ambulatorio">
                                                Editar
                                            </a>
                                        <?php endif; ?>

                                        <?php if (tienePermiso('AUDIT_VER') || tienePermiso('CENTROS_ESTADO')): ?>
                                            <div class="dropdown d-inline-block">
                                                <button class="btn btn-action-trigger dropdown-toggle" type="button"
                                                    data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}'
                                                    aria-expanded="false" title="Más opciones">
                                                    <i class="bi bi-three-dots-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end dropdown-menu-sicm shadow-sm">
                                                    <?php if (tienePermiso('AUDIT_VER')): ?>
                                                        <li>
                                                            <a class="dropdown-item"
                                                                href="index.php?tab=auditoria&subtab=deltas&tabla=centros_salud&registro_id=<?= (int) $c['id'] ?>">
                                                                <i class="bi bi-clock-history text-secondary"></i> Historial de Cambios
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>
                                                    <?php if (tienePermiso('CENTROS_ESTADO')): ?>
                                                        <?php if (tienePermiso('AUDIT_VER')): ?>
                                                            <li>
                                                                <hr class="dropdown-divider my-1">
                                                            </li><?php endif; ?>
                                                        <li>
                                                            <form method="POST" action="procesar.php" class="m-0"
                                                                data-confirm="<?= htmlspecialchars('¿Confirma ' . (((int) $c['activo'] === 1) ? 'desactivar' : 'reactivar') . ' el ambulatorio ' . $c['nombre'] . '?', ENT_QUOTES, 'UTF-8') ?>">
                                                                <input type="hidden" name="csrf_token"
                                                                    value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                                <input type="hidden" name="accion" value="cambiar_estado_centro">
                                                                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                                                <input type="hidden" name="estado"
                                                                    value="<?= ((int) $c['activo'] === 1) ? '0' : '1' ?>">
                                                                <button type="submit"
                                                                    class="dropdown-item <?= ((int) $c['activo'] === 1) ? 'text-danger' : 'text-success' ?>">
                                                                    <i
                                                                        class="bi <?= ((int) $c['activo'] === 1) ? 'bi-slash-circle text-danger' : 'bi-check-circle text-success' ?>"></i>
                                                                    <?= ((int) $c['activo'] === 1) ? 'Desactivar Ambulatorio' : 'Reactivar Ambulatorio' ?>
                                                                </button>
                                                            </form>
                                                        </li>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        <?php elseif (!tienePermiso('CENTROS_EDITAR')): ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= renderPaginacionSICM(
            $paginaCentro,
            $totalPaginasCentros,
            $totalCentrosFiltrados,
            'p_centro',
            [
                'tab' => 'centros',
                'estado' => $filtroEstado,
                'q' => $busqueda,
                'tipo_centro_id' => $filtroTipoCentroId ?: null,
            ],
            'ambulatorios'
        ) ?>
    </div>
<?php endif; ?>

<?php if (tienePermiso('CENTROS_CREAR') || tienePermiso('CENTROS_EDITAR')): ?>
    <!-- Modal de Registro / Edición de Ambulatorio -->
    <div class="modal fade" id="modalCentro" tabindex="-1" aria-labelledby="modalCentroLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form id="form-centro" action="procesar.php" method="POST" novalidate>
                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark" id="modalCentroLabel">
                            <i
                                class="bi <?= $centroEdicion ? 'bi-pencil-square text-warning' : 'bi-hospital text-primary' ?> me-1"></i>
                            <?= $centroEdicion ? 'Editar Ambulatorio — ' . htmlspecialchars($centroEdicion['nombre']) : 'Registrar Nuevo Ambulatorio' ?>
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body p-3">
                        <input type="hidden" name="csrf_token"
                            value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="accion" value="guardar_centro">
                        <input type="hidden" name="id" value="<?= $centroEdicion ? (int) $centroEdicion['id'] : '' ?>">

                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label for="codigo_sicm" class="form-label small fw-semibold mb-1">Código Sanitario SICM
                                    <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm font-monospace text-uppercase"
                                    id="codigo_sicm" name="codigo_sicm" placeholder="Ej: AMB-MER-004" required
                                    maxlength="30"
                                    value="<?= $centroEdicion ? htmlspecialchars($centroEdicion['codigo_sicm']) : '' ?>">
                            </div>
                            <div class="col-md-8">
                                <label for="nombre" class="form-label small fw-semibold mb-1">Nombre del Ambulatorio <span
                                        class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="nombre" name="nombre"
                                    placeholder="Ej: Ambulatorio Urbano Los Curos" required maxlength="120"
                                    value="<?= $centroEdicion ? htmlspecialchars($centroEdicion['nombre']) : '' ?>">
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label for="tipo_centro_id" class="form-label small fw-semibold mb-1">Clasificación
                                    Asistencial <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" id="tipo_centro_id" name="tipo_centro_id"
                                    required>
                                    <option value="">-- Seleccionar --</option>
                                    <?php foreach ($tiposCentro as $t): ?>
                                        <?php $sel = ($centroEdicion && (int) $centroEdicion['tipo_centro_id'] === (int) $t['id']) ? 'selected' : ''; ?>
                                        <option value="<?= (int) $t['id'] ?>" <?= $sel ?>>
                                            <?= htmlspecialchars($t['nombre']) ?> (<?= htmlspecialchars($t['codigo']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="telefono_principal" class="form-label small fw-semibold mb-1">Teléfono
                                    Institucional</label>
                                <input type="text" class="form-control form-control-sm" id="telefono_principal"
                                    name="telefono_principal" placeholder="Ej: 0274-2521100" maxlength="30"
                                    value="<?= $centroEdicion ? htmlspecialchars($centroEdicion['telefono_principal'] ?? '') : '' ?>">
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label for="medico_director" class="form-label small fw-semibold mb-1">Director Médico /
                                    Responsable</label>
                                <input type="text" class="form-control form-control-sm" id="medico_director"
                                    name="medico_director" placeholder="Ej: Dra. Carmen Gil" maxlength="120"
                                    value="<?= $centroEdicion ? htmlspecialchars($centroEdicion['medico_director'] ?? '') : '' ?>">
                            </div>
                            <div class="col-md-6">
                                <label for="horario_atencion" class="form-label small fw-semibold mb-1">Horario de
                                    Atención</label>
                                <input type="text" class="form-control form-control-sm" id="horario_atencion"
                                    name="horario_atencion" placeholder="Ej: 24 Horas" maxlength="100"
                                    value="<?= $centroEdicion ? htmlspecialchars($centroEdicion['horario_atencion'] ?? '') : '' ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="direccion" class="form-label small fw-semibold mb-1">Dirección <span
                                    class="text-danger">*</span></label>
                            <textarea class="form-control form-control-sm" id="direccion" name="direccion" rows="2"
                                placeholder="Sector, calle o avenida" required
                                maxlength="255"><?= $centroEdicion ? htmlspecialchars($centroEdicion['direccion']) : '' ?></textarea>
                        </div>

                        <!-- Equipamiento médico (N:M) en checkboxes de 2 columnas -->
                        <div class="pt-2 border-top">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-semibold text-dark">Equipamiento y Capacidades Clínicas</span>
                                <a href="index.php?tab=maestras#sec-equipamiento" target="_blank" rel="noopener noreferrer"
                                    class="small text-decoration-none" style="font-size: 0.72rem;">Configurar Catálogo</a>
                            </div>
                            <div class="row g-2">
                                <?php foreach ($catalogoRecursosActivos as $rec): ?>
                                    <?php $chk = in_array((int) $rec['id'], $recursosEdicionIds, true) ? 'checked' : ''; ?>
                                    <div class="col-md-6">
                                        <div class="p-2 bg-white border rounded h-100">
                                            <div class="form-check form-check-sm mb-0">
                                                <input class="form-check-input" type="checkbox" name="recursos[]"
                                                    value="<?= (int) $rec['id'] ?>" id="rec_<?= (int) $rec['id'] ?>" <?= $chk ?>>
                                                <label class="form-check-label small" for="rec_<?= (int) $rec['id'] ?>">
                                                    <strong><?= htmlspecialchars($rec['nombre']) ?></strong>
                                                    <?php if (!empty($rec['descripcion'])): ?>
                                                        <span class="d-block text-muted"
                                                            style="font-size: 0.70rem;"><?= htmlspecialchars($rec['descripcion']) ?></span>
                                                    <?php endif; ?>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div
                        class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-end align-items-center gap-2">
                        <?php if ($centroEdicion): ?>
                            <a href="index.php?tab=centros&estado=<?= htmlspecialchars($filtroEstado) ?>"
                                class="btn btn-outline-secondary btn-sm px-3">Cancelar</a>
                        <?php else: ?>
                            <button type="button" class="btn btn-outline-secondary btn-sm px-3"
                                data-bs-dismiss="modal">Cancelar</button>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">
                            <?= $centroEdicion ? 'Actualizar Ambulatorio' : 'Guardar Ambulatorio' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const mCentro = document.getElementById('modalCentro');
        if (mCentro) {
            mCentro.addEventListener('hidden.bs.modal', () => {
                const url = new URL(window.location.href);
                if (url.searchParams.has('editar_id') || url.searchParams.has('editar')) {
                    url.searchParams.delete('editar_id');
                    url.searchParams.delete('editar');
                    window.location.href = url.toString();
                }
            });
            <?php if (!empty($centroEdicion)): ?>
                new bootstrap.Modal(mCentro).show();
            <?php endif; ?>
        }
    });
</script>