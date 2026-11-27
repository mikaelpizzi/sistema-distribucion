<?php
// src/views/tabs/tab_inventario.php
// SICM | Módulo de Almacén: Gestión de Inventario Físico, Lotes y Kardex
declare(strict_types=1);

$moduloNombre = 'Inventario y Lotes';
$seccionNombre = 'Vademécum y Red';

$configInst = $configInst ?? obtenerConfiguracionInstitucional($pdo);
$diasAlertaFefo = max(1, (int) ($configInst['dias_alerta_fefo'] ?? 30));

// 1. Control de Jurisdicción y Selección de Ambulatorio
$catalogoCentros = $pdo->query("
    SELECT id, codigo_sicm, nombre, direccion
    FROM centros_salud
    WHERE activo = 1
    ORDER BY nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

if ($puedeVerTodaLaRed) {
    $centroOperativoId = !empty($_GET['centro_id']) ? (int) $_GET['centro_id'] : ($centroUsuarioId ?: ($catalogoCentros[0]['id'] ?? 1));
} else {
    $centroOperativoId = (int) $centroUsuarioId;
}

$centroOperativo = null;
foreach ($catalogoCentros as $c) {
    if ((int) $c['id'] === $centroOperativoId) {
        $centroOperativo = $c;
        break;
    }
}
if (!$centroOperativo && !empty($catalogoCentros)) {
    $centroOperativo = $catalogoCentros[0];
    $centroOperativoId = (int) $centroOperativo['id'];
}

// Comprobación de Soporte de Cadena de Frío en el Ambulatorio Operativo
$stmtFrio = $pdo->prepare("
    SELECT COUNT(*)
    FROM centro_recursos cr
    JOIN recursos_operativos ro ON cr.recurso_id = ro.id
    WHERE cr.centro_salud_id = :cid
      AND ro.codigo = 'CADENA_FRIO'
      AND cr.operativo = 1
");
$stmtFrio->execute([':cid' => $centroOperativoId]);
$centroTieneCadenaFrio = ((int) $stmtFrio->fetchColumn()) > 0;

$puedeRegistrarLote = tienePermiso('INV_REGISTRAR_LOTE') || esRol('rol_admin') || esRol('rol_farmaceuta');
$puedeAjustarMerma = tienePermiso('INV_AJUSTAR') || esRol('rol_admin') || esRol('rol_farmaceuta');

// Subpestaña Activa
$subtab = $_GET['subtab'] ?? 'activos';
if (!in_array($subtab, ['activos', 'proximos', 'agotados', 'kardex'], true)) {
    $subtab = 'activos';
}

// Filtros de Búsqueda
$qLote = trim($_GET['q_lote'] ?? '');
$medFiltroId = !empty($_GET['medicamento_id']) ? (int) $_GET['medicamento_id'] : 0;
$paramCentro = $puedeVerTodaLaRed ? "&centro_id={$centroOperativoId}" : '';

// Muestra acotada inicial de Medicamentos Activos para Filtros y Modales (incluye filtro activo)
$stmtMedCat = $pdo->prepare("
    SELECT m.id, m.nombre_generico, m.concentracion, ff.nombre AS forma_nombre, m.requiere_cadena_frio
    FROM medicamentos m
    LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
    WHERE (m.activo = 1 OR m.id = :mid1)
    ORDER BY (m.id = :mid2) DESC, m.nombre_generico ASC
    LIMIT 30
");
$stmtMedCat->execute([
    ':mid1' => $medFiltroId,
    ':mid2' => $medFiltroId
]);
$catalogoMedicamentosActivos = $stmtMedCat->fetchAll(PDO::FETCH_ASSOC);

// 2. Conteo de Lotes por Clasificación para las Pestañas Superiores
$stmtConteos = $pdo->prepare("
    SELECT
        COUNT(CASE WHEN cantidad_actual > 0 AND fecha_vencimiento >= CURDATE() THEN 1 END) AS total_activos,
        COUNT(CASE WHEN cantidad_actual > 0 AND fecha_vencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL :dias_alerta DAY) THEN 1 END) AS total_proximos,
        COUNT(CASE WHEN cantidad_actual = 0 OR fecha_vencimiento < CURDATE() THEN 1 END) AS total_agotados
    FROM lotes_inventario
    WHERE centro_salud_id = :cid
");
$stmtConteos->bindValue(':cid', $centroOperativoId, PDO::PARAM_INT);
$stmtConteos->bindValue(':dias_alerta', $diasAlertaFefo, PDO::PARAM_INT);
$stmtConteos->execute();
$conteosLotes = $stmtConteos->fetch(PDO::FETCH_ASSOC) ?: ['total_activos' => 0, 'total_proximos' => 0, 'total_agotados' => 0];

$stmtConteoKardex = $pdo->prepare("SELECT COUNT(*) FROM movimientos_inventario WHERE centro_salud_id = :cid");
$stmtConteoKardex->execute([':cid' => $centroOperativoId]);
$totalMovimientosKardex = (int) $stmtConteoKardex->fetchColumn();

// 3. Consulta de Datos Paginada según la Subpestaña Seleccionada
$lotesFiltrados = [];
$movimientosKardex = [];
$limiteInv = 25;
$paginaInv = 1;
$totalPaginasInv = 1;
$totalFiltradosInv = 0;

if ($subtab === 'kardex') {
    $fromK = "
        FROM movimientos_inventario k
        JOIN lotes_inventario l ON k.lote_id = l.id
        JOIN medicamentos m ON l.medicamento_id = m.id
        JOIN usuarios u ON k.usuario_id = u.id
        WHERE k.centro_salud_id = :cid
    ";
    $paramsK = [':cid' => $centroOperativoId];

    if ($qLote !== '') {
        $fromK .= " AND (l.numero_lote LIKE :q1 OR m.nombre_generico LIKE :q2 OR k.motivo_referencia LIKE :q3)";
        $paramsK[':q1'] = '%' . $qLote . '%';
        $paramsK[':q2'] = '%' . $qLote . '%';
        $paramsK[':q3'] = '%' . $qLote . '%';
    }
    if ($medFiltroId > 0) {
        $fromK .= " AND l.medicamento_id = :mid";
        $paramsK[':mid'] = $medFiltroId;
    }

    $stmtCountK = $pdo->prepare("SELECT COUNT(*) {$fromK}");
    $stmtCountK->execute($paramsK);
    $totalFiltradosInv = (int) $stmtCountK->fetchColumn();
    $paginaInv = max(1, (int) ($_GET['p_kardex'] ?? 1));
    $totalPaginasInv = max(1, (int) ceil($totalFiltradosInv / $limiteInv));
    $paginaInv = min($paginaInv, $totalPaginasInv);
    $offsetInv = ($paginaInv - 1) * $limiteInv;

    $sqlK = "
        SELECT k.id, k.created_at, k.tipo_movimiento, k.cantidad, k.saldo_resultante,
               k.motivo_referencia, k.despacho_id,
               l.numero_lote, l.fecha_vencimiento,
               m.nombre_generico, m.concentracion,
               u.nombre AS operador_nombre
        {$fromK}
        ORDER BY k.created_at DESC, k.id DESC
        LIMIT :lim OFFSET :off
    ";
    $stmtMov = $pdo->prepare($sqlK);
    foreach ($paramsK as $k => $v) {
        $stmtMov->bindValue($k, $v);
    }
    $stmtMov->bindValue(':lim', $limiteInv, PDO::PARAM_INT);
    $stmtMov->bindValue(':off', $offsetInv, PDO::PARAM_INT);
    $stmtMov->execute();
    $movimientosKardex = $stmtMov->fetchAll(PDO::FETCH_ASSOC);
} else {
    $fromL = "
        FROM lotes_inventario l
        JOIN medicamentos m ON l.medicamento_id = m.id
        LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
        WHERE l.centro_salud_id = :cid
    ";
    $paramsL = [':cid' => $centroOperativoId];

    if ($subtab === 'activos') {
        $fromL .= " AND l.cantidad_actual > 0 AND l.fecha_vencimiento >= CURDATE()";
    } elseif ($subtab === 'proximos') {
        $fromL .= " AND l.cantidad_actual > 0 AND l.fecha_vencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL :dias_alerta DAY)";
        $paramsL[':dias_alerta'] = $diasAlertaFefo;
    } elseif ($subtab === 'agotados') {
        $fromL .= " AND (l.cantidad_actual = 0 OR l.fecha_vencimiento < CURDATE())";
    }

    if ($qLote !== '') {
        $fromL .= " AND (l.numero_lote LIKE :q1 OR m.nombre_generico LIKE :q2)";
        $paramsL[':q1'] = '%' . $qLote . '%';
        $paramsL[':q2'] = '%' . $qLote . '%';
    }
    if ($medFiltroId > 0) {
        $fromL .= " AND l.medicamento_id = :mid";
        $paramsL[':mid'] = $medFiltroId;
    }

    $stmtCountL = $pdo->prepare("SELECT COUNT(*) {$fromL}");
    foreach ($paramsL as $k => $v) {
        $stmtCountL->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmtCountL->execute();
    $totalFiltradosInv = (int) $stmtCountL->fetchColumn();
    $paginaInv = max(1, (int) ($_GET['p_inv'] ?? 1));
    $totalPaginasInv = max(1, (int) ceil($totalFiltradosInv / $limiteInv));
    $paginaInv = min($paginaInv, $totalPaginasInv);
    $offsetInv = ($paginaInv - 1) * $limiteInv;

    $sqlL = "
        SELECT l.id, l.numero_lote, l.fecha_vencimiento, l.cantidad_actual, l.laboratorio_proveedor,
               m.id AS medicamento_id, m.nombre_generico, m.concentracion, ff.nombre AS forma_farmaceutica, m.requiere_cadena_frio,
               DATEDIFF(l.fecha_vencimiento, CURDATE()) AS dias_para_vencer,
               fn_evaluar_caducidad_lote(l.fecha_vencimiento) AS estado_caducidad
        {$fromL}
        ORDER BY l.fecha_vencimiento ASC, l.id ASC
        LIMIT :lim OFFSET :off
    ";
    $stmtL = $pdo->prepare($sqlL);
    foreach ($paramsL as $k => $v) {
        $stmtL->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmtL->bindValue(':lim', $limiteInv, PDO::PARAM_INT);
    $stmtL->bindValue(':off', $offsetInv, PDO::PARAM_INT);
    $stmtL->execute();
    $lotesFiltrados = $stmtL->fetchAll(PDO::FETCH_ASSOC);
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
    gap: 1rem;
    margin: 0;
    padding: 0;
    list-style: none;
    overflow-x: auto;
    overflow-y: hidden;
    scrollbar-width: none; /* Firefox */
    -ms-overflow-style: none; /* IE/Edge */
}
.card-sicm-tabs-nav::-webkit-scrollbar {
    display: none; /* Chrome, Safari, Edge WebKit */
}
.filter-sede-control {
    min-width: 160px;
    max-width: 240px;
}
.filter-sede-control .searchable-select-wrapper {
    flex: 1 1 auto;
    min-width: 0;
    width: auto !important;
    max-width: 195px;
}
.filter-search-control {
    min-width: 140px;
    max-width: 260px;
    flex: 1 1 auto;
}
.filter-med-control {
    min-width: 160px;
    max-width: 230px;
    flex: 0 1 220px;
}
.filter-med-control .searchable-select-wrapper {
    width: 100% !important;
    max-width: 230px;
}
@media (max-width: 767.98px) {
    .filter-sede-control,
    .filter-search-control,
    .filter-med-control,
    .filter-sede-control .searchable-select-wrapper,
    .filter-med-control .searchable-select-wrapper {
        max-width: 100% !important;
        width: 100% !important;
    }
}
.card-sicm-tab-link {
    font-size: 0.875rem;
    font-weight: 600;
    color: #64748B;
    text-decoration: none;
    padding: 0.75rem 0.2rem;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    border-bottom: 2px solid transparent;
    transition: color 0.15s ease, border-color 0.15s ease;
    margin-bottom: -1px;
    white-space: nowrap;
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

<!-- CONTENEDOR PRINCIPAL BLANCO SOBRIO DE ALMACÉN -->
<div class="card bg-white border rounded shadow-xs mb-4">
    <!-- CABECERA SUPERIOR CON PESTAÑAS Y CONTROL DE JURISDICCIÓN INTEGRADO (FILA 1) -->
    <div class="px-3 pt-2 d-flex flex-wrap flex-sm-nowrap justify-content-between align-items-center border-bottom gap-2 bg-white">
        <ul class="card-sicm-tabs-nav">
            <li>
                <a href="index.php?tab=inventario&subtab=activos<?= $paramCentro ?>"
                   class="card-sicm-tab-link <?= $subtab === 'activos' ? 'active' : '' ?>">
                    Lotes Activos
                    <span class="card-sicm-tab-badge">
                        <?= number_format((int) $conteosLotes['total_activos']) ?>
                    </span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=inventario&subtab=proximos<?= $paramCentro ?>"
                   class="card-sicm-tab-link <?= $subtab === 'proximos' ? 'active' : '' ?>">
                    Próximos a Vencer
                    <span class="card-sicm-tab-badge">
                        <?= number_format((int) $conteosLotes['total_proximos']) ?>
                    </span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=inventario&subtab=agotados<?= $paramCentro ?>"
                   class="card-sicm-tab-link <?= $subtab === 'agotados' ? 'active' : '' ?>">
                    Agotados / Vencidos
                    <span class="card-sicm-tab-badge">
                        <?= number_format((int) $conteosLotes['total_agotados']) ?>
                    </span>
                </a>
            </li>
            <li>
                <a href="index.php?tab=inventario&subtab=kardex<?= $paramCentro ?>"
                   class="card-sicm-tab-link <?= $subtab === 'kardex' ? 'active' : '' ?>">
                    Kardex de Movimientos
                    <span class="card-sicm-tab-badge">
                        <?= number_format($totalMovimientosKardex) ?>
                    </span>
                </a>
            </li>
        </ul>

        <div class="pb-2 flex-shrink-0">
            <?php if ($puedeRegistrarLote): ?>
                <button type="button" class="btn btn-primary-institucional text-nowrap" data-bs-toggle="modal" data-bs-target="#modalIngresoLote">
                    <i class="bi bi-plus-lg"></i> Ingresar Lote
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- BARRA DE HERRAMIENTAS OPERATIVAS Y FILTROS UNIFICADA (FILA 2) -->
    <div class="px-3 py-2 bg-light-subtle border-bottom">
        <form method="GET" action="index.php" class="d-flex flex-wrap flex-md-nowrap align-items-center gap-2 m-0">
            <input type="hidden" name="tab" value="inventario">
            <input type="hidden" name="subtab" value="<?= htmlspecialchars($subtab) ?>">

            <?php if ($puedeVerTodaLaRed): ?>
                <div class="d-inline-flex align-items-center gap-1 flex-shrink-0 filter-sede-control">
                    <span class="small text-secondary fw-semibold text-nowrap" style="font-size: 0.78rem;">Sede:</span>
                    <select name="centro_id" class="form-select form-select-sm text-truncate select-searchable" data-searchable="true" style="font-size: 0.8rem;" onchange="this.form.submit()">
                        <?php foreach ($catalogoCentros as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= ((int) $c['id'] === $centroOperativoId) ? 'selected' : '' ?> title="<?= htmlspecialchars($c['nombre']) ?> (<?= htmlspecialchars($c['codigo_sicm']) ?>)">
                                <?= htmlspecialchars($c['nombre']) ?> (<?= htmlspecialchars($c['codigo_sicm']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <span class="badge bg-white text-secondary border font-monospace py-1 px-2 text-truncate flex-shrink-0 filter-sede-control" style="font-size: 0.75rem;" title="<?= htmlspecialchars($centroOperativo['direccion'] ?? '') ?>">
                    <i class="bi bi-hospital me-1"></i><?= htmlspecialchars($centroOperativo['nombre'] ?? 'Mi Ambulatorio') ?>
                </span>
            <?php endif; ?>

            <div class="input-group input-group-sm filter-search-control">
                <span class="input-group-text bg-white text-secondary border-end-0">
                    <i class="bi bi-search"></i>
                </span>
                <input type="text" name="q_lote" class="form-control border-start-0" placeholder="Buscar lote o med..."
                    value="<?= htmlspecialchars($qLote) ?>" autocomplete="off">
            </div>

            <div class="filter-med-control flex-shrink-0">
                <select name="medicamento_id" class="form-select form-select-sm text-truncate select-searchable" data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=medicamentos" style="font-size: 0.8rem;" onchange="this.form.submit()">
                    <option value="">Todos los medicamentos</option>
                    <?php foreach ($catalogoMedicamentosActivos as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= ($medFiltroId === (int) $m['id']) ? 'selected' : '' ?> title="<?= htmlspecialchars($m['nombre_generico']) ?> (<?= htmlspecialchars($m['concentracion']) ?>)">
                            <?= htmlspecialchars($m['nombre_generico']) ?> (<?= htmlspecialchars($m['concentracion']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($qLote !== '' || $medFiltroId > 0): ?>
                <a href="index.php?tab=inventario&subtab=<?= htmlspecialchars($subtab) ?><?= $paramCentro ?>" class="text-secondary small text-decoration-none text-nowrap d-inline-flex align-items-center gap-1 flex-shrink-0 ms-md-auto" title="Limpiar filtros" style="font-size: 0.78rem;">
                    <i class="bi bi-x-circle"></i> Limpiar
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- CUERPO DE TABLAS TÉCNICAS -->
    <div class="card-body p-0">
        <?php if ($subtab === 'kardex'): ?>
            <!-- TABLA TÉCNICA DE KARDEX DE MOVIMIENTOS -->
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100 sicm-table" style="font-size: 0.82rem;">
                    <thead class="table-light text-uppercase border-bottom" style="font-size: 11px; color: #64748B; letter-spacing: 0.04em;">
                        <tr>
                            <th class="ps-3 py-2" style="width: 105px;">Fecha y Hora</th>
                            <th class="py-2">Fármaco y Lote</th>
                            <th class="py-2 text-center" style="width: 125px;">Movimiento</th>
                            <th class="py-2 text-center" style="width: 90px;">Saldo Resultante</th>
                            <th class="py-2" style="width: 135px;">Operador</th>
                            <th class="pe-3 py-2" style="min-width: 140px;">Referencia / Motivo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <?php if (empty($movimientosKardex)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    <i class="bi bi-inbox fs-3 d-block text-secondary opacity-50 mb-1"></i>
                                    No se registran movimientos en el kardex para los criterios especificados.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($movimientosKardex as $k): ?>
                                <tr>
                                    <td class="ps-3 py-2">
                                        <div class="font-monospace fw-semibold text-dark"><?= date('d/m/Y', strtotime($k['created_at'])) ?></div>
                                        <div class="text-muted" style="font-size: 0.70rem;"><?= date('H:i:s', strtotime($k['created_at'])) ?></div>
                                    </td>
                                    <td class="py-2">
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($k['nombre_generico']) ?> (<?= htmlspecialchars($k['concentracion']) ?>)</div>
                                        <div class="text-muted font-monospace" style="font-size: 0.70rem;">
                                            Lote: <span class="fw-bold text-secondary"><?= htmlspecialchars($k['numero_lote']) ?></span>
                                        </div>
                                    </td>
                                    <td class="py-2 text-center">
                                        <?php
                                        $esIngreso = in_array($k['tipo_movimiento'], ['ENTRADA_LOTE', 'REVERSO_CONTABLE'], true);
                                        $signo = $esIngreso ? '+' : '-';
                                        $colorClase = $esIngreso ? 'text-success' : 'text-danger';

                                        $etiquetaTipo = 'Operación';
                                        if ($k['tipo_movimiento'] === 'ENTRADA_LOTE') {
                                            $etiquetaTipo = 'Entrada de lote';
                                        } elseif ($k['tipo_movimiento'] === 'DISPENSACION_FEFO' || $k['tipo_movimiento'] === 'SALIDA_DESPACHO') {
                                            $etiquetaTipo = 'Dispensación';
                                        } elseif ($k['tipo_movimiento'] === 'AJUSTE_MERMA' || $k['tipo_movimiento'] === 'BAJA_MERMA') {
                                            $etiquetaTipo = 'Baja por merma';
                                        } elseif ($k['tipo_movimiento'] === 'REVERSO_CONTABLE') {
                                            $etiquetaTipo = 'Reverso contable';
                                        } else {
                                            $etiquetaTipo = htmlspecialchars($k['tipo_movimiento']);
                                        }
                                        ?>
                                        <div class="font-monospace fw-bold <?= $colorClase ?>" style="font-size: 0.88rem;">
                                            <?= $signo ?><?= number_format((int) $k['cantidad']) ?> <span class="text-muted fw-normal" style="font-size: 0.68rem;">unid.</span>
                                        </div>
                                        <div class="text-muted small" style="font-size: 0.70rem;">
                                            <?= $etiquetaTipo ?>
                                        </div>
                                    </td>
                                    <td class="py-2 text-center">
                                        <span class="font-monospace fw-bold text-dark fs-6"><?= number_format((int) $k['saldo_resultante']) ?></span> <span class="text-muted small">unid.</span>
                                    </td>
                                    <td class="py-2">
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($k['operador_nombre']) ?></div>
                                    </td>
                                    <td class="pe-3 py-2">
                                        <span class="text-muted small" style="font-size: 0.74rem;">
                                            <?= htmlspecialchars($k['motivo_referencia'] ?? 'Operación de Almacén') ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <!-- TABLA TÉCNICA DE LOTES FARMACÉUTICOS -->
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100 sicm-table" style="font-size: 0.82rem;">
                    <thead class="table-light text-uppercase border-bottom" style="font-size: 11px; color: #64748B; letter-spacing: 0.04em;">
                        <tr>
                            <th class="ps-3 py-2" style="width: 130px;">Número de Lote</th>
                            <th class="py-2" style="min-width: 180px;">Fármaco y Forma</th>
                            <th class="py-2" style="width: 155px;">Vencimiento y Semáforo</th>
                            <th class="py-2 text-center" style="width: 115px;">Stock Disponible</th>
                            <th class="py-2" style="width: 165px;">Custodia / Condiciones</th>
                            <th class="pe-3 py-2 text-end" style="width: 115px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <?php if (empty($lotesFiltrados)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    <i class="bi bi-box-seam fs-3 d-block text-secondary opacity-50 mb-1"></i>
                                    No se encontraron lotes farmacéuticos en esta sección.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($lotesFiltrados as $lt): ?>
                                <?php
                                $diasVencer = (int) $lt['dias_para_vencer'];
                                $stockActual = (int) $lt['cantidad_actual'];
                                $esVencido = ($diasVencer < 0);
                                $esProximo = ($diasVencer >= 0 && $diasVencer <= $diasAlertaFefo);
                                ?>
                                <tr>
                                    <td class="ps-3 py-2">
                                        <span class="badge bg-light text-dark border font-monospace fw-bold fs-6">
                                            <?= htmlspecialchars($lt['numero_lote']) ?>
                                        </span>
                                        <div class="text-muted small mt-0.5" style="font-size: 0.70rem;">
                                            <?= htmlspecialchars($lt['laboratorio_proveedor'] ?: 'Proveedor MPPS / SACS') ?>
                                        </div>
                                    </td>
                                    <td class="py-2">
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($lt['nombre_generico']) ?></div>
                                        <div class="text-muted" style="font-size: 0.70rem;">
                                            <?= htmlspecialchars($lt['concentracion']) ?> — <?= htmlspecialchars($lt['forma_farmaceutica'] ?? '') ?>
                                            <?php if ((int) $lt['requiere_cadena_frio'] === 1): ?>
                                                <span class="badge bg-light text-secondary border font-monospace ms-1" style="font-size: 0.65rem;">
                                                    Cadena de frío
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-2">
                                        <div class="font-monospace fw-semibold <?= $esVencido ? 'text-danger' : ($esProximo ? 'text-warning-emphasis' : 'text-dark') ?>">
                                            <?= date('d/m/Y', strtotime($lt['fecha_vencimiento'])) ?>
                                        </div>
                                        <div>
                                            <?php if ($esVencido): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 0.68rem;">Caducado</span>
                                            <?php elseif ($esProximo): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.68rem;">
                                                    Vence en <?= $diasVencer ?> días
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">
                                                    Vigente (<?= $diasVencer ?> días)
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-2 text-center">
                                        <span class="font-monospace fw-bold text-dark fs-6"><?= number_format($stockActual) ?></span> <span class="text-muted small">unid.</span>
                                    </td>
                                    <td class="py-2">
                                        <?php if ((int) $lt['requiere_cadena_frio'] === 1): ?>
                                            <?php if ($centroTieneCadenaFrio): ?>
                                                <span class="text-dark small" style="font-size: 0.76rem;">Refrigerado (2°C - 8°C)</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle font-monospace" style="font-size: 0.70rem;">
                                                    <i class="bi bi-exclamation-octagon me-1"></i>Sin frío
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted small" style="font-size: 0.76rem;">Ambiente controlado</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pe-3 py-2 text-end">
                                        <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                            <a href="index.php?tab=inventario&subtab=kardex<?= $paramCentro ?>&q_lote=<?= urlencode($lt['numero_lote']) ?>"
                                                class="btn-ghost-action text-secondary" style="font-size: 0.76rem;" title="Ver trazabilidad física en Kardex">
                                                <i class="bi bi-clock-history me-1"></i>Historial
                                            </a>
                                            <div class="dropdown d-inline-block">
                                                <button class="btn btn-action-trigger dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Más opciones">
                                                    <i class="bi bi-three-dots-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end dropdown-menu-sicm shadow-sm">
                                                    <?php if (tienePermiso('AUDIT_VER')): ?>
                                                        <li>
                                                            <a class="dropdown-item" href="index.php?tab=auditoria&subtab=deltas&tabla=lotes_inventario&registro_id=<?= (int) $lt['id'] ?>">
                                                                <i class="bi bi-clock-history text-secondary"></i> Historial Forense Delta
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>
                                                    <?php if ($puedeAjustarMerma && $stockActual > 0): ?>
                                                        <?php if (tienePermiso('AUDIT_VER')): ?><li><hr class="dropdown-divider my-1"></li><?php endif; ?>
                                                        <li>
                                                            <button type="button" class="dropdown-item text-danger btn-abrir-merma"
                                                                data-lote-id="<?= (int) $lt['id'] ?>"
                                                                data-lote-numero="<?= htmlspecialchars($lt['numero_lote']) ?>"
                                                                data-lote-stock="<?= $stockActual ?>"
                                                                data-lote-medicamento="<?= htmlspecialchars($lt['nombre_generico'] . ' ' . $lt['concentracion']) ?>">
                                                                <i class="bi bi-arrow-down-circle text-danger"></i> Dar de baja por merma / caducidad
                                                            </button>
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
        <?php endif; ?>
    </div>
    <?= renderPaginacionSICM(
        $paginaInv,
        $totalPaginasInv,
        $totalFiltradosInv,
        $subtab === 'kardex' ? 'p_kardex' : 'p_inv',
        [
            'tab'            => 'inventario',
            'subtab'         => $subtab,
            'centro_id'      => $puedeVerTodaLaRed ? $centroOperativoId : null,
            'q_lote'         => $qLote,
            'medicamento_id' => $medFiltroId > 0 ? $medFiltroId : null,
        ],
        $subtab === 'kardex' ? 'movimientos' : 'lotes'
    ) ?>
</div>

<!-- MODAL DE INGRESO DE NUEVO LOTE FÍSICO -->
<?php if ($puedeRegistrarLote): ?>
<div class="modal fade" id="modalIngresoLote" tabindex="-1" aria-labelledby="modalIngresoLoteLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST" id="form-ingreso-lote" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="registrar_entrada_lote">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark m-0" id="modalIngresoLoteLabel"><i class="bi bi-box-seam text-secondary me-1.5"></i> Ingreso de Lote — Entrada de Inventario Físico</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body p-3">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Ambulatorio Destino *</label>
                            <?php if ($puedeVerTodaLaRed): ?>
                                <select name="centro_salud_id" id="ingreso_centro_salud_id" class="form-select form-select-sm" required>
                                    <?php foreach ($catalogoCentros as $c): ?>
                                        <option value="<?= (int) $c['id'] ?>" <?= ((int) $c['id'] === $centroOperativoId) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($c['nombre']) ?> (<?= htmlspecialchars($c['codigo_sicm']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="hidden" name="centro_salud_id" value="<?= (int) $centroOperativoId ?>">
                                <input type="text" class="form-control form-control-sm bg-light" value="<?= htmlspecialchars($centroOperativo['nombre'] ?? '') ?>" readonly>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Fármaco (Vademécum Activo) *</label>
                            <select name="medicamento_id" id="ingreso_medicamento_id" class="form-select form-select-sm select-searchable" data-searchable="true" data-remote-url="buscar_catalogo.php?tipo=medicamentos" required>
                                <option value="">-- Seleccionar Principio Activo --</option>
                                <?php foreach ($catalogoMedicamentosActivos as $m): ?>
                                    <option value="<?= (int) $m['id'] ?>" data-frio="<?= (int) $m['requiere_cadena_frio'] ?>">
                                        <?= htmlspecialchars($m['nombre_generico']) ?> (<?= htmlspecialchars($m['concentracion']) ?>) — <?= htmlspecialchars($m['forma_nombre'] ?? '') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Número de Lote *</label>
                            <input type="text" name="numero_lote" class="form-control form-control-sm font-monospace text-uppercase"
                                placeholder="Ej: LOT-2026-X14" required minlength="2" maxlength="30">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Fecha de Vencimiento *</label>
                            <input type="date" name="fecha_vencimiento" class="form-control form-control-sm font-monospace"
                                required min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= date('Y-m-d', strtotime('+1 year')) ?>">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Cantidad Inicial (Unidades) *</label>
                            <input type="number" name="cantidad" class="form-control form-control-sm font-monospace fw-bold"
                                min="1" max="100000" value="100" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Laboratorio / Proveedor</label>
                            <input type="text" name="laboratorio_proveedor" class="form-control form-control-sm"
                                placeholder="Ej: Laboratorios Behrens / Proveeduría MPPS" maxlength="100">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Acta / Guía u Observación</label>
                            <input type="text" name="observaciones" class="form-control form-control-sm"
                                placeholder="Ej: Guía de Distribución N° 2026-089" maxlength="255">
                        </div>

                        <div class="col-12" id="alerta-frio-ingreso" style="display: none;">
                            <div class="alert alert-danger border py-2 px-3 mb-0 small" style="font-size: 0.74rem;">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                <strong>Advertencia de Cadena de Frío:</strong> El ambulatorio seleccionado no cuenta con equipo de refrigeración operativo para este medicamento termolábil.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-institucional px-3" id="btn-submit-ingreso"><i class="bi bi-plus-lg me-1"></i> Registrar Entrada de Lote</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- MODAL DE DAR DE BAJA POR MERMA / AVERÍA -->
<?php if ($puedeAjustarMerma): ?>
<div class="modal fade" id="modalAjusteMerma" tabindex="-1" aria-labelledby="modalAjusteMermaLabel" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST" id="form-ajuste-merma" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="ajustar_merma">
                <input type="hidden" name="lote_id" id="merma_lote_id" value="">
                <input type="hidden" name="centro_id_retorno" value="<?= (int) $centroOperativoId ?>">

                <div class="modal-header bg-danger text-white py-2.5 px-3">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                        <h6 class="modal-title fw-bold m-0" id="modalAjusteMermaLabel">
                            Baja de Existencias por Merma / Avería
                        </h6>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body p-3">
                    <div class="card bg-light border mb-3">
                        <div class="card-body p-2.5 small">
                            <div><strong class="text-secondary">Fármaco:</strong> <span id="merma-txt-medicamento" class="text-dark fw-bold"></span></div>
                            <div><strong class="text-secondary">Número de Lote:</strong> <code id="merma-txt-lote" class="font-monospace text-dark"></code></div>
                            <div><strong class="text-secondary">Stock Actual Disponible:</strong> <span id="merma-txt-stock" class="badge bg-primary font-monospace"></span> unid.</div>
                        </div>
                    </div>

                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Cantidad a Dar de Baja *</label>
                            <input type="number" name="cantidad_merma" id="merma_cantidad" class="form-control form-control-sm font-monospace fw-bold"
                                min="1" max="1" value="1" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Tipo de Merma *</label>
                            <select name="tipo_merma" class="form-select form-select-sm" required>
                                <option value="Avería Física / Rotura">Avería Física / Rotura</option>
                                <option value="Caducidad / Vencimiento">Caducidad / Vencimiento</option>
                                <option value="Pérdida de Cadena de Frío">Pérdida de Cadena de Frío</option>
                                <option value="Deterioro de Empaque Primario">Deterioro de Empaque Primario</option>
                                <option value="Merma Operativa Justificada">Merma Operativa Justificada</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-secondary mb-1">Justificación Técnica / Acta Pericial *</label>
                            <textarea name="justificacion" class="form-control form-control-sm" rows="3" required minlength="5" maxlength="255"
                                placeholder="Indique las circunstancias que motivan la baja técnica y el número de acta pericial de descarte sanitario..."></textarea>
                            <div class="form-text" style="font-size: 0.68rem;">
                                Se asentará de forma inmutable en el Kardex y en la bitácora de auditoría forense (WORM).
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-danger btn-sm px-3 fw-semibold" id="btn-submit-merma">
                        <i class="bi bi-trash3 me-1"></i> Confirmar Baja en Inventario
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // Manejo de modal de merma
    const botonesMerma = document.querySelectorAll('.btn-abrir-merma');
    botonesMerma.forEach(btn => {
        btn.addEventListener('click', () => {
            const loteId = btn.getAttribute('data-lote-id');
            const loteNum = btn.getAttribute('data-lote-numero');
            const stock = parseInt(btn.getAttribute('data-lote-stock'), 10) || 0;
            const med = btn.getAttribute('data-lote-medicamento');

            document.getElementById('merma_lote_id').value = loteId;
            document.getElementById('merma-txt-medicamento').textContent = med;
            document.getElementById('merma-txt-lote').textContent = loteNum;
            document.getElementById('merma-txt-stock').textContent = stock;

            const inputCant = document.getElementById('merma_cantidad');
            inputCant.max = stock;
            inputCant.value = Math.min(1, stock);

            const modalEl = document.getElementById('modalAjusteMerma');
            if (modalEl) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        });
    });

    // Validación preventiva de frío en ingreso de lote
    const selMed = document.getElementById('ingreso_medicamento_id');
    const alertaFrio = document.getElementById('alerta-frio-ingreso');
    const centroTieneFrio = <?= $centroTieneCadenaFrio ? 'true' : 'false' ?>;

    if (selMed && alertaFrio) {
        selMed.addEventListener('change', () => {
            const opt = selMed.options[selMed.selectedIndex];
            const reqFrio = opt ? parseInt(opt.getAttribute('data-frio'), 10) === 1 : false;
            if (reqFrio && !centroTieneFrio) {
                alertaFrio.style.display = 'block';
            } else {
                alertaFrio.style.display = 'none';
            }
        });
    }

    // Prevención de doble clic en submit de merma e ingreso
    const formIngreso = document.getElementById('form-ingreso-lote');
    if (formIngreso) {
        formIngreso.addEventListener('submit', () => {
            const b = document.getElementById('btn-submit-ingreso');
            if (b) b.disabled = true;
        });
    }
    const formMerma = document.getElementById('form-ajuste-merma');
    if (formMerma) {
        formMerma.addEventListener('submit', () => {
            const b = document.getElementById('btn-submit-merma');
            if (b) b.disabled = true;
        });
    }
});
</script>
