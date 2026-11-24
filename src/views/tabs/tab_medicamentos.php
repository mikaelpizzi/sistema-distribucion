<?php
// src/views/tabs/tab_medicamentos.php
// SICM | Módulo Autosuficiente: Catálogo de Fármacos y Vademécum
declare(strict_types=1);

$moduloNombre = 'Catálogo de Fármacos';
$seccionNombre = 'Vademécum y Red';

// 1. KPIs Rápidos Institucionales
$kpiMedicamentosActivos = (int) $pdo->query("SELECT COUNT(*) FROM medicamentos WHERE activo = 1")->fetchColumn();
$kpiCadenaFrio = (int) $pdo->query("SELECT COUNT(*) FROM medicamentos WHERE activo = 1 AND requiere_cadena_frio = 1")->fetchColumn();
$kpiMedicamentosInactivos = (int) $pdo->query("SELECT COUNT(*) FROM medicamentos WHERE activo = 0")->fetchColumn();

// 2. Catálogo de Formas Farmacéuticas para Filtros y Modales
$formasFarmaceuticas = $pdo->query("
    SELECT ff.id, ff.nombre, COUNT(m.id) AS total_medicamentos
    FROM formas_farmaceuticas ff
    LEFT JOIN medicamentos m ON m.forma_farmaceutica_id = ff.id
    GROUP BY ff.id, ff.nombre
    ORDER BY ff.nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

// 3. Filtros y Consulta del Vademécum
$vista = $_GET['vista'] ?? $_GET['estado_med'] ?? 'activos';
if (!in_array($vista, ['activos', 'frio', 'descontinuados', 'inactivos', 'todos'], true)) {
    $vista = 'activos';
}

$busquedaMed = trim($_GET['q_med'] ?? $_GET['q'] ?? '');
$filtroFormaId = filter_input(INPUT_GET, 'forma_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'forma_farmaceutica_id', FILTER_VALIDATE_INT);

$condMed = [];
$paramsMed = [];

if ($vista === 'frio') {
    $condMed[] = 'm.activo = 1 AND m.requiere_cadena_frio = 1';
} elseif (in_array($vista, ['descontinuados', 'inactivos'], true)) {
    $condMed[] = 'm.activo = 0';
} elseif ($vista === 'todos') {
    // Sin restricción de estado
} else {
    $condMed[] = 'm.activo = 1';
}

if ($busquedaMed !== '') {
    $condMed[] = '(m.nombre_generico LIKE :qm1 OR m.concentracion LIKE :qm2 OR ff.nombre LIKE :qm3)';
    $paramsMed[':qm1'] = '%' . $busquedaMed . '%';
    $paramsMed[':qm2'] = '%' . $busquedaMed . '%';
    $paramsMed[':qm3'] = '%' . $busquedaMed . '%';
}

if ($filtroFormaId) {
    $condMed[] = 'm.forma_farmaceutica_id = :forma_id';
    $paramsMed[':forma_id'] = $filtroFormaId;
}

$whereMed = !empty($condMed) ? 'WHERE ' . implode(' AND ', $condMed) : '';
$sqlMed = "SELECT m.*, ff.nombre AS forma_nombre
           FROM medicamentos m
           LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
           {$whereMed}
           ORDER BY m.nombre_generico ASC";
$stmtMed = $pdo->prepare($sqlMed);
$stmtMed->execute($paramsMed);
$medicamentos = $stmtMed->fetchAll(PDO::FETCH_ASSOC);

// Carga de Atributos Farmacológicos Normalizados (3FN - N:M)
$todosAtributosFarmacologicos = $pdo->query("
    SELECT id, codigo, nombre, descripcion, icono, color_badge
    FROM atributos_farmacologicos
    WHERE activo = 1
    ORDER BY id ASC
")->fetchAll(PDO::FETCH_ASSOC);

$medIds = array_column($medicamentos, 'id');
$atributosPorMedicamento = [];
if (!empty($medIds)) {
    $inClause = implode(',', array_map('intval', $medIds));
    $stmtAtr = $pdo->query("
        SELECT ma.medicamento_id, af.id, af.codigo, af.nombre, af.icono, af.color_badge
        FROM medicamento_atributos ma
        JOIN atributos_farmacologicos af ON ma.atributo_id = af.id
        WHERE ma.medicamento_id IN ({$inClause}) AND af.activo = 1
        ORDER BY af.id ASC
    ");
    while ($row = $stmtAtr->fetch(PDO::FETCH_ASSOC)) {
        $atributosPorMedicamento[(int) $row['medicamento_id']][] = $row;
    }
}
foreach ($medicamentos as &$m) {
    $m['atributos'] = $atributosPorMedicamento[(int) $m['id']] ?? [];
}
unset($m);

// Edición de Fármaco si aplica
$medicamentoEdicion = null;
$atributosEdicionIds = [];
$editarMId = filter_input(INPUT_GET, 'editar_med', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'editar_m', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);

if ($editarMId) {
    $stmtMEd = $pdo->prepare("SELECT * FROM medicamentos WHERE id = :id");
    $stmtMEd->execute([':id' => $editarMId]);
    $medicamentoEdicion = $stmtMEd->fetch(PDO::FETCH_ASSOC);
    if ($medicamentoEdicion) {
        $stmtAtrEd = $pdo->prepare("SELECT atributo_id FROM medicamento_atributos WHERE medicamento_id = :id");
        $stmtAtrEd->execute([':id' => $medicamentoEdicion['id']]);
        $atributosEdicionIds = $stmtAtrEd->fetchAll(PDO::FETCH_COLUMN);
    }
}
?>

<style>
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
    font-size: 0.78rem;
    font-weight: 500;
    line-height: 1.4;
    text-decoration: none;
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
    font-size: 11px !important;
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
    padding-top: 10px;
    padding-bottom: 10px;
}
.sicm-table tbody tr:last-child td {
    border-bottom: none;
}
.card-sicm-tabs-nav {
    display: flex;
    align-items: center;
    gap: 1.5rem;
    margin: 0;
    padding: 0;
    list-style: none;
}
.card-sicm-tab-link {
    font-size: 15px;
    font-weight: 600;
    color: #64748B;
    text-decoration: none;
    padding: 0.85rem 0.2rem;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    border-bottom: 2px solid transparent;
    transition: color 0.15s ease, border-color 0.15s ease;
    margin-bottom: -1px;
}
.card-sicm-tab-link:hover {
    color: #1E293B;
}
.card-sicm-tab-link.active {
    color: #0F172A;
    border-bottom-color: #0F172A;
}
.card-sicm-tab-badge {
    font-size: 0.75rem;
    font-weight: 500;
    padding: 0.15rem 0.45rem;
    border-radius: 9999px;
    background-color: #F1F5F9;
    color: #475569;
    border: 1px solid #E2E8F0;
    font-family: var(--bs-font-monospace);
}
.card-sicm-tab-link.active .card-sicm-tab-badge {
    background-color: #E2E8F0;
    color: #0F172A;
    border-color: #CBD5E1;
}
.text-truncate-cell {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    display: inline-block;
}
@media (min-width: 992px) {
    .table-responsive {
        overflow-x: auto;
    }
}
</style>

<!-- Contenedor Principal Blanco de Diseño Limpio (1 Sola Vista) -->
<div class="card-sicm border rounded bg-white shadow-xs">
    <!-- Cabecera Superior con Pestañas Blancas Institucionales (15px, borde inferior activo) -->
    <div class="px-3 pt-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2 bg-white">
        <ul class="card-sicm-tabs-nav">
            <li>
                <a href="index.php?tab=medicamentos&vista=activos<?= $busquedaMed !== '' ? '&q_med=' . urlencode($busquedaMed) : '' ?><?= $filtroFormaId ? '&forma_id=' . (int) $filtroFormaId : '' ?>"
                   class="card-sicm-tab-link <?= $vista === 'activos' ? 'active' : '' ?>">
                    Fármacos Activos <span class="card-sicm-tab-badge"><?= number_format($kpiMedicamentosActivos) ?></span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=medicamentos&vista=frio<?= $busquedaMed !== '' ? '&q_med=' . urlencode($busquedaMed) : '' ?><?= $filtroFormaId ? '&forma_id=' . (int) $filtroFormaId : '' ?>"
                   class="card-sicm-tab-link <?= $vista === 'frio' ? 'active' : '' ?>">
                    <i class="bi bi-snow2 text-info"></i> Cadena de Frío <span class="card-sicm-tab-badge"><?= number_format($kpiCadenaFrio) ?></span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=medicamentos&vista=descontinuados<?= $busquedaMed !== '' ? '&q_med=' . urlencode($busquedaMed) : '' ?><?= $filtroFormaId ? '&forma_id=' . (int) $filtroFormaId : '' ?>"
                   class="card-sicm-tab-link <?= in_array($vista, ['descontinuados', 'inactivos'], true) ? 'active' : '' ?>">
                    Descontinuados <span class="card-sicm-tab-badge"><?= number_format($kpiMedicamentosInactivos) ?></span>
                </a>
            </li>
        </ul>
        <div class="pb-2">
            <?php if (tienePermiso('MED_CREAR')): ?>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalMedicamento">
                    <i class="bi bi-plus-lg"></i> Registrar Fármaco
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Barra de Filtros en 1 Sola Fila Horizontal Limpia -->
    <div class="px-3 py-2 bg-light-subtle border-bottom">
        <form method="GET" action="index.php" class="d-flex flex-wrap align-items-center gap-2 m-0">
            <input type="hidden" name="tab" value="medicamentos">
            <input type="hidden" name="vista" value="<?= htmlspecialchars($vista) ?>">

            <div class="input-group input-group-sm" style="min-width: 320px; max-width: 420px; flex-grow: 1;">
                <span class="input-group-text bg-white text-muted border-end-0"><i class="bi bi-search"></i></span>
                <input type="text" name="q_med" class="form-control border-start-0" placeholder="Buscar principio activo o dosis..." value="<?= htmlspecialchars($busquedaMed) ?>">
            </div>

            <select name="forma_id" class="form-select form-select-sm" style="width: auto; min-width: 220px;" onchange="this.form.submit()">
                <option value="">Todas las formas farmacéuticas</option>
                <?php foreach ($formasFarmaceuticas as $forma): ?>
                    <option value="<?= (int) $forma['id'] ?>" <?= ($filtroFormaId === (int) $forma['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($forma['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if ($busquedaMed !== '' || $filtroFormaId): ?>
                <a href="index.php?tab=medicamentos&vista=<?= htmlspecialchars($vista) ?>" class="text-secondary small text-decoration-none d-inline-flex align-items-center gap-1 ms-1">
                    <i class="bi bi-x-circle"></i> Limpiar filtros
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Tabla Homogénea de Fármacos -->
    <div class="table-responsive">
        <table class="table table-hover table-sm sicm-table mb-0 align-middle">
            <thead>
                <tr>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">PRINCIPIO ACTIVO</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">CONCENTRACIÓN Y FORMA</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">ATRIBUTOS / CONDICIONES</th>
                    <th class="text-center" style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 100px;">STOCK MÍN.</th>
                    <th class="text-center" style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 105px;">ESTADO</th>
                    <th class="text-end pe-3" style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 105px;">ACCIONES</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($medicamentos)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">No se encontraron fármacos con los criterios indicados.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($medicamentos as $med): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($med['nombre_generico']) ?></div>
                            </td>
                            <td>
                                <span class="font-monospace text-dark fw-medium" style="font-size: 0.78rem;">
                                    <?= htmlspecialchars($med['concentracion']) ?>
                                </span>
                                <span class="text-muted small">·</span>
                                <span class="text-secondary small"><?= htmlspecialchars($med['forma_nombre'] ?? 'Sin forma') ?></span>
                            </td>
                            <td>
                                <?php
                                $tieneFrioMed = ((int)$med['requiere_cadena_frio'] === 1);
                                $otrosAtr = [];
                                if (!empty($med['atributos'])) {
                                    foreach ($med['atributos'] as $atr) {
                                        if ($atr['codigo'] === 'CADENA_FRIO' || stripos($atr['nombre'], 'frío') !== false || stripos($atr['nombre'], 'frio') !== false) {
                                            $tieneFrioMed = true;
                                        } else {
                                            $otrosAtr[] = $atr['nombre'];
                                        }
                                    }
                                }
                                ?>
                                <?php if ($tieneFrioMed): ?>
                                    <span class="badge bg-info-subtle text-info border border-info-subtle font-monospace" style="font-size: 0.70rem;">
                                        <i class="bi bi-snow2 me-1"></i>Cadena de Frío
                                    </span>
                                    <?php if (!empty($otrosAtr)): ?>
                                        <span class="text-muted small ms-1" style="font-size: 0.72rem;">(<?= htmlspecialchars(implode(', ', $otrosAtr)) ?>)</span>
                                    <?php endif; ?>
                                <?php elseif (!empty($otrosAtr)): ?>
                                    <span class="text-secondary small" style="font-size: 0.74rem;">
                                        <?= htmlspecialchars(implode(' · ', $otrosAtr)) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small" style="font-size: 0.74rem;">
                                        Ambiente controlado
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="font-monospace text-dark" style="font-size: 0.8rem;">
                                    <?= number_format((int) $med['stock_minimo_sugerido']) ?> <span class="text-muted small">unid.</span>
                                </span>
                            </td>
                            <td class="text-center">
                                <?php if ((int) $med['activo'] === 1): ?>
                                    <span class="d-inline-flex align-items-center gap-1.5 small text-dark"><span class="rounded-circle bg-success" style="width: 7px; height: 7px; display: inline-block;"></span><span class="fw-semibold">Activo</span></span>
                                <?php else: ?>
                                    <span class="d-inline-flex align-items-center gap-1.5 small text-muted"><span class="rounded-circle bg-secondary" style="width: 7px; height: 7px; display: inline-block;"></span><span>Descontinuado</span></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-3">
                                <div class="d-flex justify-content-end align-items-center gap-1">
                                    <?php if (tienePermiso('MED_EDITAR')): ?>
                                        <a href="index.php?tab=medicamentos&vista=<?= htmlspecialchars($vista) ?>&editar_med=<?= (int) $med['id'] ?>"
                                           class="btn-ghost-action text-primary" style="font-size: 0.76rem;" title="Editar especificaciones">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </a>
                                    <?php endif; ?>

                                    <div class="dropdown d-inline-block">
                                        <button class="btn btn-action-trigger dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Más opciones">
                                            <i class="bi bi-three-dots-vertical"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end dropdown-menu-sicm shadow-sm">
                                            <?php if (tienePermiso('AUDIT_VER')): ?>
                                                <li>
                                                    <a class="dropdown-item" href="index.php?tab=auditoria&subtab=deltas&tabla=medicamentos&registro_id=<?= (int) $med['id'] ?>">
                                                        <i class="bi bi-clock-history text-secondary"></i> Historial Forense Delta
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            <?php if (tienePermiso('MED_EDITAR')): ?>
                                                <li><hr class="dropdown-divider my-1"></li>
                                                <li>
                                                    <form method="POST" action="procesar.php" class="m-0"
                                                          onsubmit="return confirm('¿Confirma <?= ((int) $med['activo'] === 1) ? 'descontinuar' : 'reactivar' ?> el fármaco <?= htmlspecialchars(addslashes($med['nombre_generico'])) ?>?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="accion" value="cambiar_estado_medicamento">
                                                        <input type="hidden" name="id" value="<?= (int) $med['id'] ?>">
                                                        <button type="submit" class="dropdown-item <?= ((int) $med['activo'] === 1) ? 'text-danger' : 'text-success' ?>">
                                                            <i class="bi <?= ((int) $med['activo'] === 1) ? 'bi-slash-circle text-danger' : 'bi-check-circle text-success' ?>"></i>
                                                            <?= ((int) $med['activo'] === 1) ? 'Desactivar Fármaco' : 'Reactivar Fármaco' ?>
                                                        </button>
                                                    </form>
                                                </li>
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

<!-- Modal de Registro / Edición de Fármaco (Estructura Limpia y Compacta de 2 Columnas) -->
<div class="modal fade" id="modalMedicamento" tabindex="-1" aria-labelledby="modalMedicamentoLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="procesar.php" novalidate id="form-medicamento">
                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark" id="modalMedicamentoLabel">
                        <i class="bi <?= $medicamentoEdicion ? 'bi-pencil-square text-warning' : 'bi-capsule text-primary' ?> me-1"></i>
                        <?= $medicamentoEdicion ? 'Editar Especificaciones de Fármaco #' . (int) $medicamentoEdicion['id'] : 'Registrar Nuevo Fármaco' ?>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="<?= $medicamentoEdicion ? 'editar_medicamento' : 'crear_medicamento' ?>">
                    <?php if ($medicamentoEdicion): ?>
                        <input type="hidden" name="id" value="<?= (int) $medicamentoEdicion['id'] ?>">
                    <?php endif; ?>

                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Nombre Genérico (DCI) <span class="text-danger">*</span></label>
                            <input type="text" name="nombre_generico" class="form-control form-control-sm" placeholder="Ej: Losartán Potásico" required minlength="2" maxlength="120" value="<?= htmlspecialchars($medicamentoEdicion['nombre_generico'] ?? '') ?>">
                            <div class="form-text text-muted" style="font-size: 0.70rem;">Denominación Común Internacional.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Concentración / Dosis <span class="text-danger">*</span></label>
                            <input type="text" name="concentracion" class="form-control form-control-sm" placeholder="Ej: 50mg, 100UI/ml, 850mg" required minlength="1" maxlength="50" value="<?= htmlspecialchars($medicamentoEdicion['concentracion'] ?? '') ?>">
                            <div class="form-text text-muted" style="font-size: 0.70rem;">Fuerza activa o dosis unitaria.</div>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small fw-semibold mb-0">Forma Farmacéutica <span class="text-danger">*</span></label>
                                <a href="index.php?tab=maestras#sec-formas" class="small text-decoration-none" style="font-size: 0.70rem;">+ Configurar Catálogo</a>
                            </div>
                            <select name="forma_farmaceutica_id" class="form-select form-select-sm" required>
                                <option value="">-- Seleccionar Presentación --</option>
                                <?php foreach ($formasFarmaceuticas as $forma): ?>
                                    <option value="<?= (int) $forma['id'] ?>" <?= ($medicamentoEdicion && (int) $medicamentoEdicion['forma_farmaceutica_id'] === (int) $forma['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($forma['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Stock Mínimo Sugerido</label>
                            <input type="number" name="stock_minimo_sugerido" class="form-control form-control-sm" min="1" max="99999" required value="<?= (int) ($medicamentoEdicion['stock_minimo_sugerido'] ?? 20) ?>">
                            <div class="form-text text-muted" style="font-size: 0.70rem;">Dispara avisos automáticos de reposición en ambulatorios.</div>
                        </div>
                    </div>

                    <div class="p-2.5 bg-light border rounded">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-bold text-dark mb-0">
                                <i class="bi bi-capsule text-primary me-1"></i> Atributos Farmacológicos
                            </label>
                            <a href="index.php?tab=maestras#sec-atributos" class="small text-decoration-none" style="font-size: 0.70rem;">Configurar Catálogo</a>
                        </div>
                        <div class="text-muted mb-2" style="font-size: 0.70rem;">
                            Condiciones de custodia técnica, cadena de frío y fiscalización clínica aplicables a este principio activo:
                        </div>
                        <div class="row g-2">
                            <?php foreach ($todosAtributosFarmacologicos as $atr): ?>
                                <?php $isAtrChecked = in_array((int) $atr['id'], array_map('intval', $atributosEdicionIds), true); ?>
                                <div class="col-md-6">
                                    <div class="p-2 bg-white border rounded h-100">
                                        <div class="form-check mb-0">
                                            <input class="form-check-input" type="checkbox" name="atributos[]" value="<?= (int) $atr['id'] ?>" id="atr_med_<?= (int) $atr['id'] ?>" <?= $isAtrChecked ? 'checked' : '' ?>>
                                            <label class="form-check-label small" for="atr_med_<?= (int) $atr['id'] ?>">
                                                <span class="badge bg-<?= htmlspecialchars($atr['color_badge']) ?>-subtle text-<?= htmlspecialchars($atr['color_badge']) ?> border border-<?= htmlspecialchars($atr['color_badge']) ?>-subtle">
                                                    <i class="bi <?= htmlspecialchars($atr['icono']) ?> me-1"></i><?= htmlspecialchars($atr['nombre']) ?>
                                                </span>
                                                <?php if (!empty($atr['descripcion'])): ?>
                                                    <div class="text-muted mt-1" style="font-size: 0.68rem; line-height: 1.2;">
                                                        <?= htmlspecialchars($atr['descripcion']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-end align-items-center gap-2">
                    <?php if ($medicamentoEdicion): ?>
                        <a href="index.php?tab=medicamentos&vista=<?= htmlspecialchars($vista) ?>" class="btn btn-outline-secondary btn-sm px-3">Cancelar</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                        <?= $medicamentoEdicion ? 'Guardar Cambios' : 'Guardar Fármaco' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (!empty($medicamentoEdicion)): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('modalMedicamento');
    if (modalEl) {
        new bootstrap.Modal(modalEl).show();
    }
});
</script>
<?php endif; ?>
