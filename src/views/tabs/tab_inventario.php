<?php
// src/views/tabs/tab_inventario.php
// SICM | Módulo de Almacén: Gestión de Inventario Físico, Lotes y Kardex
declare(strict_types=1);

$moduloNombre = 'Inventario y Lotes';
$seccionNombre = 'Almacén y Farmacia';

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

// Catálogo de Medicamentos Activos para Filtros y Modales
$catalogoMedicamentosActivos = $pdo->query("
    SELECT m.id, m.nombre_generico, m.concentracion, ff.nombre AS forma_nombre, m.requiere_cadena_frio
    FROM medicamentos m
    LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
    WHERE m.activo = 1
    ORDER BY m.nombre_generico ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Subpestaña Activa
$subtab = $_GET['subtab'] ?? 'activos';
if (!in_array($subtab, ['activos', 'proximos', 'agotados', 'kardex'], true)) {
    $subtab = 'activos';
}

// Filtros de Búsqueda
$qLote = trim($_GET['q_lote'] ?? '');
$medFiltroId = !empty($_GET['medicamento_id']) ? (int) $_GET['medicamento_id'] : 0;
$paramCentro = $puedeVerTodaLaRed ? "&centro_id={$centroOperativoId}" : '';

// 2. Conteo de Lotes por Clasificación para las Pestañas Superiores
$stmtConteos = $pdo->prepare("
    SELECT
        COUNT(CASE WHEN cantidad_actual > 0 AND fecha_vencimiento >= CURDATE() THEN 1 END) AS total_activos,
        COUNT(CASE WHEN cantidad_actual > 0 AND fecha_vencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1 END) AS total_proximos,
        COUNT(CASE WHEN cantidad_actual = 0 OR fecha_vencimiento < CURDATE() THEN 1 END) AS total_agotados
    FROM lotes_inventario
    WHERE centro_salud_id = :cid
");
$stmtConteos->execute([':cid' => $centroOperativoId]);
$conteosLotes = $stmtConteos->fetch(PDO::FETCH_ASSOC) ?: ['total_activos' => 0, 'total_proximos' => 0, 'total_agotados' => 0];

$stmtConteoKardex = $pdo->prepare("SELECT COUNT(*) FROM movimientos_inventario WHERE centro_salud_id = :cid");
$stmtConteoKardex->execute([':cid' => $centroOperativoId]);
$totalMovimientosKardex = (int) $stmtConteoKardex->fetchColumn();

// 3. Consulta de Datos según la Subpestaña Seleccionada
$lotesFiltrados = [];
$movimientosKardex = [];

if ($subtab === 'kardex') {
    $sqlK = "
        SELECT k.id, k.created_at, k.tipo_movimiento, k.cantidad, k.saldo_resultante,
               k.motivo_referencia, k.despacho_id,
               l.numero_lote, l.fecha_vencimiento,
               m.nombre_generico, m.concentracion,
               u.nombre AS operador_nombre
        FROM movimientos_inventario k
        JOIN lotes_inventario l ON k.lote_id = l.id
        JOIN medicamentos m ON l.medicamento_id = m.id
        JOIN usuarios u ON k.usuario_id = u.id
        WHERE k.centro_salud_id = :cid
    ";
    $paramsK = [':cid' => $centroOperativoId];

    if ($qLote !== '') {
        $sqlK .= " AND (l.numero_lote LIKE :q1 OR m.nombre_generico LIKE :q2 OR k.motivo_referencia LIKE :q3)";
        $paramsK[':q1'] = '%' . $qLote . '%';
        $paramsK[':q2'] = '%' . $qLote . '%';
        $paramsK[':q3'] = '%' . $qLote . '%';
    }
    if ($medFiltroId > 0) {
        $sqlK .= " AND l.medicamento_id = :mid";
        $paramsK[':mid'] = $medFiltroId;
    }

    $sqlK .= " ORDER BY k.created_at DESC, k.id DESC LIMIT 150";
    $stmtMov = $pdo->prepare($sqlK);
    $stmtMov->execute($paramsK);
    $movimientosKardex = $stmtMov->fetchAll(PDO::FETCH_ASSOC);
} else {
    $sqlL = "
        SELECT l.id, l.numero_lote, l.fecha_vencimiento, l.cantidad_actual, l.laboratorio_proveedor,
               m.id AS medicamento_id, m.nombre_generico, m.concentracion, ff.nombre AS forma_farmaceutica, m.requiere_cadena_frio,
               DATEDIFF(l.fecha_vencimiento, CURDATE()) AS dias_para_vencer,
               fn_evaluar_caducidad_lote(l.fecha_vencimiento) AS estado_caducidad
        FROM lotes_inventario l
        JOIN medicamentos m ON l.medicamento_id = m.id
        LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
        WHERE l.centro_salud_id = :cid
    ";
    $paramsL = [':cid' => $centroOperativoId];

    if ($subtab === 'activos') {
        $sqlL .= " AND l.cantidad_actual > 0 AND l.fecha_vencimiento >= CURDATE()";
    } elseif ($subtab === 'proximos') {
        $sqlL .= " AND l.cantidad_actual > 0 AND l.fecha_vencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
    } elseif ($subtab === 'agotados') {
        $sqlL .= " AND (l.cantidad_actual = 0 OR l.fecha_vencimiento < CURDATE())";
    }

    if ($qLote !== '') {
        $sqlL .= " AND (l.numero_lote LIKE :q1 OR m.nombre_generico LIKE :q2)";
        $paramsL[':q1'] = '%' . $qLote . '%';
        $paramsL[':q2'] = '%' . $qLote . '%';
    }
    if ($medFiltroId > 0) {
        $sqlL .= " AND l.medicamento_id = :mid";
        $paramsL[':mid'] = $medFiltroId;
    }

    $sqlL .= " ORDER BY l.fecha_vencimiento ASC, l.id ASC";
    $stmtL = $pdo->prepare($sqlL);
    $stmtL->execute($paramsL);
    $lotesFiltrados = $stmtL->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!-- ENCABEZADO Y CONTROL DE JURISDICCIÓN ASISTENCIAL -->
<div class="card bg-white border rounded shadow-xs mb-3">
    <div class="card-body p-3">
        <div class="row align-items-center g-2">
            <div class="col-md-7">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge bg-light text-secondary border font-monospace">
                        <i class="bi bi-hospital me-1"></i> Jurisdicción de Almacén
                    </span>
                    <span class="fw-bold text-dark fs-6"><?= htmlspecialchars($centroOperativo['nombre'] ?? 'Ambulatorio') ?></span>
                    <span class="badge bg-light text-secondary border font-monospace"><?= htmlspecialchars($centroOperativo['codigo_sicm'] ?? '') ?></span>
                    <?php if ($centroTieneCadenaFrio): ?>
                        <span class="badge bg-info-subtle text-info border border-info-subtle" title="Refrigeración operativa disponible en sede">
                            <i class="bi bi-snow2 me-1"></i> Cadena de Frío Activa
                        </span>
                    <?php else: ?>
                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" title="Sin refrigerador operativo verificado">
                            <i class="bi bi-thermometer-sun me-1"></i> Temperatura Ambiente
                        </span>
                    <?php endif; ?>
                </div>
                <div class="text-muted small mt-1" style="font-size: 0.74rem;">
                    <i class="bi bi-geo-alt me-1"></i> <?= htmlspecialchars($centroOperativo['direccion'] ?? 'Ubicación municipal') ?>
                </div>
            </div>
            <div class="col-md-5 d-flex align-items-center justify-content-md-end gap-2 flex-wrap">
                <?php if ($puedeVerTodaLaRed): ?>
                    <form method="GET" action="index.php" class="d-inline-flex align-items-center gap-2 justify-content-md-end">
                        <input type="hidden" name="tab" value="inventario">
                        <input type="hidden" name="subtab" value="<?= htmlspecialchars($subtab) ?>">
                        <?php if ($qLote !== ''): ?><input type="hidden" name="q_lote" value="<?= htmlspecialchars($qLote) ?>"><?php endif; ?>
                        <?php if ($medFiltroId > 0): ?><input type="hidden" name="medicamento_id" value="<?= (int) $medFiltroId ?>"><?php endif; ?>
                        <label class="form-label small text-secondary fw-semibold mb-0 text-nowrap">Cambiar Centro:</label>
                        <select name="centro_id" class="form-select form-select-sm" style="max-width: 220px;" onchange="this.form.submit()">
                            <?php foreach ($catalogoCentros as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= ((int) $c['id'] === $centroOperativoId) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['codigo_sicm']) ?> — <?= htmlspecialchars($c['nombre']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php else: ?>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle font-monospace">
                        <i class="bi bi-shield-lock me-1"></i> Jurisdicción Asignada
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- CONTENEDOR PRINCIPAL BLANCO SOBRIO DE ALMACÉN -->
<div class="card bg-white border rounded shadow-xs mb-4">
    <!-- CABECERA SUPERIOR CON PESTAÑAS BLANCAS (15px) Y BOTÓN DE INGRESO -->
    <div class="card-header bg-white border-bottom p-0">
        <div class="d-flex flex-wrap align-items-center justify-content-between px-3 pt-2 gap-2">
            <ul class="nav nav-tabs border-bottom-0 gap-1" style="margin-bottom: -1px;">
                <li class="nav-item">
                    <a href="index.php?tab=inventario&subtab=activos<?= $paramCentro ?>"
                        class="nav-link py-2.5 px-3 <?= $subtab === 'activos' ? 'active text-primary fw-bold border-bottom border-primary border-2 bg-white' : 'text-secondary border-0 bg-transparent' ?>"
                        style="font-size: 15px;">
                        Lotes Activos
                        <span class="badge <?= $subtab === 'activos' ? 'bg-primary' : 'bg-light text-secondary border' ?> font-monospace ms-1" style="font-size: 0.75rem;">
                            <?= number_format((int) $conteosLotes['total_activos']) ?>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?tab=inventario&subtab=proximos<?= $paramCentro ?>"
                        class="nav-link py-2.5 px-3 <?= $subtab === 'proximos' ? 'active text-primary fw-bold border-bottom border-primary border-2 bg-white' : 'text-secondary border-0 bg-transparent' ?>"
                        style="font-size: 15px;">
                        Próximos a Vencer
                        <span class="badge <?= ((int) $conteosLotes['total_proximos'] > 0) ? 'bg-warning text-dark' : 'bg-light text-secondary border' ?> font-monospace ms-1" style="font-size: 0.75rem;">
                            <?= number_format((int) $conteosLotes['total_proximos']) ?>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?tab=inventario&subtab=agotados<?= $paramCentro ?>"
                        class="nav-link py-2.5 px-3 <?= $subtab === 'agotados' ? 'active text-primary fw-bold border-bottom border-primary border-2 bg-white' : 'text-secondary border-0 bg-transparent' ?>"
                        style="font-size: 15px;">
                        Agotados / Vencidos
                        <span class="badge <?= ((int) $conteosLotes['total_agotados'] > 0) ? 'bg-danger' : 'bg-light text-secondary border' ?> font-monospace ms-1" style="font-size: 0.75rem;">
                            <?= number_format((int) $conteosLotes['total_agotados']) ?>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?tab=inventario&subtab=kardex<?= $paramCentro ?>"
                        class="nav-link py-2.5 px-3 <?= $subtab === 'kardex' ? 'active text-primary fw-bold border-bottom border-primary border-2 bg-white' : 'text-secondary border-0 bg-transparent' ?>"
                        style="font-size: 15px;">
                        Kardex de Movimientos
                        <span class="badge bg-light text-secondary border font-monospace ms-1" style="font-size: 0.75rem;">
                            <?= number_format($totalMovimientosKardex) ?>
                        </span>
                    </a>
                </li>
            </ul>

            <div class="pb-2">
                <?php if ($puedeRegistrarLote): ?>
                    <button type="button" class="btn btn-primary btn-sm fw-semibold shadow-xs" data-bs-toggle="modal" data-bs-target="#modalIngresoLote">
                        <i class="bi bi-box-arrow-in-down me-1"></i> + Ingresar Lote
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- BARRA DE FILTROS (1 SOLA FILA HORIZONTAL LIMPIA) -->
    <div class="p-3 bg-light border-bottom">
        <form method="GET" action="index.php" class="row g-2 align-items-center">
            <input type="hidden" name="tab" value="inventario">
            <input type="hidden" name="subtab" value="<?= htmlspecialchars($subtab) ?>">
            <?php if ($puedeVerTodaLaRed): ?>
                <input type="hidden" name="centro_id" value="<?= (int) $centroOperativoId ?>">
            <?php endif; ?>

            <div class="col-12 col-md-4 col-lg-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white text-secondary border">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" name="q_lote" class="form-control" placeholder="Buscar por lote o medicamento..."
                        value="<?= htmlspecialchars($qLote) ?>" autocomplete="off">
                </div>
            </div>

            <div class="col-12 col-md-5 col-lg-5">
                <select name="medicamento_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">-- Todos los Medicamentos del Vademécum --</option>
                    <?php foreach ($catalogoMedicamentosActivos as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= ($medFiltroId === (int) $m['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($m['nombre_generico']) ?> (<?= htmlspecialchars($m['concentracion']) ?>) — <?= htmlspecialchars($m['forma_nombre'] ?? '') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-3 col-lg-3 d-flex align-items-center justify-content-md-end gap-2">
                <button type="submit" class="btn btn-outline-primary btn-sm fw-semibold">
                    Filtrar
                </button>
                <?php if ($qLote !== '' || $medFiltroId > 0): ?>
                    <a href="index.php?tab=inventario&subtab=<?= htmlspecialchars($subtab) ?><?= $paramCentro ?>" class="text-secondary small text-decoration-none text-nowrap">
                        <i class="bi bi-x-circle me-1"></i> Limpiar filtros
                    </a>
                <?php endif; ?>
            </div>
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
                            <th class="ps-3 py-2 text-center" style="width: 60px;">ID</th>
                            <th class="py-2">Fecha y Hora</th>
                            <th class="py-2 text-center">Tipo Movimiento</th>
                            <th class="py-2">Fármaco y Lote</th>
                            <th class="py-2 text-center">Cantidad</th>
                            <th class="py-2 text-center">Saldo Resultante</th>
                            <th class="py-2">Operador</th>
                            <th class="pe-3 py-2">Referencia / Motivo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <?php if (empty($movimientosKardex)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="bi bi-inbox fs-3 d-block text-secondary opacity-50 mb-1"></i>
                                    No se registran movimientos en el kardex para los criterios especificados.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($movimientosKardex as $k): ?>
                                <tr>
                                    <td class="ps-3 py-2 text-center font-monospace text-secondary fw-semibold">
                                        #<?= (int) $k['id'] ?>
                                    </td>
                                    <td class="py-2">
                                        <div class="font-monospace fw-semibold text-dark"><?= date('d/m/Y', strtotime($k['created_at'])) ?></div>
                                        <div class="text-muted" style="font-size: 0.70rem;"><?= date('H:i:s', strtotime($k['created_at'])) ?></div>
                                    </td>
                                    <td class="py-2 text-center">
                                        <?php if ($k['tipo_movimiento'] === 'ENTRADA_LOTE'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace">
                                                Entrada
                                            </span>
                                        <?php elseif ($k['tipo_movimiento'] === 'DISPENSACION_FEFO'): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace">
                                                Salida FEFO
                                            </span>
                                        <?php elseif ($k['tipo_movimiento'] === 'AJUSTE_MERMA'): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle font-monospace">
                                                Baja Merma
                                            </span>
                                        <?php elseif ($k['tipo_movimiento'] === 'REVERSO_CONTABLE'): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle font-monospace">
                                                Reverso
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border font-monospace">
                                                <?= htmlspecialchars($k['tipo_movimiento']) ?>
                                            </span>
                                        <?php endif; ?>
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
                                        $badgeSigno = $esIngreso ? '+' : '-';
                                        $badgeColor = $esIngreso ? 'bg-success' : 'bg-secondary';
                                        ?>
                                        <span class="badge <?= $badgeColor ?> font-monospace fs-6 px-2 py-0.5">
                                            <?= $badgeSigno ?><?= number_format((int) $k['cantidad']) ?>
                                        </span>
                                    </td>
                                    <td class="py-2 text-center">
                                        <span class="badge bg-light text-dark border font-monospace fs-6 px-2 py-0.5">
                                            <?= number_format((int) $k['saldo_resultante']) ?>
                                        </span>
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
                            <th class="ps-3 py-2">Número de Lote</th>
                            <th class="py-2">Fármaco y Forma</th>
                            <th class="py-2">Vencimiento y Semáforo</th>
                            <th class="py-2 text-center">Stock Disponible</th>
                            <th class="py-2">Custodia / Condiciones</th>
                            <th class="pe-3 py-2 text-end">Acciones</th>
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
                                $esProximo = ($diasVencer >= 0 && $diasVencer <= 30);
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
                                                <span class="badge bg-info-subtle text-info border border-info-subtle ms-1" style="font-size: 0.65rem;">
                                                    <i class="bi bi-snow2 me-0.5"></i> Cadena de Frío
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
                                        <span class="badge font-monospace fs-6 px-2.5 py-1 <?= ($stockActual > 0) ? 'bg-primary' : 'bg-secondary' ?>">
                                            <?= number_format($stockActual) ?> unid.
                                        </span>
                                    </td>
                                    <td class="py-2">
                                        <?php if ($puedeVerTodaLaRed && !empty($centroOperativo['codigo_sicm'])): ?>
                                            <span class="badge bg-light text-secondary border font-monospace me-1" style="font-size: 0.68rem;" title="<?= htmlspecialchars($centroOperativo['nombre'] ?? '') ?>">
                                                <?= htmlspecialchars($centroOperativo['codigo_sicm']) ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ((int) $lt['requiere_cadena_frio'] === 1): ?>
                                            <?php if ($centroTieneCadenaFrio): ?>
                                                <span class="badge bg-info-subtle text-info border border-info-subtle font-monospace" style="font-size: 0.70rem;">
                                                    <i class="bi bi-snow2 me-0.5"></i> Refrigerado (2°C - 8°C)
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle font-monospace" style="font-size: 0.70rem;">
                                                    <i class="bi bi-exclamation-octagon me-0.5"></i> Alerta: Sin frío
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border" style="font-size: 0.70rem;">
                                                <i class="bi bi-thermometer-sun me-0.5"></i> Ambiente controlada
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pe-3 py-2 text-end">
                                        <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                            <a href="index.php?tab=inventario&subtab=kardex<?= $paramCentro ?>&q_lote=<?= urlencode($lt['numero_lote']) ?>"
                                                class="btn btn-ghost-action text-secondary" style="font-size: 0.74rem;" title="Ver trazabilidad física en Kardex">
                                                <i class="bi bi-clock-history"></i> Historial
                                            </a>
                                            <?php if ($puedeAjustarMerma && $stockActual > 0): ?>
                                                <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 btn-abrir-merma d-inline-flex align-items-center gap-1"
                                                    style="font-size: 0.74rem;"
                                                    data-lote-id="<?= (int) $lt['id'] ?>"
                                                    data-lote-numero="<?= htmlspecialchars($lt['numero_lote']) ?>"
                                                    data-lote-stock="<?= $stockActual ?>"
                                                    data-lote-medicamento="<?= htmlspecialchars($lt['nombre_generico'] . ' ' . $lt['concentracion']) ?>"
                                                    title="Dar de baja unidades por merma, avería o vencimiento">
                                                    <i class="bi bi-arrow-down-circle"></i> Baja
                                                </button>
                                            <?php endif; ?>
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
</div>

<!-- MODAL DE INGRESO DE NUEVO LOTE FÍSICO -->
<?php if ($puedeRegistrarLote): ?>
<div class="modal fade" id="modalIngresoLote" tabindex="-1" aria-labelledby="modalIngresoLoteLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST" id="form-ingreso-lote" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="registrar_entrada_lote">

                <div class="modal-header bg-primary text-white py-2.5 px-3">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-box-seam-fill fs-5"></i>
                        <h6 class="modal-title fw-bold m-0" id="modalIngresoLoteLabel">
                            Ingreso de Lote — Entrada de Inventario Físico
                        </h6>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body p-3">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Ambulatorio Destino *</label>
                            <?php if ($puedeVerTodaLaRed): ?>
                                <select name="centro_salud_id" id="ingreso_centro_salud_id" class="form-select form-select-sm" required>
                                    <?php foreach ($catalogoCentros as $c): ?>
                                        <option value="<?= (int) $c['id'] ?>" <?= ((int) $c['id'] === $centroOperativoId) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($c['codigo_sicm']) ?> — <?= htmlspecialchars($c['nombre']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="hidden" name="centro_salud_id" value="<?= (int) $centroOperativoId ?>">
                                <input type="text" class="form-control form-control-sm bg-light" value="<?= htmlspecialchars($centroOperativo['nombre'] ?? '') ?>" readonly>
                            <?php endif; ?>
                            <div class="form-text" style="font-size: 0.70rem;">Sede donde se custodiará físicamente el lote.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Fármaco (Vademécum Activo) *</label>
                            <select name="medicamento_id" id="ingreso_medicamento_id" class="form-select form-select-sm" required>
                                <option value="">-- Seleccionar Principio Activo --</option>
                                <?php foreach ($catalogoMedicamentosActivos as $m): ?>
                                    <option value="<?= (int) $m['id'] ?>" data-frio="<?= (int) $m['requiere_cadena_frio'] ?>">
                                        <?= htmlspecialchars($m['nombre_generico']) ?> (<?= htmlspecialchars($m['concentracion']) ?>) — <?= htmlspecialchars($m['forma_nombre'] ?? '') ?>
                                        <?= ((int) $m['requiere_cadena_frio'] === 1) ? ' [Cadena de Frío]' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" style="font-size: 0.70rem;">Catálogo oficial activo de medicamentos.</div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Número de Lote *</label>
                            <input type="text" name="numero_lote" class="form-control form-control-sm font-monospace text-uppercase"
                                placeholder="Ej: LOT-2026-X14" required minlength="2" maxlength="30">
                            <div class="form-text" style="font-size: 0.70rem;">Identificador impreso en el empaque.</div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Fecha de Vencimiento *</label>
                            <input type="date" name="fecha_vencimiento" class="form-control form-control-sm font-monospace"
                                required min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= date('Y-m-d', strtotime('+1 year')) ?>">
                            <div class="form-text" style="font-size: 0.70rem;">Criterio primario para despacho FEFO.</div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary mb-1">Cantidad Inicial (Unidades) *</label>
                            <input type="number" name="cantidad" class="form-control form-control-sm font-monospace fw-bold"
                                min="1" max="100000" value="100" required>
                            <div class="form-text" style="font-size: 0.70rem;">Dosis o cajas físicas ingresadas.</div>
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
                                <i class="bi bi-snow2 me-1"></i>
                                <strong>Advertencia de Cadena de Frío:</strong> El ambulatorio seleccionado no cuenta con equipo de refrigeración operativo para este medicamento termolábil.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold" id="btn-submit-ingreso">
                        <i class="bi bi-box-arrow-in-down me-1"></i> Registrar Entrada de Lote
                    </button>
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
