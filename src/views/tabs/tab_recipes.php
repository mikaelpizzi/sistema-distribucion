<?php
// src/views/tabs/tab_recipes.php
// SICM | Módulo Autosuficiente: Récipes Médicos y Tratamientos Autorizados
declare(strict_types=1);

$moduloNombre = 'Récipes Médicos';
$seccionNombre = 'Gestión Clínica';

$puedeDispensar = tienePermiso('DESP_PROCESAR') || esRol('rol_farmaceuta') || esRol('rol_admin');

// Resolve active filter/edit IDs first so bounded catalogs always include selected items
$filtroEstadoRecipe = trim($_GET['filtro_estado'] ?? 'vigentes');
if (!in_array($filtroEstadoRecipe, ['vigentes', 'vencidos', 'todos'], true)) {
    $filtroEstadoRecipe = 'vigentes';
}

$busquedaRecipe = trim($_GET['q_recipe'] ?? '');
$filtroPatologiaRecipe = trim($_GET['filtro_patologia'] ?? 'todas');
$filtroPacienteId = !empty($_GET['paciente_id']) ? (int) $_GET['paciente_id'] : null;

$recipeEdicion = null;
if (!empty($_GET['editar_id']) || !empty($_GET['editar'])) {
    $edId = (int) (!empty($_GET['editar_id']) ? $_GET['editar_id'] : $_GET['editar']);
    $stmtEd = $pdo->prepare("SELECT * FROM tratamientos_autorizados WHERE id = :id");
    $stmtEd->execute([':id' => $edId]);
    $recipeEdicion = $stmtEd->fetch(PDO::FETCH_ASSOC) ?: null;
}

$selectedPacId = $recipeEdicion ? (int) $recipeEdicion['paciente_id'] : ($filtroPacienteId ?: 0);
$selectedMedId = $recipeEdicion ? (int) $recipeEdicion['medicamento_id'] : 0;
$selectedMedicoId = ($recipeEdicion && !empty($recipeEdicion['medico_id'])) ? (int) $recipeEdicion['medico_id'] : 0;

