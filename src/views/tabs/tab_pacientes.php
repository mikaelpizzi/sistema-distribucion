<?php
// src/views/tabs/tab_pacientes.php
// SICM | Módulo Autosuficiente: Padrón de Pacientes y Expedientes Clínicos
declare(strict_types=1);

$moduloNombre = 'Padrón de Pacientes';
$seccionNombre = 'Gestión Clínica';

$puedeDispensar = tienePermiso('DESP_PROCESAR') || esRol('rol_farmaceuta') || esRol('rol_admin');

// 1. Catálogos Normalizados de Tipos de Documento y Vías de Contacto (Cero Hardcoding)
$catalogoTiposDoc = $pdo->query("SELECT * FROM tipos_documento WHERE activo = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$todosTiposDocFiltro = $pdo->query("SELECT * FROM tipos_documento ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$catalogoTiposContacto = $pdo->query("SELECT * FROM tipos_contacto ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

// 2. Métricas del Padrón y Expedientes Clínicos (KPIs Institucionales consolidados en 1 consulta)
$kpiPacRow = $pdo->query("
    SELECT COUNT(*) AS total_pacientes,
           SUM(CASE WHEN tv.paciente_id IS NOT NULL THEN 1 ELSE 0 END) AS con_recipe_vigente,
           SUM(CASE WHEN tv.paciente_id IS NULL THEN 1 ELSE 0 END) AS sin_recipe_activo
    FROM pacientes p
    LEFT JOIN (
        SELECT DISTINCT paciente_id
        FROM tratamientos_autorizados
        WHERE activo = 1 AND fecha_vencimiento_recipe >= CURRENT_DATE
    ) tv ON tv.paciente_id = p.id
")->fetch(PDO::FETCH_ASSOC) ?: [];
$kpiTotalPacientes = (int) ($kpiPacRow['total_pacientes'] ?? 0);
$kpiConRecipeVigente = (int) ($kpiPacRow['con_recipe_vigente'] ?? 0);
$kpiSinRecipeActivo = (int) ($kpiPacRow['sin_recipe_activo'] ?? 0);

// 3. Parámetros de Pestaña, Búsqueda y Filtros
$vista = $_GET['vista'] ?? 'todos';
if (!in_array($vista, ['todos', 'con_recipe', 'sin_recipe'], true)) {
    $vista = 'todos';
}

$busquedaPaciente = trim($_GET['q_paciente'] ?? '');
$filtroTipoDoc = trim($_GET['tipo_doc'] ?? 'todos');

$condPacientes = [];
$paramsPacientes = [];

if ($vista === 'con_recipe') {
    $condPacientes[] = "EXISTS (SELECT 1 FROM tratamientos_autorizados ta WHERE ta.paciente_id = p.id AND ta.activo = 1 AND ta.fecha_vencimiento_recipe >= CURRENT_DATE)";
} elseif ($vista === 'sin_recipe') {
    $condPacientes[] = "NOT EXISTS (SELECT 1 FROM tratamientos_autorizados ta WHERE ta.paciente_id = p.id AND ta.activo = 1 AND ta.fecha_vencimiento_recipe >= CURRENT_DATE)";
}

if ($busquedaPaciente !== '') {
    $condPacientes[] = "(p.cedula LIKE :q OR p.nombre_completo LIKE :q OR EXISTS (SELECT 1 FROM paciente_contactos pc_sub WHERE pc_sub.paciente_id = p.id AND pc_sub.valor LIKE :q))";
    $paramsPacientes[':q'] = '%' . $busquedaPaciente . '%';
}

if ($filtroTipoDoc !== 'todos' && $filtroTipoDoc !== '') {
    if (ctype_digit($filtroTipoDoc)) {
        $condPacientes[] = "p.tipo_documento_id = :tipo_doc_id";
        $paramsPacientes[':tipo_doc_id'] = (int) $filtroTipoDoc;
    } else {
        $condPacientes[] = "td.codigo = :tipo_doc_cod";
        $paramsPacientes[':tipo_doc_cod'] = strtoupper($filtroTipoDoc);
    }
}

$wherePacientesSql = !empty($condPacientes) ? 'WHERE ' . implode(' AND ', $condPacientes) : '';

// 4. Paginación de Pacientes
$stmtCountPac = $pdo->prepare("SELECT COUNT(*) FROM pacientes p LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id {$wherePacientesSql}");
$stmtCountPac->execute($paramsPacientes);
$totalRegistrosPacientes = (int) $stmtCountPac->fetchColumn();
$totalPacientesFiltrados = $totalRegistrosPacientes;

$limitePorPagina = 20;
$paginaActual = max(1, (int) ($_GET['p_paciente'] ?? 1));
$totalPaginas = max(1, (int) ceil($totalRegistrosPacientes / $limitePorPagina));
if ($paginaActual > $totalPaginas) {
    $paginaActual = $totalPaginas;
}
$offsetPacientes = ($paginaActual - 1) * $limitePorPagina;

// 5. Consulta de Pacientes (sin subconsultas correlacionadas; métricas agregadas por página)
$sqlPacientes = "
    SELECT p.id, p.tipo_documento_id, td.codigo AS tipo_doc_codigo, td.nombre AS tipo_doc_nombre,
           p.cedula, p.nombre_completo, p.fecha_nacimiento, p.direccion_residencia, p.created_at
    FROM pacientes p
    LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
    {$wherePacientesSql}
    ORDER BY p.id DESC
    LIMIT :limite OFFSET :offset
";
$stmtPac = $pdo->prepare($sqlPacientes);
foreach ($paramsPacientes as $k => $v) {
    $stmtPac->bindValue($k, $v);
}
$stmtPac->bindValue(':limite', $limitePorPagina, PDO::PARAM_INT);
$stmtPac->bindValue(':offset', $offsetPacientes, PDO::PARAM_INT);
$stmtPac->execute();
$pacientes = $stmtPac->fetchAll(PDO::FETCH_ASSOC);

// 6. Carga agregada de contadores asistenciales y vías de contacto sobre los IDs de la página actual
$pacienteIds = array_values(array_unique(array_filter(array_map('intval', array_column($pacientes, 'id')))));
$statsRecPorPaciente = [];
$statsDespPorPaciente = [];
$contactosPorPaciente = [];
if (!empty($pacienteIds)) {
    $phPac = implode(',', array_fill(0, count($pacienteIds), '?'));

    $stmtStatsRec = $pdo->prepare("
        SELECT paciente_id,
               COUNT(*) AS total_recipes,
               SUM(CASE WHEN activo = 1 AND fecha_vencimiento_recipe >= CURRENT_DATE THEN 1 ELSE 0 END) AS recipes_vigentes
        FROM tratamientos_autorizados
        WHERE paciente_id IN ({$phPac})
        GROUP BY paciente_id
    ");
    $stmtStatsRec->execute($pacienteIds);
    while ($sr = $stmtStatsRec->fetch(PDO::FETCH_ASSOC)) {
        $statsRecPorPaciente[(int) $sr['paciente_id']] = $sr;
    }

    $stmtStatsDesp = $pdo->prepare("
        SELECT ta.paciente_id,
               COUNT(*) AS recipes_entregados_mes
        FROM tratamientos_autorizados ta
        JOIN despachos d ON d.tratamiento_id = ta.id
            AND d.periodo_mes_anio = DATE_FORMAT(CURDATE(), '%Y-%m')
            AND NOT EXISTS (
                SELECT 1 FROM movimientos_inventario mi
                WHERE mi.despacho_id = d.id AND mi.tipo_movimiento = 'REVERSO_CONTABLE'
            )
        WHERE ta.paciente_id IN ({$phPac})
          AND ta.activo = 1
          AND ta.fecha_vencimiento_recipe >= CURRENT_DATE
        GROUP BY ta.paciente_id
    ");
    $stmtStatsDesp->execute($pacienteIds);
    while ($sd = $stmtStatsDesp->fetch(PDO::FETCH_ASSOC)) {
        $statsDespPorPaciente[(int) $sd['paciente_id']] = (int) $sd['recipes_entregados_mes'];
    }

    $inClause = implode(',', $pacienteIds);
    $sqlContactos = "
        SELECT pc.*, tc.codigo AS tipo_contacto_codigo, tc.nombre AS tipo_nombre,
               pc.nombre_contacto_emergencia AS titular
        FROM paciente_contactos pc
        LEFT JOIN tipos_contacto tc ON pc.tipo_contacto_id = tc.id
        WHERE pc.paciente_id IN ({$inClause})
        ORDER BY pc.es_principal DESC, pc.id ASC
    ";
    $stmtC = $pdo->query($sqlContactos);
    while ($row = $stmtC->fetch(PDO::FETCH_ASSOC)) {
        $contactosPorPaciente[$row['paciente_id']][] = $row;
    }
}
foreach ($pacientes as &$pacRow) {
    $pidRow = (int) $pacRow['id'];
    $pacRow['total_recipes'] = (int) ($statsRecPorPaciente[$pidRow]['total_recipes'] ?? 0);
    $pacRow['recipes_vigentes'] = (int) ($statsRecPorPaciente[$pidRow]['recipes_vigentes'] ?? 0);
    $pacRow['recipes_entregados_mes'] = (int) ($statsDespPorPaciente[$pidRow] ?? 0);
}
unset($pacRow);

// Carga de tratamientos autorizados / récipes para la Ficha Completa en Lateral (Side Drawer)
$recipesPorPaciente = [];
if (!empty($pacienteIds)) {
    $inClause = implode(',', array_map('intval', $pacienteIds));
    $sqlRecs = "
        SELECT t.id, t.paciente_id, t.medicamento_id, t.patologia_id, t.dosis_mensual,
               t.fecha_emision_recipe, t.fecha_vencimiento_recipe, t.activo, t.medico_prescriptor,
               m.nombre_generico, m.concentracion, ff.nombre AS forma_nombre,
               pt.codigo_cie10, pt.nombre AS patologia_nombre,
               (t.activo = 1 AND t.fecha_vencimiento_recipe >= CURRENT_DATE) AS es_vigente
        FROM tratamientos_autorizados t
        JOIN medicamentos m ON t.medicamento_id = m.id
        LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
        LEFT JOIN patologias pt ON t.patologia_id = pt.id
        WHERE t.paciente_id IN ({$inClause})
        ORDER BY (t.activo = 1 AND t.fecha_vencimiento_recipe >= CURRENT_DATE) DESC, t.fecha_vencimiento_recipe DESC, t.id DESC
    ";
    $stmtR = $pdo->query($sqlRecs);
    while ($row = $stmtR->fetch(PDO::FETCH_ASSOC)) {
        $recipesPorPaciente[$row['paciente_id']][] = $row;
    }
}

// Estructura normalizada en memoria para el Side Drawer del Expediente del Paciente
$pacientesDetallesJson = [];
foreach ($pacientes as $p) {
    $pid = (int) $p['id'];
    $edadStr = 'No registrada';
    $fnFormateada = 'No registrada';
    if (!empty($p['fecha_nacimiento'])) {
        try {
            $fn = new DateTime($p['fecha_nacimiento']);
            $hoy = new DateTime('today');
            if ($fn <= $hoy) {
                $edad = $hoy->diff($fn)->y;
                $edadStr = "{$edad} años";
                $fnFormateada = $fn->format('d/m/Y');
            }
        } catch (Exception $e) {
            $fnFormateada = $p['fecha_nacimiento'];
        }
    }

    $contsList = [];
    foreach ($contactosPorPaciente[$pid] ?? [] as $c) {
        $etiqueta = $c['tipo_nombre'] ?? $c['tipo_contacto_codigo'] ?? 'Teléfono';
        if ($c['tipo_contacto_codigo'] === 'TEL_FIJO') {
            $etiqueta = 'Residencia';
        } elseif ($c['tipo_contacto_codigo'] === 'WHATSAPP') {
            $etiqueta = 'WhatsApp';
        } elseif (!empty($c['nombre_contacto_emergencia']) && $c['nombre_contacto_emergencia'] !== 'Paciente Directo') {
            $etiqueta = $c['nombre_contacto_emergencia'];
        }

        $contsList[] = [
            'tipo' => $c['tipo_nombre'] ?? 'Contacto',
            'valor' => $c['valor'],
            'etiqueta' => $etiqueta,
            'es_principal' => (int) $c['es_principal'] === 1,
            'titular' => $c['nombre_contacto_emergencia'] ?? ''
        ];
    }

    $recsList = [];
    foreach ($recipesPorPaciente[$pid] ?? [] as $r) {
        $recsList[] = [
            'id' => (int) $r['id'],
            'medicamento' => $r['nombre_generico'] . ' ' . $r['concentracion'] . (!empty($r['forma_nombre']) ? ' (' . $r['forma_nombre'] . ')' : ''),
            'cie10_codigo' => $r['codigo_cie10'] ?? '',
            'patologia' => $r['patologia_nombre'] ?? 'Sin diagnóstico CIE-10',
            'dosis_mensual' => (int) $r['dosis_mensual'],
            'vencimiento' => !empty($r['fecha_vencimiento_recipe']) ? date('d/m/Y', strtotime($r['fecha_vencimiento_recipe'])) : 'Indefinido',
            'es_vigente' => (bool) $r['es_vigente'],
            'medico' => $r['medico_prescriptor'] ?? 'Médico tratante'
        ];
    }

    $pacientesDetallesJson[$pid] = [
        'id' => $pid,
        'cedula_completa' => ($p['tipo_doc_codigo'] ?? 'V') . '-' . $p['cedula'],
        'cedula' => $p['cedula'],
        'tipo_doc_codigo' => $p['tipo_doc_codigo'] ?? 'V',
        'tipo_doc_nombre' => $p['tipo_doc_nombre'] ?? 'Cédula de Identidad',
        'nombre_completo' => $p['nombre_completo'],
        'fecha_nacimiento' => $fnFormateada,
        'edad' => $edadStr,
        'direccion' => $p['direccion_residencia'] ?: 'Sin dirección domiciliaria especificada',
        'contactos' => $contsList,
        'recipes' => $recsList,
        'recipes_vigentes' => (int) ($p['recipes_vigentes'] ?? 0),
        'url_dispensar' => 'index.php?tab=despachos&q_paciente=' . urlencode($p['cedula']),
        'url_recipe' => 'index.php?tab=recipes&paciente_id=' . $pid,
        'url_editar' => 'index.php?tab=pacientes&vista=' . urlencode($vista) . '&editar_id=' . $pid . ($busquedaPaciente !== '' ? '&q_paciente=' . urlencode($busquedaPaciente) : '') . (($filtroTipoDoc !== 'todos' && $filtroTipoDoc !== '') ? '&tipo_doc=' . urlencode($filtroTipoDoc) : '') . ($paginaActual > 1 ? '&p_paciente=' . $paginaActual : ''),
        'puede_dispensar' => $puedeDispensar && ((int) ($p['recipes_vigentes'] ?? 0) > 0),
        'puede_gestionar' => tienePermiso('PACIENTES_GESTIONAR'),
        'puede_recipe' => tienePermiso('RECIPES_GESTIONAR')
    ];
}

// 7. Carga de paciente para edición si aplica
$pacienteEdicion = null;
$contactosEdicion = [];
if (!empty($_GET['editar_id']) || !empty($_GET['editar'])) {
    $edId = (int) (!empty($_GET['editar_id']) ? $_GET['editar_id'] : $_GET['editar']);
    $stmtEd = $pdo->prepare("SELECT * FROM pacientes WHERE id = :id");
    $stmtEd->execute([':id' => $edId]);
    $pacienteEdicion = $stmtEd->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($pacienteEdicion) {
        $stmtCEd = $pdo->prepare("SELECT * FROM paciente_contactos WHERE paciente_id = :id ORDER BY es_principal DESC, id ASC");
        $stmtCEd->execute([':id' => $edId]);
        $contactosEdicion = $stmtCEd->fetchAll(PDO::FETCH_ASSOC);

        $tipoDocIdPac = (int) $pacienteEdicion['tipo_documento_id'];
        $estaEnLista = false;
        foreach ($catalogoTiposDoc as $tdItem) {
            if ((int) $tdItem['id'] === $tipoDocIdPac) {
                $estaEnLista = true;
                break;
            }
        }
        if (!$estaEnLista) {
            $stmtDocInact = $pdo->prepare("SELECT * FROM tipos_documento WHERE id = :id");
            $stmtDocInact->execute([':id' => $tipoDocIdPac]);
            $docInact = $stmtDocInact->fetch(PDO::FETCH_ASSOC);
            if ($docInact) {
                $catalogoTiposDoc[] = $docInact;
            }
        }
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
.fila-paciente-clickable {
    cursor: pointer;
    transition: background-color 0.12s ease;
}
.fila-paciente-clickable:hover td {
    background-color: #F8FAFC !important;
}
@media (min-width: 992px) {
    .table-responsive {
        overflow-x: auto;
    }
}
</style>

<!-- Modal de Registro / Edición de Paciente -->
<div class="modal fade" id="modalPaciente" tabindex="-1" aria-labelledby="modalPacienteLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST" id="form-paciente" novalidate>
                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold" id="modalPacienteLabel">
                        <i class="bi <?= $pacienteEdicion ? 'bi-pencil-square text-warning' : 'bi-person-plus text-primary' ?> me-1"></i>
                        <?= $pacienteEdicion ? 'Editar Expediente — ' . htmlspecialchars($pacienteEdicion['nombre_completo']) : 'Registrar Nuevo Paciente' ?>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="guardar_paciente">
                    <input type="hidden" name="id" value="<?= $pacienteEdicion ? (int) $pacienteEdicion['id'] : '' ?>">

                    <!-- Datos Personales: 2 Columnas Limpias -->
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label for="paciente_tipo_doc" class="form-label small fw-semibold mb-1">Tipo Documento <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm" id="paciente_tipo_doc" name="tipo_documento_id" required>
                                <?php foreach ($catalogoTiposDoc as $td): ?>
                                    <?php $sel = ($pacienteEdicion && (int) $pacienteEdicion['tipo_documento_id'] === (int) $td['id']) ? 'selected' : (!$pacienteEdicion && $td['codigo'] === 'V' ? 'selected' : ''); ?>
                                    <option value="<?= (int) $td['id'] ?>" <?= $sel ?>>
                                        <?= htmlspecialchars($td['codigo']) ?> - <?= htmlspecialchars($td['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label for="paciente_cedula" class="form-label small fw-semibold mb-1">
                                Cédula / Documento <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control form-control-sm font-monospace"
                                   id="paciente_cedula" name="cedula"
                                   placeholder="Solo dígitos (ej. 14285714)" pattern="^[0-9]{5,12}$"
                                   maxlength="12" required
                                   value="<?= $pacienteEdicion ? htmlspecialchars($pacienteEdicion['cedula']) : '' ?>"
                                   title="Cédula numérica entre 5 y 12 dígitos">
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-7">
                            <label for="paciente_nombre" class="form-label small fw-semibold mb-1">
                                Nombre y Apellido Completo <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control form-control-sm" id="paciente_nombre"
                                   name="nombre_completo" placeholder="Ej: Carmen Elena Rivas Parra" required
                                   maxlength="120"
                                   value="<?= $pacienteEdicion ? htmlspecialchars($pacienteEdicion['nombre_completo']) : '' ?>">
                        </div>
                        <div class="col-md-5">
                            <label for="paciente_fecha_nac" class="form-label small fw-semibold mb-1">Fecha de Nacimiento</label>
                            <input type="date" class="form-control form-control-sm" id="paciente_fecha_nac"
                                   name="fecha_nacimiento" max="<?= date('Y-m-d') ?>"
                                   value="<?= $pacienteEdicion ? htmlspecialchars($pacienteEdicion['fecha_nacimiento'] ?? '') : '' ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="paciente_direccion" class="form-label small fw-semibold mb-1">Dirección de Residencia</label>
                        <textarea class="form-control form-control-sm" id="paciente_direccion"
                                  name="direccion_residencia" rows="2"
                                  placeholder="Sector, calle, casa o punto de referencia"
                                  maxlength="255"><?= $pacienteEdicion ? htmlspecialchars($pacienteEdicion['direccion_residencia'] ?? '') : '' ?></textarea>
                    </div>

                    <!-- Vías de Contacto Normalizadas (1FN) -->
                    <div class="p-2.5 mb-2 bg-light rounded border">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-semibold small text-dark">Vías de Contacto</span>
                            <span class="text-muted small" style="font-size: 0.72rem;">Teléfonos, mensajería y contactos de emergencia</span>
                        </div>

                        <div class="row g-1 mb-1 text-muted text-uppercase"
                            style="font-size: 0.65rem; font-weight: 600; letter-spacing: 0.3px;">
                            <div class="col-4">Tipo de Vía</div>
                            <div class="col-4">Número / Correo</div>
                            <div class="col">Detalle / Titular</div>
                            <div class="col-auto" style="width: 32px;"></div>
                        </div>

                        <div id="contenedor-contactos-paciente" class="d-flex flex-column gap-1">
                            <?php if (!empty($contactosEdicion)): ?>
                                <?php foreach ($contactosEdicion as $idx => $contacto): ?>
                                    <div class="row g-1 align-items-center fila-contacto mb-1">
                                        <div class="col-4">
                                            <select name="contactos_tipo[]" class="form-select form-select-sm"
                                                required style="font-size: 0.78rem;">
                                                <?php foreach ($catalogoTiposContacto as $tc): ?>
                                                    <option value="<?= (int) $tc['id'] ?>" data-codigo="<?= htmlspecialchars($tc['codigo']) ?>" <?= ((int) $contacto['tipo_contacto_id'] === (int) $tc['id']) ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($tc['nombre']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-4">
                                            <input type="text" name="contactos_valor[]"
                                                class="form-control form-control-sm font-monospace"
                                                value="<?= htmlspecialchars($contacto['valor'] ?? '') ?>"
                                                placeholder="Ej: 0412-1234567" required maxlength="100"
                                                style="font-size: 0.8rem;">
                                        </div>
                                        <div class="col">
                                            <input type="text" name="contactos_detalle[]"
                                                class="form-control form-control-sm"
                                                value="<?= htmlspecialchars($contacto['nombre_contacto_emergencia'] ?? ($contacto['titular'] ?? '')) ?>"
                                                placeholder="Ej: Personal, Hija" maxlength="100"
                                                style="font-size: 0.78rem;">
                                        </div>
                                        <div class="col-auto text-end" style="width: 32px;">
                                            <button type="button"
                                                class="btn btn-sm btn-outline-danger btn-quitar-fila p-0 d-flex align-items-center justify-content-center"
                                                title="Quitar vía" style="width: 28px; height: 28px;">
                                                <i class="bi bi-x-lg" style="font-size: 0.72rem;"></i>
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="row g-1 align-items-center fila-contacto mb-1">
                                    <div class="col-4">
                                        <select name="contactos_tipo[]" class="form-select form-select-sm"
                                            required style="font-size: 0.78rem;">
                                            <?php foreach ($catalogoTiposContacto as $tc): ?>
                                                <option value="<?= (int) $tc['id'] ?>" data-codigo="<?= htmlspecialchars($tc['codigo']) ?>"
                                                    <?= ($tc['codigo'] === 'TEL_MOVIL' || strpos($tc['nombre'], 'Celular') !== false) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($tc['nombre']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <input type="text" name="contactos_valor[]"
                                            class="form-control form-control-sm font-monospace"
                                            placeholder="Ej: 0412-1234567" required maxlength="100"
                                            style="font-size: 0.8rem;">
                                    </div>
                                    <div class="col">
                                        <input type="text" name="contactos_detalle[]"
                                            class="form-control form-control-sm" value="Personal"
                                            placeholder="Ej: Personal, Familiar" maxlength="100"
                                            style="font-size: 0.78rem;">
                                    </div>
                                    <div class="col-auto text-end" style="width: 32px;">
                                        <button type="button"
                                            class="btn btn-sm btn-outline-danger btn-quitar-fila p-0 d-flex align-items-center justify-content-center"
                                            title="Quitar vía" style="width: 28px; height: 28px;">
                                            <i class="bi bi-x-lg" style="font-size: 0.72rem;"></i>
                                        </button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mt-2">
                            <button type="button" id="btn-agregar-via-contacto"
                                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1.5 py-1 px-2.5"
                                style="font-size: 0.76rem;">
                                <i class="bi bi-plus-circle"></i> Agregar otra vía de contacto
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-end gap-2">
                    <?php if ($pacienteEdicion): ?>
                        <a href="index.php?tab=pacientes" class="btn btn-outline-secondary btn-sm">Cancelar</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                        <i class="bi <?= $pacienteEdicion ? 'bi-check-circle-fill' : 'bi-person-plus-fill' ?> me-1"></i>
                        <?= $pacienteEdicion ? 'Actualizar Expediente' : 'Registrar Paciente' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Contenedor Principal Blanco de Diseño Limpio (Padrón de Pacientes) -->
<div class="card-sicm border rounded bg-white shadow-xs">
    <!-- Cabecera Superior con Pestañas Blancas Institucionales (15px, borde inferior activo) -->
    <div class="px-3 pt-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2 bg-white">
        <ul class="card-sicm-tabs-nav">
            <li>
                <a href="index.php?tab=pacientes&vista=todos<?= $busquedaPaciente !== '' ? '&q_paciente=' . urlencode($busquedaPaciente) : '' ?><?= ($filtroTipoDoc !== 'todos' && $filtroTipoDoc !== '') ? '&tipo_doc=' . urlencode($filtroTipoDoc) : '' ?>"
                   class="card-sicm-tab-link <?= $vista === 'todos' ? 'active' : '' ?>">
                    Todos los Pacientes <span class="card-sicm-tab-badge"><?= number_format($kpiTotalPacientes) ?></span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=pacientes&vista=con_recipe<?= $busquedaPaciente !== '' ? '&q_paciente=' . urlencode($busquedaPaciente) : '' ?><?= ($filtroTipoDoc !== 'todos' && $filtroTipoDoc !== '') ? '&tipo_doc=' . urlencode($filtroTipoDoc) : '' ?>"
                   class="card-sicm-tab-link <?= $vista === 'con_recipe' ? 'active' : '' ?>">
                    Con Récipe Vigente <span class="card-sicm-tab-badge"><?= number_format($kpiConRecipeVigente) ?></span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=pacientes&vista=sin_recipe<?= $busquedaPaciente !== '' ? '&q_paciente=' . urlencode($busquedaPaciente) : '' ?><?= ($filtroTipoDoc !== 'todos' && $filtroTipoDoc !== '') ? '&tipo_doc=' . urlencode($filtroTipoDoc) : '' ?>"
                   class="card-sicm-tab-link <?= $vista === 'sin_recipe' ? 'active' : '' ?>">
                    Sin Récipe Activo <span class="card-sicm-tab-badge"><?= number_format($kpiSinRecipeActivo) ?></span>
                </a>
            </li>
        </ul>
        <div class="pb-2">
            <?php if (tienePermiso('PACIENTES_GESTIONAR')): ?>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalPaciente">
                    <i class="bi bi-plus-lg"></i> Registrar Paciente
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Barra de Filtros (1 Sola Fila Horizontal Limpia) -->
    <div class="px-3 py-2 bg-light-subtle border-bottom">
        <form method="GET" action="index.php" class="d-flex flex-wrap align-items-center gap-2 m-0">
            <input type="hidden" name="tab" value="pacientes">
            <input type="hidden" name="vista" value="<?= htmlspecialchars($vista) ?>">

            <div class="input-group input-group-sm" style="min-width: 320px; max-width: 440px; flex-grow: 1;">
                <span class="input-group-text bg-white text-muted border-end-0"><i class="bi bi-search"></i></span>
                <input type="search" name="q_paciente" class="form-control border-start-0" placeholder="Buscar cédula, nombre o teléfono..." value="<?= htmlspecialchars($busquedaPaciente) ?>">
            </div>

            <select name="tipo_doc" class="form-select form-select-sm" style="width: auto; min-width: 200px;" onchange="this.form.submit()">
                <option value="todos">Todos los tipos de documento</option>
                <?php foreach ($todosTiposDocFiltro as $td): ?>
                    <option value="<?= (int) $td['id'] ?>" <?= ((string) $filtroTipoDoc === (string) $td['id'] || $filtroTipoDoc === $td['codigo']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($td['codigo']) ?> - <?= htmlspecialchars($td['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if ($busquedaPaciente !== '' || ($filtroTipoDoc !== 'todos' && $filtroTipoDoc !== '')): ?>
                <a href="index.php?tab=pacientes&vista=<?= htmlspecialchars($vista) ?>" class="text-secondary small text-decoration-none d-inline-flex align-items-center gap-1 ms-1">
                    <i class="bi bi-x-circle"></i> Limpiar filtros
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Tabla Técnica de Pacientes -->
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 sicm-table" style="font-size: 0.82rem;">
            <thead>
                <tr>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase;">PACIENTE / BENEFICIARIO</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 210px;">VÍAS DE CONTACTO</th>
                    <th style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 170px;">DIRECCIÓN</th>
                    <th class="text-center" style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 140px;">TRATAMIENTOS / RÉCIPES</th>
                    <th class="text-end pe-3" style="font-size: 11px; color: #64748B; text-transform: uppercase; width: 140px;">ACCIONES</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pacientes)): ?>
                    <tr>
                        <td colspan="5" class="text-center py-4 text-muted">
                            No se encontraron pacientes que coincidan con los criterios indicados.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pacientes as $p): ?>
                        <?php
                        $edadStr = 'Fecha nac. no registrada';
                        if (!empty($p['fecha_nacimiento'])) {
                            try {
                                $fn = new DateTime($p['fecha_nacimiento']);
                                $hoy = new DateTime('today');
                                if ($fn <= $hoy) {
                                    $edad = $hoy->diff($fn)->y;
                                    $edadStr = "{$edad} años • Nac. " . htmlspecialchars($p['fecha_nacimiento']);
                                }
                            } catch (Exception $e) {
                                $edadStr = htmlspecialchars($p['fecha_nacimiento']);
                            }
                        }
                        $conts = $contactosPorPaciente[$p['id']] ?? [];
                        $recipesVigentesCount = (int) ($p['recipes_vigentes'] ?? 0);
                        $recipesEntregadosMesCount = (int) ($p['recipes_entregados_mes'] ?? 0);
                        $tieneRecipesVigentes = $recipesVigentesCount > 0;
                        $todosEntregadosMes = ($tieneRecipesVigentes && $recipesEntregadosMesCount >= $recipesVigentesCount);
                        ?>
                        <tr class="fila-paciente-clickable" data-paciente-id="<?= (int) $p['id'] ?>" title="Clic para ver expediente completo">
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($p['nombre_completo']) ?></div>
                                <div class="d-flex align-items-center gap-1.5 flex-wrap mt-0.5">
                                    <span class="badge bg-light text-secondary border font-monospace py-0.5 px-1.5" style="font-size: 0.72rem;">
                                        <?= htmlspecialchars($p['tipo_doc_codigo'] ?? 'V') ?>-<?= htmlspecialchars($p['cedula']) ?>
                                    </span>
                                    <span class="text-muted small" style="font-size: 0.70rem;">
                                        <?= $edadStr ?>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <?php
                                $contactoPrincipal = null;
                                $contactoEmergencia = null;
                                foreach ($conts as $c) {
                                    if ((int) $c['es_principal'] === 1 && $contactoPrincipal === null) {
                                        $contactoPrincipal = $c;
                                    } elseif ($c['tipo_contacto_codigo'] === 'CONTACTO_EMERGENCIA' || ((int) $c['es_principal'] === 0 && !empty($c['nombre_contacto_emergencia']) && $c['nombre_contacto_emergencia'] !== 'Paciente Directo')) {
                                        if ($contactoEmergencia === null) {
                                            $contactoEmergencia = $c;
                                        }
                                    }
                                }
                                if ($contactoPrincipal === null && !empty($conts)) {
                                    $contactoPrincipal = $conts[0];
                                }
                                ?>
                                <?php if (empty($conts)): ?>
                                    <span class="text-muted fst-italic" style="font-size: 0.74rem;">Sin vías registradas</span>
                                <?php else: ?>
                                    <div>
                                        <?php if ($contactoPrincipal): ?>
                                            <?php
                                            $etiqueta = 'Personal';
                                            if ($contactoPrincipal['tipo_contacto_codigo'] === 'TEL_FIJO') {
                                                $etiqueta = 'Residencia';
                                            } elseif ($contactoPrincipal['tipo_contacto_codigo'] === 'WHATSAPP') {
                                                $etiqueta = 'WhatsApp';
                                            } elseif (!empty($contactoPrincipal['nombre_contacto_emergencia']) && $contactoPrincipal['nombre_contacto_emergencia'] !== 'Paciente Directo') {
                                                $etiqueta = $contactoPrincipal['nombre_contacto_emergencia'];
                                            }
                                            ?>
                                            <div class="fw-semibold text-dark" style="font-size: 0.78rem;">
                                                <span class="font-monospace"><?= htmlspecialchars($contactoPrincipal['valor']) ?></span>
                                                <span class="text-muted fw-normal" style="font-size: 0.72rem;">(<?= htmlspecialchars($etiqueta) ?>)</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($contactoEmergencia): ?>
                                            <div class="text-muted" style="font-size: 0.70rem;">
                                                Emergencia: <span class="font-monospace text-dark"><?= htmlspecialchars($contactoEmergencia['valor']) ?></span>
                                                <?php if (!empty($contactoEmergencia['nombre_contacto_emergencia']) && $contactoEmergencia['nombre_contacto_emergencia'] !== 'Paciente Directo'): ?>
                                                    · <?= htmlspecialchars(str_replace(' / Contacto de Emergencia', '', $contactoEmergencia['nombre_contacto_emergencia'])) ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="max-width: 200px;">
                                <span class="text-secondary" style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.3; font-size: 0.75rem; word-break: break-word;" title="<?= htmlspecialchars($p['direccion_residencia'] ?? '') ?>">
                                    <?= htmlspecialchars($p['direccion_residencia'] ?: 'No especificada') ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <?php if ($tieneRecipesVigentes): ?>
                                    <span class="d-inline-flex align-items-center small text-success" style="gap: 6px;"><span class="rounded-circle bg-success" style="width: 7px; height: 7px; display: inline-block;"></span><span class="fw-semibold font-monospace"><?= (int) $p['recipes_vigentes'] ?> récipe<?= (int) $p['recipes_vigentes'] > 1 ? 's' : '' ?> vigente<?= (int) $p['recipes_vigentes'] > 1 ? 's' : '' ?></span></span>
                                <?php elseif ((int) ($p['total_recipes'] ?? 0) > 0): ?>
                                    <span class="d-inline-flex align-items-center small text-warning-emphasis" style="gap: 6px;"><span class="rounded-circle bg-warning" style="width: 7px; height: 7px; display: inline-block;"></span><span class="fw-semibold font-monospace"><?= (int) $p['total_recipes'] ?> vencido<?= (int) $p['total_recipes'] > 1 ? 's' : '' ?></span></span>
                                <?php else: ?>
                                    <span class="d-inline-flex align-items-center small text-muted" style="gap: 6px;"><span class="rounded-circle bg-secondary" style="width: 7px; height: 7px; display: inline-block;"></span><span>Sin récipe</span></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-3">
                                <div class="d-flex justify-content-end align-items-center gap-1">
                                    <?php if ($tieneRecipesVigentes && $puedeDispensar): ?>
                                        <?php if ($todosEntregadosMes): ?>
                                            <span class="badge bg-light text-success border border-success-subtle py-1 px-2 font-monospace" style="font-size: 0.74rem;">Entregado (Mes)</span>
                                        <?php else: ?>
                                            <a href="index.php?tab=despachos&q_paciente=<?= urlencode($p['cedula']) ?>"
                                               class="btn btn-sm py-1 px-2.5 text-primary bg-primary-subtle border border-primary-subtle d-inline-flex align-items-center gap-1"
                                               style="font-size: 0.76rem;" title="Iniciar dispensación en ventanilla asistencial">
                                                Dispensar
                                            </a>
                                        <?php endif; ?>
                                    <?php elseif (tienePermiso('RECIPES_GESTIONAR')): ?>
                                        <a href="index.php?tab=recipes&paciente_id=<?= (int) $p['id'] ?>"
                                           class="btn btn-sm py-1 px-2.5 text-secondary border d-inline-flex align-items-center gap-1"
                                           style="font-size: 0.76rem;" title="Emitir nuevo récipe médico">
                                            <i class="bi bi-plus-lg"></i> Récipe
                                        </a>
                                    <?php endif; ?>

                                    <div class="dropdown d-inline-block">
                                        <button class="btn btn-action-trigger dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Más opciones">
                                            <i class="bi bi-three-dots-vertical"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end dropdown-menu-sicm shadow-sm">
                                            <li>
                                                <button type="button" class="dropdown-item btn-abrir-drawer-paciente" data-paciente-id="<?= (int) $p['id'] ?>">
                                                    <i class="bi bi-layout-sidebar-reverse text-primary"></i> Ver Ficha Completa
                                                </button>
                                            </li>
                                            <?php if (tienePermiso('RECIPES_GESTIONAR')): ?>
                                                <li>
                                                    <a class="dropdown-item" href="index.php?tab=recipes&paciente_id=<?= (int) $p['id'] ?>">
                                                        <i class="bi bi-file-earmark-medical text-primary"></i> Récipes y Tratamientos
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            <?php if (tienePermiso('PACIENTES_GESTIONAR')): ?>
                                                <li>
                                                    <a class="dropdown-item" href="index.php?tab=pacientes&vista=<?= htmlspecialchars($vista) ?>&editar_id=<?= (int) $p['id'] ?><?= $busquedaPaciente !== '' ? '&q_paciente=' . urlencode($busquedaPaciente) : '' ?><?= ($filtroTipoDoc !== 'todos' && $filtroTipoDoc !== '') ? '&tipo_doc=' . urlencode($filtroTipoDoc) : '' ?><?= $paginaActual > 1 ? '&p_paciente=' . $paginaActual : '' ?>">
                                                        <i class="bi bi-pencil-square text-secondary"></i> Editar Expediente
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            <?php if (tienePermiso('AUDIT_VER')): ?>
                                                <li>
                                                    <a class="dropdown-item" href="index.php?tab=auditoria&subtab=deltas&tabla=pacientes&registro_id=<?= (int) $p['id'] ?>">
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

    <!-- Paginación Institucional -->
    <?php if ($totalPaginas > 1): ?>
        <?php $pagQuery = "&vista=" . urlencode($vista) . "&q_paciente=" . urlencode($busquedaPaciente) . "&tipo_doc=" . urlencode($filtroTipoDoc); ?>
        <div class="card-footer bg-white border-top d-flex justify-content-between align-items-center py-2 px-3">
            <span class="text-muted small" style="font-size: 0.74rem;">
                Página <?= $paginaActual ?> de <?= $totalPaginas ?> (<?= number_format($totalPacientesFiltrados) ?> registros)
            </span>
            <nav aria-label="Navegación del padrón">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= ($paginaActual <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="index.php?tab=pacientes<?= $pagQuery ?>&p_paciente=<?= $paginaActual - 1 ?>">
                            <i class="bi bi-chevron-left"></i>
                        </a>
                    </li>
                    <?php for ($pg = 1; $pg <= $totalPaginas; $pg++): ?>
                        <?php if ($pg === 1 || $pg === $totalPaginas || ($pg >= $paginaActual - 2 && $pg <= $paginaActual + 2)): ?>
                            <li class="page-item <?= ($pg === $paginaActual) ? 'active' : '' ?>">
                                <a class="page-link" href="index.php?tab=pacientes<?= $pagQuery ?>&p_paciente=<?= $pg ?>"><?= $pg ?></a>
                            </li>
                        <?php elseif ($pg === $paginaActual - 3 || $pg === $paginaActual + 3): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <li class="page-item <?= ($paginaActual >= $totalPaginas) ? 'disabled' : '' ?>">
                        <a class="page-link" href="index.php?tab=pacientes<?= $pagQuery ?>&p_paciente=<?= $paginaActual + 1 ?>">
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<!-- Side Drawer (Offcanvas): Ficha Completa del Paciente -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="drawerDetallePaciente" aria-labelledby="drawerPacienteLabel" style="width: 480px; max-width: 92vw; border-left: 1px solid #E2E8F0;">
    <div class="offcanvas-header border-bottom bg-light py-3 px-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge bg-primary text-white font-monospace px-2 py-1" id="drawer-pac-cedula" style="font-size: 0.8rem;"></span>
                <span class="badge bg-light text-secondary border font-monospace" id="drawer-pac-tipo-doc" style="font-size: 0.72rem;"></span>
                <span id="drawer-pac-status-badge"></span>
            </div>
            <h5 class="offcanvas-title fw-bold text-dark mb-0" id="drawer-pac-nombre" style="font-size: 1.15rem; line-height: 1.25;"></h5>
        </div>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>

    <div class="offcanvas-body p-4" style="font-size: 0.82rem;">
        <!-- Acciones Rápidas -->
        <div class="d-flex gap-2 mb-4 pb-3 border-bottom" id="drawer-acciones-contenedor">
            <a href="#" id="drawer-act-dispensar" class="btn btn-sm btn-primary flex-fill py-1.5 fw-semibold" style="font-size: 0.8rem;">Dispensar</a>
            <a href="#" id="drawer-act-recipe" class="btn btn-sm btn-outline-secondary flex-fill py-1.5" style="font-size: 0.8rem;">Emitir Récipe</a>
            <a href="#" id="drawer-act-editar" class="btn btn-sm btn-outline-secondary py-1.5 px-3" style="font-size: 0.8rem;">Editar</a>
        </div>

        <!-- 1. Datos del Beneficiario -->
        <div class="mb-4">
            <h6 class="text-uppercase text-secondary fw-bold mb-2 pb-1 border-bottom" style="font-size: 0.72rem; letter-spacing: 0.05em;">Datos del Beneficiario</h6>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <span class="text-muted d-block" style="font-size: 0.72rem;">Fecha de Nacimiento</span>
                    <span class="fw-semibold text-dark font-monospace" id="drawer-pac-nacimiento">-</span>
                </div>
                <div class="col-6">
                    <span class="text-muted d-block" style="font-size: 0.72rem;">Edad Cronológica</span>
                    <span class="fw-semibold text-dark" id="drawer-pac-edad">-</span>
                </div>
            </div>
            <div class="mb-2">
                <span class="text-muted d-block mb-1" style="font-size: 0.72rem;">Dirección Domiciliaria</span>
                <div class="text-dark small pt-1" id="drawer-pac-direccion" style="line-height: 1.45; word-break: break-word;"></div>
            </div>
        </div>

        <!-- 2. Vías de Contacto -->
        <div class="mb-4">
            <h6 class="text-uppercase text-secondary fw-bold mb-2 pb-1 border-bottom" style="font-size: 0.72rem; letter-spacing: 0.05em;">Vías de Contacto</h6>
            <div id="drawer-pac-contactos" class="d-flex flex-column">
                <!-- Se llena dinámicamente -->
            </div>
        </div>

        <!-- 3. Tratamientos Autorizados -->
        <div class="mb-2">
            <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                <h6 class="text-uppercase text-secondary fw-bold mb-0" style="font-size: 0.72rem; letter-spacing: 0.05em;">Tratamientos Autorizados</h6>
                <span class="badge bg-light text-secondary border font-monospace" id="drawer-pac-recipes-count" style="font-size: 0.70rem;">0</span>
            </div>
            <div id="drawer-pac-recipes" class="d-flex flex-column gap-2">
                <!-- Se llena dinámicamente -->
            </div>
        </div>
    </div>
</div>

<script>
const pacientesDataStore = <?= json_encode($pacientesDetallesJson, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;

function escHtml(val) {
    if (typeof window.escapeHtml === 'function') {
        return window.escapeHtml(val);
    }
    if (val === null || val === undefined) {
        return '';
    }
    return String(val)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function abrirDrawerPaciente(pacId) {
    const pac = pacientesDataStore[pacId];
    if (!pac) return;

    document.getElementById('drawer-pac-cedula').textContent = pac.cedula_completa;
    document.getElementById('drawer-pac-tipo-doc').textContent = pac.tipo_doc_nombre;
    document.getElementById('drawer-pac-nombre').textContent = pac.nombre_completo;
    document.getElementById('drawer-pac-nacimiento').textContent = pac.fecha_nacimiento;
    document.getElementById('drawer-pac-edad').textContent = pac.edad;
    document.getElementById('drawer-pac-direccion').textContent = pac.direccion;

    // Badge de estado de récipe
    const badgeStatus = document.getElementById('drawer-pac-status-badge');
    if (badgeStatus) {
        if (pac.recipes_vigentes > 0) {
            badgeStatus.innerHTML = `<span class="badge bg-success-subtle text-success border border-success-subtle py-0.5 px-1.5" style="font-size: 0.70rem;">${escHtml(pac.recipes_vigentes)} Vigente${pac.recipes_vigentes > 1 ? 's' : ''}</span>`;
        } else if (pac.recipes && pac.recipes.length > 0) {
            badgeStatus.innerHTML = `<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle py-0.5 px-1.5" style="font-size: 0.70rem;">Vencido</span>`;
        } else {
            badgeStatus.innerHTML = `<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle py-0.5 px-1.5" style="font-size: 0.70rem;">Sin récipe</span>`;
        }
    }

    // Acciones Rápidas
    const btnDisp = document.getElementById('drawer-act-dispensar');
    if (btnDisp) {
        btnDisp.href = pac.url_dispensar;
        btnDisp.style.display = pac.puede_dispensar ? 'inline-flex' : 'none';
    }
    const btnRec = document.getElementById('drawer-act-recipe');
    if (btnRec) {
        btnRec.href = pac.url_recipe;
        btnRec.style.display = pac.puede_recipe ? 'inline-flex' : 'none';
    }
    const btnEdit = document.getElementById('drawer-act-editar');
    if (btnEdit) {
        btnEdit.href = pac.url_editar;
        btnEdit.style.display = pac.puede_gestionar ? 'inline-flex' : 'none';
    }

    // Vías de Contacto
    const contBox = document.getElementById('drawer-pac-contactos');
    if (contBox) {
        if (!pac.contactos || pac.contactos.length === 0) {
            contBox.innerHTML = '<div class="text-muted fst-italic py-2 text-center" style="font-size: 0.75rem;">Sin vías de contacto registradas</div>';
        } else {
            contBox.innerHTML = pac.contactos.map(c => `
                <div class="py-2 border-bottom d-flex align-items-center justify-content-between">
                    <div>
                        <span class="font-monospace fw-bold text-dark" style="font-size: 0.82rem;">${escHtml(c.valor)}</span>
                        <span class="text-muted small ms-1">· ${escHtml(c.tipo)}${c.etiqueta && c.etiqueta !== 'Titular directo' ? ' (' + escHtml(c.etiqueta) + ')' : ''}</span>
                    </div>
                    ${c.es_principal ? '<span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.68rem;">Principal</span>' : ''}
                </div>
            `).join('');
        }
    }

    // Récipes Médicos
    const recsBox = document.getElementById('drawer-pac-recipes');
    const recsCount = document.getElementById('drawer-pac-recipes-count');
    if (recsCount) {
        recsCount.textContent = `${pac.recipes.length} registrado${pac.recipes.length !== 1 ? 's' : ''}`;
    }
    if (recsBox) {
        if (!pac.recipes || pac.recipes.length === 0) {
            recsBox.innerHTML = '<div class="text-muted fst-italic py-2 text-center" style="font-size: 0.75rem;">Sin tratamientos autorizados</div>';
        } else {
            recsBox.innerHTML = pac.recipes.map(r => `
                <div class="p-3 mb-2 rounded bg-white border shadow-xs">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1.5">
                        <span class="fw-bold text-dark" style="font-size: 0.85rem;">${escHtml(r.medicamento)}</span>
                        <span class="d-inline-flex align-items-center small text-${r.es_vigente ? 'success' : 'secondary'}" style="gap: 5px;">
                            <span class="rounded-circle bg-${r.es_vigente ? 'success' : 'secondary'}" style="width: 7px; height: 7px; display: inline-block;"></span>
                            <span class="fw-semibold">${r.es_vigente ? 'Vigente' : 'Vencido'}</span>
                        </span>
                    </div>
                    <div class="text-secondary small mb-1" style="font-size: 0.76rem;">
                        Dosis mensual: <span class="font-monospace fw-semibold text-dark">${escHtml(r.dosis_mensual)} unid./mes</span>
                    </div>
                    <div class="text-muted small d-flex justify-content-between align-items-center pt-1 border-top mt-1.5" style="font-size: 0.72rem;">
                        <span><span class="font-monospace fw-medium text-secondary">[${escHtml(r.cie10_codigo || 'CIE-10')}]</span> ${escHtml(r.patologia)}</span>
                        <span class="font-monospace">Vence: ${escHtml(r.vencimiento)}</span>
                    </div>
                </div>
            `).join('');
        }
    }

    const drawerEl = document.getElementById('drawerDetallePaciente');
    if (drawerEl) {
        const bsOffcanvas = bootstrap.Offcanvas.getOrCreateInstance(drawerEl);
        bsOffcanvas.show();
    }
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.fila-paciente-clickable').forEach(tr => {
        tr.addEventListener('click', (e) => {
            if (e.target.closest('a, button, .dropdown, select, input, .btn-action-trigger')) {
                return;
            }
            const pacId = tr.getAttribute('data-paciente-id');
            if (pacId) abrirDrawerPaciente(pacId);
        });
    });

    document.querySelectorAll('.btn-abrir-drawer-paciente').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const pacId = btn.getAttribute('data-paciente-id');
            if (pacId) abrirDrawerPaciente(pacId);
        });
    });
});
</script>

<!-- JavaScript para Vías de Contacto Dinámicas y Validación de Paciente -->
<script src="public/js/contactos_repeater.js"></script>
<?php if (!empty($pacienteEdicion)): ?>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const mPac = document.getElementById('modalPaciente');
            if (mPac) new bootstrap.Modal(mPac).show();
        });
    </script>
<?php endif; ?>
