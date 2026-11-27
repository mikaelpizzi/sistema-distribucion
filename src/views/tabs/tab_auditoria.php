<?php
// src/views/tabs/tab_auditoria.php
// SICM | Módulo Autosuficiente: Consola de Auditoría Forense
declare(strict_types=1);

$moduloNombre = 'Consola de Auditoría Forense';
$seccionNombre = 'Seguridad y Control';

// Determinación de subpestaña activa (eventos | deltas | alertas)
$subtabActiva = in_array($_GET['subtab'] ?? '', ['eventos', 'deltas', 'alertas'], true) ? $_GET['subtab'] : 'eventos';
if (($_GET['tipo_evento'] ?? '') === 'alertas' && $subtabActiva === 'eventos') {
    $subtabActiva = 'alertas';
}

// 1. Métricas Forenses Superiores
$totalLogsCount = 0;
$totalAlertasSeguridad = 0;
$totalDeltasCampos = 0;

try {
    $totalLogsCount = (int) $pdo->query("SELECT COUNT(*) FROM logs_auditoria")->fetchColumn();
} catch (Throwable $e) {
    $totalLogsCount = 0;
}

try {
    $totalAlertasSeguridad = (int) $pdo->query("
        SELECT COUNT(*) FROM logs_auditoria
        WHERE accion IN ('INTENTO_LOGIN_FALLIDO', 'INTENTO_DOBLE_RETIRO', 'VIOLACION_REGLA_TRIGGER', 'ERROR_GENERAL_BD', 'ACCESO_DENEGADO', 'MODIFICACION_DIRECTA_BD')
           OR ip_origen = 'CONSOLA_DIRECTA'
           OR accion LIKE '%FALLID%' OR accion LIKE '%TRIGGER%' OR accion LIKE '%VIOLACION%'
    ")->fetchColumn();
} catch (Throwable $e) {
    $totalAlertasSeguridad = 0;
}

try {
    $totalDeltasCampos = (int) $pdo->query("SELECT COUNT(*) FROM logs_cambios_campos")->fetchColumn();
} catch (Throwable $e) {
    $totalDeltasCampos = 0;
}

// 2. Filtros Dinámicos y Autodescubribles
$tablasUnicas = [];
try {
    $stmtTablas = $pdo->query("
        SELECT DISTINCT tabla_afectada AS tabla FROM logs_auditoria WHERE tabla_afectada IS NOT NULL AND tabla_afectada != ''
        UNION
        SELECT DISTINCT tabla_nombre AS tabla FROM logs_cambios_campos WHERE tabla_nombre IS NOT NULL AND tabla_nombre != ''
        ORDER BY tabla ASC
    ");
    $tablasUnicas = $stmtTablas->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $tablasUnicas = [];
}

$camposModificadosUnicos = [];
try {
    $camposModificadosUnicos = $pdo->query("SELECT DISTINCT campo_modificado FROM logs_cambios_campos ORDER BY campo_modificado ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $camposModificadosUnicos = [];
}

// Diccionarios para resolución de nombres de entidades
$nombresCentros = [];
$nombresRecursos = [];
$nombresTipos = [];
$nombresUsuarios = [];
$nombresMedicamentos = [];
$nombresPacientes = [];
$nombresPatologias = [];
$nombresLotes = [];
try {
    $nombresCentros = $pdo->query("SELECT id, nombre, codigo_sicm FROM centros_salud")->fetchAll(PDO::FETCH_UNIQUE);
    $nombresRecursos = $pdo->query("SELECT id, nombre, codigo FROM recursos_operativos")->fetchAll(PDO::FETCH_UNIQUE);
    $nombresTipos = $pdo->query("SELECT id, nombre, codigo FROM tipos_centro_salud")->fetchAll(PDO::FETCH_UNIQUE);
    $nombresUsuarios = $pdo->query("SELECT id, nombre, email FROM usuarios")->fetchAll(PDO::FETCH_UNIQUE);
    $nombresMedicamentos = $pdo->query("SELECT id, nombre_generico AS nombre, concentracion FROM medicamentos")->fetchAll(PDO::FETCH_UNIQUE);
    $nombresPacientes = $pdo->query("SELECT id, nombre_completo AS nombre, cedula FROM pacientes")->fetchAll(PDO::FETCH_UNIQUE);
    $nombresPatologias = $pdo->query("SELECT id, nombre, codigo_cie10 FROM patologias")->fetchAll(PDO::FETCH_UNIQUE);
    $nombresLotes = $pdo->query("SELECT l.id, l.numero_lote AS nombre, m.nombre_generico AS medicamento FROM lotes_inventario l JOIN medicamentos m ON l.medicamento_id = m.id")->fetchAll(PDO::FETCH_UNIQUE);
} catch (Throwable $e) {
    error_log('[AUDITORIA DICCIONARIOS ERROR]: ' . $e->getMessage());
}

$diccionariosEntidades = [
    'centros' => $nombresCentros,
    'recursos' => $nombresRecursos,
    'tipos' => $nombresTipos,
    'usuarios' => $nombresUsuarios,
    'medicamentos' => $nombresMedicamentos,
    'pacientes' => $nombresPacientes,
    'patologias' => $nombresPatologias,
    'lotes' => $nombresLotes,
];

// Carga de usuarios registrados activos para el selector de auditoría
$usuariosListaAuditoria = [];
try {
    $usuariosListaAuditoria = $pdo->query("
        SELECT u.id, u.nombre, u.email, r.nombre AS rol_nombre 
        FROM usuarios u 
        JOIN roles r ON r.id = u.rol_id 
        WHERE u.activo = 1 
        ORDER BY u.nombre ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $usuariosListaAuditoria = [];
}

// Parámetros de filtrado
$filtroTabla = $_GET['tabla_filtro'] ?? ($_GET['tabla'] ?? 'todas');
$filtroUsuario = trim((string) ($_GET['usuario_filtro'] ?? ''));
if ($filtroUsuario === '') {
    $filtroUsuario = trim((string) ($_GET['q_operador'] ?? 'todos'));
}
if ($filtroUsuario === '') {
    $filtroUsuario = 'todos';
}
$filtroRegistroId = trim((string) ($_GET['registro_id'] ?? ''));
$filtroFechaDesde = trim($_GET['fecha_desde'] ?? '');
$filtroFechaHasta = trim($_GET['fecha_hasta'] ?? '');
$filtroPeriodo = trim($_GET['periodo'] ?? '');
if ($filtroPeriodo === 'hoy') {
    $filtroFechaDesde = date('Y-m-d');
    $filtroFechaHasta = date('Y-m-d');
} elseif ($filtroPeriodo === '7dias') {
    $filtroFechaDesde = date('Y-m-d', strtotime('-6 days'));
    $filtroFechaHasta = date('Y-m-d');
} elseif ($filtroPeriodo === 'mes') {
    $filtroFechaDesde = date('Y-m-01');
    $filtroFechaHasta = date('Y-m-t');
} elseif ($filtroFechaDesde !== '' || $filtroFechaHasta !== '') {
    if ($filtroPeriodo === '') {
        $filtroPeriodo = 'custom';
    }
} else {
    $filtroPeriodo = 'todos';
}

$busquedaLog = trim($_GET['q_log'] ?? '');
$filtroCampo = trim($_GET['campo_filtro'] ?? 'todos');
if ($filtroCampo === '') {
    $filtroCampo = 'todos';
}

$filtroTipo = $_GET['tipo_evento'] ?? '';
if ($subtabActiva === 'alertas') {
    $filtroTipo = 'alertas';
} elseif ($filtroTipo === '') {
    $filtroTipo = 'todos';
}

$paginaActual = max(1, (int) ($_GET['p'] ?? 1));
$porPagina = 25;
$filtroAccion = $_GET['accion_filtro'] ?? 'todas';

$hayFiltrosActivos = (
    ($filtroTabla !== 'todas' && $filtroTabla !== '') ||
    ($filtroUsuario !== 'todos' && $filtroUsuario !== '') ||
    ($filtroRegistroId !== '') ||
    ($filtroPeriodo !== 'todos' && $filtroPeriodo !== '') ||
    ($filtroFechaDesde !== '') ||
    ($filtroFechaHasta !== '') ||
    ($subtabActiva === 'deltas' && $filtroCampo !== 'todos' && $filtroCampo !== '') ||
    ($subtabActiva === 'eventos' && $filtroTipo !== 'todos' && $filtroTipo !== '') ||
    ($subtabActiva === 'eventos' && $filtroAccion !== 'todas' && $filtroAccion !== '') ||
    ($busquedaLog !== '')
);

if ($subtabActiva === 'eventos' || $subtabActiva === 'alertas') {
    $condLogs = [];
    $paramsLogs = [];

    if ($filtroAccion !== 'todas' && $filtroAccion !== '') {
        $condLogs[] = 'l.accion = :acc';
        $paramsLogs[':acc'] = $filtroAccion;
    }
    if ($filtroTabla !== 'todas' && $filtroTabla !== '') {
        $condLogs[] = 'l.tabla_afectada = :tbl';
        $paramsLogs[':tbl'] = $filtroTabla;
    }
    if ($filtroUsuario !== 'todos' && $filtroUsuario !== '') {
        if ($filtroUsuario === 'anonimo') {
            $condLogs[] = 'l.usuario_id IS NULL';
        } elseif ($filtroUsuario === 'consola') {
            $condLogs[] = "l.ip_origen = 'CONSOLA_DIRECTA'";
        } elseif (is_numeric($filtroUsuario)) {
            $condLogs[] = 'l.usuario_id = :uid_filtro';
            $paramsLogs[':uid_filtro'] = (int) $filtroUsuario;
        } else {
            $opTexto = mb_strtolower(trim((string) preg_replace('/[\s_-]+/', ' ', $filtroUsuario)), 'UTF-8');
            $esAnonimoSemantico = in_array($opTexto, ['anonimo', 'anónimo', 'no autenticado', 'sin usuario', 'sin sesion', 'sin sesión'], true);
            if ($esAnonimoSemantico) {
                $condLogs[] = 'l.usuario_id IS NULL';
            } elseif ($opTexto === 'consola') {
                $condLogs[] = "l.ip_origen = 'CONSOLA_DIRECTA'";
            } else {
                $condLogs[] = '(l.operador LIKE :q_op1 OR l.email_operador LIKE :q_op2)';
                $paramsLogs[':q_op1'] = '%' . $filtroUsuario . '%';
                $paramsLogs[':q_op2'] = '%' . $filtroUsuario . '%';
            }
        }
    }
    if ($filtroRegistroId !== '' && is_numeric($filtroRegistroId)) {
        $condLogs[] = 'l.registro_id = :reg_id';
        $paramsLogs[':reg_id'] = (int) $filtroRegistroId;
    }
    if ($filtroFechaDesde !== '') {
        $condLogs[] = 'l.fecha_hora >= :f_desde';
        $paramsLogs[':f_desde'] = $filtroFechaDesde . ' 00:00:00';
    }
    if ($filtroFechaHasta !== '') {
        $condLogs[] = 'l.fecha_hora <= :f_hasta';
        $paramsLogs[':f_hasta'] = $filtroFechaHasta . ' 23:59:59';
    }
    if ($filtroTipo === 'alertas' || $subtabActiva === 'alertas') {
        $condLogs[] = "(l.accion IN ('INTENTO_LOGIN_FALLIDO', 'INTENTO_DOBLE_RETIRO', 'VIOLACION_REGLA_TRIGGER', 'ERROR_GENERAL_BD', 'ACCESO_DENEGADO', 'MODIFICACION_DIRECTA_BD') OR l.ip_origen = 'CONSOLA_DIRECTA' OR l.accion LIKE '%FALLID%' OR l.accion LIKE '%TRIGGER%' OR l.accion LIKE '%VIOLACION%')";
    } elseif ($filtroTipo === 'cli') {
        $condLogs[] = "l.ip_origen = 'CONSOLA_DIRECTA'";
    } elseif ($filtroTipo === 'info') {
        $condLogs[] = "(l.accion NOT IN ('INTENTO_LOGIN_FALLIDO', 'INTENTO_DOBLE_RETIRO', 'VIOLACION_REGLA_TRIGGER', 'ERROR_GENERAL_BD', 'ACCESO_DENEGADO', 'MODIFICACION_DIRECTA_BD') AND l.ip_origen != 'CONSOLA_DIRECTA' AND l.accion NOT LIKE '%FALLID%' AND l.accion NOT LIKE '%TRIGGER%' AND l.accion NOT LIKE '%VIOLACION%')";
    } elseif ($filtroTipo === 'anonimo') {
        $condLogs[] = 'l.usuario_id IS NULL';
    }
    if ($busquedaLog !== '') {
        $condOr = [
            'l.accion LIKE :ql1',
            'l.tabla_afectada LIKE :ql2',
            'l.ip_origen LIKE :ql3',
            'l.operador LIKE :ql4',
            'l.email_operador LIKE :ql5',
            'l.detalles_json LIKE :ql6'
        ];
        $paramsLogs[':ql1'] = '%' . $busquedaLog . '%';
        $paramsLogs[':ql2'] = '%' . $busquedaLog . '%';
        $paramsLogs[':ql3'] = '%' . $busquedaLog . '%';
        $paramsLogs[':ql4'] = '%' . $busquedaLog . '%';
        $paramsLogs[':ql5'] = '%' . $busquedaLog . '%';
        $paramsLogs[':ql6'] = '%' . $busquedaLog . '%';

        if (is_numeric($busquedaLog)) {
            $condOr[] = 'l.registro_id = :ql_num';
            $paramsLogs[':ql_num'] = (int) $busquedaLog;
        } else {
            $condOr[] = 'CAST(l.registro_id AS CHAR) = :ql_str';
            $paramsLogs[':ql_str'] = $busquedaLog;
        }
        $condLogs[] = '(' . implode(' OR ', $condOr) . ')';
    }

    $whereLogs = !empty($condLogs) ? 'WHERE ' . implode(' AND ', $condLogs) : '';

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM vw_logs_auditoria l {$whereLogs}");
    $stmtCount->execute($paramsLogs);
    $totalFiltrados = (int) $stmtCount->fetchColumn();
    $totalPaginas = max(1, (int) ceil($totalFiltrados / $porPagina));

    if ($paginaActual > $totalPaginas) {
        $paginaActual = $totalPaginas;
    }
    $offset = ($paginaActual - 1) * $porPagina;

    $stmtLogs = $pdo->prepare("
        SELECT l.log_id, l.fecha_hora, l.usuario_id, l.operador, l.rol_operador, l.email_operador,
               l.accion, l.tabla_afectada, l.registro_id, l.ip_origen, l.user_agent, l.detalles_json
        FROM vw_logs_auditoria l
        {$whereLogs}
        ORDER BY l.log_id DESC
        LIMIT :lim OFFSET :off
    ");
    foreach ($paramsLogs as $k => $v) {
        $stmtLogs->bindValue($k, $v);
    }
    $stmtLogs->bindValue(':lim', $porPagina, PDO::PARAM_INT);
    $stmtLogs->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmtLogs->execute();
    $logs = $stmtLogs->fetchAll();
    $maxLogId = (int) ($pdo->query("SELECT IFNULL(MAX(id), 0) FROM logs_auditoria")->fetchColumn() ?: 0);

} else {
    // Subtab Deltas
    $condDeltas = [];
    $paramsDeltas = [];

    if ($filtroTabla !== 'todas' && $filtroTabla !== '') {
        $condDeltas[] = 'lcc.tabla_nombre = :tbl';
        $paramsDeltas[':tbl'] = $filtroTabla;
    }
    if ($filtroCampo !== 'todos' && $filtroCampo !== '') {
        $condDeltas[] = 'lcc.campo_modificado = :campo_modificado';
        $paramsDeltas[':campo_modificado'] = $filtroCampo;
    }
    if ($filtroRegistroId !== '' && is_numeric($filtroRegistroId)) {
        $condDeltas[] = 'lcc.registro_id = :reg_id';
        $paramsDeltas[':reg_id'] = (int) $filtroRegistroId;
    }
    if ($filtroUsuario !== 'todos' && $filtroUsuario !== '') {
        if ($filtroUsuario === 'anonimo') {
            $condDeltas[] = 'lcc.usuario_app_id IS NULL';
        } elseif ($filtroUsuario === 'consola') {
            $condDeltas[] = "lcc.ip_origen = 'CONSOLA_DIRECTA'";
        } elseif (is_numeric($filtroUsuario)) {
            $condDeltas[] = 'lcc.usuario_app_id = :uid_filtro';
            $paramsDeltas[':uid_filtro'] = (int) $filtroUsuario;
        } else {
            $opTexto = mb_strtolower(trim((string) preg_replace('/[\s_-]+/', ' ', $filtroUsuario)), 'UTF-8');
            $esAnonimoSemantico = in_array($opTexto, ['anonimo', 'anónimo', 'no autenticado', 'sin usuario', 'sin sesion', 'sin sesión'], true);
            if ($esAnonimoSemantico) {
                $condDeltas[] = 'lcc.usuario_app_id IS NULL';
            } elseif ($opTexto === 'consola') {
                $condDeltas[] = "lcc.ip_origen = 'CONSOLA_DIRECTA'";
            } else {
                $condDeltas[] = '(u.nombre LIKE :q_op1 OR u.email LIKE :q_op2 OR lcc.db_user LIKE :q_op3)';
                $paramsDeltas[':q_op1'] = '%' . $filtroUsuario . '%';
                $paramsDeltas[':q_op2'] = '%' . $filtroUsuario . '%';
                $paramsDeltas[':q_op3'] = '%' . $filtroUsuario . '%';
            }
        }
    }
    if ($filtroFechaDesde !== '') {
        $condDeltas[] = 'lcc.created_at >= :f_desde';
        $paramsDeltas[':f_desde'] = $filtroFechaDesde . ' 00:00:00';
    }
    if ($filtroFechaHasta !== '') {
        $condDeltas[] = 'lcc.created_at <= :f_hasta';
        $paramsDeltas[':f_hasta'] = $filtroFechaHasta . ' 23:59:59';
    }
    if ($filtroTipo === 'alertas') {
        $condDeltas[] = "(lcc.ip_origen = 'CONSOLA_DIRECTA' OR lcc.usuario_app_id IS NULL)";
    } elseif ($filtroTipo === 'cli') {
        $condDeltas[] = "lcc.ip_origen = 'CONSOLA_DIRECTA'";
    } elseif ($filtroTipo === 'info') {
        $condDeltas[] = "(lcc.ip_origen != 'CONSOLA_DIRECTA' AND lcc.usuario_app_id IS NOT NULL)";
    } elseif ($filtroTipo === 'anonimo') {
        $condDeltas[] = 'lcc.usuario_app_id IS NULL';
    }
    if ($busquedaLog !== '') {
        $condOrDelta = [
            'lcc.tabla_nombre LIKE :qd1',
            'lcc.campo_modificado LIKE :qd2',
            'lcc.valor_anterior LIKE :qd3',
            'lcc.valor_nuevo LIKE :qd4',
            'lcc.db_user LIKE :qd5',
            'lcc.ip_origen LIKE :qd6',
            'u.nombre LIKE :qd7',
            'u.email LIKE :qd8'
        ];
        $paramsDeltas[':qd1'] = '%' . $busquedaLog . '%';
        $paramsDeltas[':qd2'] = '%' . $busquedaLog . '%';
        $paramsDeltas[':qd3'] = '%' . $busquedaLog . '%';
        $paramsDeltas[':qd4'] = '%' . $busquedaLog . '%';
        $paramsDeltas[':qd5'] = '%' . $busquedaLog . '%';
        $paramsDeltas[':qd6'] = '%' . $busquedaLog . '%';
        $paramsDeltas[':qd7'] = '%' . $busquedaLog . '%';
        $paramsDeltas[':qd8'] = '%' . $busquedaLog . '%';

        if (is_numeric($busquedaLog)) {
            $condOrDelta[] = 'lcc.registro_id = :qd_num';
            $paramsDeltas[':qd_num'] = (int) $busquedaLog;
        } else {
            $condOrDelta[] = 'CAST(lcc.registro_id AS CHAR) = :qd_str';
            $paramsDeltas[':qd_str'] = $busquedaLog;
        }
        $condDeltas[] = '(' . implode(' OR ', $condOrDelta) . ')';
    }

    $whereDeltas = !empty($condDeltas) ? 'WHERE ' . implode(' AND ', $condDeltas) : '';

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM logs_cambios_campos lcc LEFT JOIN usuarios u ON u.id = lcc.usuario_app_id {$whereDeltas}");
    $stmtCount->execute($paramsDeltas);
    $totalFiltrados = (int) $stmtCount->fetchColumn();
    $totalPaginas = max(1, (int) ceil($totalFiltrados / $porPagina));

    if ($paginaActual > $totalPaginas) {
        $paginaActual = $totalPaginas;
    }
    $offset = ($paginaActual - 1) * $porPagina;

    $stmtDeltas = $pdo->prepare("
        SELECT lcc.id, lcc.tabla_nombre, lcc.registro_id, lcc.campo_modificado,
               lcc.valor_anterior, lcc.valor_nuevo, lcc.usuario_app_id,
               lcc.db_user, lcc.connection_id, lcc.ip_origen, lcc.created_at,
               u.nombre AS operador_app, u.email AS email_app, r.nombre AS rol_app
        FROM logs_cambios_campos lcc
        LEFT JOIN usuarios u ON u.id = lcc.usuario_app_id
        LEFT JOIN roles r ON r.id = u.rol_id
        {$whereDeltas}
        ORDER BY lcc.id DESC
        LIMIT :lim OFFSET :off
    ");
    foreach ($paramsDeltas as $k => $v) {
        $stmtDeltas->bindValue($k, $v);
    }
    $stmtDeltas->bindValue(':lim', $porPagina, PDO::PARAM_INT);
    $stmtDeltas->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmtDeltas->execute();
    $deltas = $stmtDeltas->fetchAll();
    $maxDeltaId = (int) ($pdo->query("SELECT IFNULL(MAX(id), 0) FROM logs_cambios_campos")->fetchColumn() ?: 0);
}

// Parámetros de Exportación
$exportQuery = "tab=auditoria&subtab=" . urlencode($subtabActiva)
    . "&tabla_filtro=" . urlencode($filtroTabla)
    . "&usuario_filtro=" . urlencode($filtroUsuario)
    . "&periodo=" . urlencode($filtroPeriodo)
    . "&campo_filtro=" . urlencode($filtroCampo)
    . "&registro_id=" . urlencode($filtroRegistroId)
    . "&fecha_desde=" . urlencode($filtroFechaDesde)
    . "&fecha_hasta=" . urlencode($filtroFechaHasta)
    . "&q_log=" . urlencode($busquedaLog);
if ($subtabActiva === 'eventos' || $subtabActiva === 'alertas') {
    $exportQuery .= "&accion_filtro=" . urlencode($filtroAccion) . "&tipo_evento=" . urlencode($filtroTipo);
}
?>

<style>
.forensic-tabs-nav {
    display: flex;
    align-items: center;
    gap: 1.5rem;
    padding: 0 1rem;
    margin: 0;
    list-style: none;
}
.forensic-tab-link {
    font-size: 15px;
    font-weight: 600;
    color: #64748b;
    text-decoration: none;
    padding: 0.85rem 0.2rem;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    border-bottom: 2px solid transparent;
    transition: color 0.15s ease, border-color 0.15s ease;
    margin-bottom: -1px;
}
.forensic-tab-link:hover {
    color: #1e293b;
}
.forensic-tab-link.active {
    color: #0d6efd;
    border-bottom-color: #0d6efd;
}
.forensic-tab-link.active-danger {
    color: #dc3545;
    border-bottom-color: #dc3545;
}
.forensic-badge-count {
    font-size: 0.75rem;
    font-weight: 500;
    padding: 0.15rem 0.45rem;
    border-radius: 9999px;
    background-color: #f1f5f9;
    color: #475569;
    border: 1px solid #e2e8f0;
    font-family: var(--bs-font-monospace);
}
.forensic-tab-link.active .forensic-badge-count {
    background-color: #e0f2fe;
    color: #0369a1;
    border-color: #bae6fd;
}
.forensic-tab-link.active-danger .forensic-badge-count {
    background-color: #fee2e2;
    color: #b91c1c;
    border-color: #fecaca;
}
.forensic-filter-bar {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.75rem 1rem;
    background-color: #ffffff;
    border-bottom: 1px solid #e2e8f0;
    flex-wrap: wrap;
}
.forensic-table th {
    font-size: 11px !important;
    text-transform: uppercase !important;
    color: #64748b !important;
    font-weight: 600 !important;
    background-color: #ffffff !important;
    border-bottom: 1px solid #e2e8f0 !important;
    letter-spacing: 0.03em;
    padding: 0.65rem 0.75rem !important;
}
.forensic-table td {
    padding: 0.65rem 0.75rem !important;
    vertical-align: middle;
}
</style>

<!-- Título Oculto para Identificación de Módulo en Pruebas -->
<div class="d-none">Auditoría Forense - SICM</div>

<!-- Contenedor Principal Blanco de Diseño Limpio -->
<div class="card-sicm border rounded bg-white shadow-xs mb-4" id="forensic-table-container"
    data-subtab="<?= $subtabActiva === 'alertas' ? 'eventos' : $subtabActiva ?>"
    data-page="<?= $paginaActual ?>"
    data-max-id="<?= $subtabActiva === 'deltas' ? ($maxDeltaId ?? 0) : ($maxLogId ?? 0) ?>"
    data-has-filters="<?= $hayFiltrosActivos ? '1' : '0' ?>">

    <!-- Cabecera Superior: Pestañas Sobrias -->
    <div class="border-bottom bg-white px-2">
        <nav class="forensic-tabs-nav flex-wrap">
            <a href="index.php?tab=auditoria&subtab=eventos"
                class="forensic-tab-link <?= $subtabActiva === 'eventos' ? 'active' : '' ?>">
                Actividad de Aplicación
                <span class="forensic-badge-count"><?= number_format($totalLogsCount) ?></span>
            </a>
            <a href="index.php?tab=auditoria&subtab=deltas"
                class="forensic-tab-link <?= $subtabActiva === 'deltas' ? 'active' : '' ?>">
                Cambios en Base de Datos
                <span class="forensic-badge-count"><?= number_format($totalDeltasCampos) ?></span>
            </a>
            <a href="index.php?tab=auditoria&subtab=alertas"
                class="forensic-tab-link <?= $subtabActiva === 'alertas' ? 'active-danger' : '' ?>">
                Alertas e Incidentes
                <?php if ($totalAlertasSeguridad > 0): ?>
                    <span class="text-danger" style="font-size: 0.65rem; line-height: 1;" title="Alertas de seguridad registradas">●</span>
                <?php endif; ?>
                <span class="forensic-badge-count"><?= number_format($totalAlertasSeguridad) ?></span>
            </a>
        </nav>
    </div>

    <!-- Barra de Filtros en 1 Sola Fila Horizontal Limpia -->
    <div class="forensic-filter-bar">
        <form method="GET" action="index.php" id="form-filtros-auditoria" class="d-flex align-items-center flex-wrap gap-2 w-100 m-0">
            <input type="hidden" name="tab" value="auditoria">
            <input type="hidden" name="subtab" value="<?= htmlspecialchars($subtabActiva) ?>">
            <?php if ($filtroRegistroId !== ''): ?>
                <input type="hidden" name="registro_id" value="<?= htmlspecialchars($filtroRegistroId) ?>">
            <?php endif; ?>
            <?php if ($subtabActiva === 'eventos' && $filtroAccion !== 'todas' && $filtroAccion !== ''): ?>
                <input type="hidden" name="accion_filtro" value="<?= htmlspecialchars($filtroAccion) ?>">
            <?php endif; ?>

            <!-- Buscador Rápido Universal con Lupa -->
            <div class="input-group input-group-sm" style="min-width: 210px; max-width: 290px; flex: 1 1 210px;">
                <span class="input-group-text bg-white border-end-0 text-muted">
                    <i class="bi bi-search"></i>
                </span>
                <input type="text" name="q_log" class="form-control border-start-0 ps-0"
                    placeholder="Buscar en auditoría..."
                    value="<?= htmlspecialchars($busquedaLog) ?>"
                    onkeydown="if(event.key==='Enter'){this.form.submit();}"
                    onblur="if(this.value!=='<?= htmlspecialchars(addslashes($busquedaLog)) ?>'){this.form.submit();}">
            </div>

            <!-- Selector Entidad / Tabla -->
            <select name="tabla_filtro" class="form-select form-select-sm" style="width: auto; min-width: 140px;" onchange="this.form.submit()">
                <option value="todas">Entidad / Tabla (Todas)</option>
                <?php foreach ($tablasUnicas as $tbl): ?>
                    <option value="<?= htmlspecialchars($tbl) ?>" <?= $filtroTabla === $tbl ? 'selected' : '' ?>>
                        <?= htmlspecialchars($tbl) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <!-- Selector Actor / Origen -->
            <select name="usuario_filtro" class="form-select form-select-sm" style="width: auto; min-width: 155px;" onchange="this.form.submit()">
                <option value="todos">Actor / Origen (Todos)</option>
                <optgroup label="Seguridad y Motor BD">
                    <option value="anonimo" <?= $filtroUsuario === 'anonimo' ? 'selected' : '' ?>>Intentos Anónimos / Sin Sesión</option>
                    <option value="consola" <?= $filtroUsuario === 'consola' ? 'selected' : '' ?>>Consola Directa / Motor BD</option>
                </optgroup>
                <optgroup label="Funcionarios">
                    <?php foreach ($usuariosListaAuditoria as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= (string) $filtroUsuario === (string) $u['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($u['nombre']) ?> (<?= htmlspecialchars($u['rol_nombre'] ?? $u['email']) ?>)
                        </option>
                    <?php endforeach; ?>
                </optgroup>
            </select>

            <?php if ($subtabActiva === 'deltas'): ?>
                <!-- Selector Campo Modificado (solo en Deltas) -->
                <select name="campo_filtro" class="form-select form-select-sm" style="width: auto; min-width: 140px;" onchange="this.form.submit()">
                    <option value="todos">Campo (Todos)</option>
                    <?php foreach ($camposModificadosUnicos as $cmp): ?>
                        <option value="<?= htmlspecialchars($cmp) ?>" <?= $filtroCampo === $cmp ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cmp) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <!-- Selector Compacto de Período -->
            <select name="periodo" id="select-periodo-filtro" class="form-select form-select-sm" style="width: auto; min-width: 130px;" onchange="handlePeriodoChange(this)">
                <option value="todos" <?= $filtroPeriodo === 'todos' ? 'selected' : '' ?>>Período (Todo)</option>
                <option value="hoy" <?= $filtroPeriodo === 'hoy' ? 'selected' : '' ?>>Hoy</option>
                <option value="7dias" <?= $filtroPeriodo === '7dias' ? 'selected' : '' ?>>Últimos 7 días</option>
                <option value="mes" <?= $filtroPeriodo === 'mes' ? 'selected' : '' ?>>Este mes</option>
                <option value="custom" <?= $filtroPeriodo === 'custom' ? 'selected' : '' ?>>Personalizado...</option>
            </select>

            <!-- Inputs Dinámicos de Fecha si es Personalizado -->
            <div id="wrap-fechas-custom" class="<?= $filtroPeriodo === 'custom' ? 'd-flex' : 'd-none' ?> align-items-center gap-1">
                <input type="date" name="fecha_desde" class="form-control form-control-sm"
                    value="<?= htmlspecialchars($filtroFechaDesde) ?>" onchange="this.form.submit()"
                    style="width: 125px;" title="Desde">
                <span class="text-muted small">-</span>
                <input type="date" name="fecha_hasta" class="form-control form-control-sm"
                    value="<?= htmlspecialchars($filtroFechaHasta) ?>" onchange="this.form.submit()"
                    style="width: 125px;" title="Hasta">
            </div>

            <!-- Controles de Acción al Extremo Derecho -->
            <div class="ms-auto d-flex align-items-center gap-2">
                <?php if ($hayFiltrosActivos): ?>
                    <a href="index.php?tab=auditoria&subtab=<?= htmlspecialchars($subtabActiva) ?>"
                        class="btn btn-link text-secondary btn-sm p-0 text-decoration-none d-flex align-items-center gap-1"
                        style="font-size: 0.8rem; white-space: nowrap;" title="Restablecer filtros">
                        <i class="bi bi-x-circle"></i> Limpiar filtros
                    </a>
                <?php endif; ?>

                <button type="button" id="btn-actualizar-auditoria"
                    class="btn btn-sm d-inline-flex align-items-center justify-content-center p-0 position-relative"
                    style="width: 32px; height: 32px; min-width: 32px; border: 1px solid #e2e8f0; background-color: #ffffff; color: #475569;"
                    title="Actualizar vista">
                    <i class="bi bi-arrow-clockwise" id="icon-actualizar"></i>
                    <span id="badge-novedades" class="badge bg-danger rounded-pill position-absolute top-0 start-100 translate-middle d-none" style="font-size: 0.6rem;"></span>
                </button>

                <?php if (tienePermiso('AUDIT_EXPORTAR')): ?>
                    <a href="procesar.php?accion=exportar_acta_pericial&<?= $exportQuery ?>"
                        class="btn btn-sm d-inline-flex align-items-center gap-1.5 px-2.5"
                        style="height: 32px; border: 1px solid #cbd5e1; background-color: #ffffff; color: #334155; font-size: 0.8rem; white-space: nowrap;"
                        title="Descargar todos los registros coincidentes de esta pestaña en formato CSV">
                        <i class="bi bi-download"></i>
                        <span><?= $hayFiltrosActivos ? 'Exportar filtrados (' . number_format($totalFiltrados) . ')' : 'Exportar CSV (' . number_format($totalFiltrados) . ')' ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Contenido Modular de la Subpestaña Activa -->
    <?php
    $subtabFile = ($subtabActiva === 'deltas')
        ? __DIR__ . '/auditoria/subtab_deltas.php'
        : __DIR__ . '/auditoria/subtab_eventos.php';

    if (file_exists($subtabFile)) {
        require $subtabFile;
    } else {
        echo '<div class="alert alert-danger m-3 py-2 px-3 small">Subpestaña de auditoría no encontrada.</div>';
    }
    ?>
</div>

<!-- Modal Unificado de Inspección Forense (Eventos y Modificaciones) -->
<div class="modal fade" id="modalJson" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-white border-bottom py-2.5 px-3">
                <div class="d-flex align-items-center gap-2">
                    <span class="text-secondary small fw-bold font-monospace" id="mj-id-badge"></span>
                    <h6 class="modal-title fw-bold text-dark m-0" id="mj-titulo-modal">
                        Inspección Forense de Evento
                    </h6>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span id="mj-badge-accion" class="badge"></span>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
            </div>
            <div class="modal-body p-3">
                <!-- Resumen Superior del Evento -->
                <div class="p-2.5 bg-light rounded border mb-3">
                    <div class="row g-2 small">
                        <div class="col-sm-6">
                            <span class="text-muted" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 600;">Fecha y Hora:</span>
                            <div id="mj-fecha" class="font-monospace fw-semibold text-dark"></div>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 600;">Elemento Afectado:</span>
                            <div id="mj-elemento" class="fw-semibold text-dark"></div>
                        </div>
                    </div>
                </div>

                <!-- Descripción del Evento si existe -->
                <div id="mj-evento-desc" class="alert alert-light border py-2 px-3 small mb-3 d-none"></div>

                <!-- Tabla de Diferencias (Visual Diff) -->
                <div id="mj-diff-wrap" class="d-none mb-3">
                    <div class="fw-semibold small text-secondary mb-1.5 d-flex align-items-center gap-1.5" style="font-size: 0.75rem; text-transform: uppercase;">
                        <i class="bi bi-arrow-left-right text-primary"></i>
                        <span>Diferencias de Datos Registradas:</span>
                    </div>
                    <div class="table-responsive border rounded">
                        <table class="table table-sm mb-0 small">
                            <thead class="bg-light text-muted" style="font-size: 0.72rem; text-transform: uppercase;">
                                <tr>
                                    <th style="width: 25%;">Campo</th>
                                    <th style="width: 37.5%;" class="text-danger">Valor Anterior</th>
                                    <th style="width: 37.5%;" class="text-success">Valor Posterior</th>
                                </tr>
                            </thead>
                            <tbody id="mj-diff-tbody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Detalle de Datos Clave-Valor si no hay Diff -->
                <div id="mj-datos-wrap" class="d-none mb-3">
                    <div class="fw-semibold small text-secondary mb-1.5 d-flex align-items-center gap-1.5" style="font-size: 0.75rem; text-transform: uppercase;">
                        <i class="bi bi-card-checklist text-primary"></i>
                        <span>Detalle de los Datos:</span>
                    </div>
                    <div class="table-responsive border rounded">
                        <table class="table table-bordered table-sm mb-0 small">
                            <tbody id="mj-datos-tbody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Sección Inferior: Huella Pericial Forense (App vs BD) -->
                <div class="border rounded p-3 bg-light mb-3">
                    <div class="fw-semibold text-secondary mb-2" style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.03em;">
                        <i class="bi bi-fingerprint text-primary me-1"></i> Huella Pericial Forense
                    </div>
                    <div class="row g-3">
                        <!-- Capa Aplicación -->
                        <div class="col-md-6 border-end-md">
                            <div class="fw-bold text-dark small mb-1 pb-1 border-bottom d-flex align-items-center justify-content-between">
                                <span>Capa Aplicación</span>
                                <span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.65rem;">HTTP / Web</span>
                            </div>
                            <div class="small mt-2">
                                <div class="mb-1.5">
                                    <span class="text-muted d-block" style="font-size: 0.7rem;">Funcionario / Operador:</span>
                                    <span id="mj-app-operador" class="fw-semibold text-dark"></span>
                                </div>
                                <div class="mb-1.5">
                                    <span class="text-muted d-block" style="font-size: 0.7rem;">Rol Institucional:</span>
                                    <span id="mj-app-rol" class="text-dark"></span>
                                </div>
                                <div class="mb-1.5">
                                    <span class="text-muted d-block" style="font-size: 0.7rem;">IP Cliente:</span>
                                    <code id="mj-app-ip" class="font-monospace text-dark"></code>
                                </div>
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-0.5">
                                        <span class="text-muted" style="font-size: 0.7rem;">Navegador / Cliente:</span>
                                        <button type="button" class="btn btn-link text-primary p-0 text-decoration-none" id="btn-copy-ua" style="font-size: 0.68rem;">Copiar</button>
                                    </div>
                                    <div id="mj-app-ua" class="p-1.5 bg-white border rounded font-monospace text-break user-select-all" style="font-size: 0.72rem; max-height: 50px; overflow-y: auto;"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Capa Motor BD -->
                        <div class="col-md-6">
                            <div class="fw-bold text-dark small mb-1 pb-1 border-bottom d-flex align-items-center justify-content-between">
                                <span>Capa Motor BD</span>
                                <span class="badge bg-dark text-light font-monospace" style="font-size: 0.65rem;">MariaDB / SQL</span>
                            </div>
                            <div class="small mt-2">
                                <div class="mb-1.5">
                                    <span class="text-muted d-block" style="font-size: 0.7rem;">Usuario SQL:</span>
                                    <code id="mj-db-user" class="font-monospace fw-semibold text-dark"></code>
                                </div>
                                <div class="mb-1.5">
                                    <span class="text-muted d-block" style="font-size: 0.7rem;">ID de Conexión:</span>
                                    <code id="mj-db-connection" class="font-monospace text-dark"></code>
                                </div>
                                <div class="mb-1.5">
                                    <span class="text-muted d-block" style="font-size: 0.7rem;">Canal de Ejecución:</span>
                                    <span id="mj-db-canal" class="text-dark"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Acordeón para Inspeccionar Payload JSON Crudo -->
                <details>
                    <summary class="text-muted small cursor-pointer user-select-none" style="cursor: pointer; font-size: 0.78rem;">
                        <i class="bi bi-chevron-right me-1"></i> Ver Datos Técnicos Adicionales (JSON)
                    </summary>
                    <div class="position-relative mt-2">
                        <button type="button" class="btn btn-outline-light btn-sm position-absolute top-0 end-0 m-2 py-0 px-2" id="btn-copy-json" style="font-size: 0.68rem; z-index: 5;">Copiar JSON</button>
                        <pre id="mj-contenido" class="json-viewer p-2.5 bg-dark text-light rounded small font-monospace m-0" style="max-height: 200px; overflow-y: auto; font-size: 0.72rem;"></pre>
                    </div>
                </details>
            </div>
            <div class="modal-footer py-2 px-3 bg-light d-flex justify-content-between align-items-center">
                <span class="text-muted small" style="font-size: 0.75rem;">
                    <i class="bi bi-shield-check text-success me-1"></i> Registro inmutable de auditoría
                </span>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script src="public/js/auditoria_stream.js?v=<?= filemtime(dirname(__DIR__, 2) . '/public/js/auditoria_stream.js') ?>"></script>
<script>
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

    function handlePeriodoChange(select) {
        const customWrap = document.getElementById('wrap-fechas-custom');
        if (select.value === 'custom') {
            if (customWrap) {
                customWrap.classList.remove('d-none');
                customWrap.classList.add('d-flex');
            }
        } else {
            if (customWrap) {
                customWrap.classList.add('d-none');
                customWrap.classList.remove('d-flex');
                const d1 = customWrap.querySelector('input[name="fecha_desde"]');
                const d2 = customWrap.querySelector('input[name="fecha_hasta"]');
                if (d1) d1.value = '';
                if (d2) d2.value = '';
            }
            select.form.submit();
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const modalElement = document.getElementById('modalJson');
        if (!modalElement) return;
        const bsModal = new bootstrap.Modal(modalElement);

        // Copiar User-Agent
        const copyUaBtn = document.getElementById('btn-copy-ua');
        if (copyUaBtn) {
            copyUaBtn.onclick = () => {
                const uaElem = document.getElementById('mj-app-ua');
                if (uaElem) {
                    navigator.clipboard.writeText(uaElem.textContent);
                    const orig = copyUaBtn.textContent;
                    copyUaBtn.textContent = '¡Copiado!';
                    setTimeout(() => { copyUaBtn.textContent = orig; }, 1500);
                }
            };
        }

        // Copiar JSON
        const copyJsonBtn = document.getElementById('btn-copy-json');
        if (copyJsonBtn) {
            copyJsonBtn.onclick = () => {
                const rawPre = document.getElementById('mj-contenido');
                if (rawPre) {
                    navigator.clipboard.writeText(rawPre.textContent);
                    const orig = copyJsonBtn.textContent;
                    copyJsonBtn.textContent = '¡Copiado!';
                    setTimeout(() => { copyJsonBtn.textContent = orig; }, 1500);
                }
            };
        }

        // Vinculación de Botones de Evento
        window.vincularBotonVerJson = function (btn) {
            btn.addEventListener('click', () => {
                const id = btn.getAttribute('data-id') || '';
                const accion = btn.getAttribute('data-accion') || '';
                const accionTexto = btn.getAttribute('data-accion-texto') || accion;
                const tabla = btn.getAttribute('data-tabla') || '';
                const registro = btn.getAttribute('data-registro') || '';
                const operador = btn.getAttribute('data-operador') || '';
                const rol = btn.getAttribute('data-rol') || '';
                const email = btn.getAttribute('data-email') || '';
                const usuarioId = btn.getAttribute('data-usuario-id') || '';
                const fecha = btn.getAttribute('data-fecha') || '';
                const ip = btn.getAttribute('data-ip') || '';
                const ua = btn.getAttribute('data-ua') || '';
                const entidadTitulo = btn.getAttribute('data-entidad-titulo') || '';
                const entidadSub = btn.getAttribute('data-entidad-subtitulo') || '';
                const raw = btn.getAttribute('data-json') || '{}';

                document.getElementById('mj-titulo-modal').textContent = 'Inspección Forense de Evento';
                document.getElementById('mj-id-badge').textContent = `#${id}`;
                document.getElementById('mj-fecha').textContent = fecha ? `${fecha} (UTC)` : '';
                document.getElementById('mj-elemento').textContent = `${entidadTitulo || tabla} ${registro ? '(ID #' + registro + ')' : ''} ${entidadSub ? '• ' + entidadSub : ''}`;

                // Badge de Acción
                const badge = document.getElementById('mj-badge-accion');
                badge.textContent = accionTexto;
                if (accion.includes('FALLID') || accion.includes('TRIGGER') || accion.includes('VIOLACION') || accion.includes('DIRECTA') || ip === 'CONSOLA_DIRECTA') {
                    badge.className = 'badge bg-danger-subtle text-danger border border-danger-subtle';
                } else if (accion.includes('DESACTIVAR') || accion.includes('LOTE_AGOTADO')) {
                    badge.className = 'badge bg-warning-subtle text-warning border border-warning-subtle';
                } else {
                    badge.className = 'badge bg-success-subtle text-success border border-success-subtle';
                }

                let parsed = {};
                try { parsed = JSON.parse(raw); } catch (e) { parsed = { raw: raw }; }

                // Capa Aplicación
                const appOp = document.getElementById('mj-app-operador');
                if (usuarioId) {
                    appOp.textContent = `${operador} ${email ? '(' + email + ')' : ''}`;
                } else {
                    appOp.textContent = ip === 'CONSOLA_DIRECTA' ? 'Sin sesión web (Motor BD)' : 'Sin sesión / Anónimo';
                }
                document.getElementById('mj-app-rol').textContent = rol || (usuarioId ? 'Funcionario' : 'No autenticado');
                document.getElementById('mj-app-ip').textContent = ip;
                document.getElementById('mj-app-ua').textContent = ua || 'CLI / Local';

                // Capa Motor BD
                document.getElementById('mj-db-user').textContent = parsed.db_user || (ip === 'CONSOLA_DIRECTA' ? 'Consola / Directo' : 'salud_user@%');
                document.getElementById('mj-db-connection').textContent = parsed.connection_id ? `#${parsed.connection_id}` : (ip === 'CONSOLA_DIRECTA' ? 'CLI Directo' : 'Socket PDO');
                document.getElementById('mj-db-canal').textContent = ip === 'CONSOLA_DIRECTA' ? 'Consola Directa / Motor BD' : (parsed.connection_id ? 'Trigger BD (MariaDB Engine)' : 'Aplicación Web (HTTP/PDO)');

                // Descripción de evento
                const descEl = document.getElementById('mj-evento-desc');
                if (parsed.evento || parsed.alerta) {
                    descEl.textContent = parsed.alerta || parsed.evento;
                    descEl.classList.remove('d-none');
                } else {
                    descEl.classList.add('d-none');
                }

                // Diff Table o Clave-Valor
                const diffWrap = document.getElementById('mj-diff-wrap');
                const diffTbody = document.getElementById('mj-diff-tbody');
                const datosWrap = document.getElementById('mj-datos-wrap');
                const datosTbody = document.getElementById('mj-datos-tbody');
                diffTbody.innerHTML = '';
                datosTbody.innerHTML = '';

                if (parsed.delta && Object.keys(parsed.delta).length > 0) {
                    diffWrap.classList.remove('d-none');
                    datosWrap.classList.add('d-none');
                    for (const [campo, val] of Object.entries(parsed.delta)) {
                        const tr = document.createElement('tr');
                        const ant = typeof val.antes === 'object' ? JSON.stringify(val.antes) : (val.antes ?? '(Vacío)');
                        const des = typeof val.despues === 'object' ? JSON.stringify(val.despues) : (val.despues ?? '(Vacío)');
                        tr.innerHTML = `
                            <td class="fw-semibold text-secondary"><code>${escHtml(campo)}</code></td>
                            <td class="bg-danger-subtle font-monospace text-danger"><del>${escHtml(ant)}</del></td>
                            <td class="bg-success-subtle font-monospace text-success"><ins class="text-decoration-none fw-bold">${escHtml(des)}</ins></td>
                        `;
                        diffTbody.appendChild(tr);
                    }
                } else if (parsed.campo && (parsed.valor_anterior !== undefined || parsed.valor_nuevo !== undefined)) {
                    diffWrap.classList.remove('d-none');
                    datosWrap.classList.add('d-none');
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="fw-semibold text-secondary"><code>${escHtml(parsed.campo)}</code></td>
                        <td class="bg-danger-subtle font-monospace text-danger"><del>${escHtml(parsed.valor_anterior ?? '(Vacío)')}</del></td>
                        <td class="bg-success-subtle font-monospace text-success"><ins class="text-decoration-none fw-bold">${escHtml(parsed.valor_nuevo ?? '(Vacío)')}</ins></td>
                    `;
                    diffTbody.appendChild(tr);
                } else {
                    diffWrap.classList.add('d-none');
                    const keys = Object.keys(parsed).filter(k => !['evento', 'alerta', 'raw', 'db_user', 'connection_id'].includes(k));
                    if (keys.length > 0) {
                        datosWrap.classList.remove('d-none');
                        keys.forEach(k => {
                            const tr = document.createElement('tr');
                            const val = typeof parsed[k] === 'object' ? JSON.stringify(parsed[k]) : parsed[k];
                            const valHtml = (val !== null && val !== undefined) ? escHtml(val) : '<em>(null)</em>';
                            tr.innerHTML = `
                                <th style="width: 32%;" class="table-light"><code>${escHtml(k)}</code></th>
                                <td class="font-monospace">${valHtml}</td>
                            `;
                            datosTbody.appendChild(tr);
                        });
                    } else {
                        datosWrap.classList.add('d-none');
                    }
                }

                // JSON Crudo
                document.getElementById('mj-contenido').textContent = JSON.stringify(parsed, null, 2);
                bsModal.show();
            });
        };

        // Vinculación de Botones de Deltas
        window.vincularBotonVerDelta = function (btn) {
            btn.addEventListener('click', () => {
                const id = btn.getAttribute('data-id') || '';
                const fecha = btn.getAttribute('data-fecha') || '';
                const tabla = btn.getAttribute('data-tabla') || '';
                const registro = btn.getAttribute('data-registro') || '';
                const campo = btn.getAttribute('data-campo') || '';
                const campoTexto = btn.getAttribute('data-campo-texto') || campo;
                const anterior = btn.getAttribute('data-anterior') || '(Vacío)';
                const nuevo = btn.getAttribute('data-nuevo') || '(Vacío)';
                const esSensible = btn.getAttribute('data-sensible') === '1' ||
                    campo.toLowerCase().includes('password') ||
                    campo.toLowerCase().includes('token') ||
                    anterior.includes('[REDACTED]') ||
                    nuevo.includes('[CREDENCIAL_ACTUALIZADA]') ||
                    nuevo.includes('[PROTEGIDO]');
                const operador = btn.getAttribute('data-operador') || '';
                const rol = btn.getAttribute('data-rol') || '';
                const email = btn.getAttribute('data-email') || '';
                const usuarioId = btn.getAttribute('data-usuario-id') || '';
                const dbUser = btn.getAttribute('data-db-user') || '';
                const connectionId = btn.getAttribute('data-connection-id') || '';
                const ip = btn.getAttribute('data-ip') || '';
                const entidadTitulo = btn.getAttribute('data-entidad-titulo') || '';
                const entidadSub = btn.getAttribute('data-entidad-subtitulo') || '';

                document.getElementById('mj-titulo-modal').textContent = 'Inspección Forense de Modificación';
                document.getElementById('mj-id-badge').textContent = `#${id}`;
                document.getElementById('mj-fecha').textContent = fecha ? `${fecha} (UTC)` : '';
                document.getElementById('mj-elemento').textContent = `${entidadTitulo || tabla} (ID #${registro}) ${entidadSub ? '• ' + entidadSub : ''}`;

                const badge = document.getElementById('mj-badge-accion');
                badge.textContent = 'Modificación de Campo';
                badge.className = 'badge bg-primary-subtle text-primary border border-primary-subtle';

                // Capa Aplicación
                const appOp = document.getElementById('mj-app-operador');
                if (usuarioId) {
                    appOp.textContent = `${operador} ${email ? '(' + email + ')' : ''}`;
                } else {
                    appOp.textContent = 'Sin sesión web (Modificación directa)';
                }
                document.getElementById('mj-app-rol').textContent = rol || (usuarioId ? 'Funcionario' : 'Sin sesión');
                document.getElementById('mj-app-ip').textContent = ip;
                document.getElementById('mj-app-ua').textContent = ip === 'CONSOLA_DIRECTA' ? 'CLI / Consola' : 'Aplicación Web / Triggers';

                // Capa Motor BD
                document.getElementById('mj-db-user').textContent = dbUser || 'salud_user@%';
                document.getElementById('mj-db-connection').textContent = connectionId ? `#${connectionId}` : 'Trigger BD';
                document.getElementById('mj-db-canal').textContent = ip === 'CONSOLA_DIRECTA' ? 'Consola Directa / Motor BD' : 'Trigger BD (MariaDB)';

                document.getElementById('mj-evento-desc').classList.add('d-none');

                // Diff Table
                const diffWrap = document.getElementById('mj-diff-wrap');
                const diffTbody = document.getElementById('mj-diff-tbody');
                const datosWrap = document.getElementById('mj-datos-wrap');
                datosWrap.classList.add('d-none');
                diffWrap.classList.remove('d-none');

                if (esSensible) {
                    diffTbody.innerHTML = `
                        <tr>
                            <td class="fw-semibold text-secondary"><code>${escHtml(campo)}</code> <span class="text-muted small">(${escHtml(campoTexto)})</span></td>
                            <td colspan="2" class="py-2">
                                <span class="badge bg-light text-secondary border font-monospace fw-normal py-1 px-2" style="font-size: 0.75rem;">Credencial actualizada (protegida)</span>
                            </td>
                        </tr>
                    `;
                } else {
                    diffTbody.innerHTML = `
                        <tr>
                            <td class="fw-semibold text-secondary"><code>${escHtml(campo)}</code> <span class="text-muted small">(${escHtml(campoTexto)})</span></td>
                            <td class="bg-danger-subtle font-monospace text-danger"><del>${escHtml(anterior)}</del></td>
                            <td class="bg-success-subtle font-monospace text-success"><ins class="text-decoration-none fw-bold">${escHtml(nuevo)}</ins></td>
                        </tr>
                    `;
                }

                // JSON Crudo
                const payloadObj = {
                    delta_id: parseInt(id, 10),
                    tabla: tabla,
                    registro_id: parseInt(registro, 10),
                    campo: campo,
                    campo_legible: campoTexto,
                    valor_anterior: esSensible ? '[PROTEGIDO]' : anterior,
                    valor_nuevo: esSensible ? '[PROTEGIDO]' : nuevo,
                    usuario_app_id: usuarioId ? parseInt(usuarioId, 10) : null,
                    db_user: dbUser,
                    connection_id: connectionId,
                    ip_origen: ip,
                    fecha_registro: fecha
                };
                document.getElementById('mj-contenido').textContent = JSON.stringify(payloadObj, null, 2);
                bsModal.show();
            });
        };

        // Auto-vinculación en carga inicial
        document.querySelectorAll('.btn-ver-json').forEach(btn => window.vincularBotonVerJson(btn));
        document.querySelectorAll('.btn-ver-delta').forEach(btn => window.vincularBotonVerDelta(btn));
    });
</script>
