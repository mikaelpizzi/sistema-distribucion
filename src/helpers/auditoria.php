<?php
// src/helpers/auditoria.php
// Helper de Auditoría Inmutable WORM (Write Once, Read Many) y Compatibilidad JSON
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Registra un evento en la bitácora inmutable de auditoría (logs_auditoria).
 * Garantiza que detalles_json contenga siempre JSON válido o NULL para evitar
 * violaciones de restricción CHECK en motores MariaDB/MySQL.
 */
function registrarAuditoria(
    PDO $pdo,
    ?int $usuarioId,
    string $accion,
    string $tablaAfectada,
    ?int $registroId,
    array|string|null $detalles = []
): bool {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? 'CLI/Cron', 0, 255);

        // Sanitización y validación estricta de JSON para columnas de tipo JSON nativo
        $json = null;
        if (is_array($detalles) && !empty($detalles)) {
            $json = json_encode($detalles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                $json = json_encode(['error' => 'error_serializacion_json_auditoria']);
            }
        } elseif (is_string($detalles) && trim($detalles) !== '') {
            $trimmed = trim($detalles);
            json_decode($trimmed);
            if (json_last_error() === JSON_ERROR_NONE) {
                $json = $trimmed;
            } else {
                $json = json_encode(['mensaje' => $trimmed], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        $stmt = $pdo->prepare("
            INSERT INTO logs_auditoria (usuario_id, accion, tabla_afectada, registro_id, detalles_json, ip_origen, user_agent)
            VALUES (:usuario_id, :accion, :tabla, :registro_id, :detalles, :ip, :ua)
        ");

        return $stmt->execute([
            ':usuario_id'   => $usuarioId,
            ':accion'       => strtoupper(trim($accion)),
            ':tabla'        => strtolower(trim($tablaAfectada)),
            ':registro_id'  => $registroId,
            ':detalles'     => $json,
            ':ip'           => $ip,
            ':ua'           => $ua
        ]);
    } catch (Throwable $e) {
        error_log('[AUDITORIA ERROR]: ' . $e->getMessage());
        return false;
    }
}

/**
 * Alias explícito compatible para registrar logs de auditoría WORM.
 */
function registrarLogAuditoria(
    PDO $pdo,
    ?int $usuarioId,
    string $accion,
    string $tablaAfectada,
    ?int $registroId,
    array|string|null $detalles = []
): bool {
    return registrarAuditoria($pdo, $usuarioId, $accion, $tablaAfectada, $registroId, $detalles);
}

/**
 * Genera un resumen legible del Agente de Usuario (Navegador y Sistema Operativo).
 */
function resumirUserAgent(?string $ua): string
{
    if (!$ua || in_array($ua, ['CLI / Local', 'CLI/Cron'], true)) {
        return 'Consola / CLI';
    }

    $os = 'SO';
    if (str_contains($ua, 'Windows NT 10.0')) $os = 'Windows 10/11';
    elseif (str_contains($ua, 'Windows')) $os = 'Windows';
    elseif (str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS')) $os = 'macOS';
    elseif (str_contains($ua, 'Android')) $os = 'Android';
    elseif (str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')) $os = 'iOS';
    elseif (str_contains($ua, 'Linux')) $os = 'Linux';

    $browser = 'Navegador';
    if (str_contains($ua, 'Edg/')) $browser = 'Edge';
    elseif (str_contains($ua, 'Chrome/') && !str_contains($ua, 'Edg/')) $browser = 'Chrome';
    elseif (str_contains($ua, 'Firefox/')) $browser = 'Firefox';
    elseif (str_contains($ua, 'Safari/') && !str_contains($ua, 'Chrome')) $browser = 'Safari';
    elseif (str_contains($ua, 'curl/')) $browser = 'cURL';
    elseif (str_contains($ua, 'Postman')) $browser = 'Postman';
    elseif (str_contains($ua, 'python')) $browser = 'Python';

    return "{$browser} ({$os})";
}

/**
 * Loads entity lookup dictionaries strictly for the IDs referenced in the current audit slice.
 * Prevents full-table scans when resolving human-readable labels in audit tables and live streams.
 */
function cargarDiccionariosAuditoriaPorFilas(PDO $pdo, array $filas, bool $esDelta = false): array
{
    $diccionarios = [
        'centros'              => [],
        'recursos'             => [],
        'tipos'                => [],
        'usuarios'             => [],
        'medicamentos'         => [],
        'pacientes'            => [],
        'patologias'           => [],
        'lotes'                => [],
        'formas_farmaceuticas' => [],
    ];

    if (empty($filas)) {
        return $diccionarios;
    }

    $ids = [
        'centros'              => [],
        'recursos'             => [],
        'tipos'                => [],
        'usuarios'             => [],
        'medicamentos'         => [],
        'pacientes'            => [],
        'patologias'           => [],
        'lotes'                => [],
        'formas_farmaceuticas' => [],
    ];

    $mapaTablas = [
        'centros_salud'        => 'centros',
        'recursos_operativos'  => 'recursos',
        'tipos_centro_salud'   => 'tipos',
        'usuarios'             => 'usuarios',
        'medicamentos'         => 'medicamentos',
        'pacientes'            => 'pacientes',
        'patologias'           => 'patologias',
        'lotes_inventario'     => 'lotes',
        'formas_farmaceuticas' => 'formas_farmaceuticas',
    ];

    $mapaDetalles = [
        'centro_salud_id'       => 'centros',
        'medicamento_id'        => 'medicamentos',
        'paciente_id'           => 'pacientes',
        'patologia_id'          => 'patologias',
        'lote_id'               => 'lotes',
        'usuario_id'            => 'usuarios',
        'recurso_id'            => 'recursos',
        'tipo_centro_id'        => 'tipos',
        'forma_farmaceutica_id' => 'formas_farmaceuticas',
    ];

    foreach ($filas as $fila) {
        $tablaRaw = $esDelta ? ($fila['tabla_nombre'] ?? '') : ($fila['tabla_afectada'] ?? '');
        $tabla = strtolower(trim((string) $tablaRaw));
        $regId = isset($fila['registro_id']) && is_numeric($fila['registro_id']) ? (int) $fila['registro_id'] : 0;

        if ($regId > 0 && isset($mapaTablas[$tabla])) {
            $bucket = $mapaTablas[$tabla];
            $ids[$bucket][$regId] = $regId;
        }

        $uidRaw = $esDelta ? ($fila['usuario_app_id'] ?? null) : ($fila['usuario_id'] ?? null);
        if ($uidRaw !== null && is_numeric($uidRaw) && (int) $uidRaw > 0) {
            $uid = (int) $uidRaw;
            $ids['usuarios'][$uid] = $uid;
        }

        if (!$esDelta && !empty($fila['detalles_json'])) {
            $det = json_decode((string) $fila['detalles_json'], true);
            if (is_array($det)) {
                foreach ($mapaDetalles as $campoDet => $bucketDet) {
                    if (isset($det[$campoDet]) && is_numeric($det[$campoDet]) && (int) $det[$campoDet] > 0) {
                        $valId = (int) $det[$campoDet];
                        $ids[$bucketDet][$valId] = $valId;
                    }
                }
            }
        }
    }

    $queries = [
        'centros'              => 'SELECT id, nombre, codigo_sicm FROM centros_salud WHERE id IN (%s)',
        'recursos'             => 'SELECT id, nombre, codigo FROM recursos_operativos WHERE id IN (%s)',
        'tipos'                => 'SELECT id, nombre, codigo FROM tipos_centro_salud WHERE id IN (%s)',
        'usuarios'             => 'SELECT id, nombre, email FROM usuarios WHERE id IN (%s)',
        'medicamentos'         => 'SELECT id, nombre_generico AS nombre, concentracion FROM medicamentos WHERE id IN (%s)',
        'pacientes'            => 'SELECT id, nombre_completo AS nombre, cedula FROM pacientes WHERE id IN (%s)',
        'patologias'           => 'SELECT id, nombre, codigo_cie10 FROM patologias WHERE id IN (%s)',
        'formas_farmaceuticas' => 'SELECT id, nombre FROM formas_farmaceuticas WHERE id IN (%s)',
        'lotes'                => 'SELECT l.id, l.numero_lote AS nombre, m.nombre_generico AS medicamento FROM lotes_inventario l JOIN medicamentos m ON l.medicamento_id = m.id WHERE l.id IN (%s)',
    ];

    foreach ($queries as $key => $sqlTpl) {
        if (empty($ids[$key])) {
            continue;
        }
        $idList = array_values($ids[$key]);
        $placeholders = implode(',', array_fill(0, count($idList), '?'));
        try {
            $stmt = $pdo->prepare(sprintf($sqlTpl, $placeholders));
            $stmt->execute($idList);
            $diccionarios[$key] = $stmt->fetchAll(PDO::FETCH_UNIQUE);
        } catch (Throwable $e) {
            error_log("[AUDITORIA DICCIONARIO {$key} ERROR]: " . $e->getMessage());
        }
    }

    return $diccionarios;
}

/**
 * Traduce nombres técnicos de tablas e IDs a etiquetas descriptivas institucionales.
 */
function resolverEntidadLegible(
    string $tabla,
    ?int $registroId,
    array $detalles = [],
    array $diccionarios = []
): array {
    $tabla = strtolower(trim($tabla));
    $regId = $registroId !== null ? (int)$registroId : null;

    $nombresTablas = [
        'centros_salud'       => 'Ambulatorio',
        'recursos_operativos' => 'Medicamento / Insumo',
        'tipos_centro_salud'  => 'Tipo de Centro',
        'usuarios'            => 'Usuario del Sistema',
        'roles'               => 'Rol de Usuario',
        'seguridad'           => 'Seguridad del Sistema',
        'auditoria'           => 'Módulo de Auditoría',
        'control_sistema'     => 'Configuración del Sistema',
        'medicamentos'        => 'Fármaco / Vademécum',
        'patologias'          => 'Patología CIE-10',
        'formas_farmaceuticas'=> 'Forma Farmacéutica',
        'pacientes'           => 'Paciente / Padrón',
        'paciente_contactos'  => 'Contacto de Paciente',
        'lotes_inventario'    => 'Lote de Inventario',
        'despachos'           => 'Despacho Asistencial',
    ];
    $entidadGeneral = $nombresTablas[$tabla] ?? ucfirst(str_replace('_', ' ', $tabla ?: 'Sistema'));

    $titulo = '';
    $subtitulo = '';

    if ($tabla === 'centros_salud') {
        if ($regId && isset($diccionarios['centros'][$regId])) {
            $c = $diccionarios['centros'][$regId];
            $titulo = $c['nombre'];
            $subtitulo = 'Ambulatorio' . (!empty($c['codigo_sicm']) ? ' • ' . $c['codigo_sicm'] : '');
        } else {
            $nombre = $detalles['nombre'] ?? null;
            $titulo = $nombre ?: ($regId ? "Ambulatorio [ID: {$regId}]" : 'Ambulatorio');
            $subtitulo = $nombre ? 'Ambulatorio' : ($regId ? "Ambulatorio [ID: {$regId}]" : 'Ambulatorios');
        }
    } elseif ($tabla === 'medicamentos') {
        if ($regId && isset($diccionarios['medicamentos'][$regId])) {
            $m = $diccionarios['medicamentos'][$regId];
            $nomMed = $m['nombre'] ?? ($m['nombre_generico'] ?? '');
            $concMed = $m['concentracion'] ?? '';
            $titulo = $nomMed . (!empty($concMed) ? ' (' . $concMed . ')' : '');
            $subtitulo = 'Medicamento';
        } else {
            $nombre = $detalles['nombre_generico'] ?? ($detalles['nombre'] ?? null);
            $conc = $detalles['concentracion'] ?? '';
            $titulo = $nombre ? ($nombre . ($conc ? " ({$conc})" : '')) : ($regId ? "Medicamento [ID: {$regId}]" : 'Medicamento');
            $subtitulo = $nombre ? 'Medicamento' : ($regId ? "Medicamento [ID: {$regId}]" : 'Vademécum de Medicamentos');
        }
    } elseif ($tabla === 'patologias') {
        if ($regId && isset($diccionarios['patologias'][$regId])) {
            $p = $diccionarios['patologias'][$regId];
            $nomPat = $p['nombre'] ?? '';
            $titulo = (!empty($p['codigo_cie10']) ? '[' . $p['codigo_cie10'] . '] ' : '') . $nomPat;
            $subtitulo = 'Patología CIE-10';
        } else {
            $nombre = $detalles['nombre'] ?? null;
            $cie = $detalles['codigo_cie10'] ?? '';
            $titulo = $nombre ? (($cie ? "[{$cie}] " : '') . $nombre) : ($regId ? "Patología [ID: {$regId}]" : 'Patología');
            $subtitulo = $nombre ? 'Patología CIE-10' : ($regId ? "Patología [ID: {$regId}]" : 'Catálogo de Patologías');
        }
    } elseif ($tabla === 'formas_farmaceuticas') {
        if ($regId && isset($diccionarios['formas_farmaceuticas'][$regId])) {
            $f = $diccionarios['formas_farmaceuticas'][$regId];
            $titulo = $f['nombre'];
            $subtitulo = 'Forma Farmacéutica';
        } else {
            $nombre = $detalles['nombre'] ?? null;
            $titulo = $nombre ?: ($regId ? "Forma [ID: {$regId}]" : 'Forma Farmacéutica');
            $subtitulo = $nombre ? 'Forma Farmacéutica' : ($regId ? "Forma [ID: {$regId}]" : 'Formas Farmacéuticas');
        }
    } elseif ($tabla === 'recursos_operativos') {
        if ($regId && isset($diccionarios['recursos'][$regId])) {
            $r = $diccionarios['recursos'][$regId];
            $titulo = $r['nombre'];
            $subtitulo = 'Equipamiento' . (!empty($r['codigo']) ? ' • ' . $r['codigo'] : '');
        } else {
            $nombre = $detalles['nombre'] ?? null;
            $titulo = $nombre ?: ($regId ? "Equipamiento [ID: {$regId}]" : 'Equipamiento');
            $subtitulo = $nombre ? 'Equipamiento' : ($regId ? "Equipamiento [ID: {$regId}]" : 'Recursos Operativos');
        }
    } elseif ($tabla === 'tipos_centro_salud') {
        if ($regId && isset($diccionarios['tipos'][$regId])) {
            $t = $diccionarios['tipos'][$regId];
            $titulo = $t['nombre'];
            $subtitulo = 'Tipo de Centro';
        } else {
            $nombre = $detalles['nombre'] ?? null;
            $titulo = $nombre ?: ($regId ? "Tipo [ID: {$regId}]" : 'Tipo de Centro');
            $subtitulo = $nombre ? 'Tipo de Centro' : ($regId ? "Tipo de Centro [ID: {$regId}]" : 'Tipos de Centro');
        }
    } elseif ($tabla === 'usuarios') {
        if ($regId && isset($diccionarios['usuarios'][$regId])) {
            $u = $diccionarios['usuarios'][$regId];
            $titulo = $u['nombre'];
            $subtitulo = 'Usuario del Sistema' . (!empty($u['email']) ? ' • ' . $u['email'] : '');
        } else {
            $nombre = $detalles['nombre'] ?? ($detalles['email'] ?? null);
            $titulo = $nombre ?: ($regId ? "Usuario [ID: {$regId}]" : 'Usuario');
            $subtitulo = $nombre ? 'Usuario del Sistema' : ($regId ? "Usuario [ID: {$regId}]" : 'Usuarios');
        }
    } elseif ($tabla === 'pacientes') {
        if ($regId && isset($diccionarios['pacientes'][$regId])) {
            $p = $diccionarios['pacientes'][$regId];
            $nomPac = $p['nombre_completo'] ?? ($p['nombre'] ?? '');
            $cedPac = $p['cedula'] ?? '';
            $titulo = $nomPac . (!empty($cedPac) ? ' (' . $cedPac . ')' : '');
            $subtitulo = 'Paciente';
        } else {
            $nombre = $detalles['nombre_completo'] ?? ($detalles['nombre'] ?? null);
            $ced = $detalles['cedula'] ?? '';
            $titulo = $nombre ? ($nombre . ($ced ? " ({$ced})" : '')) : ($regId ? "Paciente [ID: {$regId}]" : 'Paciente');
            $subtitulo = $nombre ? 'Paciente' : ($regId ? "Paciente [ID: {$regId}]" : 'Padrón de Pacientes');
        }
    } elseif ($tabla === 'lotes_inventario') {
        if ($regId && isset($diccionarios['lotes'][$regId])) {
            $l = $diccionarios['lotes'][$regId];
            $numLote = $l['nombre'] ?? ($l['numero_lote'] ?? '');
            $med = $l['medicamento'] ?? '';
            $titulo = 'Lote ' . $numLote . (!empty($med) ? ' (' . $med . ')' : '');
            $subtitulo = 'Lote de Inventario';
        } else {
            $numLote = $detalles['numero_lote'] ?? ($detalles['nombre'] ?? null);
            $med = $detalles['medicamento'] ?? '';
            $titulo = $numLote ? ('Lote ' . $numLote . ($med ? " ({$med})" : '')) : ($regId ? "Lote [ID: {$regId}]" : 'Lote de Inventario');
            $subtitulo = $numLote ? 'Lote de Inventario' : ($regId ? "Lote de Inventario [ID: {$regId}]" : 'Lotes de Inventario');
        }
    } else {
        $evento = $detalles['evento'] ?? null;
        $titulo = $evento ?: ($regId ? "{$entidadGeneral} [ID: {$regId}]" : $entidadGeneral);
        $subtitulo = $evento ? $entidadGeneral : ($regId ? "{$entidadGeneral} [ID: {$regId}]" : $entidadGeneral);
    }

    // Determinamos si el título representa un nombre descriptivo real de la entidad
    $nombreDescriptivo = '';
    if ($titulo !== '' && $titulo !== $subtitulo && $titulo !== $entidadGeneral) {
        if (!preg_match('/^.+\[ID:\s*\d+\]$/u', $titulo)) {
            $nombreDescriptivo = $titulo;
        }
    }
    if ($nombreDescriptivo === '' && !empty($detalles['nombre'])) {
        $nombreDescriptivo = (string)$detalles['nombre'];
    }

    return [
        'titulo'              => $titulo,
        'subtitulo'           => $subtitulo,
        'entidad'             => $entidadGeneral,
        'nombre_corto'        => $nombreDescriptivo,
        'nombre_descriptivo'  => $nombreDescriptivo
    ];
}

/**
 * Traduce códigos crudos de acción a representaciones humanas con semántica pericial.
 * Retorna array con: texto (string), dot_class (string), badge_class (string), es_alerta (bool).
 */
function traducirAccionAuditoria(string $accion): array
{
    $accion = trim($accion);
    $upper = strtoupper($accion);

    // Mapeo directo de acciones frecuentes
    $mapa = [
        'LOGIN_EXITOSO'           => ['texto' => 'Inicio de sesión', 'dot_class' => 'text-success', 'badge_class' => 'bg-success-subtle text-success border border-success-subtle', 'es_alerta' => false],
        'INICIO_SESION'           => ['texto' => 'Inicio de sesión', 'dot_class' => 'text-success', 'badge_class' => 'bg-success-subtle text-success border border-success-subtle', 'es_alerta' => false],
        'CIERRE_SESION'           => ['texto' => 'Cierre de sesión', 'dot_class' => 'text-secondary', 'badge_class' => 'bg-light text-secondary border', 'es_alerta' => false],
        'INTENTO_LOGIN_FALLIDO'   => ['texto' => 'Intento de acceso fallido', 'dot_class' => 'text-danger', 'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle', 'es_alerta' => true],
        'INTENTO_LOGIN_RECHAZADO' => ['texto' => 'Acceso rechazado', 'dot_class' => 'text-danger', 'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle', 'es_alerta' => true],
        'ACCESO_DENEGADO'         => ['texto' => 'Acceso denegado', 'dot_class' => 'text-danger', 'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle', 'es_alerta' => true],
        'MODIFICACION_DIRECTA_BD' => ['texto' => 'Alerta: Modificación directa en BD', 'dot_class' => 'text-danger', 'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle', 'es_alerta' => true],
        'VIOLACION_REGLA_TRIGGER' => ['texto' => 'Alerta: Regla de integridad violada', 'dot_class' => 'text-danger', 'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle', 'es_alerta' => true],
        'INTENTO_DOBLE_RETIRO'    => ['texto' => 'Alerta: Intento de doble retiro', 'dot_class' => 'text-danger', 'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle', 'es_alerta' => true],
        'ERROR_GENERAL_BD'        => ['texto' => 'Error de base de datos', 'dot_class' => 'text-danger', 'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle', 'es_alerta' => true],
        'DESPACHO_FEFO'           => ['texto' => 'Despacho asistencial FEFO', 'dot_class' => 'text-primary', 'badge_class' => 'bg-primary-subtle text-primary border border-primary-subtle', 'es_alerta' => false],
        'EXPORTAR_AUDITORIA_CSV'  => ['texto' => 'Exportación pericial CSV', 'dot_class' => 'text-secondary', 'badge_class' => 'bg-light text-secondary border', 'es_alerta' => false],
    ];

    if (isset($mapa[$upper])) {
        return $mapa[$upper];
    }

    // Heurísticas de traducción por prefijo / patrón
    if (str_starts_with($upper, 'CREAR_') || str_starts_with($upper, 'REGISTRAR_')) {
        $resto = str_replace(['CREAR_', 'REGISTRAR_'], '', $upper);
        $entidad = ucwords(strtolower(str_replace('_', ' ', $resto)));
        return [
            'texto' => "Registro de {$entidad}",
            'dot_class' => 'text-success',
            'badge_class' => 'bg-success-subtle text-success border border-success-subtle',
            'es_alerta' => false
        ];
    }

    if (str_starts_with($upper, 'ACTUALIZAR_') || str_starts_with($upper, 'MODIFICAR_')) {
        $resto = str_replace(['ACTUALIZAR_', 'MODIFICAR_'], '', $upper);
        $entidad = ucwords(strtolower(str_replace('_', ' ', $resto)));
        return [
            'texto' => "Modificación de {$entidad}",
            'dot_class' => 'text-primary',
            'badge_class' => 'bg-primary-subtle text-primary border border-primary-subtle',
            'es_alerta' => false
        ];
    }

    if (str_starts_with($upper, 'DESACTIVAR_')) {
        $resto = str_replace('DESACTIVAR_', '', $upper);
        $entidad = ucwords(strtolower(str_replace('_', ' ', $resto)));
        return [
            'texto' => "Desactivación de {$entidad}",
            'dot_class' => 'text-warning',
            'badge_class' => 'bg-warning-subtle text-warning border border-warning-subtle',
            'es_alerta' => false
        ];
    }

    if (str_starts_with($upper, 'REACTIVAR_')) {
        $resto = str_replace('REACTIVAR_', '', $upper);
        $entidad = ucwords(strtolower(str_replace('_', ' ', $resto)));
        return [
            'texto' => "Reactivación de {$entidad}",
            'dot_class' => 'text-success',
            'badge_class' => 'bg-success-subtle text-success border border-success-subtle',
            'es_alerta' => false
        ];
    }

    if (str_starts_with($upper, 'ELIMINAR_') || str_starts_with($upper, 'BORRAR_')) {
        $resto = str_replace(['ELIMINAR_', 'BORRAR_'], '', $upper);
        $entidad = ucwords(strtolower(str_replace('_', ' ', $resto)));
        return [
            'texto' => "Eliminación de {$entidad}",
            'dot_class' => 'text-danger',
            'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle',
            'es_alerta' => true
        ];
    }

    $esAlerta = str_contains($upper, 'FALLID') || str_contains($upper, 'TRIGGER') || str_contains($upper, 'VIOLACION') || str_contains($upper, 'ERROR');
    return [
        'texto' => ucwords(strtolower(str_replace('_', ' ', $accion))),
        'dot_class' => $esAlerta ? 'text-danger' : 'text-secondary',
        'badge_class' => $esAlerta ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-light text-secondary border',
        'es_alerta' => $esAlerta
    ];
}

/**
 * Traduce códigos técnicos de rol a denominaciones institucionales legibles.
 */
function traducirRolAuditoria(?string $rol): string
{
    if (!$rol || trim($rol) === '') {
        return 'Sin especificar';
    }

    $clean = strtolower(trim($rol));
    $mapa = [
        'rol_admin'         => 'Administrador Central',
        'admin'             => 'Administrador Central',
        'administrador'     => 'Administrador Central',
        'rol_farmaceutico'  => 'Farmacéutico',
        'farmaceutico'      => 'Farmacéutico',
        'rol_medico'        => 'Médico',
        'medico'            => 'Médico',
        'rol_operador'      => 'Operador',
        'operador'          => 'Operador',
        'rol_auditor'       => 'Auditor Forense',
        'auditor'           => 'Auditor Forense',
        'root'              => 'Motor BD (root)',
        'salud_user'        => 'Motor BD (salud_user)',
    ];

    if (isset($mapa[$clean])) {
        return $mapa[$clean];
    }

    return ucwords(str_replace(['rol_', '_'], ['', ' '], $clean));
}

/**
 * Traduce el nombre técnico de columnas SQL a etiquetas institucionales legibles.
 */
function traducirCampoAuditoria(string $campo): string
{
    $clean = strtolower(trim($campo));
    $mapa = [
        'password_hash'            => 'Contraseña',
        'stock_minimo_sugerido'    => 'Stock mínimo',
        'activo'                   => 'Estado activo',
        'requiere_cadena_frio'     => 'Cadena de frío',
        'direccion_residencia'     => 'Dirección de residencia',
        'direccion'                => 'Dirección',
        'nombre'                   => 'Nombre',
        'nombre_generico'          => 'Nombre genérico',
        'concentracion'            => 'Concentración',
        'forma_farmaceutica_id'    => 'Forma farmacéutica',
        'tipo_centro_id'           => 'Tipo de centro',
        'tipo_documento_id'        => 'Tipo de documento',
        'codigo_sicm'              => 'Código SICM',
        'codigo'                   => 'Código',
        'codigo_cie10'             => 'Código CIE-10',
        'medico_director'          => 'Médico director',
        'horario_atencion'         => 'Horario de atención',
        'telefono_principal'       => 'Teléfono principal',
        'telefono'                 => 'Teléfono',
        'email'                    => 'Correo electrónico',
        'cedula'                   => 'Cédula de identidad',
        'fecha_nacimiento'         => 'Fecha de nacimiento',
        'sexo'                     => 'Sexo / Género',
        'numero_lote'              => 'Número de lote',
        'cantidad_actual'          => 'Cantidad actual',
        'cantidad_inicial'         => 'Cantidad inicial',
        'fecha_vencimiento'        => 'Fecha de vencimiento',
        'fecha_ingreso'            => 'Fecha de ingreso',
        'medicamento_id'           => 'Medicamento',
        'centro_salud_id'          => 'Centro de salud',
        'rol_id'                   => 'Rol de usuario',
        'matricula_sacs'           => 'Matrícula SACS',
        'estado_cuenta'            => 'Estado de cuenta',
        'dosis_mensual'            => 'Dosis mensual',
        'fecha_emision_recipe'     => 'Fecha de emisión récipe',
        'fecha_vencimiento_recipe' => 'Fecha de vencimiento récipe',
        'medico_prescriptor'       => 'Médico prescriptor',
        'patologia_id'             => 'Patología',
        'observaciones'            => 'Observaciones',
        'motivo'                   => 'Motivo',
        'intentos_fallidos'        => 'Intentos fallidos',
        'bloqueado_hasta'          => 'Bloqueado hasta',
        'ultimo_acceso'            => 'Último acceso',
        'token_recuperacion'       => 'Token de recuperación',
        'token_sesion'             => 'Token de sesión',
        'api_key'                  => 'Clave de API',
    ];

    if (isset($mapa[$clean])) {
        return $mapa[$clean];
    }

    return ucfirst(str_replace('_', ' ', $clean));
}

/**
 * Determina si un campo o valor contiene credenciales sensibles que deben ser protegidas visualmente.
 */
function esCampoCredencialSensible(string $campo, ?string $valAnt = null, ?string $valDes = null): bool
{
    $clean = strtolower(trim($campo));
    if (in_array($clean, ['password_hash', 'password', 'clave', 'token', 'token_recuperacion', 'token_sesion', 'api_key', 'secret'], true)) {
        return true;
    }
    if (str_contains($clean, 'password') || str_contains($clean, 'token') || str_contains($clean, 'secret')) {
        return true;
    }
    if ($valAnt !== null && (str_contains($valAnt, '[REDACTED]') || str_contains($valAnt, '[CREDENCIAL_ACTUALIZADA]') || str_contains($valAnt, '[PROTEGIDO]'))) {
        return true;
    }
    if ($valDes !== null && (str_contains($valDes, '[REDACTED]') || str_contains($valDes, '[CREDENCIAL_ACTUALIZADA]') || str_contains($valDes, '[PROTEGIDO]'))) {
        return true;
    }
    return false;
}

/**
 * Traduce valores técnicos booleanos o nulos a representaciones legibles institucionales.
 */
function formatearValorAuditoria(string $campo, ?string $valor): string
{
    if ($valor === null || $valor === '' || $valor === '(Vacío)') {
        return '(Vacío)';
    }

    $c = strtolower(trim($campo));
    $v = trim($valor);

    // Campos booleanos estandarizados
    $camposBooleanos = ['activo', 'requiere_cadena_frio', 'es_emergencia', 'verificado', 'notificado'];
    if (in_array($c, $camposBooleanos, true) || str_starts_with($c, 'es_') || str_starts_with($c, 'tiene_')) {
        if ($v === '1' || strtolower($v) === 'true') {
            return 'Sí';
        }
        if ($v === '0' || strtolower($v) === 'false') {
            return 'No';
        }
    }

    return $valor;
}

/**
 * Renderiza el indicador de evento con punto de color y espaciado consistente.
 */
function renderizarIndicadorEvento(array $infoAccion): string
{
    $dotClass = htmlspecialchars($infoAccion['dot_class'] ?? 'text-secondary');
    $texto = htmlspecialchars($infoAccion['texto'] ?? '');
    return '<span class="d-inline-flex align-items-center fw-semibold text-dark" style="font-size: 0.8rem; gap: 6px;"><span class="' . $dotClass . '" style="font-size: 0.65rem; margin-right: 6px;">●</span>' . $texto . '</span>';
}




