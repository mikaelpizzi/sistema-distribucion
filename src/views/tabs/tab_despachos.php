<?php
// src/views/tabs/tab_despachos.php
// SICM | Taquilla de Dispensación Asistencial (Atención al Paciente)
declare(strict_types=1);

$moduloNombre = 'Dispensación';
$seccionNombre = 'Gestión de Pacientes';

$configInst = $configInst ?? obtenerConfiguracionInstitucional($pdo);
$diasAlertaFefo = max(1, (int) ($configInst['dias_alerta_fefo'] ?? 30));

// 1. Catálogo de Centros de Salud y Control de Jurisdicción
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

// Comprobar soporte de cadena de frío en el ambulatorio operativo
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

$periodoActual = date('Y-m');
$proximoRetiroFecha = date('01/m/Y', strtotime('first day of next month'));

// Subpestaña Activa: Taquilla de Atención vs Historial de Entregas
$subtabActiva = $_GET['subtab'] ?? 'taquilla';
if (!in_array($subtabActiva, ['taquilla', 'historial'], true)) {
    $subtabActiva = 'taquilla';
}
$paramCentroUrl = $puedeVerTodaLaRed ? "&centro_id={$centroOperativoId}" : '';

// 2. Buscador Asistencial de Paciente
$busquedaPaciente = trim(inputStr($_GET, 'q_paciente'));
$pacienteEncontrado = null;
$pacientesCoincidentes = [];
$contactosPaciente = [];
$recipesPaciente = [];

