<?php
// src/buscar_catalogo.php
// Endpoint AJAX ligero para búsqueda paginada/acotada en catálogos grandes
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/auth.php';

$pdo = getDB();
requerirAutenticacion($pdo);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$tipo = trim(inputStr($_GET, 'tipo'));
$q = trim(inputStr($_GET, 'q'));
$like = '%' . escapeLike($q) . '%';
$results = [];

// Enforce per-catalog RBAC permissions to prevent unauthorized enumeration
$permisoCatalogo = match ($tipo) {
    'pacientes' => tienePermiso('PACIENTES_VER') || tienePermiso('RECIPES_VER') || tienePermiso('RECIPES_GESTIONAR') || tienePermiso('DESP_PROCESAR'),
    'medicamentos' => tienePermiso('MED_VER') || tienePermiso('INV_VER') || tienePermiso('RECIPES_VER') || tienePermiso('RECIPES_GESTIONAR'),
    'medicos', 'patologias' => tienePermiso('MAESTRAS_GESTIONAR') || tienePermiso('RECIPES_VER') || tienePermiso('RECIPES_GESTIONAR'),
    default => true,
};
if (!$permisoCatalogo) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error'   => 'Acceso denegado: No posee permisos para consultar este catálogo.',
        'results' => []
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if ($tipo === 'pacientes') {
        $sql = "
            SELECT p.id, p.cedula, td.codigo AS tipo_doc_codigo, p.nombre_completo
            FROM pacientes p
            LEFT JOIN tipos_documento td ON p.tipo_documento_id = td.id
        ";
        $params = [];
        if ($q !== '') {
            $sql .= " WHERE p.cedula LIKE :q1 OR p.nombre_completo LIKE :q2 ";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        $sql .= " ORDER BY p.nombre_completo ASC LIMIT 30";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $doc = $row['tipo_doc_codigo'] ?: 'V';
            $results[] = [
                'value' => (string) $row['id'],
                'text'  => "{$doc}-{$row['cedula']} — {$row['nombre_completo']}"
            ];
        }
    } elseif ($tipo === 'medicamentos') {
        $sql = "
            SELECT m.id, m.nombre_generico, m.concentracion, ff.nombre AS forma_nombre, m.requiere_cadena_frio
            FROM medicamentos m
            LEFT JOIN formas_farmaceuticas ff ON m.forma_farmaceutica_id = ff.id
            WHERE m.activo = 1
        ";
        $params = [];
        if ($q !== '') {
            $sql .= " AND (m.nombre_generico LIKE :q1 OR m.concentracion LIKE :q2 OR ff.nombre LIKE :q3) ";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }
        $sql .= " ORDER BY m.nombre_generico ASC LIMIT 30";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $forma = !empty($row['forma_nombre']) ? " — {$row['forma_nombre']}" : '';
            $results[] = [
                'value'     => (string) $row['id'],
                'text'      => "{$row['nombre_generico']} ({$row['concentracion']}){$forma}",
                'data_frio' => (int) $row['requiere_cadena_frio']
            ];
        }
    } elseif ($tipo === 'medicos') {
        $sql = "
            SELECT id, nombres, apellidos, matricula_mpps, especialidad
            FROM medicos
            WHERE activo = 1
        ";
        $params = [];
        if ($q !== '') {
            $sql .= " AND (nombres LIKE :q1 OR apellidos LIKE :q2 OR matricula_mpps LIKE :q3 OR especialidad LIKE :q4 OR CONCAT(nombres, ' ', apellidos) LIKE :q5) ";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }
        $sql .= " ORDER BY apellidos ASC, nombres ASC LIMIT 30";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $results[] = [
                'value' => (string) $row['id'],
                'text'  => "Dr(a). {$row['nombres']} {$row['apellidos']} — Matrícula: {$row['matricula_mpps']} ({$row['especialidad']})"
            ];
        }
    } elseif ($tipo === 'patologias') {
        $sql = "
            SELECT p.id, p.codigo_cie10, p.nombre, p.cronica,
                   cp.codigo AS clasificacion_codigo, cp.es_recurrente_mensual
            FROM patologias p
            LEFT JOIN clasificaciones_patologia cp ON p.clasificacion_id = cp.id
            WHERE p.activo = 1
        ";
        $params = [];
        if ($q !== '') {
            $sql .= " AND (p.codigo_cie10 LIKE :q1 OR p.nombre LIKE :q2) ";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $sql .= " ORDER BY (p.codigo_cie10 = :exact) DESC, (p.codigo_cie10 LIKE :prefix) DESC, p.nombre ASC LIMIT 25";
            $params[':exact'] = strtoupper($q);
            $params[':prefix'] = escapeLike(strtoupper($q)) . '%';
        } else {
            $sql .= " ORDER BY p.nombre ASC LIMIT 25";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cie = !empty($row['codigo_cie10']) ? $row['codigo_cie10'] : 'S/C';
            $results[] = [
                'value'                 => (string) $row['id'],
                'text'                  => "[{$cie}] {$row['nombre']}",
                'cronica'               => (int) $row['cronica'],
                'clasificacion_codigo'  => $row['clasificacion_codigo'] ?? null,
                'es_recurrente_mensual' => isset($row['es_recurrente_mensual']) ? (int) $row['es_recurrente_mensual'] : null,
            ];
        }
    } elseif ($tipo === 'patologias_tabla') {
        if (!tienePermiso('MAESTRAS_GESTIONAR')) {
            http_response_code(403);
            echo json_encode(['error' => 'Acceso denegado.']);
            exit;
        }
        $clasifId = filter_input(INPUT_GET, 'clasificacion_id', FILTER_VALIDATE_INT);
        $estado = inputStr($_GET, 'estado', 'todos');
        $pagina = max(1, (int) ($_GET['p'] ?? 1));
        $limite = 10;

        $where = [];
        $params = [];
        if ($estado === 'activos') {
            $where[] = 'p.activo = 1';
        } elseif ($estado === 'inactivos') {
            $where[] = 'p.activo = 0';
        }
        if ($clasifId && $clasifId > 0) {
            $where[] = 'p.clasificacion_id = :clasif_id';
            $params[':clasif_id'] = $clasifId;
        }
        if ($q !== '') {
            $where[] = '(p.codigo_cie10 LIKE :q1 OR p.nombre LIKE :q2)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM patologias p {$whereSql}");
        $stmtCnt->execute($params);
        $totalFiltrado = (int) $stmtCnt->fetchColumn();
        $totalPaginas = max(1, (int) ceil($totalFiltrado / $limite));
        $pagina = min($pagina, $totalPaginas);
        $offset = ($pagina - 1) * $limite;

        $orderSql = $q !== ''
            ? 'ORDER BY (p.codigo_cie10 = :exact) DESC, (p.codigo_cie10 LIKE :prefix) DESC, p.activo DESC, p.nombre ASC'
            : 'ORDER BY p.activo DESC, p.nombre ASC';

        $stmtTab = $pdo->prepare("
            SELECT p.id, p.codigo_cie10, p.nombre, p.descripcion, p.clasificacion_id,
                   cp.nombre AS clasificacion_nombre, cp.es_recurrente_mensual, p.cronica, p.activo
            FROM patologias p
            LEFT JOIN clasificaciones_patologia cp ON cp.id = p.clasificacion_id
            {$whereSql}
            {$orderSql}
            LIMIT :lim OFFSET :off
        ");
        foreach ($params as $k => $v) {
            $stmtTab->bindValue($k, $v);
        }
        if ($q !== '') {
            $stmtTab->bindValue(':exact', strtoupper($q));
            $stmtTab->bindValue(':prefix', escapeLike(strtoupper($q)) . '%');
        }
        $stmtTab->bindValue(':lim', $limite, PDO::PARAM_INT);
        $stmtTab->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmtTab->execute();

        $rows = [];
        foreach ($stmtTab->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $desc = (string) ($r['descripcion'] ?? '');
            $cieCode = (string) ($r['codigo_cie10'] ?? '');
            if ($desc !== '' && str_starts_with($desc, 'Categoría CIE-10 ')) {
                $desc = '';
            }
            $rows[] = [
                'id'                   => (int) $r['id'],
                'codigo_cie10'         => $cieCode,
                'nombre'               => (string) $r['nombre'],
                'descripcion'          => $desc,
                'clasificacion_id'     => (int) ($r['clasificacion_id'] ?? 0),
                'clasificacion_nombre' => (string) ($r['clasificacion_nombre'] ?? ''),
                'es_recurrente'        => ((int) ($r['es_recurrente_mensual'] ?? 0) === 1) || ((int) ($r['cronica'] ?? 0) === 1 && empty($r['clasificacion_id'])),
                'cronica'              => (int) $r['cronica'],
                'activo'               => (int) $r['activo'],
            ];
        }

        echo json_encode([
            'rows'          => $rows,
            'totalFiltrado' => $totalFiltrado,
            'pagina'        => $pagina,
            'totalPaginas'  => $totalPaginas,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error'   => 'Tipo de catálogo no válido.',
            'results' => []
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'success' => true,
        'results' => $results
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Error al consultar el catálogo.',
        'results' => []
    ], JSON_UNESCAPED_UNICODE);
}
