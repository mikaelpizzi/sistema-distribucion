<?php
// src/views/tabs/tab_recipes.php
// SICM | Módulo Autosuficiente: Récipes Médicos y Tratamientos Autorizados
declare(strict_types=1);

$moduloNombre = 'Récipes Médicos';
$seccionNombre = 'Gestión de Pacientes';

$puedeDispensar = tienePermiso('DESP_PROCESAR') || esRol('rol_farmaceuta') || esRol('rol_admin');

// Resolver primero los IDs activos de filtro o edición para que los catálogos acotados siempre los incluyan
$filtroEstadoRecipe = trim(inputStr($_GET, 'filtro_estado', 'vigentes'));
if (!in_array($filtroEstadoRecipe, ['vigentes', 'vencidos', 'todos'], true)) {
    $filtroEstadoRecipe = 'vigentes';
}

$busquedaRecipe = trim(inputStr($_GET, 'q_recipe'));
$filtroPatologiaRecipe = trim(inputStr($_GET, 'filtro_patologia', 'todas'));
$filtroPacienteId = !empty($_GET['paciente_id']) ? (int) $_GET['paciente_id'] : null;

$recipeEdicion = null;
if (!empty($_GET['editar_id']) || !empty($_GET['editar'])) {
    $edId = (int) (!empty($_GET['editar_id']) ? $_GET['editar_id'] : $_GET['editar']);
    $stmtEd = $pdo->prepare("
        SELECT t.*, p.nombre_completo AS paciente_nombre
        FROM tratamientos_autorizados t
        LEFT JOIN pacientes p ON t.paciente_id = p.id
        WHERE t.id = :id
    ");
    $stmtEd->execute([':id' => $edId]);
    $recipeEdicion = $stmtEd->fetch(PDO::FETCH_ASSOC) ?: null;
}

$selectedPacId = $recipeEdicion ? (int) $recipeEdicion['paciente_id'] : ($filtroPacienteId ?: 0);
$selectedMedId = $recipeEdicion ? (int) $recipeEdicion['medicamento_id'] : 0;
$selectedMedicoId = ($recipeEdicion && !empty($recipeEdicion['medico_id'])) ? (int) $recipeEdicion['medico_id'] : 0;

// 1. Catálogos Normalizados para Selectores Clínicos (muestra acotada con índice para evitar filesort)
$catalogoPacientes = $pdo->query("
    SELECT p.id, p.cedula, td.codigo AS tipo_doc_codigo, p.nombre_completo
    FROM pacientes p
    LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
    ORDER BY p.nombre_completo ASC
    LIMIT 30
")->fetchAll(PDO::FETCH_ASSOC);

if ($selectedPacId > 0) {
    $yaEnCatalogoPac = false;
    foreach ($catalogoPacientes as $pac) {
        if ((int) $pac['id'] === $selectedPacId) {
            $yaEnCatalogoPac = true;
            break;
        }
    }
    if (!$yaEnCatalogoPac) {
        $stmtSelPac = $pdo->prepare("
            SELECT p.id, p.cedula, td.codigo AS tipo_doc_codigo, p.nombre_completo
            FROM pacientes p
            LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
            WHERE p.id = :id
        ");
        $stmtSelPac->execute([':id' => $selectedPacId]);
        $pacSel = $stmtSelPac->fetch(PDO::FETCH_ASSOC);
        if ($pacSel) {
            array_unshift($catalogoPacientes, $pacSel);
        }
    }
}

$catalogoMedicamentos = $pdo->query("
    SELECT m.id, m.nombre_generico, m.concentracion, ff.nombre AS forma_nombre
    FROM medicamentos m
    LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
    WHERE m.activo = 1
    ORDER BY m.nombre_generico ASC
    LIMIT 30
")->fetchAll(PDO::FETCH_ASSOC);

if ($selectedMedId > 0) {
    $yaEnCatalogoMed = false;
    foreach ($catalogoMedicamentos as $med) {
        if ((int) $med['id'] === $selectedMedId) {
            $yaEnCatalogoMed = true;
            break;
        }
    }
    if (!$yaEnCatalogoMed) {
        $stmtSelMed = $pdo->prepare("
            SELECT m.id, m.nombre_generico, m.concentracion, ff.nombre AS forma_nombre
            FROM medicamentos m
            LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
            WHERE m.id = :id
        ");
        $stmtSelMed->execute([':id' => $selectedMedId]);
        $medSel = $stmtSelMed->fetch(PDO::FETCH_ASSOC);
        if ($medSel) {
            array_unshift($catalogoMedicamentos, $medSel);
        }
    }
}

$catalogoPatologias = $pdo->query("
    SELECT id, codigo_cie10, nombre
    FROM patologias
    WHERE activo = 1
    ORDER BY id ASC
    LIMIT 25
")->fetchAll(PDO::FETCH_ASSOC);

$selectedPatIds = [];
if ($recipeEdicion && !empty($recipeEdicion['patologia_id'])) {
    $selectedPatIds[] = (int) $recipeEdicion['patologia_id'];
}
if ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '' && ctype_digit($filtroPatologiaRecipe)) {
    $selectedPatIds[] = (int) $filtroPatologiaRecipe;
}
foreach (array_unique($selectedPatIds) as $spId) {
    $yaEnCatPat = false;
    foreach ($catalogoPatologias as $pat) {
        if ((int) $pat['id'] === $spId) {
            $yaEnCatPat = true;
            break;
        }
    }
    if (!$yaEnCatPat) {
        $stmtSelPat = $pdo->prepare("SELECT id, codigo_cie10, nombre FROM patologias WHERE id = :id");
        $stmtSelPat->execute([':id' => $spId]);
        $patSel = $stmtSelPat->fetch(PDO::FETCH_ASSOC);
        if ($patSel) {
            array_unshift($catalogoPatologias, $patSel);
        }
    }
}

$catalogoMedicos = $pdo->query("
    SELECT id, nombres, apellidos, matricula_mpps, especialidad, telefono, activo
    FROM medicos
    WHERE activo = 1
    ORDER BY apellidos ASC, nombres ASC
    LIMIT 30
")->fetchAll(PDO::FETCH_ASSOC);

if ($selectedMedicoId > 0) {
    $yaEnCatalogoDoc = false;
    foreach ($catalogoMedicos as $doc) {
        if ((int) $doc['id'] === $selectedMedicoId) {
            $yaEnCatalogoDoc = true;
            break;
        }
    }
    if (!$yaEnCatalogoDoc) {
        $stmtSelDoc = $pdo->prepare("
            SELECT id, nombres, apellidos, matricula_mpps, especialidad, telefono, activo
            FROM medicos
            WHERE id = :id
        ");
        $stmtSelDoc->execute([':id' => $selectedMedicoId]);
        $docSel = $stmtSelDoc->fetch(PDO::FETCH_ASSOC);
        if ($docSel) {
            array_unshift($catalogoMedicos, $docSel);
        }
    }
}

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
    $likeRecipe = '%' . escapeLike($busquedaRecipe) . '%';
    $condRecipes[] = "(p.cedula LIKE :q1 OR p.nombre_completo LIKE :q2 OR m.nombre_generico LIKE :q3 OR t.medico_prescriptor LIKE :q4 OR med.nombres LIKE :q5 OR med.apellidos LIKE :q6 OR med.matricula_mpps LIKE :q7 OR t.codigo_recipe LIKE :q8)";
    $paramsRecipes[':q1'] = $likeRecipe;
    $paramsRecipes[':q2'] = $likeRecipe;
    $paramsRecipes[':q3'] = $likeRecipe;
    $paramsRecipes[':q4'] = $likeRecipe;
    $paramsRecipes[':q5'] = $likeRecipe;
    $paramsRecipes[':q6'] = $likeRecipe;
    $paramsRecipes[':q7'] = $likeRecipe;
    $paramsRecipes[':q8'] = $likeRecipe;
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
           t.fecha_emision_recipe, t.fecha_vencimiento_recipe, t.medico_prescriptor, t.codigo_recipe,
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

<!-- Modal de Registro / Edición de Récipe Médico -->
<div class="modal fade" id="modalRecipe" tabindex="-1" aria-labelledby="modalRecipeLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST" id="form-recipe" novalidate>
                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold" id="modalRecipeLabel">
                        <i
                            class="bi <?= $recipeEdicion ? 'bi-pencil-square text-warning' : 'bi-file-earmark-medical text-primary' ?> me-1"></i>
                        <?= $recipeEdicion ? 'Actualizar Récipe Médico — ' . htmlspecialchars($recipeEdicion['paciente_nombre'] ?? 'Prescripción Clínica') : 'Emitir Nuevo Récipe Médico' ?>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <input type="hidden" name="csrf_token"
                        value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="guardar_recipe">
                    <input type="hidden" name="id" value="<?= $recipeEdicion ? (int) $recipeEdicion['id'] : '' ?>">

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Paciente Titular <span class="text-danger">*</span></label>
                            <select name="paciente_id" id="recipe_paciente_id"
                                class="form-select form-select-sm select-searchable" data-searchable="true"
                                data-remote-url="buscar_catalogo.php?tipo=pacientes" required>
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
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small fw-semibold text-secondary mb-0">
                                    Médico Prescriptor Acreditado <span class="text-danger">*</span>
                                </label>
                                <?php if (tienePermiso('MAESTRAS_GESTIONAR')): ?>
                                    <a href="index.php?tab=maestras#sec-medicos" target="_blank" rel="noopener noreferrer"
                                        class="small text-decoration-none" style="font-size: 0.70rem;">
                                        <i class="bi bi-person-plus me-1"></i>Gestionar Padrón
                                    </a>
                                <?php endif; ?>
                            </div>
                            <select name="medico_id" id="recipe_medico_id"
                                class="form-select form-select-sm select-searchable" data-searchable="true"
                                data-remote-url="buscar_catalogo.php?tipo=medicos" required>
                                <option value="">-- Seleccione médico tratante acreditado --</option>
                                <?php foreach ($catalogoMedicos as $medDoc): ?>
                                    <?php
                                    $selectedMedDoc = false;
                                    if ($recipeEdicion) {
                                        if (!empty($recipeEdicion['medico_id']) && (int) $recipeEdicion['medico_id'] === (int) $medDoc['id']) {
                                            $selectedMedDoc = true;
                                        } elseif (empty($recipeEdicion['medico_id']) && !empty($recipeEdicion['medico_prescriptor'])) {
                                            if (stripos($recipeEdicion['medico_prescriptor'], $medDoc['matricula_mpps']) !== false || stripos($recipeEdicion['medico_prescriptor'], $medDoc['apellidos']) !== false) {
                                                $selectedMedDoc = true;
                                            }
                                        }
                                    }
                                    ?>
                                    <option value="<?= (int) $medDoc['id'] ?>" <?= $selectedMedDoc ? 'selected' : '' ?>>
                                        Dr(a). <?= htmlspecialchars($medDoc['nombres'] . ' ' . $medDoc['apellidos']) ?> —
                                        Matrícula: <?= htmlspecialchars($medDoc['matricula_mpps']) ?>
                                        (<?= htmlspecialchars($medDoc['especialidad']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Fecha de Emisión <span class="text-danger">*</span></label>
                            <input type="date" name="fecha_emision_recipe" id="recipe_fecha_emision"
                                class="form-control form-control-sm" required
                                value="<?= $recipeEdicion ? htmlspecialchars($recipeEdicion['fecha_emision_recipe']) : date('Y-m-d') ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Fecha de Vencimiento <span class="text-danger">*</span></label>
                            <input type="date" name="fecha_vencimiento_recipe" id="recipe_fecha_vencimiento"
                                class="form-control form-control-sm" required
                                min="<?= $recipeEdicion ? htmlspecialchars($recipeEdicion['fecha_emision_recipe']) : date('Y-m-d') ?>"
                                value="<?= $recipeEdicion ? htmlspecialchars($recipeEdicion['fecha_vencimiento_recipe']) : date('Y-m-d', strtotime('+6 months')) ?>">
                        </div>
                    </div>

                    <?php if ($recipeEdicion): ?>
                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-secondary mb-1">Patología Asociada (CIE-10) <span class="text-danger">*</span></label>
                                <select name="patologia_id" id="recipe_patologia_id"
                                    class="form-select form-select-sm select-searchable" data-searchable="true"
                                    data-remote-url="buscar_catalogo.php?tipo=patologias" required>
                                    <option value="">-- Seleccionar Diagnóstico CIE-10 --</option>
                                    <?php foreach ($catalogoPatologias as $pat): ?>
                                        <?php $selPat = ((int) $recipeEdicion['patologia_id'] === (int) $pat['id']); ?>
                                        <option value="<?= (int) $pat['id'] ?>" <?= $selPat ? 'selected' : '' ?>>
                                            [<?= htmlspecialchars($pat['codigo_cie10'] ?? 'S/C') ?>]
                                            <?= htmlspecialchars($pat['nombre']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-secondary mb-1">Medicamento Prescrito <span class="text-danger">*</span></label>
                                <select name="medicamento_id" id="recipe_medicamento_id"
                                    class="form-select form-select-sm select-searchable" data-searchable="true"
                                    data-remote-url="buscar_catalogo.php?tipo=medicamentos" required>
                                    <option value="">-- Seleccionar Fármaco del Vademécum --</option>
                                    <?php foreach ($catalogoMedicamentos as $med): ?>
                                        <?php $selMed = ((int) $recipeEdicion['medicamento_id'] === (int) $med['id']); ?>
                                        <option value="<?= (int) $med['id'] ?>" <?= $selMed ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($med['nombre_generico']) ?>
                                            <?= htmlspecialchars($med['concentracion']) ?>
                                            (<?= htmlspecialchars($med['forma_nombre'] ?? 'Sin forma') ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label small fw-semibold text-secondary mb-1">Dosis Mensual <span class="text-danger">*</span></label>
                                <input type="number" name="dosis_mensual" id="recipe_dosis_mensual" class="form-control form-control-sm"
                                    min="1" max="9999" step="1" required placeholder="30"
                                    value="<?= (int) $recipeEdicion['dosis_mensual'] ?>">
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="d-flex justify-content-between align-items-center mb-2 pt-2 border-top">
                            <span class="small fw-semibold text-secondary">Medicamentos y Diagnósticos del Récipe</span>
                        </div>
                        <div id="recipe-items-error" class="alert alert-danger py-1.5 px-2 small d-none mb-2" style="font-size: 0.76rem;"></div>
                        <div id="recipe-items-container" class="d-flex flex-column gap-2">
                            <div class="recipe-item-row border rounded p-2 bg-light-subtle position-relative">
                                <div class="row g-2 align-items-end">
                                    <div class="col-12 col-md-5">
                                        <label class="form-label small fw-semibold text-secondary mb-1" style="font-size: 0.75rem;">Medicamento Prescrito <span class="text-danger">*</span></label>
                                        <select name="medicamento_id[]" class="form-select form-select-sm select-searchable recipe-item-med"
                                            data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=medicamentos">
                                            <option value="">-- Seleccionar Fármaco del Vademécum --</option>
                                            <?php foreach ($catalogoMedicamentos as $med): ?>
                                                <option value="<?= (int) $med['id'] ?>">
                                                    <?= htmlspecialchars($med['nombre_generico']) ?>
                                                    <?= htmlspecialchars($med['concentracion']) ?>
                                                    (<?= htmlspecialchars($med['forma_nombre'] ?? 'Sin forma') ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-5">
                                        <label class="form-label small fw-semibold text-secondary mb-1" style="font-size: 0.75rem;">Patología Asociada (CIE-10) <span class="text-danger">*</span></label>
                                        <select name="patologia_id[]" class="form-select form-select-sm select-searchable recipe-item-pat"
                                            data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=patologias">
                                            <option value="">-- Seleccionar Diagnóstico CIE-10 --</option>
                                            <?php foreach ($catalogoPatologias as $pat): ?>
                                                <option value="<?= (int) $pat['id'] ?>">
                                                    [<?= htmlspecialchars($pat['codigo_cie10'] ?? 'S/C') ?>]
                                                    <?= htmlspecialchars($pat['nombre']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-2 d-flex align-items-end gap-1">
                                        <div class="flex-grow-1">
                                            <label class="form-label small fw-semibold text-secondary mb-1" style="font-size: 0.75rem;">Dosis <span class="text-danger">*</span></label>
                                            <input type="number" name="dosis_mensual[]" class="form-control form-control-sm recipe-item-dosis"
                                                min="1" max="9999" step="1" value="30">
                                        </div>
                                        <button type="button" class="btn btn-outline-danger btn-sm btn-remove-recipe-item d-none px-2 d-inline-flex align-items-center justify-content-center"
                                            style="min-width: 34px; min-height: 31px;"
                                            title="Quitar medicamento" aria-label="Quitar medicamento">&times;</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <template id="tpl-recipe-item-row">
                            <div class="recipe-item-row recipe-ghost-row border rounded p-2 bg-light-subtle position-relative opacity-75">
                                <div class="row g-2 align-items-end">
                                    <div class="col-12 col-md-5">
                                        <label class="form-label small fw-semibold text-secondary mb-1 d-md-none" style="font-size: 0.75rem;">Medicamento Prescrito</label>
                                        <select name="medicamento_id[]" class="form-select form-select-sm select-searchable recipe-item-med"
                                            data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=medicamentos">
                                            <option value="">-- Seleccionar Fármaco del Vademécum --</option>
                                            <?php foreach ($catalogoMedicamentos as $med): ?>
                                                <option value="<?= (int) $med['id'] ?>">
                                                    <?= htmlspecialchars($med['nombre_generico']) ?>
                                                    <?= htmlspecialchars($med['concentracion']) ?>
                                                    (<?= htmlspecialchars($med['forma_nombre'] ?? 'Sin forma') ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-5">
                                        <label class="form-label small fw-semibold text-secondary mb-1 d-md-none" style="font-size: 0.75rem;">Patología Asociada (CIE-10)</label>
                                        <select name="patologia_id[]" class="form-select form-select-sm select-searchable recipe-item-pat"
                                            data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=patologias">
                                            <option value="">-- Seleccionar Diagnóstico CIE-10 --</option>
                                            <?php foreach ($catalogoPatologias as $pat): ?>
                                                <option value="<?= (int) $pat['id'] ?>">
                                                    [<?= htmlspecialchars($pat['codigo_cie10'] ?? 'S/C') ?>]
                                                    <?= htmlspecialchars($pat['nombre']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-2 d-flex align-items-end gap-1">
                                        <div class="flex-grow-1">
                                            <label class="form-label small fw-semibold text-secondary mb-1 d-md-none" style="font-size: 0.75rem;">Dosis</label>
                                            <input type="number" name="dosis_mensual[]" class="form-control form-control-sm recipe-item-dosis"
                                                min="1" max="9999" step="1" value="30">
                                        </div>
                                        <button type="button" class="btn btn-outline-danger btn-sm btn-remove-recipe-item d-none px-2 d-inline-flex align-items-center justify-content-center"
                                            style="min-width: 34px; min-height: 31px;"
                                            title="Quitar medicamento" aria-label="Quitar medicamento">&times;</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    <?php endif; ?>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-end gap-2">
                    <?php if ($recipeEdicion): ?>
                        <a href="index.php?tab=recipes<?= $filtroPacienteId ? '&paciente_id=' . (int) $filtroPacienteId : '' ?>"
                            class="btn btn-outline-secondary btn-sm">
                            Cancelar
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                            Cancelar
                        </button>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">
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
                <a href="index.php?tab=recipes&filtro_estado=vigentes<?= $busquedaRecipe !== '' ? '&q_recipe=' . urlencode($busquedaRecipe) : '' ?><?= ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '') ? '&filtro_patologia=' . urlencode((string) $filtroPatologiaRecipe) : '' ?><?= $filtroPacienteId ? '&paciente_id=' . (int) $filtroPacienteId : '' ?>"
                    class="card-sicm-tab-link <?= $filtroEstadoRecipe === 'vigentes' ? 'active' : '' ?>">
                    Récipes Vigentes <span class="card-sicm-tab-badge"><?= number_format($kpiRecipesVigentes) ?></span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=recipes&filtro_estado=vencidos<?= $busquedaRecipe !== '' ? '&q_recipe=' . urlencode($busquedaRecipe) : '' ?><?= ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '') ? '&filtro_patologia=' . urlencode((string) $filtroPatologiaRecipe) : '' ?><?= $filtroPacienteId ? '&paciente_id=' . (int) $filtroPacienteId : '' ?>"
                    class="card-sicm-tab-link <?= $filtroEstadoRecipe === 'vencidos' ? 'active' : '' ?>">
                    Por Renovar / Vencidos <span
                        class="card-sicm-tab-badge"><?= number_format($kpiRecipesVencidos) ?></span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=recipes&filtro_estado=todos<?= $busquedaRecipe !== '' ? '&q_recipe=' . urlencode($busquedaRecipe) : '' ?><?= ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '') ? '&filtro_patologia=' . urlencode((string) $filtroPatologiaRecipe) : '' ?><?= $filtroPacienteId ? '&paciente_id=' . (int) $filtroPacienteId : '' ?>"
                    class="card-sicm-tab-link <?= $filtroEstadoRecipe === 'todos' ? 'active' : '' ?>">
                    Todos los Récipes <span class="card-sicm-tab-badge"><?= number_format($kpiTotalRecipes) ?></span>
                </a>
            </li>
        </ul>
        <div class="pb-2">
            <?php if (tienePermiso('RECIPES_GESTIONAR')): ?>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal"
                    data-bs-target="#modalRecipe">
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

            <div class="input-group input-group-sm sicm-search-box">
                <span class="input-group-text bg-white text-muted border-end-0"><i class="bi bi-search"></i></span>
                <input type="search" name="q_recipe" class="form-control border-start-0"
                    placeholder="Buscar por cédula, paciente, fármaco o médico..."
                    value="<?= htmlspecialchars($busquedaRecipe) ?>">
                <button type="submit" class="btn btn-outline-secondary border-start-0 bg-white text-secondary"
                    title="Buscar"><i class="bi bi-arrow-return-left"></i></button>
            </div>

            <div style="flex: 1 1 200px; min-width: 0; max-width: 300px;">
                <select name="filtro_patologia" class="form-select form-select-sm select-searchable"
                    data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=patologias" onchange="this.form.submit()">
                    <option value="todas">Todas las patologías CIE-10</option>
                    <?php foreach ($catalogoPatologias as $pat): ?>
                        <option value="<?= (int) $pat['id'] ?>" <?= ((string) $filtroPatologiaRecipe === (string) $pat['id']) ? 'selected' : '' ?>>
                            [<?= htmlspecialchars($pat['codigo_cie10'] ?? 'S/C') ?>] <?= htmlspecialchars($pat['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($filtroPacienteId && $pacienteFiltradoInfo): ?>
                <span
                    class="badge bg-primary-subtle text-primary border border-primary-subtle d-inline-flex align-items-center gap-1 py-1 px-2"
                    style="font-size: 0.76rem;">
                    <i class="bi bi-person-fill"></i>
                    <?= htmlspecialchars($pacienteFiltradoInfo['tipo_doc_codigo'] ?? 'V') ?>-<?= htmlspecialchars($pacienteFiltradoInfo['cedula']) ?>:
                    <?= htmlspecialchars($pacienteFiltradoInfo['nombre_completo']) ?>
                    <a href="index.php?tab=recipes&filtro_estado=<?= htmlspecialchars($filtroEstadoRecipe) ?><?= $busquedaRecipe !== '' ? '&q_recipe=' . urlencode($busquedaRecipe) : '' ?><?= ($filtroPatologiaRecipe !== 'todas' && $filtroPatologiaRecipe !== '') ? '&filtro_patologia=' . urlencode((string) $filtroPatologiaRecipe) : '' ?>"
                        class="text-primary text-decoration-none ms-1" title="Quitar filtro de paciente">
                        <i class="bi bi-x-circle-fill"></i>
                    </a>
                </span>
            <?php endif; ?>

            <?php if ($busquedaRecipe !== '' || $filtroPatologiaRecipe !== 'todas' || $filtroPacienteId): ?>
                <a href="index.php?tab=recipes&filtro_estado=<?= htmlspecialchars($filtroEstadoRecipe) ?>"
                    class="text-secondary small text-decoration-none d-inline-flex align-items-center gap-1 ms-1">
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
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">PACIENTE</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">FÁRMACO Y DOSIS</th>
                    <th
                        style="font-size: 11px; color: #64748B; text-transform: uppercase; min-width: 180px; max-width: 240px;">
                        DIAGNÓSTICO CIE-10</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 125px;">VIGENCIA</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">MÉDICO PRESCRIPTOR</th>
                    <th class="text-center"
                        style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 115px;">ESTADO</th>
                    <th class="text-end pe-3"
                        style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 125px;">ACCIONES</th>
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
                                <div class="mt-1">
                                    <span class="badge bg-light text-secondary border font-monospace py-1 px-2"
                                        style="font-size: 0.72rem;">
                                        <?= htmlspecialchars($r['tipo_doc_codigo'] ?? 'V') ?>-<?= htmlspecialchars($r['paciente_cedula']) ?>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark">
                                    <?= htmlspecialchars($r['medicamento_nombre']) ?>
                                    <span
                                        class="text-muted fw-normal small">(<?= htmlspecialchars($r['medicamento_concentracion']) ?>)</span>
                                </div>
                                <div class="d-flex align-items-center flex-wrap gap-1 mt-0.5">
                                    <?php if (!empty($r['codigo_recipe'])): ?>
                                        <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle font-monospace py-0.5 px-1.5"
                                            style="font-size: 0.66rem;">
                                            <?= htmlspecialchars($r['codigo_recipe']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <span class="badge bg-light text-secondary border py-0.5 px-1.5"
                                        style="font-size: 0.68rem;">
                                        <?= htmlspecialchars($r['forma_nombre'] ?? 'Forma general') ?>
                                    </span>
                                    <span
                                        class="badge bg-info-subtle text-info-emphasis border border-info-subtle font-monospace py-0.5 px-1.5"
                                        style="font-size: 0.68rem;">
                                        <?= (int) $r['dosis_mensual'] ?> und/mes
                                    </span>
                                </div>
                            </td>
                            <td>
                                <span
                                    class="badge bg-secondary-subtle text-secondary border border-secondary-subtle font-monospace py-0.5 px-1.5 mb-0.5 d-inline-block"
                                    style="font-size: 0.68rem;">
                                    <?= htmlspecialchars($r['patologia_cie10'] ?? 'S/C') ?>
                                </span>
                                <div class="text-secondary small"
                                    style="max-width: 220px; font-size: 0.74rem; line-height: 1.25;"
                                    title="<?= htmlspecialchars($r['patologia_nombre']) ?>">
                                    <?= htmlspecialchars($r['patologia_nombre']) ?>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex flex-column gap-0.5">
                                    <div class="text-dark font-monospace" style="font-size: 0.74rem;">
                                        <span class="text-muted">Emi:</span> <?= $emisionFmt ?>
                                    </div>
                                    <div class="font-monospace <?= $vencido ? 'text-danger fw-semibold' : 'text-dark' ?>"
                                        style="font-size: 0.74rem;">
                                        <span class="text-muted">Ven:</span> <?= $vencimientoFmt ?>
                                    </div>
                                    <?php if ($porRenovar): ?>
                                        <div>
                                            <span
                                                class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle py-0.5 px-1 font-monospace"
                                                style="font-size: 0.66rem;">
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
                                    <span class="badge badge-status-inactive">Anulado</span>
                                <?php elseif ($vencido): ?>
                                    <span class="badge badge-status-danger">Vencido</span>
                                <?php elseif ($entregadoEsteMes): ?>
                                    <span class="badge badge-status-active">Entregado (Mes)</span>
                                <?php else: ?>
                                    <span class="badge badge-status-info">Disponible</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-3">
                                <?php
                                $puedeDispensarFila = ($activo && !$vencido && $puedeDispensar && !$entregadoEsteMes);
                                $tieneMenuFila = (tienePermiso('RECIPES_GESTIONAR') || tienePermiso('AUDIT_VER'));
                                ?>
                                <?php if (!$puedeDispensarFila && !$tieneMenuFila): ?>
                                    <span class="text-muted small">—</span>
                                <?php else: ?>
                                    <div class="d-flex justify-content-end align-items-center gap-1">
                                        <?php if ($puedeDispensarFila): ?>
                                            <a href="index.php?tab=despachos&q_paciente=<?= urlencode($r['paciente_cedula']) ?>"
                                                class="btn btn-sm btn-action-info d-inline-flex align-items-center gap-1 text-decoration-none"
                                                title="Iniciar dispensación asistencial">
                                                Dispensar
                                            </a>
                                        <?php endif; ?>

                                        <?php if ($tieneMenuFila): ?>
                                            <div class="dropdown d-inline-block">
                                                <button class="btn btn-action-trigger dropdown-toggle" type="button"
                                                    data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}'
                                                    aria-expanded="false" title="Más opciones">
                                                    <i class="bi bi-three-dots-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end dropdown-menu-sicm shadow-sm">
                                                    <?php if (tienePermiso('RECIPES_GESTIONAR')): ?>
                                                        <li>
                                                            <a class="dropdown-item"
                                                                href="index.php?tab=recipes&filtro_estado=<?= htmlspecialchars($filtroEstadoRecipe) ?>&editar_id=<?= (int) $r['id'] ?><?= $filtroPacienteId ? '&paciente_id=' . (int) $filtroPacienteId : '' ?>">
                                                                <i class="bi bi-pencil-square text-primary"></i>
                                                                <?= $vencido ? 'Renovar Récipe' : 'Editar Récipe' ?>
                                                            </a>
                                                        </li>
                                                        <li>
                                                            <form action="procesar.php" method="POST" class="m-0"
                                                                data-confirm="¿Confirma que desea <?= $activo ? 'anular/desactivar' : 'reactivar' ?> este récipe médico?">
                                                                <input type="hidden" name="csrf_token"
                                                                    value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                                <input type="hidden" name="accion" value="toggle_estado_recipe">
                                                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                                                <button type="submit"
                                                                    class="dropdown-item <?= $activo ? 'text-danger' : 'text-success' ?>">
                                                                    <i
                                                                        class="bi <?= $activo ? 'bi-slash-circle text-danger' : 'bi-check-circle text-success' ?>"></i>
                                                                    <?= $activo ? 'Anular Prescripción' : 'Activar Prescripción' ?>
                                                                </button>
                                                            </form>
                                                        </li>
                                                    <?php endif; ?>
                                                    <?php if (tienePermiso('AUDIT_VER')): ?>
                                                        <li>
                                                            <hr class="dropdown-divider my-1">
                                                        </li>
                                                        <li>
                                                            <a class="dropdown-item"
                                                                href="index.php?tab=auditoria&subtab=deltas&tabla=tratamientos_autorizados&registro_id=<?= (int) $r['id'] ?>">
                                                                <i class="bi bi-clock-history text-secondary"></i> Historial de Cambios
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Paginador Institucional -->
    <?= renderPaginacionSICM(
        $paginaActual,
        $totalPaginas,
        $totalRecipesFiltrados,
        'p_recipe',
        [
            'tab' => 'recipes',
            'filtro_estado' => $filtroEstadoRecipe,
            'q_recipe' => $busquedaRecipe,
            'filtro_patologia' => (string) $filtroPatologiaRecipe,
            'paciente_id' => $filtroPacienteId ? (int) $filtroPacienteId : null,
        ],
        'récipes'
    ) ?>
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
        const mRec = document.getElementById('modalRecipe');
        if (mRec) {
            mRec.addEventListener('hidden.bs.modal', () => {
                const url = new URL(window.location.href);
                if (url.searchParams.has('editar_id') || url.searchParams.has('editar')) {
                    url.searchParams.delete('editar_id');
                    url.searchParams.delete('editar');
                    window.location.href = url.toString();
                }
            });
            <?php if (!empty($recipeEdicion)): ?>
                new bootstrap.Modal(mRec).show();
            <?php endif; ?>
        }

        // Flujo de fila vacía automática para récipes con múltiples medicamentos
        const itemsContainer = document.getElementById('recipe-items-container');
        const tplItem = document.getElementById('tpl-recipe-item-row');
        const itemsError = document.getElementById('recipe-items-error');
        const formRecipe = document.getElementById('form-recipe');

        const isRowEmpty = (row) => {
            const med = row.querySelector('.recipe-item-med')?.value || '';
            const pat = row.querySelector('.recipe-item-pat')?.value || '';
            return med === '' && pat === '';
        };

        const syncRecipeRowsState = () => {
            if (!itemsContainer) return;
            const rows = Array.from(itemsContainer.querySelectorAll('.recipe-item-row'));
            const filledCount = rows.filter(r => !isRowEmpty(r)).length;
            rows.forEach((row, idx) => {
                const isLast = (idx === rows.length - 1);
                const empty = isRowEmpty(row);
                row.classList.toggle('opacity-75', empty && isLast && rows.length > 1);
                row.classList.toggle('recipe-ghost-row', empty && isLast && rows.length > 1);
                const btn = row.querySelector('.btn-remove-recipe-item');
                if (btn) {
                    const hideBtn = (empty && isLast) || filledCount <= 1;
                    btn.classList.toggle('d-none', hideBtn);
                }
            });
        };

        const appendGhostRow = () => {
            if (!itemsContainer || !tplItem) return;
            const fragment = tplItem.content.cloneNode(true);
            const newRow = fragment.querySelector('.recipe-item-row');
            itemsContainer.appendChild(fragment);
            if (window.SearchableSelect && typeof window.SearchableSelect.init === 'function') {
                window.SearchableSelect.init(newRow);
            }
            syncRecipeRowsState();
        };

        if (itemsContainer && tplItem) {
            itemsContainer.addEventListener('change', (e) => {
                const row = e.target.closest('.recipe-item-row');
                if (!row) return;
                const medSel = row.querySelector('.recipe-item-med');
                const patSel = row.querySelector('.recipe-item-pat');

                // Si se elige un medicamento en una fila sin patología, heredar la patología de la fila anterior
                if (e.target.classList.contains('recipe-item-med') && medSel && medSel.value !== '' && patSel && patSel.value === '') {
                    const rows = Array.from(itemsContainer.querySelectorAll('.recipe-item-row'));
                    const idx = rows.indexOf(row);
                    if (idx > 0) {
                        const prevPat = rows[idx - 1].querySelector('.recipe-item-pat');
                        if (prevPat && prevPat.value !== '') {
                            const prevText = prevPat.selectedIndex >= 0 ? prevPat.options[prevPat.selectedIndex].text : '';
                            let opt = Array.from(patSel.options).find(o => o.value === prevPat.value);
                            if (!opt) {
                                opt = new Option(prevText, prevPat.value, true, true);
                                patSel.add(opt);
                            }
                            patSel.value = prevPat.value;
                            const patWrapper = patSel.closest('.searchable-select-wrapper');
                            const patLabel = patWrapper ? patWrapper.querySelector('.searchable-label') : null;
                            if (patLabel && prevText) {
                                patLabel.textContent = prevText;
                                patLabel.classList.remove('text-muted');
                            }
                        }
                    }
                }

                const rows = Array.from(itemsContainer.querySelectorAll('.recipe-item-row'));
                const lastRow = rows[rows.length - 1];
                if (row === lastRow && medSel && medSel.value !== '') {
                    appendGhostRow();
                } else {
                    syncRecipeRowsState();
                }
            });

            // Al pulsar Enter en Dosis, mover el foco al selector de medicamento de la siguiente fila en lugar de enviar
            itemsContainer.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && e.target.classList.contains('recipe-item-dosis')) {
                    e.preventDefault();
                    const rows = Array.from(itemsContainer.querySelectorAll('.recipe-item-row'));
                    const row = e.target.closest('.recipe-item-row');
                    const idx = rows.indexOf(row);
                    const nextRow = rows[idx + 1];
                    if (nextRow) {
                        const nextMedTrigger = nextRow.querySelector('.searchable-trigger') || nextRow.querySelector('.recipe-item-med');
                        if (nextMedTrigger) nextMedTrigger.focus();
                    }
                }
            });

            itemsContainer.addEventListener('click', (e) => {
                const btn = e.target.closest('.btn-remove-recipe-item');
                if (!btn) return;
                const rows = itemsContainer.querySelectorAll('.recipe-item-row');
                if (rows.length <= 1) return;
                const row = btn.closest('.recipe-item-row');
                if (row) {
                    row.remove();
                    syncRecipeRowsState();
                }
            });

            syncRecipeRowsState();
        }

        if (formRecipe && itemsContainer) {
            formRecipe.addEventListener('submit', (e) => {
                if (itemsError) {
                    itemsError.classList.add('d-none');
                    itemsError.textContent = '';
                }
                const rows = Array.from(itemsContainer.querySelectorAll('.recipe-item-row'));
                const seenMeds = new Set();
                let validCount = 0;

                for (const row of rows) {
                    const medVal = row.querySelector('.recipe-item-med')?.value || '';
                    const patVal = row.querySelector('.recipe-item-pat')?.value || '';
                    const dosisVal = parseInt(row.querySelector('.recipe-item-dosis')?.value || '0', 10);

                    if (medVal === '' && patVal === '') {
                        continue; // Ignorar fila vacía final
                    }
                    if (medVal === '' || patVal === '' || isNaN(dosisVal) || dosisVal < 1 || dosisVal > 9999) {
                        e.preventDefault();
                        if (itemsError) {
                            itemsError.textContent = 'Complete el medicamento, la patología CIE-10 y la dosis (1-9999) en todas las líneas iniciadas.';
                            itemsError.classList.remove('d-none');
                        }
                        return;
                    }
                    if (seenMeds.has(medVal)) {
                        e.preventDefault();
                        if (itemsError) {
                            itemsError.textContent = 'No puede repetir el mismo medicamento en dos líneas del mismo récipe.';
                            itemsError.classList.remove('d-none');
                        }
                        return;
                    }
                    seenMeds.add(medVal);
                    validCount++;
                }

                if (validCount === 0) {
                    e.preventDefault();
                    if (itemsError) {
                        itemsError.textContent = 'Debe seleccionar al menos un medicamento y su patología CIE-10.';
                        itemsError.classList.remove('d-none');
                    }
                }
            });
        }
    });
</script>