if ($busquedaPaciente !== '') {
    // 1. Coincidencia exacta por cédula usando búsqueda indexada directa O(1)
    $stmtExact = $pdo->prepare("
        SELECT p.id, p.cedula, p.nombre_completo, p.fecha_nacimiento, p.direccion_residencia,
               td.codigo AS tipo_doc_codigo, td.nombre AS tipo_doc_nombre,
               TIMESTAMPDIFF(YEAR, p.fecha_nacimiento, CURDATE()) AS edad
        FROM pacientes p
        LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
        WHERE p.cedula = :ced
        LIMIT 1
    ");
    $stmtExact->execute([':ced' => $busquedaPaciente]);
    $pacExact = $stmtExact->fetch(PDO::FETCH_ASSOC);

    if ($pacExact) {
        $pacientesCoincidentes = [$pacExact];
    } else {
        // Búsqueda por prefijo de cédula o nombre (sin filesort sobre toda la tabla)
        $likeDespachoPac = escapeLike($busquedaPaciente) . '%';
        $stmtPac = $pdo->prepare("
            SELECT p.id, p.cedula, p.nombre_completo, p.fecha_nacimiento, p.direccion_residencia,
                   td.codigo AS tipo_doc_codigo, td.nombre AS tipo_doc_nombre,
                   TIMESTAMPDIFF(YEAR, p.fecha_nacimiento, CURDATE()) AS edad
            FROM pacientes p
            LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
            WHERE p.cedula LIKE :q_like1
               OR p.nombre_completo LIKE :q_like2
            ORDER BY p.nombre_completo ASC
            LIMIT 10
        ");
        $stmtPac->execute([
            ':q_like1' => $likeDespachoPac,
            ':q_like2' => $likeDespachoPac
        ]);
        $pacientesCoincidentes = $stmtPac->fetchAll(PDO::FETCH_ASSOC);
    }

    $pacienteSelId = !empty($_GET['paciente_id']) ? (int) $_GET['paciente_id'] : null;
    if ($pacienteSelId) {
        foreach ($pacientesCoincidentes as $pac) {
            if ((int) $pac['id'] === $pacienteSelId) {
                $pacienteEncontrado = $pac;
                break;
            }
        }
        if (!$pacienteEncontrado) {
            $stmtSingle = $pdo->prepare("
                SELECT p.id, p.cedula, p.nombre_completo, p.fecha_nacimiento, p.direccion_residencia,
                       td.codigo AS tipo_doc_codigo, td.nombre AS tipo_doc_nombre,
                       TIMESTAMPDIFF(YEAR, p.fecha_nacimiento, CURDATE()) AS edad
                FROM pacientes p
                LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
                WHERE p.id = :id
            ");
            $stmtSingle->execute([':id' => $pacienteSelId]);
            $pacienteEncontrado = $stmtSingle->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    } elseif (count($pacientesCoincidentes) === 1) {
        $pacienteEncontrado = $pacientesCoincidentes[0];
    }

    if ($pacienteEncontrado) {
        // Vías de Contacto Normalizadas (1FN)
        $stmtCont = $pdo->prepare("
            SELECT pc.id, pc.valor, pc.es_principal, pc.nombre_contacto_emergencia,
                   tc.codigo AS tipo_contacto_codigo, tc.nombre AS tipo_contacto_nombre
            FROM paciente_contactos pc
            JOIN tipos_contacto tc ON pc.tipo_contacto_id = tc.id
            WHERE pc.paciente_id = :paciente_id
            ORDER BY pc.es_principal DESC, pc.id ASC
        ");
        $stmtCont->execute([':paciente_id' => $pacienteEncontrado['id']]);
        $contactosPaciente = $stmtCont->fetchAll(PDO::FETCH_ASSOC);

        // Récipes Médicos Autorizados
        $stmtRec = $pdo->prepare("
            SELECT t.id, t.paciente_id, t.medicamento_id, t.patologia_id, t.dosis_mensual,
                   t.fecha_emision_recipe, t.fecha_vencimiento_recipe, t.medico_prescriptor, t.codigo_recipe,
                   t.activo,
                   (t.fecha_vencimiento_recipe < CURRENT_DATE) AS esta_vencido,
                   m.nombre_generico AS medicamento_nombre, m.concentracion AS medicamento_concentracion,
                   m.requiere_cadena_frio,
                   ff.nombre AS forma_farmaceutica,
                   pat.codigo_cie10 AS patologia_cie10, pat.nombre AS patologia_nombre
            FROM tratamientos_autorizados t
            JOIN medicamentos m ON t.medicamento_id = m.id
            LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
            JOIN patologias pat ON t.patologia_id = pat.id
            WHERE t.paciente_id = :paciente_id
              AND t.activo = 1
            ORDER BY t.id DESC
        ");
        $stmtRec->execute([':paciente_id' => $pacienteEncontrado['id']]);
        $recipesCrudos = $stmtRec->fetchAll(PDO::FETCH_ASSOC);

        // Atributos Farmacológicos Normalizados (3FN)
        $medIds = array_values(array_unique(array_filter(array_map('intval', array_column($recipesCrudos, 'medicamento_id')))));
        $atributosPorMedicamento = [];
        if (!empty($medIds)) {
            $placeholders = implode(',', array_fill(0, count($medIds), '?'));
            $stmtAtr = $pdo->prepare("
                SELECT ma.medicamento_id, af.codigo, af.nombre, af.icono, af.color_badge
                FROM medicamento_atributos ma
                JOIN atributos_farmacologicos af ON ma.atributo_id = af.id
                WHERE ma.medicamento_id IN ({$placeholders}) AND af.activo = 1
                ORDER BY af.id ASC
            ");
            $stmtAtr->execute($medIds);
            while ($rowAtr = $stmtAtr->fetch(PDO::FETCH_ASSOC)) {
                $atributosPorMedicamento[(int) $rowAtr['medicamento_id']][] = $rowAtr;
            }
        }

        // Batch-load monthly dispensations and FEFO batches to avoid N+1 queries per recipe
        $tratamientoIds = array_values(array_unique(array_filter(array_map(fn($r) => (int) ($r['id'] ?? 0), $recipesCrudos))));
        $despachosPreviosPorTratamiento = [];
        if (!empty($tratamientoIds)) {
            $phTrat = implode(',', array_fill(0, count($tratamientoIds), '?'));
            $stmtRetiro = $pdo->prepare("
                SELECT d.id, d.tratamiento_id, d.fecha_hora, d.periodo_mes_anio, d.observaciones,
                       cs.nombre AS centro_nombre, u.nombre AS operador_nombre,
                       dd.cantidad_entregada, l.numero_lote
                FROM despachos d
                JOIN centros_salud cs ON d.centro_salud_id = cs.id
                JOIN usuarios u ON d.usuario_id = u.id
                LEFT JOIN despacho_detalles dd ON dd.despacho_id = d.id
                LEFT JOIN lotes_inventario l ON dd.lote_id = l.id
                WHERE d.tratamiento_id IN ({$phTrat})
                  AND d.periodo_mes_anio = ?
                  AND NOT EXISTS (
                      SELECT 1 FROM movimientos_inventario m
                      WHERE m.despacho_id = d.id
                        AND m.tipo_movimiento = 'REVERSO_CONTABLE'
                  )
                ORDER BY d.id ASC
            ");
            $stmtRetiro->execute(array_merge($tratamientoIds, [$periodoActual]));
            while ($rowRet = $stmtRetiro->fetch(PDO::FETCH_ASSOC)) {
                $tid = (int) $rowRet['tratamiento_id'];
                if (!isset($despachosPreviosPorTratamiento[$tid])) {
                    $despachosPreviosPorTratamiento[$tid] = $rowRet;
                }
            }
        }

        $lotesFefoPorMedicamento = [];
        if (!empty($medIds)) {
            $phMed = implode(',', array_fill(0, count($medIds), '?'));
            $stmtLotes = $pdo->prepare("
                SELECT l.id, l.medicamento_id, l.numero_lote, l.fecha_vencimiento, l.cantidad_actual,
                       DATEDIFF(l.fecha_vencimiento, CURDATE()) AS dias_para_vencer,
                       fn_evaluar_caducidad_lote(l.fecha_vencimiento) AS estado_caducidad
                FROM lotes_inventario l
                WHERE l.centro_salud_id = ?
                  AND l.medicamento_id IN ({$phMed})
                  AND l.cantidad_actual > 0
                  AND l.fecha_vencimiento >= CURDATE()
                ORDER BY l.fecha_vencimiento ASC, l.id ASC
            ");
            $stmtLotes->execute(array_merge([$centroOperativoId], $medIds));
            while ($rowLote = $stmtLotes->fetch(PDO::FETCH_ASSOC)) {
                $lotesFefoPorMedicamento[(int) $rowLote['medicamento_id']][] = $rowLote;
            }
        }

        foreach ($recipesCrudos as $rec) {
            $despachoPrevio = $despachosPreviosPorTratamiento[(int) $rec['id']] ?? null;
            $lotesDisponibles = $lotesFefoPorMedicamento[(int) $rec['medicamento_id']] ?? [];

            $stockTotalAmbulatorio = 0;
            foreach ($lotesDisponibles as $lt) {
                $stockTotalAmbulatorio += (int) $lt['cantidad_actual'];
            }

            $rec['despacho_previo'] = $despachoPrevio;
            $rec['ya_retiro'] = ($despachoPrevio !== null);
            $rec['comprobante_previo'] = $despachoPrevio ? sprintf('DSP-%s-%05d', str_replace('-', '', $despachoPrevio['periodo_mes_anio']), (int) $despachoPrevio['id']) : '';
            $rec['lotes_fefo'] = $lotesDisponibles;
            $rec['stock_total_centro'] = $stockTotalAmbulatorio;
            $rec['lote_prioritario'] = !empty($lotesDisponibles) ? $lotesDisponibles[0] : null;
            $rec['atributos_farmacologicos'] = $atributosPorMedicamento[(int) $rec['medicamento_id']] ?? [];

            $recipesPaciente[] = $rec;
        }
    }
}

// 3. Historial de Despachos Realizados en este Ambulatorio (Pestaña 2, paginado)
$stmtCountHist = $pdo->prepare("SELECT COUNT(*) FROM despachos d WHERE d.centro_salud_id = :cid");
$stmtCountHist->execute([':cid' => $centroOperativoId]);
$totalDespachosHistorial = (int) $stmtCountHist->fetchColumn();

$limiteHist = 20;
$paginaHist = max(1, (int) ($_GET['p_hist'] ?? 1));
$totalPaginasHist = max(1, (int) ceil($totalDespachosHistorial / $limiteHist));
$paginaHist = min($paginaHist, $totalPaginasHist);
$offsetHist = ($paginaHist - 1) * $limiteHist;

$stmtHist = $pdo->prepare("
    SELECT d.id, d.fecha_hora, d.periodo_mes_anio, d.observaciones,
           cs.codigo_sicm AS centro_codigo, cs.nombre AS centro_nombre,
           p.cedula AS paciente_cedula, p.nombre_completo AS paciente_nombre, td.codigo AS tipo_doc_codigo,
           m.nombre_generico AS medicamento_nombre, m.concentracion AS medicamento_concentracion,
           ff.nombre AS forma_farmaceutica,
           GROUP_CONCAT(DISTINCT l.numero_lote SEPARATOR ', ') AS numero_lote,
           MIN(l.fecha_vencimiento) AS lote_vencimiento,
           COALESCE(SUM(dd.cantidad_entregada), 0) AS cantidad_entregada,
           u.nombre AS operador_nombre,
           (SELECT COUNT(*) FROM movimientos_inventario mi WHERE mi.despacho_id = d.id AND mi.tipo_movimiento = 'REVERSO_CONTABLE') AS tiene_reverso
    FROM despachos d
    JOIN centros_salud cs ON d.centro_salud_id = cs.id
    JOIN tratamientos_autorizados t ON d.tratamiento_id = t.id
    JOIN pacientes p ON t.paciente_id = p.id
    LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
    JOIN medicamentos m ON t.medicamento_id = m.id
    LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
    LEFT JOIN despacho_detalles dd ON dd.despacho_id = d.id
    LEFT JOIN lotes_inventario l ON dd.lote_id = l.id
    JOIN usuarios u ON d.usuario_id = u.id
    WHERE d.centro_salud_id = :cid
    GROUP BY d.id, d.fecha_hora, d.periodo_mes_anio, d.observaciones, cs.codigo_sicm, cs.nombre, p.cedula, p.nombre_completo, td.codigo, m.nombre_generico, m.concentracion, ff.nombre, u.nombre
    ORDER BY d.id DESC
    LIMIT :lim OFFSET :off
");
$stmtHist->bindValue(':cid', $centroOperativoId, PDO::PARAM_INT);
$stmtHist->bindValue(':lim', $limiteHist, PDO::PARAM_INT);
$stmtHist->bindValue(':off', $offsetHist, PDO::PARAM_INT);
$stmtHist->execute();
$ultimosDespachos = $stmtHist->fetchAll(PDO::FETCH_ASSOC);

$puedeDispensar = tienePermiso('DESP_PROCESAR');
$puedeAjustar = tienePermiso('INV_AJUSTAR') || esRol('rol_admin');
?>

<!-- CONTENEDOR PRINCIPAL BLANCO SOBRIO DE DISPENSACIÓN -->
<div class="card bg-white border rounded shadow-xs mb-4">
    <!-- CABECERA SUPERIOR CON PESTAÑAS Y CONTROL DE JURISDICCIÓN INTEGRADO -->
    <div class="px-3 pt-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2 bg-white">
        <ul class="card-sicm-tabs-nav">
            <li>
                <a href="index.php?tab=despachos&subtab=taquilla<?= $paramCentroUrl ?><?= ($busquedaPaciente !== '') ? '&q_paciente=' . urlencode($busquedaPaciente) : '' ?>"
                    class="card-sicm-tab-link <?= $subtabActiva === 'taquilla' ? 'active' : '' ?>">
                    Taquilla de Atención
                </a>
            </li>
            <li>
                <a href="index.php?tab=despachos&subtab=historial<?= $paramCentroUrl ?>"
                    class="card-sicm-tab-link <?= $subtabActiva === 'historial' ? 'active' : '' ?>">
                    Historial de Entregas
                    <span class="card-sicm-tab-badge">
                        <?= number_format($totalDespachosHistorial) ?>
                    </span>
                </a>
            </li>
        </ul>

        <div class="pb-2 d-flex align-items-center gap-2 flex-wrap">
            <?php if ($puedeVerTodaLaRed): ?>
                <form method="GET" action="index.php" class="d-flex flex-wrap align-items-center gap-2 m-0">
                    <input type="hidden" name="tab" value="despachos">
                    <input type="hidden" name="subtab" value="<?= htmlspecialchars($subtabActiva) ?>">
                    <?php if ($busquedaPaciente !== ''): ?><input type="hidden" name="q_paciente" value="<?= htmlspecialchars($busquedaPaciente) ?>"><?php endif; ?>
                    <div class="d-inline-flex align-items-center gap-1 flex-shrink-0 filter-sede-control">
                        <label class="form-label small text-secondary fw-semibold mb-0 text-nowrap me-1" style="font-size: 0.78rem;">Cambiar Centro:</label>
                        <select name="centro_id" class="form-select form-select-sm text-truncate select-searchable" data-searchable="true" style="font-size: 0.8rem;" onchange="this.form.submit()">
                            <?php foreach ($catalogoCentros as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= ((int) $c['id'] === $centroOperativoId) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['nombre']) ?> (<?= htmlspecialchars($c['codigo_sicm']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            <?php else: ?>
                <span class="badge bg-light text-secondary border font-monospace" title="Jurisdicción asistencial asignada">
                    <i class="bi bi-hospital me-1"></i> Jurisdicción Asignada: <?= htmlspecialchars($centroOperativo['nombre'] ?? 'Ambulatorio') ?>
                </span>
            <?php endif; ?>
            <?php if (!$puedeDispensar): ?>
                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle font-monospace" title="Perfil sin permiso de entrega de fármacos">
                    <i class="bi bi-eye me-1"></i> Modo Fiscalización / Solo Lectura
                </span>
            <?php endif; ?>
        </div>
    </div>

    <!-- CUERPO SEGÚN SUBPESTAÑA ACTIVA -->
    <div class="card-body p-3">
        <?php if ($subtabActiva === 'taquilla'): ?>
            <!-- SUBPESTAÑA 1: TAQUILLA DE ATENCIÓN AL PACIENTE -->

            <!-- BUSCADOR LIMPIO Y AMPLIO POR CÉDULA -->
            <div class="card bg-light border rounded shadow-xs mb-3">
                <div class="card-body p-3">
                    <form method="GET" action="index.php" class="row g-2 align-items-center">
                        <input type="hidden" name="tab" value="despachos">
                        <input type="hidden" name="subtab" value="taquilla">
                        <?php if ($puedeVerTodaLaRed): ?>
                            <input type="hidden" name="centro_id" value="<?= (int) $centroOperativoId ?>">
                        <?php endif; ?>

                        <div class="col-md-9 col-lg-10">
                            <div class="input-group">
                                <span class="input-group-text bg-white text-secondary border">
                                    <i class="bi bi-person-vcard"></i>
                                </span>
                                <input type="text" name="q_paciente" class="form-control"
                                    placeholder="Ingrese número de cédula de identidad o nombre del paciente..."
                                    value="<?= htmlspecialchars($busquedaPaciente) ?>" autocomplete="off" autofocus required>
                                <?php if ($busquedaPaciente !== ''): ?>
                                    <a href="index.php?tab=despachos&subtab=taquilla<?= $paramCentroUrl ?>" class="btn btn-outline-secondary" title="Limpiar consulta">
                                        <i class="bi bi-x-lg"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-3 col-lg-2 d-grid">
                            <button type="submit" class="btn btn-primary-institucional w-100 justify-content-center">
                                <i class="bi bi-search"></i> Buscar Ficha
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- RESULTADOS DE MÚLTIPLES COINCIDENCIAS -->
            <?php if ($busquedaPaciente !== '' && count($pacientesCoincidentes) > 1 && !$pacienteEncontrado): ?>
                <div class="card bg-white border rounded shadow-xs mb-3">
                    <div class="card-header bg-light py-2 px-3 small fw-semibold text-secondary">
                        <i class="bi bi-people me-1"></i> Se encontraron <?= count($pacientesCoincidentes) ?> pacientes coincidentes. Seleccione uno:
                    </div>
                    <div class="list-group list-group-flush">
                        <?php foreach ($pacientesCoincidentes as $pMatch): ?>
                            <a href="index.php?tab=despachos&subtab=taquilla<?= $paramCentroUrl ?>&q_paciente=<?= urlencode($busquedaPaciente) ?>&paciente_id=<?= (int) $pMatch['id'] ?>"
                                class="list-group-item list-group-item-action d-flex align-items-center justify-content-between p-2.5 small">
                                <div>
                                    <span class="badge bg-light text-dark border font-monospace me-2">
                                        <?= htmlspecialchars($pMatch['tipo_doc_codigo'] ?? 'V') ?>-<?= htmlspecialchars($pMatch['cedula']) ?>
                                    </span>
                                    <span class="fw-bold text-dark"><?= htmlspecialchars($pMatch['nombre_completo']) ?></span>
                                    <?php if (!empty($pMatch['edad'])): ?>
                                        <span class="text-muted ms-1">(<?= (int) $pMatch['edad'] ?> años)</span>
                                    <?php endif; ?>
                                </div>
                                <span class="btn btn-outline-primary btn-sm py-0 px-2 fw-semibold" style="font-size: 0.72rem;">
                                    Atender <i class="bi bi-chevron-right ms-1"></i>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php elseif ($busquedaPaciente !== '' && empty($pacientesCoincidentes)): ?>
                <div class="alert alert-info border d-flex align-items-center gap-2 mb-3 py-2.5 px-3 small">
                    <i class="bi bi-info-circle-fill text-info fs-5 flex-shrink-0"></i>
                    <div>
                        No se localizó ningún paciente con el documento o nombre «<strong><?= htmlspecialchars($busquedaPaciente) ?></strong>».
                    </div>
                </div>
            <?php else: ?>
                <div class="text-center py-5 px-3 text-muted border rounded bg-light-subtle">
                    <i class="bi bi-person-vcard fs-2 d-block mb-2 text-secondary"></i>
                    <div class="fw-semibold text-dark small mb-1">Taquilla de Atención</div>
                    <div class="small">Ingrese la cédula o el nombre del paciente para consultar sus récipes disponibles y registrar una entrega.</div>
                </div>
            <?php endif; ?>

            <!-- FICHA TÉCNICA DEL PACIENTE Y DOTACIÓN ASISTENCIAL -->
            <?php if ($pacienteEncontrado): ?>
                <!-- FICHA TÉCNICA -->
                <div class="card bg-white border rounded shadow-xs mb-3">
                    <div class="card-header bg-light py-2 px-3 border-bottom d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-person-fill text-primary"></i>
                            <span class="fw-bold text-dark">Ficha Técnica del Beneficiario</span>
                            <span class="badge bg-primary font-monospace">
                                <?= htmlspecialchars($pacienteEncontrado['tipo_doc_codigo'] ?? 'V') ?>-<?= htmlspecialchars($pacienteEncontrado['cedula']) ?>
                            </span>
                        </div>
                        <a href="index.php?tab=pacientes&q_paciente=<?= urlencode($pacienteEncontrado['cedula']) ?>"
                            class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.72rem;" target="_blank" rel="noopener noreferrer">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Ver Padrón
                        </a>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-2 small align-items-start">
                            <div class="col-12 col-md-4">
                                <span class="text-muted fw-semibold d-block">Nombre Completo:</span>
                                <span class="fs-6 fw-bold text-dark d-block"><?= htmlspecialchars($pacienteEncontrado['nombre_completo']) ?></span>
                                <div class="text-muted" style="font-size: 0.72rem;">
                                    <?php if (!empty($pacienteEncontrado['fecha_nacimiento'])): ?>
                                        <?= date('d/m/Y', strtotime($pacienteEncontrado['fecha_nacimiento'])) ?> (<?= (int) $pacienteEncontrado['edad'] ?> años)
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="col-12 col-md-4">
                                <span class="text-muted fw-semibold d-block">Dirección de Residencia:</span>
                                <span class="text-dark d-block"><?= htmlspecialchars($pacienteEncontrado['direccion_residencia'] ?: 'Sin dirección registrada') ?></span>
                            </div>
                            <div class="col-12 col-md-4">
                                <span class="text-muted fw-semibold d-block mb-1">Vías de Contacto:</span>
                                <?php if (empty($contactosPaciente)): ?>
                                    <span class="text-muted">Sin contactos registrados</span>
                                <?php else: ?>
                                    <div class="d-flex flex-column gap-1">
                                        <?php foreach ($contactosPaciente as $c): ?>
                                            <div>
                                                <span class="font-monospace fw-semibold text-dark"><?= htmlspecialchars($c['valor']) ?></span> <span class="text-muted font-sans-serif">· <?= htmlspecialchars(str_replace('Teléfono ', '', $c['tipo_contacto_nombre'] ?? 'Personal')) ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- LISTA DE TRATAMIENTOS AUTORIZADOS -->
                <?php
                $disponiblesParaDespacho = 0;
                foreach ($recipesPaciente as $rCheck) {
                    $rFrio = ((int) $rCheck['requiere_cadena_frio'] === 1) && !$centroTieneCadenaFrio;
                    if (empty($rCheck['ya_retiro']) && empty($rCheck['esta_vencido']) && ($rCheck['stock_total_centro'] > 0) && !$rFrio) {
                        $disponiblesParaDespacho++;
                    }
                }
                ?>
                <div class="card bg-white border rounded shadow-xs mb-3">
                    <div class="card-header bg-white border-bottom py-2.5 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-capsule-pill text-primary"></i>
                            <h6 class="fw-bold m-0 text-dark">Tratamientos Autorizados para Dispensación</h6>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <?php if ($disponiblesParaDespacho > 0 && $puedeDispensar): ?>
                                <button type="button" class="btn btn-success btn-sm fw-semibold" id="btn-despachar-multiple"
                                    data-paciente='<?= htmlspecialchars(json_encode($pacienteEncontrado, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>'>
                                    <i class="bi bi-box-arrow-right me-1"></i> Despachar Seleccionados (<span id="count-despachar-multiple"><?= $disponiblesParaDespacho ?></span>)
                                </button>
                            <?php endif; ?>
                            <span class="badge bg-light text-secondary border font-monospace">
                                Periodo: <?= htmlspecialchars($periodoActual) ?>
                            </span>
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <?php if (empty($recipesPaciente)): ?>
                            <div class="alert alert-warning border d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 mb-0 small">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-exclamation-triangle-fill text-warning fs-5 flex-shrink-0"></i>
                                    <div>
                                        El paciente no cuenta con tratamientos o récipes médicos autorizados vigentes para este periodo.
                                    </div>
                                </div>
                                <a href="index.php?tab=recipes&paciente_id=<?= (int) $pacienteEncontrado['id'] ?>" class="btn btn-primary-institucional btn-sm fw-semibold text-nowrap">
                                    <i class="bi bi-plus-lg"></i> Emitir Récipe Médico
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="row g-3">
                                <?php foreach ($recipesPaciente as $rec): ?>
                                    <?php
                                    $yaRetiro = $rec['ya_retiro'];
                                    $estaVencido = !empty($rec['esta_vencido']);
                                    $hayStock = ($rec['stock_total_centro'] > 0);
                                    $reqFrio = ((int) $rec['requiere_cadena_frio'] === 1);
                                    $frioBloquea = ($reqFrio && !$centroTieneCadenaFrio);
                                    $loteFefo = $rec['lote_prioritario'];
                                    $loteVencePronto = ($loteFefo && (int) $loteFefo['dias_para_vencer'] <= $diasAlertaFefo);
                                    ?>
                                    <div class="col-12">
                                        <div class="card border rounded <?= $yaRetiro ? 'border-warning-subtle bg-light' : ($estaVencido ? 'border-danger-subtle bg-light' : ($hayStock && !$frioBloquea ? 'border-success-subtle bg-white' : 'border-secondary-subtle bg-light')) ?> shadow-xs">
                                            <div class="card-body p-3">
                                                <div class="row align-items-center g-3">
                                                    <!-- Columna 1: Información Farmacológica -->
                                                    <div class="col-lg-5 col-md-6">
                                                        <div class="d-flex align-items-start gap-2">
                                                            <?php if (!$yaRetiro && !$estaVencido && $hayStock && !$frioBloquea && $puedeDispensar): ?>
                                                                <div class="form-check mt-2">
                                                                    <input class="form-check-input chk-despacho-item" type="checkbox" checked
                                                                        value="<?= (int) $rec['id'] ?>"
                                                                        aria-label="Seleccionar <?= htmlspecialchars($rec['medicamento_nombre']) ?>"
                                                                        data-recipe='<?= htmlspecialchars(json_encode($rec, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>'>
                                                                </div>
                                                            <?php endif; ?>
                                                            <div class="p-2 rounded <?= $yaRetiro ? 'bg-warning-subtle text-warning-emphasis' : ($hayStock && !$frioBloquea ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary') ?> mt-1">
                                                                <i class="bi bi-capsule fs-4"></i>
                                                            </div>
                                                            <div>
                                                                <span class="fw-bold text-dark fs-6 d-block">
                                                                    <?= htmlspecialchars($rec['medicamento_nombre']) ?> <?= htmlspecialchars($rec['medicamento_concentracion']) ?>
                                                                    <?php if (!empty($rec['codigo_recipe'])): ?>
                                                                        <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle font-monospace ms-1" style="font-size: 0.65rem;">
                                                                            <?= htmlspecialchars($rec['codigo_recipe']) ?>
                                                                        </span>
                                                                    <?php endif; ?>
                                                                </span>
                                                                <span class="text-muted small">
                                                                    <?= htmlspecialchars($rec['forma_farmaceutica']) ?> —
                                                                    <strong class="text-primary font-monospace"><?= (int) $rec['dosis_mensual'] ?> unid./mes</strong>
                                                                </span>
                                                                <div class="mt-1 small">
                                                                    <span class="badge bg-light text-dark border">CIE-10: <?= htmlspecialchars($rec['patologia_cie10']) ?></span>
                                                                    <span class="text-muted ms-1"><?= htmlspecialchars($rec['patologia_nombre']) ?></span>
                                                                </div>
                                                                <div class="text-muted mt-0.5" style="font-size: 0.70rem;">
                                                                    <i class="bi bi-person-check me-1"></i> Prescriptor: <?= htmlspecialchars(str_replace('Matrícula MPPS:', 'Matrícula:', $rec['medico_prescriptor'] ?? 'MPPS')) ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Columna 2: Estado de Disponibilidad FEFO y Bloqueo Mensual -->
                                                    <div class="col-lg-4 col-md-6">
                                                        <?php if ($yaRetiro): ?>
                                                            <!-- BADGE ÁMBAR ENTREGADO ESTE MES -->
                                                            <div class="mb-1">
                                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fs-6">
                                                                    <i class="bi bi-check-circle-fill me-1"></i> Entregado este mes (<?= htmlspecialchars($rec['comprobante_previo']) ?>)
                                                                </span>
                                                            </div>
                                                            <div class="text-muted small" style="font-size: 0.74rem;">
                                                                Entregado el <?= date('d/m/Y H:i', strtotime($rec['despacho_previo']['fecha_hora'])) ?> en <?= htmlspecialchars($rec['despacho_previo']['centro_nombre']) ?>.
                                                            </div>
                                                            <div class="text-dark fw-semibold small mt-1" style="font-size: 0.74rem;">
                                                                <i class="bi bi-calendar-event me-1 text-primary"></i> Próximo retiro disponible: <span class="font-monospace text-primary"><?= $proximoRetiroFecha ?></span>
                                                            </div>
                                                        <?php elseif ($estaVencido): ?>
                                                            <div class="alert alert-danger border py-1.5 px-2 mb-0 small" style="font-size: 0.74rem;">
                                                                <div class="fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill"></i> Récipe Vencido</div>
                                                                Caducó el <?= date('d/m/Y', strtotime($rec['fecha_vencimiento_recipe'])) ?>. Requiere renovación médica.
                                                            </div>
                                                        <?php elseif ($frioBloquea): ?>
                                                            <div class="alert alert-danger border py-1.5 px-2 mb-0 small" style="font-size: 0.74rem;">
                                                                <i class="bi bi-exclamation-triangle me-1"></i> Ambulatorio sin refrigeración operativa para este fármaco.
                                                            </div>
                                                        <?php elseif ($hayStock): ?>
                                                            <!-- BADGE VERDE DISPONIBLE -->
                                                            <div class="mb-1">
                                                                <span class="badge bg-success-subtle text-success border border-success-subtle fs-6">
                                                                    <i class="bi bi-check-lg me-1"></i> Disponible para retiro este mes
                                                                </span>
                                                            </div>
                                                            <div class="small text-muted" style="font-size: 0.74rem;">
                                                                <div>
                                                                    Asignación FEFO automática:
                                                                    <code class="text-dark fw-bold"><?= htmlspecialchars($loteFefo['numero_lote']) ?></code>
                                                                    (Vence: <?= date('d/m/Y', strtotime($loteFefo['fecha_vencimiento'])) ?>)
                                                                </div>
                                                                <div>Stock en sede: <strong class="text-success font-monospace"><?= (int) $rec['stock_total_centro'] ?> unid.</strong></div>
                                                            </div>
                                                            <?php if ($loteVencePronto): ?>
                                                                <div class="alert alert-warning py-1 px-2 mt-1 mb-0 small border-warning-subtle" style="font-size: 0.70rem;">
                                                                    <i class="bi bi-hourglass-split me-1 text-warning-emphasis"></i> Alerta FEFO: El lote asignado caduca en <?= (int) $loteFefo['dias_para_vencer'] ?> días.
                                                                </div>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <div class="badge bg-secondary-subtle text-secondary border border-secondary-subtle p-2 text-start d-block">
                                                                <i class="bi bi-slash-circle me-1"></i> Sin stock disponible en este ambulatorio.
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>

                                                    <!-- Columna 3: Botón de Acción -->
                                                    <div class="col-lg-3 col-md-12 text-lg-end text-start">
                                                        <?php if ($yaRetiro): ?>
                                                            <button type="button" class="btn btn-outline-secondary btn-sm px-3 w-100 w-lg-auto" disabled>
                                                                <i class="bi bi-lock me-1"></i> Ya Entregado
                                                            </button>
                                                        <?php elseif ($estaVencido): ?>
                                                            <button type="button" class="btn btn-outline-danger btn-sm px-3 w-100 w-lg-auto" disabled>
                                                                <i class="bi bi-exclamation-triangle me-1"></i> Récipe Vencido
                                                            </button>
                                                        <?php elseif ($frioBloquea): ?>
                                                            <button type="button" class="btn btn-outline-danger btn-sm px-3 w-100 w-lg-auto" disabled>
                                                                <i class="bi bi-exclamation-triangle me-1"></i> Requiere Frío
                                                            </button>
                                                        <?php elseif ($hayStock && $puedeDispensar): ?>
                                                            <button type="button" class="btn btn-success btn-sm fw-semibold px-3 w-100 w-lg-auto btn-abrir-entrega"
                                                                data-recipe='<?= htmlspecialchars(json_encode($rec, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>'
                                                                data-paciente='<?= htmlspecialchars(json_encode($pacienteEncontrado, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>'>
                                                                <i class="bi bi-box-arrow-right me-1"></i> Despachar Dotación
                                                            </button>
                                                        <?php elseif ($hayStock && !$puedeDispensar): ?>
                                                            <button type="button" class="btn btn-outline-secondary btn-sm px-3 w-100 w-lg-auto" disabled title="Modo consulta / fiscalización">
                                                                <i class="bi bi-eye me-1"></i> Solo Lectura
                                                            </button>
                                                        <?php else: ?>
                                                            <button type="button" class="btn btn-outline-secondary btn-sm px-3 w-100 w-lg-auto" disabled>
                                                                <i class="bi bi-slash-circle me-1"></i> Sin Stock
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="text-center py-5 px-3 text-muted border rounded bg-light-subtle">
                    <i class="bi bi-person-vcard fs-2 d-block mb-2 text-secondary"></i>
                    <div class="fw-semibold text-dark small mb-1">Taquilla de Atención</div>
                    <div class="small">Ingrese la cédula o el nombre del paciente para consultar sus récipes disponibles y registrar una entrega.</div>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <!-- SUBPESTAÑA 2: HISTORIAL DE ENTREGAS REALIZADAS -->
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100 sicm-table" style="font-size: 0.82rem;">
                    <thead class="table-light text-uppercase border-bottom" style="font-size: 11px; color: #64748B; letter-spacing: 0.04em;">
                        <tr>
                            <th class="ps-3 py-2">Comprobante</th>
                            <th class="py-2">Fecha y Hora</th>
                            <th class="py-2">Paciente Beneficiario</th>
                            <th class="py-2">Receptor</th>
                            <th class="py-2">Fármaco y Dosis</th>
                            <th class="py-2">Lote y Caducidad</th>
                            <th class="py-2">Operador</th>
                            <th class="py-2 text-center">Estado</th>
                            <th class="pe-3 py-2 text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <?php if (empty($ultimosDespachos)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">
                                    <i class="bi bi-inbox fs-3 d-block text-secondary opacity-50 mb-1"></i>
                                    No se registran despachos asistenciales recientes en este ambulatorio.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($ultimosDespachos as $d): ?>
                                <?php
                                $comprobanteCorrelativo = sprintf('DSP-%s-%05d', str_replace('-', '', $d['periodo_mes_anio']), (int) $d['id']);
                                $tieneReverso = ((int) $d['tiene_reverso'] > 0);

                                $receptorTexto = 'Titular del récipe';
                                if (!empty($d['observaciones']) && preg_match('/\[Receptor:\s*([^\]]+)\]/', $d['observaciones'], $matchRec)) {
                                    $receptorTexto = $matchRec[1];
                                }
                                ?>
                                <tr>
                                    <td class="ps-3 py-2">
                                        <span class="badge bg-light text-primary border font-monospace fw-bold fs-6">
                                            <?= htmlspecialchars($comprobanteCorrelativo) ?>
                                        </span>
                                    </td>
                                    <td class="py-2">
                                        <div class="font-monospace fw-semibold text-dark"><?= date('d/m/Y', strtotime($d['fecha_hora'])) ?></div>
                                        <div class="text-muted" style="font-size: 0.70rem;"><?= date('H:i:s', strtotime($d['fecha_hora'])) ?></div>
                                    </td>
                                    <td class="py-2">
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($d['paciente_nombre']) ?></div>
                                        <div class="font-monospace text-muted" style="font-size: 0.70rem;">
                                            <?= htmlspecialchars($d['tipo_doc_codigo'] ?? 'V') ?>-<?= htmlspecialchars($d['paciente_cedula']) ?>
                                        </div>
                                    </td>
                                    <td class="py-2">
                                        <span class="badge bg-light text-secondary border" style="font-size: 0.72rem;">
                                            <?= htmlspecialchars($receptorTexto) ?>
                                        </span>
                                    </td>
                                    <td class="py-2">
                                        <div class="fw-semibold text-primary"><?= htmlspecialchars($d['medicamento_nombre']) ?></div>
                                        <div class="text-muted" style="font-size: 0.70rem;">
                                            <?= htmlspecialchars($d['medicamento_concentracion']) ?> —
                                            <strong class="font-monospace text-dark"><?= (int) $d['cantidad_entregada'] ?> unid.</strong>
                                        </div>
                                    </td>
                                    <td class="py-2">
                                        <span class="badge bg-light text-dark border font-monospace">
                                            <?= htmlspecialchars($d['numero_lote'] ?? 'S/L') ?>
                                        </span>
                                        <?php if (!empty($d['lote_vencimiento'])): ?>
                                            <div class="text-muted font-monospace" style="font-size: 0.68rem;">
                                                Vence: <?= date('d/m/Y', strtotime($d['lote_vencimiento'])) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2">
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($d['operador_nombre']) ?></div>
                                    </td>
                                    <td class="py-2 text-center">
                                        <?php if ($tieneReverso): ?>
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle font-monospace">
                                                Revertido
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace">
                                                Entregado Conforme
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pe-3 py-2 text-end">
                                        <div class="d-inline-flex gap-1">
                                            <button type="button" class="btn btn-outline-secondary btn-sm py-1 px-2 btn-ver-comprobante"
                                                style="font-size: 0.72rem;"
                                                data-despacho='<?= htmlspecialchars(json_encode([
                                                    'comprobante' => $comprobanteCorrelativo,
                                                    'fecha_hora' => date('d/m/Y H:i:s', strtotime($d['fecha_hora'])),
                                                    'periodo' => $d['periodo_mes_anio'],
                                                    'paciente' => $d['paciente_nombre'],
                                                    'cedula' => ($d['tipo_doc_codigo'] ?? 'V') . '-' . $d['paciente_cedula'],
                                                    'receptor' => $receptorTexto,
                                                    'medicamento' => $d['medicamento_nombre'] . ' ' . $d['medicamento_concentracion'],
                                                    'forma' => $d['forma_farmaceutica'] ?? '',
                                                    'lote' => $d['numero_lote'] ?? 'S/L',
                                                    'lote_vencimiento' => !empty($d['lote_vencimiento']) ? date('d/m/Y', strtotime($d['lote_vencimiento'])) : 'N/A',
                                                    'cantidad' => (int) $d['cantidad_entregada'],
                                                    'operador' => $d['operador_nombre'],
                                                    'centro' => $d['centro_nombre'],
                                                    'estado' => $tieneReverso ? 'Revertido por Ajuste Contable' : 'Entregado Conforme',
                                                    'observaciones' => $d['observaciones'] ?? ''
                                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>'>
                                                <i class="bi bi-file-earmark-text me-1"></i> Comprobante
                                            </button>
                                            <?php if ($puedeAjustar && !$tieneReverso): ?>
                                                <button type="button" class="btn btn-outline-danger btn-sm py-1 px-2 btn-abrir-reverso"
                                                    style="font-size: 0.72rem;"
                                                    data-despacho-id="<?= (int) $d['id'] ?>"
                                                    data-comprobante="<?= htmlspecialchars($comprobanteCorrelativo) ?>"
                                                    data-paciente="<?= htmlspecialchars($d['paciente_nombre']) ?>"
                                                    title="Efectuar reverso contable por error operativo">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reverso Contable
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
            <?= renderPaginacionSICM(
                $paginaHist,
                $totalPaginasHist,
                $totalDespachosHistorial,
                'p_hist',
                [
                    'tab'       => 'despachos',
                    'subtab'    => 'historial',
                    'centro_id' => $puedeVerTodaLaRed ? $centroOperativoId : null,
                ],
                'despachos'
            ) ?>
        <?php endif; ?>
    </div>
</div>

<!-- MODAL DE CONFIRMACIÓN DE ENTREGA ASISTENCIAL (CON ASIGNACIÓN AUTOMÁTICA FEFO Y RECEPTOR) -->
<div class="modal fade" id="modalConfirmarEntrega" tabindex="-1" aria-labelledby="modalConfirmarEntregaLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST" id="form-confirmar-entrega" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="procesar_despacho_multiple">
                <input type="hidden" name="centro_salud_id" value="<?= (int) $centroOperativoId ?>">
                <input type="hidden" name="q_paciente_retorno" value="<?= htmlspecialchars($busquedaPaciente) ?>">
                <input type="hidden" name="periodo_mes_anio" value="<?= htmlspecialchars($periodoActual) ?>">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-box-arrow-right text-success fs-5"></i>
                        <h6 class="modal-title fw-bold text-dark m-0" id="modalConfirmarEntregaLabel">
                            Taquilla Asistencial — Confirmación de Entrega Mensual
                        </h6>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body p-3">
                    <!-- Resumen del Paciente -->
                    <div class="card bg-light border mb-3">
                        <div class="card-body py-2 px-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                                <div>
                                    <span class="text-muted fw-semibold">Paciente Titular:</span>
                                    <span id="ent-txt-paciente" class="fw-bold text-dark ms-1"></span>
                                </div>
                                <div class="font-monospace text-dark fw-semibold" id="ent-txt-cedula"></div>
                            </div>
                        </div>
                    </div>

                    <div id="ent-form-error" class="alert alert-danger py-1.5 px-2 small d-none mb-2"></div>

                    <!-- Tabla de Medicamentos Seleccionados -->
                    <div class="table-responsive border rounded mb-3">
                        <table class="table table-sm align-middle mb-0" style="font-size: 0.80rem;">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width: 170px;">Medicamento Prescrito</th>
                                    <th style="width: 44%; min-width: 220px;">Lote Farmacéutico FEFO *</th>
                                    <th style="width: 110px; min-width: 95px;">Cantidad *</th>
                                </tr>
                            </thead>
                            <tbody id="ent-items-body">
                                <!-- Se llena dinámicamente con JS -->
                            </tbody>
                        </table>
                    </div>

                    <!-- Selector de Receptor -->
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-secondary mb-1">Receptor de la Dotación *</label>
                            <div class="d-flex flex-wrap align-items-center gap-3 p-2 bg-light border rounded">
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="radio" name="tipo_receptor" id="rec_titular" value="TITULAR" checked>
                                    <label class="form-check-label small fw-semibold text-dark" for="rec_titular">
                                        Titular del récipe médico
                                    </label>
                                </div>
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="radio" name="tipo_receptor" id="rec_autorizado" value="AUTORIZADO">
                                    <label class="form-check-label small fw-semibold text-dark" for="rec_autorizado">
                                        Familiar o persona autorizada
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Campos dinámicos para receptor autorizado -->
                        <div class="col-12" id="col-campos-autorizado" style="display: none;">
                            <div class="card border-warning-subtle bg-light p-2.5">
                                <div class="row g-2">
                                    <div class="col-sm-5">
                                        <label class="form-label small fw-semibold text-secondary mb-1">Cédula del Receptor *</label>
                                        <input type="text" name="receptor_cedula" id="ent_receptor_cedula" class="form-control form-control-sm font-monospace"
                                            placeholder="Ej: V-18234567" maxlength="15">
                                    </div>
                                    <div class="col-sm-7">
                                        <label class="form-label small fw-semibold text-secondary mb-1">Nombre Completo del Receptor *</label>
                                        <input type="text" name="receptor_nombre" id="ent_receptor_nombre" class="form-control form-control-sm"
                                            placeholder="Nombre y apellido de quien retira" maxlength="120">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold text-secondary mb-1">Observaciones Asistenciales</label>
                            <input type="text" name="observaciones" class="form-control form-control-sm"
                                placeholder="Ej: Entrega conforme con récipe original." maxlength="200">
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-success btn-sm fw-semibold px-4" id="btn-confirmar-entrega">
                        <i class="bi bi-check-circle-fill me-1"></i> Confirmar Entrega Asistencial
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$ultimoComprobanteDespacho = $_SESSION['ultimo_comprobante_despacho'] ?? null;
if ($ultimoComprobanteDespacho !== null) {
    unset($_SESSION['ultimo_comprobante_despacho']);
}
?>
<?php if (!empty($ultimoComprobanteDespacho)): ?>
<style>
@media print {
    body * { visibility: hidden !important; }
    #modalComprobanteActa,
    #modalComprobanteActa * { visibility: visible !important; }
    #modalComprobanteActa {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
    }
    #modalComprobanteActa .modal-dialog {
        max-width: 100% !important;
        margin: 0 !important;
    }
    #modalComprobanteActa .modal-content {
        border: none !important;
        box-shadow: none !important;
    }
    #modalComprobanteActa .no-print { display: none !important; }
}
</style>
<div class="modal fade" id="modalComprobanteActa" tabindex="-1" aria-labelledby="modalComprobanteActaLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-2 px-3 border-bottom no-print">
                <h6 class="modal-title fw-bold text-dark m-0" id="modalComprobanteActaLabel">
                    <i class="bi bi-receipt text-success me-1"></i> Comprobante de Entrega Asistencial
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4" id="acta-comprobante-imprimible">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 border-bottom pb-2 mb-3">
                    <div>
                        <h6 class="fw-bold text-dark mb-0">Acta de Entrega de Medicamentos</h6>
                        <div class="small text-muted"><?= htmlspecialchars($ultimoComprobanteDespacho['centro_nombre']) ?></div>
                    </div>
                    <div class="text-end">
                        <div class="font-monospace fw-bold text-primary"><?= htmlspecialchars($ultimoComprobanteDespacho['codigo_acta']) ?></div>
                        <div class="small text-muted font-monospace"><?= htmlspecialchars($ultimoComprobanteDespacho['fecha_hora']) ?></div>
                    </div>
                </div>
                <div class="row g-2 small mb-3">
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Paciente Titular:</span>
                        <strong class="text-dark"><?= htmlspecialchars($ultimoComprobanteDespacho['paciente_nombre']) ?></strong>
                        <span class="font-monospace text-muted ms-1">(<?= htmlspecialchars($ultimoComprobanteDespacho['paciente_cedula']) ?>)</span>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Receptor de la Dotación:</span>
                        <?php if (($ultimoComprobanteDespacho['tipo_receptor'] ?? 'TITULAR') === 'AUTORIZADO'): ?>
                            <strong class="text-dark"><?= htmlspecialchars($ultimoComprobanteDespacho['receptor_nombre'] ?? '') ?></strong>
                            <span class="font-monospace text-muted ms-1">(<?= htmlspecialchars($ultimoComprobanteDespacho['receptor_cedula'] ?? '') ?>)</span>
                        <?php else: ?>
                            <strong class="text-dark">Titular del récipe</strong>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="table-responsive border rounded mb-3">
                    <table class="table table-sm mb-0" style="font-size: 0.82rem;">
                        <thead class="table-light">
                            <tr>
                                <th>Comprobante</th>
                                <th>Medicamento</th>
                                <th>Lote FEFO</th>
                                <th>Vencimiento</th>
                                <th class="text-end">Cantidad</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ultimoComprobanteDespacho['items'] as $itComp): ?>
                                <tr>
                                    <td class="font-monospace">#<?= (int) $itComp['despacho_id'] ?></td>
                                    <td class="fw-semibold"><?= htmlspecialchars($itComp['medicamento']) ?></td>
                                    <td class="font-monospace"><?= htmlspecialchars($itComp['lote']) ?></td>
                                    <td class="font-monospace"><?= htmlspecialchars($itComp['vencimiento']) ?></td>
                                    <td class="text-end font-monospace fw-bold"><?= (int) $itComp['cantidad'] ?> unid.</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted pt-2 border-top">
                    <span>Operador: <strong class="text-dark"><?= htmlspecialchars($ultimoComprobanteDespacho['usuario_nombre']) ?></strong></span>
                    <span class="font-monospace">Periodo: <?= htmlspecialchars($ultimoComprobanteDespacho['periodo']) ?></span>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between no-print">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary-institucional btn-sm fw-semibold" onclick="window.print()">
                    <i class="bi bi-printer me-1"></i> Imprimir Comprobante
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- MODAL PERICIAL DE COMPROBANTE DE DESPACHO -->
<div class="modal fade" id="modalComprobante" tabindex="-1" aria-labelledby="modalComprobanteLabel" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-receipt text-dark fs-5"></i>
                    <h6 class="modal-title fw-bold text-dark m-0" id="modalComprobanteLabel">
                        Comprobante de Dispensación Asistencial
                    </h6>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3" id="comprobante-imprimible">
                <div class="text-center border-bottom pb-2 mb-2">
                    <div class="fw-bold text-uppercase" style="font-size: 0.85rem;">Sistema Integrado de Control de Medicamentos</div>
                    <div class="text-muted small" style="font-size: 0.72rem;">Red Municipal de Atención Primaria en Salud</div>
                    <div class="badge bg-primary font-monospace mt-1 fs-6" id="comp-txt-numero"></div>
                </div>

                <table class="table table-sm table-borderless small mb-2" style="font-size: 0.78rem;">
                    <tbody>
                        <tr>
                            <td class="text-muted" style="width: 35%;">Fecha y Hora:</td>
                            <td class="fw-bold text-dark" id="comp-txt-fecha"></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Ambulatorio:</td>
                            <td class="fw-bold text-dark" id="comp-txt-centro"></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Beneficiario:</td>
                            <td class="fw-bold text-dark" id="comp-txt-paciente"></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Documento:</td>
                            <td class="font-monospace text-dark" id="comp-txt-cedula"></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Receptor:</td>
                            <td class="fw-semibold text-dark" id="comp-txt-receptor"></td>
                        </tr>
                        <tr class="border-top">
                            <td class="text-muted pt-2">Fármaco:</td>
                            <td class="fw-bold text-primary pt-2" id="comp-txt-medicamento"></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Lote y Venc.:</td>
                            <td class="font-monospace text-dark" id="comp-txt-lote"></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Cantidad Entregada:</td>
                            <td class="fw-bold text-success fs-6 font-monospace" id="comp-txt-cantidad"></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Operador:</td>
                            <td class="text-dark" id="comp-txt-operador"></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Estado:</td>
                            <td class="text-dark" id="comp-txt-estado"></td>
                        </tr>
                    </tbody>
                </table>
                <div class="p-2 bg-light border rounded small" style="font-size: 0.70rem;">
                    <strong>Observaciones:</strong> <span id="comp-txt-obs"></span>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                    Cerrar
                </button>
                <button type="button" class="btn btn-primary-institucional btn-sm" onclick="window.print()">
                    <i class="bi bi-printer me-1"></i> Imprimir Acta
                </button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL DE REVERSO CONTABLE -->
<?php if ($puedeAjustar): ?>
<div class="modal fade" id="modalReversoContable" tabindex="-1" aria-labelledby="modalReversoContableLabel" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST" id="form-reverso-contable" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="reversar_despacho">
                <input type="hidden" name="despacho_id" id="rev_despacho_id" value="">
                <input type="hidden" name="centro_id_retorno" value="<?= (int) $centroOperativoId ?>">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-arrow-counterclockwise text-danger fs-5"></i>
                        <h6 class="modal-title fw-bold text-dark m-0" id="modalReversoContableLabel">
                            Reverso Contable de Despacho
                        </h6>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body p-3">
                    <div class="alert alert-warning border py-2 px-3 mb-3 small" style="font-size: 0.74rem;">
                        <i class="bi bi-shield-exclamation me-1"></i>
                        <strong>Aviso de Trazabilidad:</strong> Los registros de despachos son inmutables por reglas de auditoría forense. El reverso asentará un contra-movimiento inverso en el Kardex y reincorporará las existencias al lote sin eliminar la historia original.
                    </div>

                    <div class="card bg-light border mb-3">
                        <div class="card-body p-2.5 small">
                            <div><strong class="text-secondary">Comprobante:</strong> <span id="rev-txt-comprobante" class="font-monospace fw-bold text-dark"></span></div>
                            <div><strong class="text-secondary">Paciente:</strong> <span id="rev-txt-paciente" class="text-dark"></span></div>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold text-secondary mb-1">Motivo o Justificación Pericial del Reverso *</label>
                        <textarea name="motivo_reverso" class="form-control form-control-sm" rows="3" required minlength="5" maxlength="255"
                            placeholder="Indique la causa del error operativo o no retiro físico justificado..."></textarea>
                        <div class="form-text" style="font-size: 0.68rem;">
                            Se asentará en el contra-asiento de Kardex y en la bitácora inmutable de auditoría.
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-danger btn-sm px-3 fw-semibold" id="btn-submit-reverso">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Registrar Reverso Contable
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // Modal de Entrega Asistencial (1 o N medicamentos seleccionados)
    const itemsBody = document.getElementById('ent-items-body');
    const entFormError = document.getElementById('ent-form-error');
    const chkItems = document.querySelectorAll('.chk-despacho-item');
    const btnMulti = document.getElementById('btn-despachar-multiple');
    const countMulti = document.getElementById('count-despachar-multiple');
    let currentPacDigits = '';

    const syncMultiCount = () => {
        if (!btnMulti || !countMulti) return;
        const checkedCount = document.querySelectorAll('.chk-despacho-item:checked').length;
        countMulti.textContent = String(checkedCount);
        btnMulti.disabled = checkedCount === 0;
    };

    chkItems.forEach(chk => {
        chk.addEventListener('change', syncMultiCount);
    });
    syncMultiCount();

    const abrirModalEntregaConLista = (recipesList, pac) => {
        if (!itemsBody || !recipesList || recipesList.length === 0) return;

        document.getElementById('ent-txt-paciente').textContent = pac.nombre_completo || '';
        document.getElementById('ent-txt-cedula').textContent = (pac.tipo_doc_codigo || 'V') + '-' + (pac.cedula || '');
        currentPacDigits = String(pac.cedula || '').replace(/\D/g, '');

        if (entFormError) {
            entFormError.classList.add('d-none');
            entFormError.textContent = '';
        }

        itemsBody.innerHTML = '';
        recipesList.forEach((recipe) => {
            const tr = document.createElement('tr');
            const lotes = recipe.lotes_fefo || [];
            const dosis = parseInt(recipe.dosis_mensual, 10) || 1;

            // Preselect earliest-expiring sufficient batch, fallback to first
            let selectedIdx = lotes.findIndex(lt => (parseInt(lt.cantidad_actual, 10) || 0) >= dosis);
            if (selectedIdx < 0) selectedIdx = 0;

            const tdMed = document.createElement('td');
            tdMed.innerHTML = '';
            const hiddenTrat = document.createElement('input');
            hiddenTrat.type = 'hidden';
            hiddenTrat.name = 'tratamiento_id[]';
            hiddenTrat.value = recipe.id;
            tdMed.appendChild(hiddenTrat);

            const medTitle = document.createElement('div');
            medTitle.className = 'fw-semibold text-dark';
            medTitle.textContent = (recipe.medicamento_nombre || '') + ' ' + (recipe.medicamento_concentracion || '');
            tdMed.appendChild(medTitle);

            const medSub = document.createElement('div');
            medSub.className = 'text-muted font-monospace';
            medSub.style.fontSize = '0.72rem';
            medSub.textContent = 'Dosis autorizada: ' + dosis + ' unid./mes';
            tdMed.appendChild(medSub);

            const tdLote = document.createElement('td');
            const selLote = document.createElement('select');
            selLote.name = 'lote_id[]';
            selLote.className = 'form-select form-select-sm';
            selLote.style.minWidth = '200px';
            selLote.required = true;
            lotes.forEach((lt, idx) => {
                const opt = document.createElement('option');
                opt.value = lt.id;
                opt.setAttribute('data-stock', lt.cantidad_actual);
                const tag = (idx === selectedIdx) ? ' [FEFO]' : '';
                opt.textContent = lt.numero_lote + ' | Vence: ' + lt.fecha_vencimiento + ' | Stock: ' + lt.cantidad_actual + tag;
                if (idx === selectedIdx) opt.selected = true;
                selLote.appendChild(opt);
            });
            tdLote.appendChild(selLote);

            const tdCant = document.createElement('td');
            const inputCant = document.createElement('input');
            inputCant.type = 'number';
            inputCant.name = 'cantidad[]';
            inputCant.className = 'form-control form-control-sm font-monospace fw-bold';
            inputCant.style.minWidth = '80px';
            inputCant.required = true;
            inputCant.min = '1';

            const updateMaxForRow = () => {
                const optSel = selLote.options[selLote.selectedIndex];
                const stockSel = optSel ? (parseInt(optSel.getAttribute('data-stock'), 10) || 0) : 0;
                const nuevoMax = Math.max(1, Math.min(stockSel, dosis));
                inputCant.max = String(nuevoMax);
                const valActual = parseInt(inputCant.value, 10);
                if (isNaN(valActual) || valActual < 1) {
                    inputCant.value = String(nuevoMax);
                } else if (valActual > nuevoMax) {
                    inputCant.value = String(nuevoMax);
                }
            };
            selLote.addEventListener('change', updateMaxForRow);
            const initStock = lotes[selectedIdx] ? (parseInt(lotes[selectedIdx].cantidad_actual, 10) || 0) : 0;
            const initMax = Math.max(1, Math.min(initStock, dosis));
            inputCant.max = String(initMax);
            inputCant.value = String(initMax);
            tdCant.appendChild(inputCant);

            tr.appendChild(tdMed);
            tr.appendChild(tdLote);
            tr.appendChild(tdCant);
            itemsBody.appendChild(tr);
        });

        // Reset receptor a titular
        const recTit = document.getElementById('rec_titular');
        const colAut = document.getElementById('col-campos-autorizado');
        const recCed = document.getElementById('ent_receptor_cedula');
        const recNom = document.getElementById('ent_receptor_nombre');
        if (recTit) recTit.checked = true;
        if (colAut) colAut.style.display = 'none';
        if (recCed) { recCed.required = false; recCed.value = ''; }
        if (recNom) { recNom.required = false; recNom.value = ''; }

        const modal = document.getElementById('modalConfirmarEntrega');
        if (modal) {
            bootstrap.Modal.getOrCreateInstance(modal).show();
        }
    };

    if (btnMulti) {
        btnMulti.addEventListener('click', () => {
            try {
                const pac = JSON.parse(btnMulti.getAttribute('data-paciente'));
                const checked = Array.from(document.querySelectorAll('.chk-despacho-item:checked'));
                const recipesList = checked.map(c => JSON.parse(c.getAttribute('data-recipe')));
                abrirModalEntregaConLista(recipesList, pac);
            } catch (e) {
                console.error('Error al inicializar despacho múltiple:', e);
            }
        });
    }

    const botonesEntrega = document.querySelectorAll('.btn-abrir-entrega');
    botonesEntrega.forEach(btn => {
        btn.addEventListener('click', () => {
            try {
                const recipe = JSON.parse(btn.getAttribute('data-recipe'));
                const pac = JSON.parse(btn.getAttribute('data-paciente'));
                abrirModalEntregaConLista([recipe], pac);
            } catch (e) {
                console.error('Error al inicializar modal de entrega:', e);
            }
        });
    });

    <?php if (!empty($ultimoComprobanteDespacho)): ?>
    const modalActaEl = document.getElementById('modalComprobanteActa');
    if (modalActaEl) {
        bootstrap.Modal.getOrCreateInstance(modalActaEl).show();
    }
    <?php endif; ?>

    // Toggle de receptor (Titular vs Familiar/Autorizado)
    const radTitular = document.getElementById('rec_titular');
    const radAutorizado = document.getElementById('rec_autorizado');
    const colAutorizado = document.getElementById('col-campos-autorizado');
    const inpRecCed = document.getElementById('ent_receptor_cedula');
    const inpRecNom = document.getElementById('ent_receptor_nombre');

    if (radTitular && radAutorizado && colAutorizado) {
        radTitular.addEventListener('change', () => {
            if (radTitular.checked) {
                colAutorizado.style.display = 'none';
                if (inpRecCed) inpRecCed.required = false;
                if (inpRecNom) inpRecNom.required = false;
            }
        });
        radAutorizado.addEventListener('change', () => {
            if (radAutorizado.checked) {
                colAutorizado.style.display = 'block';
                if (inpRecCed) {
                    inpRecCed.required = true;
                    inpRecCed.focus();
                }
                if (inpRecNom) inpRecNom.required = true;
            }
        });
    }

    // Modal de Comprobante
    const botonesComp = document.querySelectorAll('.btn-ver-comprobante');
    botonesComp.forEach(btn => {
        btn.addEventListener('click', () => {
            try {
                const d = JSON.parse(btn.getAttribute('data-despacho'));
                document.getElementById('comp-txt-numero').textContent = d.comprobante;
                document.getElementById('comp-txt-fecha').textContent = d.fecha_hora;
                document.getElementById('comp-txt-centro').textContent = d.centro;
                document.getElementById('comp-txt-paciente').textContent = d.paciente;
                document.getElementById('comp-txt-cedula').textContent = d.cedula;
                document.getElementById('comp-txt-receptor').textContent = d.receptor;
                document.getElementById('comp-txt-medicamento').textContent = d.medicamento + ' (' + d.forma + ')';
                document.getElementById('comp-txt-lote').textContent = d.lote + ' (Vence: ' + d.lote_vencimiento + ')';
                document.getElementById('comp-txt-cantidad').textContent = d.cantidad + ' unidades';
                document.getElementById('comp-txt-operador').textContent = d.operador;
                document.getElementById('comp-txt-estado').textContent = d.estado;
                document.getElementById('comp-txt-obs').textContent = d.observaciones || 'Sin observaciones.';

                const modal = document.getElementById('modalComprobante');
                if (modal) {
                    bootstrap.Modal.getOrCreateInstance(modal).show();
                }
            } catch (e) {
                console.error('Error al abrir comprobante:', e);
            }
        });
    });

    // Modal de Reverso Contable
    const botonesRev = document.querySelectorAll('.btn-abrir-reverso');
    botonesRev.forEach(btn => {
        btn.addEventListener('click', () => {
            const dId = btn.getAttribute('data-despacho-id');
            const comp = btn.getAttribute('data-comprobante');
            const pac = btn.getAttribute('data-paciente');

            document.getElementById('rev_despacho_id').value = dId;
            document.getElementById('rev-txt-comprobante').textContent = comp;
            document.getElementById('rev-txt-paciente').textContent = pac;

            const modal = document.getElementById('modalReversoContable');
            if (modal) {
                bootstrap.Modal.getOrCreateInstance(modal).show();
            }
        });
    });

    // Prevención de doble clic en submit de entrega y reverso tras validar novalidate
    const formEntrega = document.getElementById('form-confirmar-entrega');
    if (formEntrega) {
        formEntrega.addEventListener('submit', (e) => {
            if (entFormError) {
                entFormError.classList.add('d-none');
                entFormError.textContent = '';
            }
            if (radAutorizado && radAutorizado.checked && inpRecCed) {
                const recDigits = inpRecCed.value.replace(/\D/g, '');
                if (!recDigits || recDigits.length < 5) {
                    e.preventDefault();
                    if (entFormError) {
                        entFormError.textContent = 'Debe ingresar una cédula válida para la persona autorizada.';
                        entFormError.classList.remove('d-none');
                    }
                    return;
                }
                if (currentPacDigits && recDigits === currentPacDigits) {
                    e.preventDefault();
                    if (entFormError) {
                        entFormError.textContent = 'La cédula del receptor autorizado no puede ser igual a la cédula del paciente titular.';
                        entFormError.classList.remove('d-none');
                    }
                    return;
                }
            }
            setTimeout(() => {
                if (!e.defaultPrevented && (!formEntrega.checkValidity || formEntrega.checkValidity())) {
                    const btn = document.getElementById('btn-confirmar-entrega');
                    if (btn) btn.disabled = true;
                }
            }, 0);
        });
    }
    const formRev = document.getElementById('form-reverso-contable');
    if (formRev) {
        formRev.addEventListener('submit', (e) => {
            setTimeout(() => {
                if (!e.defaultPrevented && (!formRev.checkValidity || formRev.checkValidity())) {
                    const btn = document.getElementById('btn-submit-reverso');
                    if (btn) btn.disabled = true;
                }
            }, 0);
        });
    }
});
</script>