// 1. Catálogos Normalizados para Selectores Clínicos (muestra inicial acotada para buscador remoto)
$stmtCatPac = $pdo->prepare("
    SELECT p.id, p.cedula, td.codigo AS tipo_doc_codigo, p.nombre_completo
    FROM pacientes p
    LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
    ORDER BY (p.id = :sel_pac_id) DESC, p.nombre_completo ASC
    LIMIT 30
");
$stmtCatPac->execute([':sel_pac_id' => $selectedPacId]);
$catalogoPacientes = $stmtCatPac->fetchAll(PDO::FETCH_ASSOC);

$stmtCatMed = $pdo->prepare("
    SELECT m.id, m.nombre_generico, m.concentracion, ff.nombre AS forma_nombre
    FROM medicamentos m
    LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
    WHERE (m.activo = 1 OR m.id = :sel_med_id1)
    ORDER BY (m.id = :sel_med_id2) DESC, m.nombre_generico ASC
    LIMIT 30
");
$stmtCatMed->execute([
    ':sel_med_id1' => $selectedMedId,
    ':sel_med_id2' => $selectedMedId
]);
$catalogoMedicamentos = $stmtCatMed->fetchAll(PDO::FETCH_ASSOC);

$catalogoPatologias = $pdo->query("
    SELECT id, codigo_cie10, nombre
    FROM patologias
    WHERE activo = 1
    ORDER BY nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

$stmtCatDoc = $pdo->prepare("
    SELECT id, nombres, apellidos, matricula_mpps, especialidad, telefono, activo
    FROM medicos
    WHERE (activo = 1 OR id = :sel_doc_id1)
    ORDER BY (id = :sel_doc_id2) DESC, apellidos ASC, nombres ASC
    LIMIT 30
");
$stmtCatDoc->execute([
    ':sel_doc_id1' => $selectedMedicoId,
    ':sel_doc_id2' => $selectedMedicoId
]);
$catalogoMedicos = $stmtCatDoc->fetchAll(PDO::FETCH_ASSOC);

// 2. Métricas del Cuadro de Mando de Récipes (KPIs Institucionales consolidados en 1 consulta)
$kpiRec = $pdo->query("
    SELECT COUNT(*) AS total_recipes,
           SUM(CASE WHEN activo = 1 AND fecha_vencimiento_recipe >= CURRENT_DATE THEN 1 ELSE 0 END) AS vigentes,
           SUM(CASE WHEN fecha_vencimiento_recipe < CURRENT_DATE OR activo = 0 THEN 1 ELSE 0 END) AS vencidos
    FROM tratamientos_autorizados
")->fetch(PDO::FETCH_ASSOC) ?: [];
$kpiTotalRecipes = (int) ($kpiRec['total_recipes'] ?? 0);
$kpiRecipesVigentes = (int) ($kpiRec['vigentes'] ?? 0);
$kpiRecipesVencidos = (int) ($kpiRec['vencidos'] ?? 0);

// 3. Carga de información del paciente si viene filtrado
$pacienteFiltradoInfo = null;
if ($filtroPacienteId) {
    $stmtPacFiltro = $pdo->prepare("
        SELECT p.id, p.cedula, p.nombre_completo, td.codigo AS tipo_doc_codigo
        FROM pacientes p
        LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
        WHERE p.id = :id
    ");
    $stmtPacFiltro->execute([':id' => $filtroPacienteId]);
    $pacienteFiltradoInfo = $stmtPacFiltro->fetch(PDO::FETCH_ASSOC) ?: null;
}

$condRecipes = [];
$paramsRecipes = [];

if ($busquedaRecipe !== '') {
    $condRecipes[] = "(p.cedula LIKE :q1 OR p.nombre_completo LIKE :q2 OR m.nombre_generico LIKE :q3 OR t.medico_prescriptor LIKE :q4 OR med.nombres LIKE :q5 OR med.apellidos LIKE :q6 OR med.matricula_mpps LIKE :q7)";
    $paramsRecipes[':q1'] = '%' . $busquedaRecipe . '%';
    $paramsRecipes[':q2'] = '%' . $busquedaRecipe . '%';
    $paramsRecipes[':q3'] = '%' . $busquedaRecipe . '%';
    $paramsRecipes[':q4'] = '%' . $busquedaRecipe . '%';
    $paramsRecipes[':q5'] = '%' . $busquedaRecipe . '%';
    $paramsRecipes[':q6'] = '%' . $busquedaRecipe . '%';
    $paramsRecipes[':q7'] = '%' . $busquedaRecipe . '%';
}

if ($filtroEstadoRecipe === 'vigentes') {
    $condRecipes[] = "(t.activo = 1 AND t.fecha_vencimiento_recipe >= CURRENT_DATE)";
} elseif ($filtroEstadoRecipe === 'vencidos') {
    $condRecipes[] = "(t.fecha_vencimiento_recipe < CURRENT_DATE OR t.activo = 0)";
}

if ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '' && ctype_digit($filtroPatologiaRecipe)) {
    $condRecipes[] = "t.patologia_id = :patologia_id";
    $paramsRecipes[':patologia_id'] = (int) $filtroPatologiaRecipe;
}

if ($filtroPacienteId !== null && $filtroPacienteId > 0) {
    $condRecipes[] = "t.paciente_id = :paciente_id";
    $paramsRecipes[':paciente_id'] = $filtroPacienteId;
}

$whereRecipesSql = !empty($condRecipes) ? 'WHERE ' . implode(' AND ', $condRecipes) : '';

// 4. Conteo y Paginación
$stmtCountRec = $pdo->prepare("
    SELECT COUNT(*)
    FROM tratamientos_autorizados t
    JOIN pacientes p ON t.paciente_id = p.id
    LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
    JOIN medicamentos m ON t.medicamento_id = m.id
    LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
    JOIN patologias pat ON t.patologia_id = pat.id
    LEFT JOIN medicos med ON t.medico_id = med.id
    {$whereRecipesSql}
");
$stmtCountRec->execute($paramsRecipes);
$totalRegistrosRecipes = (int) $stmtCountRec->fetchColumn();
$totalRecipesFiltrados = $totalRegistrosRecipes;

$limitePorPagina = 15;
$paginaActual = max(1, (int) ($_GET['p_recipe'] ?? 1));
$totalPaginas = max(1, (int) ceil($totalRegistrosRecipes / $limitePorPagina));
if ($paginaActual > $totalPaginas) {
    $paginaActual = $totalPaginas;
}
$offsetRecipes = ($paginaActual - 1) * $limitePorPagina;

// 5. Consulta Principal de Récipes
$sqlRecipes = "
    SELECT t.id, t.paciente_id, t.medicamento_id, t.patologia_id, t.medico_id, t.dosis_mensual,
           t.fecha_emision_recipe, t.fecha_vencimiento_recipe, t.medico_prescriptor,
           t.activo, t.created_at,
           (t.fecha_vencimiento_recipe < CURRENT_DATE) AS esta_vencido,
           (SELECT COUNT(*) FROM despachos d WHERE d.tratamiento_id = t.id AND d.periodo_mes_anio = DATE_FORMAT(CURDATE(), '%Y-%m') AND NOT EXISTS (SELECT 1 FROM movimientos_inventario mi WHERE mi.despacho_id = d.id AND mi.tipo_movimiento = 'REVERSO_CONTABLE')) AS entregado_este_mes,
           p.cedula AS paciente_cedula, p.nombre_completo AS paciente_nombre,
           td.codigo AS tipo_doc_codigo,
           m.nombre_generico AS medicamento_nombre, m.concentracion AS medicamento_concentracion,
           ff.nombre AS forma_nombre,
           pat.codigo_cie10 AS patologia_cie10, pat.nombre AS patologia_nombre,
           med.nombres AS medico_nombres, med.apellidos AS medico_apellidos,
           med.matricula_mpps AS medico_matricula, med.especialidad AS medico_especialidad
    FROM tratamientos_autorizados t
    JOIN pacientes p ON t.paciente_id = p.id
    LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
    JOIN medicamentos m ON t.medicamento_id = m.id
    LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
    JOIN patologias pat ON t.patologia_id = pat.id
    LEFT JOIN medicos med ON t.medico_id = med.id
    {$whereRecipesSql}
    ORDER BY t.id DESC
    LIMIT :limite OFFSET :offset
";
$stmtRec = $pdo->prepare($sqlRecipes);
foreach ($paramsRecipes as $k => $v) {
    $stmtRec->bindValue($k, $v);
}
$stmtRec->bindValue(':limite', $limitePorPagina, PDO::PARAM_INT);
$stmtRec->bindValue(':offset', $offsetRecipes, PDO::PARAM_INT);
$stmtRec->execute();
$recipes = $stmtRec->fetchAll(PDO::FETCH_ASSOC);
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
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.btn-ghost-action:hover, tr:hover .btn-ghost-action:hover {
    background-color: #F1F5F9;
    border-color: #E2E8F0;
    color: #0F172A;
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

<!-- Modal de Registro / Edición de Récipe Médico -->
<div class="modal fade" id="modalRecipe" tabindex="-1" aria-labelledby="modalRecipeLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST" id="form-recipe" novalidate>
                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold" id="modalRecipeLabel">
                        <i class="bi <?= $recipeEdicion ? 'bi-pencil-square text-warning' : 'bi-file-earmark-medical text-primary' ?> me-1"></i>
                        <?= $recipeEdicion ? 'Actualizar Récipe Médico — ' . htmlspecialchars($recipeEdicion['paciente_nombre'] ?? 'Prescripción Clínica') : 'Emitir Nuevo Récipe Médico' ?>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="guardar_recipe">
                    <input type="hidden" name="id" value="<?= $recipeEdicion ? (int) $recipeEdicion['id'] : '' ?>">

                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Paciente Titular *</label>
                            <select name="paciente_id" id="recipe_paciente_id" class="form-select form-select-sm select-searchable" data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=pacientes" required>
                                <option value="">-- Seleccionar Paciente Registrado --</option>
                                <?php foreach ($catalogoPacientes as $pac): ?>
                                    <?php
                                    $selPac = ($recipeEdicion && (int) $recipeEdicion['paciente_id'] === (int) $pac['id'])
                                        || (!$recipeEdicion && $filtroPacienteId && $filtroPacienteId === (int) $pac['id']);
                                    ?>
                                    <option value="<?= (int) $pac['id'] ?>" <?= $selPac ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($pac['tipo_doc_codigo'] ?? 'V') ?>-<?= htmlspecialchars($pac['cedula']) ?>
                                        — <?= htmlspecialchars($pac['nombre_completo']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" style="font-size: 0.68rem;">Paciente registrado en el padrón municipal.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Patología Asociada (CIE-10) *</label>
                            <select name="patologia_id" id="recipe_patologia_id" class="form-select form-select-sm select-searchable" data-searchable="true" required>
                                <option value="">-- Seleccionar Diagnóstico CIE-10 --</option>
                                <?php foreach ($catalogoPatologias as $pat): ?>
                                    <?php $selPat = ($recipeEdicion && (int) $recipeEdicion['patologia_id'] === (int) $pat['id']); ?>
                                    <option value="<?= (int) $pat['id'] ?>" <?= $selPat ? 'selected' : '' ?>>
                                        [<?= htmlspecialchars($pat['codigo_cie10'] ?? 'S/C') ?>]
                                        <?= htmlspecialchars($pat['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" style="font-size: 0.68rem;">Diagnóstico clínico bajo norma internacional CIE-10.</div>
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold text-secondary mb-1">Medicamento Prescrito *</label>
                            <select name="medicamento_id" id="recipe_medicamento_id" class="form-select form-select-sm select-searchable" data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=medicamentos" required>
                                <option value="">-- Seleccionar Fármaco del Vademécum --</option>
                                <?php foreach ($catalogoMedicamentos as $med): ?>
                                    <?php $selMed = ($recipeEdicion && (int) $recipeEdicion['medicamento_id'] === (int) $med['id']); ?>
                                    <option value="<?= (int) $med['id'] ?>" <?= $selMed ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($med['nombre_generico']) ?>
                                        <?= htmlspecialchars($med['concentracion']) ?>
                                        (<?= htmlspecialchars($med['forma_nombre'] ?? 'Sin forma') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" style="font-size: 0.68rem;">Principio activo autorizado en vademécum.</div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Dosis Mensual Autorizada *</label>
                            <div class="input-group input-group-sm">
                                <input type="number" name="dosis_mensual" id="recipe_dosis_mensual"
                                    class="form-control" min="1" max="999" step="1" required
                                    placeholder="Ej: 30"
                                    value="<?= $recipeEdicion ? (int) $recipeEdicion['dosis_mensual'] : '30' ?>">
                                <span class="input-group-text small text-muted">unidades</span>
                            </div>
                            <div class="form-text" style="font-size: 0.68rem;">Unidades máximas para dispensación mensual.</div>
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Fecha de Emisión *</label>
                            <input type="date" name="fecha_emision_recipe" id="recipe_fecha_emision"
                                class="form-control form-control-sm" required
                                value="<?= $recipeEdicion ? htmlspecialchars($recipeEdicion['fecha_emision_recipe']) : date('Y-m-d') ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Fecha de Vencimiento *</label>
                            <input type="date" name="fecha_vencimiento_recipe" id="recipe_fecha_vencimiento"
                                class="form-control form-control-sm" required
                                min="<?= $recipeEdicion ? htmlspecialchars($recipeEdicion['fecha_emision_recipe']) : date('Y-m-d') ?>"
                                value="<?= $recipeEdicion ? htmlspecialchars($recipeEdicion['fecha_vencimiento_recipe']) : date('Y-m-d', strtotime('+6 months')) ?>">
                        </div>
                    </div>

                    <div class="mb-2">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold text-secondary mb-0">
                                Médico Prescriptor Acreditado (Padrón MPPS) *
                            </label>
                            <a href="index.php?tab=maestras#sec-medicos" target="_blank" class="small text-decoration-none" style="font-size: 0.70rem;">
                                <i class="bi bi-person-plus me-1"></i>Gestionar Padrón
                            </a>
                        </div>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white text-muted"><i class="bi bi-person-badge"></i></span>
                            <select name="medico_id" id="recipe_medico_id" class="form-select form-select-sm select-searchable" data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=medicos" required>
                                <option value="">-- Seleccione médico tratante acreditado --</option>
                                <?php foreach ($catalogoMedicos as $medDoc): ?>
                                    <?php
                                    $selectedMedDoc = false;
                                    if ($recipeEdicion) {
                                        if (!empty($recipeEdicion['medico_id']) && (int)$recipeEdicion['medico_id'] === (int)$medDoc['id']) {
                                            $selectedMedDoc = true;
                                        } elseif (empty($recipeEdicion['medico_id']) && !empty($recipeEdicion['medico_prescriptor'])) {
                                            if (stripos($recipeEdicion['medico_prescriptor'], $medDoc['matricula_mpps']) !== false || stripos($recipeEdicion['medico_prescriptor'], $medDoc['apellidos']) !== false) {
                                                $selectedMedDoc = true;
                                            }
                                        }
                                    }
                                    ?>
                                    <option value="<?= (int) $medDoc['id'] ?>" <?= $selectedMedDoc ? 'selected' : '' ?>>
                                        Dr(a). <?= htmlspecialchars($medDoc['nombres'] . ' ' . $medDoc['apellidos']) ?> — Matrícula: <?= htmlspecialchars($medDoc['matricula_mpps']) ?> (<?= htmlspecialchars($medDoc['especialidad']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-text" style="font-size: 0.68rem;">Facultativo tratante acreditado con credencial sanitaria oficial.</div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-end gap-2">
                    <?php if ($recipeEdicion): ?>
                        <a href="index.php?tab=recipes<?= $filtroPacienteId ? '&paciente_id=' . (int)$filtroPacienteId : '' ?>" class="btn btn-outline-secondary btn-sm">
                            Cancelar
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                            Cancelar
                        </button>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                        <i class="bi <?= $recipeEdicion ? 'bi-check-circle-fill' : 'bi-plus-lg' ?> me-1"></i>
                        <?= $recipeEdicion ? 'Actualizar Récipe' : 'Emitir Récipe' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Contenedor Principal Blanco de Diseño Limpio (Récipes Médicos) -->
<div class="card-sicm border rounded bg-white shadow-xs">
    <!-- Cabecera Superior con Pestañas Blancas Institucionales (15px, borde inferior activo) -->
    <div class="px-3 pt-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2 bg-white">
        <ul class="card-sicm-tabs-nav">
            <li>
                <a href="index.php?tab=recipes&filtro_estado=vigentes<?= $busquedaRecipe !== '' ? '&q_recipe=' . urlencode($busquedaRecipe) : '' ?><?= ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '') ? '&filtro_patologia=' . urlencode((string)$filtroPatologiaRecipe) : '' ?><?= $filtroPacienteId ? '&paciente_id=' . (int)$filtroPacienteId : '' ?>"
                   class="card-sicm-tab-link <?= $filtroEstadoRecipe === 'vigentes' ? 'active' : '' ?>">
                    Récipes Vigentes <span class="card-sicm-tab-badge"><?= number_format($kpiRecipesVigentes) ?></span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=recipes&filtro_estado=vencidos<?= $busquedaRecipe !== '' ? '&q_recipe=' . urlencode($busquedaRecipe) : '' ?><?= ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '') ? '&filtro_patologia=' . urlencode((string)$filtroPatologiaRecipe) : '' ?><?= $filtroPacienteId ? '&paciente_id=' . (int)$filtroPacienteId : '' ?>"
                   class="card-sicm-tab-link <?= $filtroEstadoRecipe === 'vencidos' ? 'active' : '' ?>">
                    Por Renovar / Vencidos <span class="card-sicm-tab-badge"><?= number_format($kpiRecipesVencidos) ?></span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=recipes&filtro_estado=todos<?= $busquedaRecipe !== '' ? '&q_recipe=' . urlencode($busquedaRecipe) : '' ?><?= ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '') ? '&filtro_patologia=' . urlencode((string)$filtroPatologiaRecipe) : '' ?><?= $filtroPacienteId ? '&paciente_id=' . (int)$filtroPacienteId : '' ?>"
                   class="card-sicm-tab-link <?= $filtroEstadoRecipe === 'todos' ? 'active' : '' ?>">
                    Todos los Récipes <span class="card-sicm-tab-badge"><?= number_format($kpiTotalRecipes) ?></span>
                </a>
            </li>
        </ul>
        <div class="pb-2">
            <?php if (tienePermiso('RECIPES_GESTIONAR')): ?>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalRecipe">
                    <i class="bi bi-plus-lg"></i> Emitir Récipe Médico
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Barra de Filtros (1 Sola Fila Horizontal Limpia) -->
    <div class="px-3 py-2 bg-light-subtle border-bottom">
        <form method="GET" action="index.php" class="d-flex flex-wrap align-items-center gap-2 m-0">
            <input type="hidden" name="tab" value="recipes">
            <input type="hidden" name="filtro_estado" value="<?= htmlspecialchars($filtroEstadoRecipe) ?>">
            <?php if ($filtroPacienteId): ?>
                <input type="hidden" name="paciente_id" value="<?= (int) $filtroPacienteId ?>">
            <?php endif; ?>

            <div class="input-group input-group-sm" style="min-width: 320px; max-width: 460px; flex-grow: 1;">
                <span class="input-group-text bg-white text-muted border-end-0"><i class="bi bi-search"></i></span>
                <input type="search" name="q_recipe" class="form-control border-start-0" placeholder="Buscar por cédula, paciente, fármaco o médico..." value="<?= htmlspecialchars($busquedaRecipe) ?>">
            </div>

            <div style="min-width: 220px; max-width: 300px; flex: 0 1 260px;">
                <select name="filtro_patologia" class="form-select form-select-sm select-searchable" data-searchable="true" onchange="this.form.submit()">
                    <option value="todas">Todas las patologías CIE-10</option>
                    <?php foreach ($catalogoPatologias as $pat): ?>
                        <option value="<?= (int) $pat['id'] ?>" <?= ((string) $filtroPatologiaRecipe === (string) $pat['id']) ? 'selected' : '' ?>>
                            [<?= htmlspecialchars($pat['codigo_cie10'] ?? 'S/C') ?>] <?= htmlspecialchars($pat['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($filtroPacienteId && $pacienteFiltradoInfo): ?>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle d-inline-flex align-items-center gap-1 py-1 px-2" style="font-size: 0.76rem;">
                    <i class="bi bi-person-fill"></i> <?= htmlspecialchars($pacienteFiltradoInfo['tipo_doc_codigo'] ?? 'V') ?>-<?= htmlspecialchars($pacienteFiltradoInfo['cedula']) ?>: <?= htmlspecialchars($pacienteFiltradoInfo['nombre_completo']) ?>
                    <a href="index.php?tab=recipes&filtro_estado=<?= htmlspecialchars($filtroEstadoRecipe) ?><?= $busquedaRecipe !== '' ? '&q_recipe=' . urlencode($busquedaRecipe) : '' ?><?= ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '') ? '&filtro_patologia=' . urlencode((string)$filtroPatologiaRecipe) : '' ?>" class="text-primary text-decoration-none ms-1" title="Quitar filtro de paciente">
                        <i class="bi bi-x-circle-fill"></i>
                    </a>
                </span>
            <?php endif; ?>

            <?php if ($busquedaRecipe !== '' || $filtroPatologiaRecipe !== 'todas' || $filtroPacienteId): ?>
                <a href="index.php?tab=recipes&filtro_estado=<?= htmlspecialchars($filtroEstadoRecipe) ?>" class="text-secondary small text-decoration-none d-inline-flex align-items-center gap-1 ms-1">
                    <i class="bi bi-x-circle"></i> Limpiar filtros
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Tabla Técnica de Récipes -->
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 sicm-table" style="font-size: 0.82rem;">
            <thead>
                <tr>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">PACIENTE TITULAR</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">FÁRMACO Y DOSIS</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 130px;">DIAGNÓSTICO CIE-10</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 125px;">VIGENCIA</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">MÉDICO PRESCRIPTOR</th>
                    <th class="text-center" style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 115px;">ESTADO</th>
                    <th class="text-end pe-3" style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 125px;">ACCIONES</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recipes)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">
                            No se encontraron récipes médicos que coincidan con los criterios indicados.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recipes as $r): ?>
                        <?php
                        $vencido = (int) $r['esta_vencido'] === 1;
                        $activo = (int) $r['activo'] === 1;
                        $emisionFmt = !empty($r['fecha_emision_recipe']) ? date('d/m/Y', strtotime($r['fecha_emision_recipe'])) : '—';
                        $vencimientoFmt = !empty($r['fecha_vencimiento_recipe']) ? date('d/m/Y', strtotime($r['fecha_vencimiento_recipe'])) : '—';
                        $diasParaVencer = null;
                        if (!empty($r['fecha_vencimiento_recipe'])) {
                            $diasParaVencer = (int) floor((strtotime($r['fecha_vencimiento_recipe']) - strtotime(date('Y-m-d'))) / 86400);
                        }
                        $porRenovar = (!$vencido && $diasParaVencer !== null && $diasParaVencer <= 15);
                        $entregadoEsteMes = (int) ($r['entregado_este_mes'] ?? 0) > 0;

                        $docNombre = !empty($r['medico_nombres'])
                            ? "Dr(a). {$r['medico_nombres']} {$r['medico_apellidos']}"
                            : ($r['medico_prescriptor'] ?? 'No especificado');
                        $docMatricula = !empty($r['medico_matricula']) ? "MPPS: {$r['medico_matricula']}" : '';
                        $docEsp = !empty($r['medico_especialidad']) ? $r['medico_especialidad'] : '';
                        $docDetalle = implode(' · ', array_filter([$docMatricula, $docEsp]));
                        ?>
                        <tr class="<?= !$activo ? 'opacity-75 bg-light' : '' ?>">
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($r['paciente_nombre']) ?></div>
                                <div class="mt-0.5">
                                    <span class="badge bg-light text-secondary border font-monospace py-0.5 px-1.5" style="font-size: 0.70rem;">
                                        <?= htmlspecialchars($r['tipo_doc_codigo'] ?? 'V') ?>-<?= htmlspecialchars($r['paciente_cedula']) ?>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark">
                                    <?= htmlspecialchars($r['medicamento_nombre']) ?>
                                    <span class="text-muted fw-normal small">(<?= htmlspecialchars($r['medicamento_concentracion']) ?>)</span>
                                </div>
                                <div class="d-flex align-items-center gap-1 mt-0.5">
                                    <span class="badge bg-light text-secondary border py-0.5 px-1.5" style="font-size: 0.68rem;">
                                        <?= htmlspecialchars($r['forma_nombre'] ?? 'Forma general') ?>
                                    </span>
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle font-monospace py-0.5 px-1.5" style="font-size: 0.68rem;">
                                        <?= (int) $r['dosis_mensual'] ?> und/mes
                                    </span>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle font-monospace py-0.5 px-1.5 mb-0.5 d-inline-block" style="font-size: 0.68rem;">
                                    <?= htmlspecialchars($r['patologia_cie10'] ?? 'S/C') ?>
                                </span>
                                <div class="text-secondary small text-truncate-cell" style="max-width: 130px; font-size: 0.74rem; line-height: 1.2;" title="<?= htmlspecialchars($r['patologia_nombre']) ?>">
                                    <?= htmlspecialchars($r['patologia_nombre']) ?>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex flex-column gap-0.5">
                                    <div class="text-dark font-monospace" style="font-size: 0.74rem;">
                                        <span class="text-muted">Emi:</span> <?= $emisionFmt ?>
                                    </div>
                                    <div class="font-monospace <?= $vencido ? 'text-danger fw-semibold' : 'text-dark' ?>" style="font-size: 0.74rem;">
                                        <span class="text-muted">Ven:</span> <?= $vencimientoFmt ?>
                                    </div>
                                    <?php if ($vencido): ?>
                                        <div>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle py-0.5 px-1 font-monospace" style="font-size: 0.66rem;">
                                                Vencido
                                            </span>
                                        </div>
                                    <?php elseif ($porRenovar): ?>
                                        <div>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle py-0.5 px-1 font-monospace" style="font-size: 0.66rem;">
                                                Por renovar (<?= $diasParaVencer ?>d)
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="small fw-semibold text-dark" style="font-size: 0.76rem;">
                                    <?= htmlspecialchars($docNombre) ?>
                                </div>
                                <?php if ($docDetalle !== ''): ?>
                                    <div class="text-muted font-monospace" style="font-size: 0.68rem;">
                                        <?= htmlspecialchars($docDetalle) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center text-nowrap">
                                <?php if (!$activo): ?>
                                    <span class="d-inline-flex align-items-center gap-1 small text-secondary" style="font-size: 0.74rem;">
                                        <span class="rounded-circle bg-secondary" style="width: 6px; height: 6px; display: inline-block;"></span>
                                        <span>Anulado</span>
                                    </span>
                                <?php elseif ($vencido): ?>
                                    <span class="d-inline-flex align-items-center gap-1 small text-danger" style="font-size: 0.74rem;">
                                        <span class="rounded-circle bg-danger" style="width: 6px; height: 6px; display: inline-block;"></span>
                                        <span class="fw-semibold">Vencido</span>
                                    </span>
                                <?php elseif ($entregadoEsteMes): ?>
                                    <span class="d-inline-flex align-items-center gap-1 small text-success" style="font-size: 0.74rem;">
                                        <span class="rounded-circle bg-success" style="width: 6px; height: 6px; display: inline-block;"></span>
                                        <span class="fw-semibold">Entregado (Mes)</span>
                                    </span>
                                <?php else: ?>
                                    <span class="d-inline-flex align-items-center gap-1 small text-primary" style="font-size: 0.74rem;">
                                        <span class="rounded-circle bg-primary" style="width: 6px; height: 6px; display: inline-block;"></span>
                                        <span class="fw-semibold">Disponible</span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-3">
                                <div class="d-flex justify-content-end align-items-center gap-1">
                                    <?php if ($activo && !$vencido && $puedeDispensar): ?>
                                        <?php if ($entregadoEsteMes): ?>
                                            <span class="badge bg-light text-secondary border font-monospace py-1 px-1.5" style="font-size: 0.68rem;">Entregado</span>
                                        <?php else: ?>
                                            <a href="index.php?tab=despachos&q_paciente=<?= urlencode($r['paciente_cedula']) ?>"
                                               class="btn btn-sm py-1 px-2.5 text-primary bg-primary-subtle border border-primary-subtle d-inline-flex align-items-center gap-1"
                                               style="font-size: 0.76rem;" title="Iniciar dispensación asistencial">
                                                Dispensar
                                            </a>
                                        <?php endif; ?>
                                    <?php elseif ($vencido): ?>
                                        <span class="badge bg-light text-secondary border font-monospace py-1 px-1.5" style="font-size: 0.68rem;">Vencido</span>
                                    <?php elseif (!$activo): ?>
                                        <span class="badge bg-light text-muted border font-monospace py-1 px-1.5" style="font-size: 0.68rem;">Anulado</span>
                                    <?php endif; ?>

                                    <div class="dropdown d-inline-block">
                                        <button class="btn btn-action-trigger dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Más opciones">
                                            <i class="bi bi-three-dots-vertical"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end dropdown-menu-sicm shadow-sm">
                                            <?php if (tienePermiso('RECIPES_GESTIONAR')): ?>
                                                <li>
                                                    <a class="dropdown-item" href="index.php?tab=recipes&filtro_estado=<?= htmlspecialchars($filtroEstadoRecipe) ?>&editar_id=<?= (int) $r['id'] ?><?= $filtroPacienteId ? '&paciente_id=' . (int)$filtroPacienteId : '' ?>">
                                                        <i class="bi bi-pencil-square text-primary"></i> <?= $vencido ? 'Renovar Récipe' : 'Editar Récipe' ?>
                                                    </a>
                                                </li>
                                                <li>
                                                    <form action="procesar.php" method="POST" class="m-0"
                                                          onsubmit="return confirm('¿Confirma que desea <?= $activo ? 'anular/desactivar' : 'reactivar' ?> este récipe médico?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="accion" value="toggle_estado_recipe">
                                                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                                        <button type="submit" class="dropdown-item <?= $activo ? 'text-danger' : 'text-success' ?>">
                                                            <i class="bi <?= $activo ? 'bi-slash-circle text-danger' : 'bi-check-circle text-success' ?>"></i>
                                                            <?= $activo ? 'Anular Prescripción' : 'Activar Prescripción' ?>
                                                        </button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>
                                            <?php if (tienePermiso('AUDIT_VER')): ?>
                                                <li><hr class="dropdown-divider my-1"></li>
                                                <li>
                                                    <a class="dropdown-item" href="index.php?tab=auditoria&subtab=deltas&tabla=tratamientos_autorizados&registro_id=<?= (int) $r['id'] ?>">
                                                        <i class="bi bi-clock-history text-secondary"></i> Historial Forense Delta
                                                    </a>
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

    <!-- Paginador Institucional -->
    <?php if ($totalPaginas > 1): ?>
        <?php
        $pagQuery = "&filtro_estado=" . urlencode($filtroEstadoRecipe)
            . "&q_recipe=" . urlencode($busquedaRecipe)
            . "&filtro_patologia=" . urlencode((string)$filtroPatologiaRecipe)
            . ($filtroPacienteId ? "&paciente_id=" . (int)$filtroPacienteId : "");
        ?>
        <div class="card-footer bg-white border-top d-flex justify-content-between align-items-center py-2 px-3">
            <span class="text-muted small" style="font-size: 0.74rem;">
                Página <?= $paginaActual ?> de <?= $totalPaginas ?> (<?= number_format($totalRecipesFiltrados) ?> registros)
            </span>
            <nav aria-label="Navegación de récipes">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= ($paginaActual <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="index.php?tab=recipes<?= $pagQuery ?>&p_recipe=<?= $paginaActual - 1 ?>">
                            <i class="bi bi-chevron-left"></i>
                        </a>
                    </li>
                    <?php for ($pg = 1; $pg <= $totalPaginas; $pg++): ?>
                        <?php if ($pg === 1 || $pg === $totalPaginas || ($pg >= $paginaActual - 2 && $pg <= $paginaActual + 2)): ?>
                            <li class="page-item <?= ($pg === $paginaActual) ? 'active' : '' ?>">
                                <a class="page-link" href="index.php?tab=recipes<?= $pagQuery ?>&p_recipe=<?= $pg ?>"><?= $pg ?></a>
                            </li>
                        <?php elseif ($pg === $paginaActual - 3 || $pg === $paginaActual + 3): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <li class="page-item <?= ($paginaActual >= $totalPaginas) ? 'disabled' : '' ?>">
                        <a class="page-link" href="index.php?tab=recipes<?= $pagQuery ?>&p_recipe=<?= $paginaActual + 1 ?>">
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const recEmision = document.getElementById('recipe_fecha_emision');
    const recVenc = document.getElementById('recipe_fecha_vencimiento');
    if (recEmision && recVenc) {
        recEmision.addEventListener('change', function () {
            recVenc.min = this.value;
            if (recVenc.value && recVenc.value < this.value) {
                recVenc.value = this.value;
            }
        });
    }
    <?php if (!empty($recipeEdicion)): ?>
        const mRec = document.getElementById('modalRecipe');
        if (mRec) new bootstrap.Modal(mRec).show();
    <?php endif; ?>
});
</script>
