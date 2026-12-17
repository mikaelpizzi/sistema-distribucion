<?php
// src/views/tabs/tab_maestras.php
// SICM | Modulo Autosuficiente: Catalogos Maestros y Matriz RBAC
declare(strict_types=1);

$moduloNombre = 'Catálogos Maestros';
$seccionNombre = 'Administración Central';

// 1. Tipos de Centro de Salud (Integridad referencial con ambulatorios)
$tiposCentro = $pdo->query("
    SELECT t.id, t.codigo, t.nombre, t.descripcion, t.activo, COUNT(cs.id) AS total_centros
    FROM tipos_centro_salud t
    LEFT JOIN centros_salud cs ON cs.tipo_centro_id = t.id
    GROUP BY t.id, t.codigo, t.nombre, t.descripcion, t.activo
    ORDER BY t.id ASC
")->fetchAll();

// 2. Equipamiento y Recursos Operativos
$todosRecursos = $pdo->query("
    SELECT r.id, r.codigo, r.nombre, r.descripcion, r.activo, COUNT(cr.centro_salud_id) AS total_centros
    FROM recursos_operativos r
    LEFT JOIN centro_recursos cr ON cr.recurso_id = r.id
    GROUP BY r.id, r.codigo, r.nombre, r.descripcion, r.activo
    ORDER BY r.id ASC
")->fetchAll();

// 3. Tipos de Documento de Identidad Oficiales
$tiposDocumento = $pdo->query("
    SELECT td.id, td.codigo, td.nombre, td.activo, COUNT(p.id) AS total_pacientes
    FROM tipos_documento td
    LEFT JOIN pacientes p ON p.tipo_documento_id = td.id
    GROUP BY td.id, td.codigo, td.nombre, td.activo
    ORDER BY td.id ASC
")->fetchAll();

// 4. Atributos Farmacologicos Normalizados (3FN - N:M)
$atributosFarmacologicos = $pdo->query("
    SELECT af.id, af.codigo, af.nombre, af.descripcion, af.icono, af.color_badge, af.activo, COUNT(ma.medicamento_id) AS total_medicamentos
    FROM atributos_farmacologicos af
    LEFT JOIN medicamento_atributos ma ON ma.atributo_id = af.id
    GROUP BY af.id, af.codigo, af.nombre, af.descripcion, af.icono, af.color_badge, af.activo
    ORDER BY af.id ASC
")->fetchAll();

// 4b. Formas Farmacéuticas y Presentaciones (Integridad referencial con vademécum)
$formasFarmaceuticas = $pdo->query("
    SELECT ff.id, ff.nombre, COUNT(m.id) AS total_medicamentos
    FROM formas_farmaceuticas ff
    LEFT JOIN medicamentos m ON m.forma_farmaceutica_id = ff.id
    GROUP BY ff.id, ff.nombre
    ORDER BY ff.nombre ASC
")->fetchAll();
$totalFormasFarmaceuticas = count($formasFarmaceuticas);

// 5. Clasificaciones de Patologias
$clasificacionesPatologia = $pdo->query("
    SELECT cp.id, cp.codigo, cp.nombre, cp.descripcion, cp.es_recurrente_mensual, cp.activo, COUNT(p.id) AS total_patologias
    FROM clasificaciones_patologia cp
    LEFT JOIN patologias p ON p.clasificacion_id = cp.id
    GROUP BY cp.id, cp.codigo, cp.nombre, cp.descripcion, cp.es_recurrente_mensual, cp.activo
    ORDER BY cp.id ASC
")->fetchAll();

// 5b. Patologías y Diagnósticos Clínicos (CIE-10, paginado)
$kpiPat = $pdo->query("
    SELECT COUNT(*) AS total,
           SUM(CASE WHEN activo = 1 THEN 1 ELSE 0 END) AS activas
    FROM patologias
")->fetch(PDO::FETCH_ASSOC) ?: [];
$totalPatologias = (int) ($kpiPat['total'] ?? 0);
$totalPatologiasActivas = (int) ($kpiPat['activas'] ?? 0);

$limitePat = 10;
$paginaPat = max(1, (int) ($_GET['p_pat'] ?? 1));
$totalPaginasPat = max(1, (int) ceil($totalPatologias / $limitePat));
$paginaPat = min($paginaPat, $totalPaginasPat);
$offsetPat = ($paginaPat - 1) * $limitePat;

$stmtPat = $pdo->prepare("
    SELECT p.id, p.codigo_cie10, p.nombre, p.descripcion, p.clasificacion_id,
           cp.nombre AS clasificacion_nombre, cp.codigo AS clasificacion_codigo,
           cp.es_recurrente_mensual, p.cronica, p.activo
    FROM patologias p
    LEFT JOIN clasificaciones_patologia cp ON cp.id = p.clasificacion_id
    ORDER BY p.activo DESC, p.nombre ASC
    LIMIT :lim OFFSET :off
");
$stmtPat->bindValue(':lim', $limitePat, PDO::PARAM_INT);
$stmtPat->bindValue(':off', $offsetPat, PDO::PARAM_INT);
$stmtPat->execute();
$patologias = $stmtPat->fetchAll();

// 6. Padron de Medicos Prescriptores Acreditados (paginado)
$totalMedicos = (int) $pdo->query("SELECT COUNT(*) FROM medicos")->fetchColumn();

$limiteMedDoc = 20;
$paginaMedDoc = max(1, (int) ($_GET['p_med_doc'] ?? 1));
$totalPaginasMedDoc = max(1, (int) ceil($totalMedicos / $limiteMedDoc));
$paginaMedDoc = min($paginaMedDoc, $totalPaginasMedDoc);
$offsetMedDoc = ($paginaMedDoc - 1) * $limiteMedDoc;

$stmtMedDocs = $pdo->prepare("
    SELECT m.id, m.nombres, m.apellidos, m.matricula_mpps, m.especialidad, m.telefono, m.activo, m.created_at,
           COUNT(t.id) AS total_recipes
    FROM medicos m
    LEFT JOIN tratamientos_autorizados t ON t.medico_id = m.id
    GROUP BY m.id, m.nombres, m.apellidos, m.matricula_mpps, m.especialidad, m.telefono, m.activo, m.created_at
    ORDER BY m.activo DESC, m.apellidos ASC, m.nombres ASC
    LIMIT :lim OFFSET :off
");
$stmtMedDocs->bindValue(':lim', $limiteMedDoc, PDO::PARAM_INT);
$stmtMedDocs->bindValue(':off', $offsetMedDoc, PDO::PARAM_INT);
$stmtMedDocs->execute();
$todosMedicos = $stmtMedDocs->fetchAll();

// 7. Gestion Dinamica de Roles RBAC y Matriz de Permisos
$todosRoles = $pdo->query("
    SELECT r.id, r.nombre, r.es_personalizado, r.descripcion, 
           COUNT(DISTINCT u.id) AS total_usuarios, 
           COUNT(DISTINCT rp.permiso_id) AS total_permisos 
    FROM roles r 
    LEFT JOIN usuarios u ON u.rol_id = r.id 
    LEFT JOIN rol_permisos rp ON rp.rol_id = r.id 
    GROUP BY r.id, r.nombre, r.es_personalizado, r.descripcion 
    ORDER BY r.id ASC
")->fetchAll();

$permisosCatalogo = $pdo->query("
    SELECT p.id, p.codigo, p.nombre, p.descripcion, m.id AS modulo_id, m.nombre AS modulo_nombre 
    FROM permisos p 
    JOIN modulos_sistema m ON p.modulo_id = m.id 
    ORDER BY m.id ASC, p.id ASC
")->fetchAll();

$totalPermisosCatalogo = count($permisosCatalogo);

$rolPermisosRaw = $pdo->query("SELECT rol_id, permiso_id FROM rol_permisos")->fetchAll();
$matrizRolPermisos = [];
foreach ($rolPermisosRaw as $rp) {
    $matrizRolPermisos[(int) $rp['rol_id']][(int) $rp['permiso_id']] = true;
}

$esUsuarioAdmin = !empty($esAdmin);
$misPermisosUsuario = [];
if (!empty($usuario['rol_id'])) {
    $misPermisosUsuario = $matrizRolPermisos[(int) $usuario['rol_id']] ?? [];
}

$permisosPorModulo = [];
foreach ($permisosCatalogo as $p) {
    $permisosPorModulo[$p['modulo_nombre']][] = $p;
}
?>

<!-- Navegación Maestro-Detalle Split-View (Estilo GitHub Settings) -->
<div class="row g-4">
    <!-- Columna izquierda: Submenú vertical -->
    <div class="col-lg-3 col-xl-2">
        <div class="settings-sidebar">
            <!-- SEGURIDAD Y CONTROL -->
            <div class="settings-nav-group mb-3">
                <div class="settings-nav-heading">SEGURIDAD Y CONTROL</div>
                <nav class="nav flex-column gap-1">
                    <a href="#sec-roles" class="settings-nav-item active" data-tab="sec-roles">
                        <span>Roles y Permisos</span>
                        <span class="settings-nav-count"><?= count($todosRoles) ?></span>
                    </a>
                </nav>
            </div>

            <!-- INFRAESTRUCTURA SANITARIA -->
            <div class="settings-nav-group mb-3">
                <div class="settings-nav-heading">INFRAESTRUCTURA SANITARIA</div>
                <nav class="nav flex-column gap-1">
                    <a href="#sec-tipos-centro" class="settings-nav-item" data-tab="sec-tipos-centro">
                        <span>Tipos de Centro</span>
                        <span class="settings-nav-count"><?= count($tiposCentro) ?></span>
                    </a>
                    <a href="#sec-equipamiento" class="settings-nav-item" data-tab="sec-equipamiento">
                        <span>Equipamiento</span>
                        <span class="settings-nav-count"><?= count($todosRecursos) ?></span>
                    </a>
                </nav>
            </div>

            <!-- CLÍNICA Y PARÁMETROS -->
            <div class="settings-nav-group mb-3">
                <div class="settings-nav-heading">CLÍNICA Y PARÁMETROS</div>
                <nav class="nav flex-column gap-1">
                    <a href="#sec-documentos" class="settings-nav-item" data-tab="sec-documentos">
                        <span>Documentos de Identidad</span>
                        <span class="settings-nav-count"><?= count($tiposDocumento) ?></span>
                    </a>
                    <a href="#sec-formas" class="settings-nav-item" data-tab="sec-formas">
                        <span>Formas Farmacéuticas</span>
                        <span class="settings-nav-count"><?= $totalFormasFarmaceuticas ?></span>
                    </a>
                    <a href="#sec-atributos" class="settings-nav-item" data-tab="sec-atributos">
                        <span>Atributos Farmacológicos</span>
                        <span class="settings-nav-count"><?= count($atributosFarmacologicos) ?></span>
                    </a>
                    <a href="#sec-patologias" class="settings-nav-item" data-tab="sec-patologias">
                        <span>Patologías y CIE-10</span>
                        <span class="settings-nav-count"><?= $totalPatologias ?></span>
                    </a>
                    <a href="#sec-medicos" class="settings-nav-item" data-tab="sec-medicos">
                        <span>Padrón de Médicos</span>
                        <span class="settings-nav-count"><?= $totalMedicos ?></span>
                    </a>
                </nav>
            </div>
        </div>
    </div>

    <!-- Columna derecha: Lienzo de detalle con la tarjeta blanca compacta del catálogo activo -->
    <div class="col-lg-9 col-xl-10">
        <div class="contenedor-vistas-catalogos">

            <!-- ======================================================================= -->
            <!-- 1. ROLES OPERATIVOS Y MATRIZ RBAC                                       -->
            <!-- ======================================================================= -->
            <section id="sec-roles" class="seccion-catalogo active">
                <div class="card border-light-subtle shadow-sm bg-white mb-4">
                    <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="fw-bold text-dark m-0">Roles Operativos y Matriz de Permisos</h6>
                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= count($todosRoles) ?> roles definidos</span>
                        </div>
                        <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearRol">
                            + Nuevo rol
                        </button>
                    </div>
                    <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                        Administración de perfiles institucionales y asignación de permisos para los operadores de la red de salud municipal.
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm sicm-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 200px;">Rol Operativo</th>
                                    <th style="width: 130px;">Tipo</th>
                                    <th>Descripción Institucional</th>
                                    <th style="width: 130px;" class="text-center">Operadores</th>
                                    <th style="width: 110px;" class="text-center">Permisos</th>
                                    <th style="width: 150px;" class="text-end pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($todosRoles as $r): ?>
                                    <?php
                                        $rolNombreHumano = match ($r['nombre']) {
                                            'rol_admin' => 'Administrador Central',
                                            'rol_farmaceuta' => 'Farmacéutico Operador',
                                            'rol_auditor' => 'Auditor Sanitario',
                                            default => str_starts_with($r['nombre'], 'rol_')
                                                ? ucwords(str_replace('_', ' ', substr($r['nombre'], 4)))
                                                : ucwords(str_replace('_', ' ', $r['nombre']))
                                        };
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($rolNombreHumano) ?></div>
                                            <div style="font-size: 0.72rem; color: #94A3B8; font-family: monospace;"><?= htmlspecialchars($r['nombre']) ?></div>
                                        </td>
                                        <td>
                                            <?php if ((int) $r['es_personalizado'] === 0): ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Sistema</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border">Personalizado</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small text-muted"><?= htmlspecialchars($r['descripcion'] ?? 'Sin descripción') ?></td>
                                        <td class="text-center">
                                            <?php $totalUsr = (int) $r['total_usuarios']; ?>
                                            <?php if ($totalUsr > 0): ?>
                                                <a href="index.php?tab=usuarios&rol_u=<?= (int) $r['id'] ?>" class="text-decoration-none text-dark small">
                                                    <?= $totalUsr ?> <?= $totalUsr === 1 ? 'operador' : 'operadores' ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted small" style="font-size: 0.75rem;">0 operadores</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-light text-dark border font-monospace">
                                                <?= (int) $r['total_permisos'] ?> / <?= $totalPermisosCatalogo ?>
                                            </span>
                                        </td>
                                        <td class="text-end pe-3">
                                            <div class="d-flex justify-content-end align-items-center gap-1">
                                                <?php if ((int) $r['id'] === 1): ?>
                                                    <button type="button" class="btn-ghost-action text-secondary" data-bs-toggle="modal" data-bs-target="#modalPermisosRol1" title="Ver Alcance Inmutable del Administrador Central">
                                                        Ver alcance
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" class="btn-ghost-action text-primary" data-bs-toggle="modal" data-bs-target="#modalPermisosRol<?= (int) $r['id'] ?>" title="Modificar Matriz de Permisos">
                                                        Permisos
                                                    </button>
                                                <?php endif; ?>

                                                <?php if ((int) $r['es_personalizado'] === 1 && (int) $r['total_usuarios'] === 0): ?>
                                                    <form method="POST" action="procesar.php" class="d-inline" data-confirm="¿Confirma la eliminación definitiva del rol personalizado <?= htmlspecialchars($r['nombre'], ENT_QUOTES, 'UTF-8') ?>?">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="accion" value="eliminar_rol">
                                                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                                        <button type="submit" class="btn-ghost-action text-danger" title="Eliminar Rol sin operadores vinculados">
                                                            Eliminar
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

    <!-- ======================================================================= -->
    <!-- 2. TIPOS DE CENTRO DE SALUD                                             -->
    <!-- ======================================================================= -->
    <section id="sec-tipos-centro" class="seccion-catalogo">
        <div class="card border-light-subtle shadow-sm bg-white mb-4">
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold text-dark m-0">Tipos de Centro de Salud</h6>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= count($tiposCentro) ?> clasificaciones</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearTipoCentro">
                    <i class="bi bi-plus-lg"></i> Registrar Tipo de Centro
                </button>
            </div>
            <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                Define las clasificaciones y niveles de atención asistencial disponibles para los ambulatorios de la red de salud municipal.
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm sicm-table mb-0">
                    <thead>
                        <tr>
                            <th style="width: 140px;">Código</th>
                            <th>Denominación Asistencial</th>
                            <th style="width: 160px;">Centros Vinculados</th>
                            <th style="width: 100px;">Estado</th>
                            <th style="width: 160px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tiposCentro as $t): ?>
                            <tr>
                                <td><span class="code-tag font-monospace"><?= htmlspecialchars($t['codigo']) ?></span></td>
                                <td class="fw-semibold text-dark">
                                    <?= htmlspecialchars($t['nombre']) ?>
                                    <?php if (!empty($t['descripcion'])): ?>
                                        <div class="text-muted small fw-normal" style="font-size: 0.70rem;"><?= htmlspecialchars($t['descripcion']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $t['total_centros'] > 0): ?>
                                        <span class="badge bg-light text-primary border">
                                            <?= (int) $t['total_centros'] ?> <?= (int) $t['total_centros'] === 1 ? 'ambulatorio' : 'ambulatorios' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small" style="font-size: 0.72rem;">0 ambulatorios</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $t['activo'] === 1): ?>
                                        <span class="badge badge-status-active">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-status-inactive">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-flex justify-content-end align-items-center gap-1">
                                        <button type="button" class="btn-ghost-action me-1 btn-edit-tipo-centro"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditTipoCentro"
                                            data-id="<?= (int) $t['id'] ?>"
                                            data-codigo="<?= htmlspecialchars($t['codigo'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-nombre="<?= htmlspecialchars($t['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-descripcion="<?= htmlspecialchars($t['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" data-confirm="¿Confirma cambiar el estado de este tipo de centro?">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="accion" value="toggle_tipo_centro">
                                            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                            <input type="hidden" name="estado" value="<?= (int) $t['activo'] === 1 ? '0' : '1' ?>">
                                            <button type="submit" class="btn-ghost-action text-secondary">
                                                <?= (int) $t['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- ======================================================================= -->
    <!-- 3. EQUIPAMIENTO Y RECURSOS OPERATIVOS                                    -->
    <!-- ======================================================================= -->
    <section id="sec-equipamiento" class="seccion-catalogo">
        <div class="card border-light-subtle shadow-sm bg-white mb-4">
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold text-dark m-0">Equipamiento y Capacidades Operativas</h6>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= count($todosRecursos) ?> capacidades</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearRecurso">
                    <i class="bi bi-plus-lg"></i> Registrar Equipamiento
                </button>
            </div>
            <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                Registra las capacidades e instalaciones técnicas asignables a cada centro de salud (cadena de frío, energía de emergencia, ambulancias, telecomunicaciones).
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm sicm-table mb-0">
                    <thead>
                        <tr>
                            <th style="width: 140px;">Código</th>
                            <th>Equipamiento / Recurso</th>
                            <th style="width: 160px;">Centros Vinculados</th>
                            <th style="width: 100px;">Estado</th>
                            <th style="width: 160px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($todosRecursos as $r): ?>
                            <tr>
                                <td><span class="code-tag font-monospace"><?= htmlspecialchars($r['codigo']) ?></span></td>
                                <td class="fw-semibold text-dark">
                                    <?= htmlspecialchars($r['nombre']) ?>
                                    <?php if (!empty($r['descripcion'])): ?>
                                        <div class="text-muted small fw-normal" style="font-size: 0.70rem;"><?= htmlspecialchars($r['descripcion']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $r['total_centros'] > 0): ?>
                                        <span class="badge bg-light text-primary border">
                                            <?= (int) $r['total_centros'] ?> <?= (int) $r['total_centros'] === 1 ? 'ambulatorio' : 'ambulatorios' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small" style="font-size: 0.72rem;">0 centros</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $r['activo'] === 1): ?>
                                        <span class="badge badge-status-active">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-status-inactive">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-flex justify-content-end align-items-center gap-1">
                                        <button type="button" class="btn-ghost-action me-1 btn-edit-recurso"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditRecurso"
                                            data-id="<?= (int) $r['id'] ?>"
                                            data-codigo="<?= htmlspecialchars($r['codigo'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-nombre="<?= htmlspecialchars($r['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-descripcion="<?= htmlspecialchars($r['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" data-confirm="¿Confirma cambiar el estado de este equipamiento/recurso?">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="accion" value="toggle_recurso">
                                            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                            <input type="hidden" name="estado" value="<?= (int) $r['activo'] === 1 ? '0' : '1' ?>">
                                            <button type="submit" class="btn-ghost-action text-secondary">
                                                <?= (int) $r['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- ======================================================================= -->
    <!-- 4. TIPOS DE DOCUMENTO DE IDENTIDAD OFICIALES                            -->
    <!-- ======================================================================= -->
    <section id="sec-documentos" class="seccion-catalogo">
        <div class="card border-light-subtle shadow-sm bg-white mb-4">
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold text-dark m-0">Tipos de Documento de Identidad</h6>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= count($tiposDocumento) ?> tipos oficiales</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearTipoDoc">
                    <i class="bi bi-plus-lg"></i> Registrar Documento
                </button>
            </div>
            <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                Catálogo institucional configurable para los documentos de identidad admitidos en el padrón de pacientes (V, E, P, DNI, RUT, Cédula Extranjera).
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm sicm-table mb-0">
                    <thead>
                        <tr>
                            <th style="width: 120px;">Código</th>
                            <th>Denominación Oficial</th>
                            <th style="width: 160px;">Pacientes Registrados</th>
                            <th style="width: 100px;">Estado</th>
                            <th style="width: 160px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tiposDocumento as $td): ?>
                            <tr>
                                <td><span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($td['codigo']) ?></span></td>
                                <td class="fw-semibold text-dark"><?= htmlspecialchars($td['nombre']) ?></td>
                                <td>
                                    <?php if ((int) $td['total_pacientes'] > 0): ?>
                                        <span class="badge bg-light text-primary border">
                                            <?= (int) $td['total_pacientes'] ?> <?= (int) $td['total_pacientes'] === 1 ? 'paciente' : 'pacientes' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small" style="font-size: 0.72rem;">0 pacientes</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $td['activo'] === 1): ?>
                                        <span class="badge badge-status-active">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-status-inactive">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-flex justify-content-end align-items-center gap-1">
                                        <button type="button" class="btn-ghost-action me-1 btn-edit-doc"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditDoc"
                                            data-id="<?= (int) $td['id'] ?>"
                                            data-codigo="<?= htmlspecialchars($td['codigo'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-nombre="<?= htmlspecialchars($td['nombre'], ENT_QUOTES, 'UTF-8') ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" data-confirm="¿Confirma cambiar el estado de este tipo de documento?">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="accion" value="toggle_tipo_documento">
                                            <input type="hidden" name="id" value="<?= (int) $td['id'] ?>">
                                            <input type="hidden" name="estado" value="<?= (int) $td['activo'] === 1 ? '0' : '1' ?>">
                                            <button type="submit" class="btn-ghost-action text-secondary">
                                                <?= (int) $td['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- ======================================================================= -->
    <!-- 4b. FORMAS FARMACÉUTICAS Y PRESENTACIONES                                -->
    <!-- ======================================================================= -->
    <section id="sec-formas" class="seccion-catalogo">
        <div class="card border-light-subtle shadow-sm bg-white mb-4">
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold text-dark m-0">Formas Farmacéuticas y Presentaciones</h6>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= $totalFormasFarmaceuticas ?> presentaciones</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearForma">
                    <i class="bi bi-plus-lg"></i> Registrar Forma
                </button>
            </div>
            <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                Catálogo de formatos físicos y vías farmacéuticas para la dosificación y administración de principios activos en la red municipal.
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm sicm-table mb-0">
                    <thead>
                        <tr>
                            <th>Presentación Farmacéutica</th>
                            <th style="width: 180px;" class="text-center">Fármacos Vinculados</th>
                            <th style="width: 150px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($formasFarmaceuticas)): ?>
                            <tr>
                                <td colspan="3" class="text-center text-muted py-4">No se han registrado formas farmacéuticas.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($formasFarmaceuticas as $f): ?>
                                <tr>
                                    <td class="fw-semibold text-dark">
                                        <i class="bi bi-capsule text-primary me-1"></i>
                                        <?= htmlspecialchars($f['nombre']) ?>
                                    </td>
                                    <td class="text-center">
                                        <?php $totM = (int) $f['total_medicamentos']; ?>
                                        <?php if ($totM > 0): ?>
                                            <span class="badge bg-light text-primary border font-monospace">
                                                <?= $totM ?> <?= $totM === 1 ? 'fármaco' : 'fármacos' ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small" style="font-size: 0.72rem;">0 fármacos</span>
                                       <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-3">
                                        <div class="d-flex justify-content-end align-items-center gap-1">
                                            <button type="button" class="btn-ghost-action btn-edit-forma"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalEditForma"
                                                data-id="<?= (int) $f['id'] ?>"
                                                data-nombre="<?= htmlspecialchars($f['nombre'], ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="bi bi-pencil me-1"></i>Editar
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- ======================================================================= -->
    <!-- 5. ATRIBUTOS FARMACOLÓGICOS (3FN)                                       -->
    <!-- ======================================================================= -->
    <section id="sec-atributos" class="seccion-catalogo">
        <div class="card border-light-subtle shadow-sm bg-white mb-4">
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold text-dark m-0">Atributos Farmacológicos</h6>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= count($atributosFarmacologicos) ?> atributos</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearAtributo">
                    <i class="bi bi-plus-lg"></i> Registrar Atributo
                </button>
            </div>
            <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                Catálogo de condiciones técnicas de almacenamiento, custodia y manejo clínico de medicamentos.
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm sicm-table mb-0">
                    <thead>
                        <tr>
                            <th style="width: 140px;">Código</th>
                            <th>Atributo Clínico</th>
                            <th style="width: 160px;">Distintivo Visual</th>
                            <th style="width: 150px;">Fármacos Vinculados</th>
                            <th style="width: 100px;">Estado</th>
                            <th style="width: 160px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($atributosFarmacologicos as $af): ?>
                            <tr>
                                <td><span class="code-tag font-monospace"><?= htmlspecialchars($af['codigo']) ?></span></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($af['nombre']) ?></div>
                                    <?php if (!empty($af['descripcion'])): ?>
                                        <div class="text-muted small" style="font-size: 0.70rem;"><?= htmlspecialchars($af['descripcion']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?= htmlspecialchars($af['color_badge']) ?>-subtle text-<?= htmlspecialchars($af['color_badge']) ?> border border-<?= htmlspecialchars($af['color_badge']) ?>-subtle">
                                        <i class="bi <?= htmlspecialchars($af['icono']) ?> me-1"></i><?= htmlspecialchars($af['nombre']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ((int) $af['total_medicamentos'] > 0): ?>
                                        <span class="badge bg-light text-primary border">
                                            <?= (int) $af['total_medicamentos'] ?> <?= (int) $af['total_medicamentos'] === 1 ? 'fármaco' : 'fármacos' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small" style="font-size: 0.72rem;">0 fármacos</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $af['activo'] === 1): ?>
                                        <span class="badge badge-status-active">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-status-inactive">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-flex justify-content-end align-items-center gap-1">
                                        <button type="button" class="btn-ghost-action me-1 btn-edit-atr"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditAtr"
                                            data-id="<?= (int) $af['id'] ?>"
                                            data-codigo="<?= htmlspecialchars($af['codigo'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-color-badge="<?= htmlspecialchars($af['color_badge'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-nombre="<?= htmlspecialchars($af['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-descripcion="<?= htmlspecialchars($af['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-icono="<?= htmlspecialchars($af['icono'] ?? 'bi-capsule', ENT_QUOTES, 'UTF-8') ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" data-confirm="¿Confirma cambiar el estado de este atributo farmacológico?">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="accion" value="toggle_atributo_farmacologico">
                                            <input type="hidden" name="id" value="<?= (int) $af['id'] ?>">
                                            <input type="hidden" name="estado" value="<?= (int) $af['activo'] === 1 ? '0' : '1' ?>">
                                            <button type="submit" class="btn-ghost-action text-secondary">
                                                <?= (int) $af['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- ======================================================================= -->
    <!-- 6. PATOLOGÍAS CIE-10 Y CLASIFICACIONES NOSOLÓGICAS                      -->
    <!-- ======================================================================= -->
    <section id="sec-patologias" class="seccion-catalogo">
        <!-- Tarjeta 1: Patologías y Diagnósticos CIE-10 -->
        <div class="card border-light-subtle shadow-sm bg-white mb-4">
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold text-dark m-0">Patologías y Diagnósticos CIE-10</h6>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= $totalPatologiasActivas ?> activas / <?= $totalPatologias ?> total</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearPatologiaCie10">
                    <i class="bi bi-plus-lg"></i> Registrar Patología CIE-10
                </button>
            </div>
            <div class="p-3 bg-light-subtle border-bottom d-flex flex-wrap align-items-center gap-2" id="patologias-filtros-bar">
                <div class="input-group input-group-sm" style="flex: 1 1 260px; max-width: 420px;">
                    <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
                    <input type="search" id="pat-buscar-q" class="form-control" placeholder="Buscar código CIE-10 o diagnóstico (ej. I10, diabetes)..." autocomplete="off">
                </div>
                <select id="pat-filtro-clasif" class="form-select form-select-sm" style="flex: 0 1 230px; min-width: 170px;">
                    <option value="">Todas las clasificaciones</option>
                    <?php foreach ($clasificacionesPatologia as $cp): ?>
                        <option value="<?= (int) $cp['id'] ?>"><?= htmlspecialchars($cp['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="pat-filtro-estado" class="form-select form-select-sm" style="flex: 0 1 140px; min-width: 120px;">
                    <option value="todos">Todos los estados</option>
                    <option value="activos">Solo activos</option>
                    <option value="inactivos">Solo inactivos</option>
                </select>
                <button type="button" id="pat-limpiar-filtros" class="btn btn-outline-secondary btn-sm d-none">Limpiar</button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm sicm-table mb-0">
                    <thead>
                        <tr>
                            <th style="width: 120px;">Código CIE-10</th>
                            <th>Diagnóstico Clínico</th>
                            <th style="width: 200px;">Clasificación Nosológica</th>
                            <th style="width: 170px;">Régimen</th>
                            <th style="width: 100px;">Estado</th>
                            <th style="width: 160px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="patologias-tbody">
                        <?php if (empty($patologias)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No se han registrado diagnósticos clínicos en el catálogo.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($patologias as $p): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($p['codigo_cie10'])): ?>
                                            <span class="badge bg-dark-subtle text-dark border font-monospace"><?= htmlspecialchars($p['codigo_cie10']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted small font-monospace">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($p['nombre']) ?></div>
                                        <?php $descPat = (string) ($p['descripcion'] ?? ''); ?>
                                        <?php if ($descPat !== '' && !str_starts_with($descPat, 'Categoría CIE-10 ')): ?>
                                            <div class="text-muted small" style="font-size: 0.70rem;"><?= htmlspecialchars($descPat) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($p['clasificacion_nombre'])): ?>
                                            <span class="badge bg-light text-secondary border">
                                                <?= htmlspecialchars($p['clasificacion_nombre']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small font-monospace">Sin asignar</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $esRec = ((int) ($p['es_recurrente_mensual'] ?? 0) === 1) || ((int) ($p['cronica'] ?? 0) === 1 && empty($p['clasificacion_id']));
                                        ?>
                                        <?php if ($esRec): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                <i class="bi bi-arrow-repeat me-1"></i>Recurrente
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                                Tratamiento Puntual
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ((int) $p['activo'] === 1): ?>
                                            <span class="badge badge-status-active">Activo</span>
                                        <?php else: ?>
                                            <span class="badge badge-status-inactive">Inactivo</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-3">
                                        <div class="d-flex justify-content-end align-items-center gap-1">
                                            <button type="button" class="btn-ghost-action me-1 btn-edit-patologia"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalEditPatologia"
                                                data-id="<?= (int) $p['id'] ?>"
                                                data-codigo-cie10="<?= htmlspecialchars($p['codigo_cie10'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-nombre="<?= htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-clasificacion-id="<?= (int) ($p['clasificacion_id'] ?? 0) ?>"
                                                data-descripcion="<?= htmlspecialchars($p['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="bi bi-pencil me-1"></i>Editar
                                            </button>
                                            <form method="POST" action="procesar.php" class="d-inline" data-confirm="¿Confirma cambiar el estado de esta patología clínica?">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="accion" value="cambiar_estado_patologia">
                                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                <button type="submit" class="btn-ghost-action text-secondary">
                                                    <?= (int) $p['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div id="patologias-paginacion-wrap">
            <?= renderPaginacionSICM(
                $paginaPat,
                $totalPaginasPat,
                $totalPatologias,
                'p_pat',
                [
                    'tab' => 'maestras',
                    'sec' => 'sec-patologias',
                ],
                'patologías',
                'sec-patologias'
            ) ?>
            </div>
        </div>

        <!-- Tarjeta 2: Clasificaciones de Patologías -->
        <div class="card border-light-subtle shadow-sm bg-white mb-4">
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold text-dark m-0">Clasificaciones de Patologías</h6>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= count($clasificacionesPatologia) ?> clasificaciones</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearPatologia">
                    <i class="bi bi-plus-lg"></i> Registrar Clasificación
                </button>
            </div>
            <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                Categorización clínica de diagnósticos nosológicos y criterio de elegibilidad para dotaciones recurrentes de récipe médico.
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm sicm-table mb-0">
                    <thead>
                        <tr>
                            <th style="width: 140px;">Código</th>
                            <th>Clasificación Diagnóstica</th>
                            <th style="width: 160px;">Dotación Continua</th>
                            <th style="width: 150px;">Patologías Asociadas</th>
                            <th style="width: 100px;">Estado</th>
                            <th style="width: 160px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($clasificacionesPatologia as $cp): ?>
                            <tr>
                                <td><span class="code-tag font-monospace"><?= htmlspecialchars($cp['codigo']) ?></span></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($cp['nombre']) ?></div>
                                    <?php if (!empty($cp['descripcion'])): ?>
                                        <div class="text-muted small" style="font-size: 0.70rem;"><?= htmlspecialchars($cp['descripcion']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $cp['es_recurrente_mensual'] === 1): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                            <i class="bi bi-arrow-repeat me-1"></i>Recurrente
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                            Tratamiento Puntual
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $cp['total_patologias'] > 0): ?>
                                        <span class="badge bg-light text-primary border">
                                            <?= (int) $cp['total_patologias'] ?> <?= (int) $cp['total_patologias'] === 1 ? 'patología' : 'patologías' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small" style="font-size: 0.72rem;">0 patologías</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $cp['activo'] === 1): ?>
                                        <span class="badge badge-status-active">Activo</span>
                                    <?php else: ?>
                                        <span class="badge badge-status-inactive">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-flex justify-content-end align-items-center gap-1">
                                        <button type="button" class="btn-ghost-action me-1 btn-edit-clasif-pat"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditClasifPat"
                                            data-id="<?= (int) $cp['id'] ?>"
                                            data-codigo="<?= htmlspecialchars($cp['codigo'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-nombre="<?= htmlspecialchars($cp['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-descripcion="<?= htmlspecialchars($cp['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-recurrente="<?= (int) $cp['es_recurrente_mensual'] === 1 ? '1' : '0' ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" data-confirm="¿Confirma cambiar el estado de esta clasificación?">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="accion" value="toggle_clasificacion_patologia">
                                            <input type="hidden" name="id" value="<?= (int) $cp['id'] ?>">
                                            <input type="hidden" name="estado" value="<?= (int) $cp['activo'] === 1 ? '0' : '1' ?>">
                                            <button type="submit" class="btn-ghost-action text-secondary">
                                                <?= (int) $cp['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- ======================================================================= -->
    <!-- 7. PADRÓN DE MÉDICOS PRESCRIPTORES ACREDITADOS                          -->
    <!-- ======================================================================= -->
    <section id="sec-medicos" class="seccion-catalogo">
        <div class="card border-light-subtle shadow-sm bg-white mb-4">
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold text-dark m-0">Padrón de Médicos Prescriptores Acreditados</h6>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= $totalMedicos ?> facultativos</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearMedico">
                    <i class="bi bi-person-plus"></i> Registrar Médico
                </button>
            </div>
            <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                Registro oficial de facultativos sanitarios acreditados ante el MPPS con competencia legal para emitir récipes y prescripciones médicas dentro de la red municipal de salud.
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm sicm-table mb-0">
                    <thead>
                        <tr>
                            <th style="width: 140px;">Matrícula MPPS</th>
                            <th>Médico Tratante</th>
                            <th>Especialidad Clínica</th>
                            <th style="width: 150px;">Contacto</th>
                            <th style="width: 110px;" class="text-center">Récipes</th>
                            <th style="width: 100px;">Estado</th>
                            <th style="width: 160px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($todosMedicos as $m): ?>
                            <tr>
                                <td><span class="code-tag font-monospace"><?= htmlspecialchars($m['matricula_mpps']) ?></span></td>
                                <td class="fw-semibold text-dark">
                                    Dr(a). <?= htmlspecialchars($m['nombres'] . ' ' . $m['apellidos']) ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        <?= htmlspecialchars($m['especialidad']) ?>
                                    </span>
                                </td>
                                <td class="small text-muted font-monospace">
                                    <?= htmlspecialchars($m['telefono'] ?? 'Sin teléfono') ?>
                                </td>
                                <td class="text-center">
                                    <?php if ((int) $m['total_recipes'] > 0): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace">
                                            <?= (int) $m['total_recipes'] ?> <?= (int) $m['total_recipes'] === 1 ? 'récipe' : 'récipes' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small" style="font-size: 0.72rem;">0 récipes</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int) $m['activo'] === 1): ?>
                                        <span class="badge badge-status-active">Acreditado</span>
                                    <?php else: ?>
                                        <span class="badge badge-status-inactive">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-flex justify-content-end align-items-center gap-1">
                                        <button type="button" class="btn-ghost-action me-1 btn-edit-medico"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditMedico"
                                            data-id="<?= (int) $m['id'] ?>"
                                            data-nombres="<?= htmlspecialchars($m['nombres'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-apellidos="<?= htmlspecialchars($m['apellidos'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-matricula="<?= htmlspecialchars($m['matricula_mpps'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-especialidad="<?= htmlspecialchars($m['especialidad'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-telefono="<?= htmlspecialchars($m['telefono'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" data-confirm="¿Confirma conmutar el estado del médico prescriptor?">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="accion" value="toggle_medico">
                                            <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                            <input type="hidden" name="estado" value="<?= (int) $m['activo'] === 1 ? '0' : '1' ?>">
                                            <button type="submit" class="btn-ghost-action text-secondary">
                                                <?= (int) $m['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= renderPaginacionSICM(
                $paginaMedDoc,
                $totalPaginasMedDoc,
                $totalMedicos,
                'p_med_doc',
                [
                    'tab' => 'maestras',
                    'sec' => 'sec-medicos',
                ],
                'facultativos',
                'sec-medicos'
            ) ?>
        </div>
    </section>

        </div> <!-- .contenedor-vistas-catalogos -->
    </div> <!-- .col-lg-9 col-xl-10 -->
</div> <!-- .row g-4 -->

<!-- =========================================================================== -->
<!-- MODALES DE CREACIÓN DEDICADOS (MODAL-FIRST)                                 -->
<!-- =========================================================================== -->

<!-- Modal 1: Crear Nuevo Rol Personalizado -->
<div class="modal fade" id="modalCrearRol" tabindex="-1" aria-labelledby="modalCrearRolLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 560px;">
        <form action="procesar.php" method="POST" id="form-crear-rol" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_rol">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearRolLabel">
                    Registrar Nuevo Rol Personalizado
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Nombre del rol <span class="text-danger">*</span></label>
                    <input type="text" name="nombre" class="form-control form-control-sm" placeholder="Ej: Coordinador Epidemiológico" required maxlength="50">
                    <div class="form-text text-muted" style="font-size: 0.70rem;">Se normalizará automáticamente el identificador técnico en el sistema.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Descripción y alcance institucional <span class="text-danger">*</span></label>
                    <input type="text" name="descripcion" class="form-control form-control-sm" placeholder="Ej: Coordinación epidemiológica y dispensación especializada" required maxlength="255">
                </div>

                <!-- Selector Vertical de Módulo Operativo -->
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-secondary mb-1" for="filtro-crear-rol">Módulo operativo</label>
                    <select id="filtro-crear-rol" class="form-select form-select-sm w-100 filtro-modulo-permisos" onchange="filtrarModuloPermisos(this, 'form-crear-rol')">
                        <?php $primero = true; ?>
                        <?php foreach ($permisosPorModulo as $moduloNom => $perms): ?>
                            <option value="mod_<?= md5($moduloNom) ?>" <?= $primero ? 'selected' : '' ?>>
                                <?= htmlspecialchars($moduloNom) ?>
                            </option>
                            <?php $primero = false; ?>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Contenedor de Permisos por Módulo con Master Checkbox y Contador -->
                <div class="permisos-modulos-list border rounded bg-white overflow-hidden">
                    <div class="d-flex align-items-center justify-content-between px-3 py-2 bg-light border-bottom">
                        <div class="form-check m-0 d-flex align-items-center">
                            <input class="form-check-input master-checkbox-modulo me-2" type="checkbox" id="master_perm_crear" onchange="toggleMasterModulo(this)">
                            <label class="form-check-label small fw-medium text-dark cursor-pointer user-select-none" for="master_perm_crear">Todos los permisos del módulo</label>
                        </div>
                        <span class="small text-muted contador-permisos-modulo font-monospace" style="font-size: 0.8rem;">0 de 0 activos</span>
                    </div>
                    <div class="p-3">
                        <?php $primero = true; ?>
                        <?php foreach ($permisosPorModulo as $moduloNom => $perms): ?>
                            <div class="modulo-permiso-col" data-modulo="mod_<?= md5($moduloNom) ?>" style="<?= $primero ? 'display: block;' : 'display: none;' ?>">
                                <div class="d-flex flex-column gap-2">
                                    <?php foreach ($perms as $p): ?>
                                        <?php $puedeDelegar = $esUsuarioAdmin || !empty($misPermisosUsuario[(int) $p['id']]); ?>
                                        <div class="form-check m-0">
                                            <input class="form-check-input permiso-item-cb" type="checkbox" name="permisos[]" value="<?= (int) $p['id'] ?>" id="perm_new_<?= (int) $p['id'] ?>" <?= !$puedeDelegar ? 'disabled' : '' ?> onchange="actualizarEstadoMaster(this)">
                                            <label class="form-check-label small <?= !$puedeDelegar ? 'text-muted' : 'text-dark cursor-pointer' ?> user-select-none" for="perm_new_<?= (int) $p['id'] ?>" title="<?= htmlspecialchars($p['descripcion'] ?? '') ?>">
                                                <?= htmlspecialchars($p['nombre']) ?>
                                                <?php if (!$puedeDelegar): ?>
                                                    <span class="badge bg-light text-secondary border ms-1" style="font-size: 0.6875rem; font-weight: normal;">(No delegado)</span>
                                                <?php endif; ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php $primero = false; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-end align-items-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Crear Tipo de Centro -->
<div class="modal fade" id="modalCrearTipoCentro" tabindex="-1" aria-labelledby="modalCrearTipoCentroLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="procesar.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_tipo_centro">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearTipoCentroLabel">
                    <i class="bi bi-hospital text-primary me-1"></i>Registrar Tipo de Centro de Salud
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Código Único <span class="text-danger">*</span></label>
                    <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" placeholder="Ej: HOSP_DIA" required maxlength="30">
                    <div class="form-text" style="font-size: 0.70rem;">Identificador en mayúsculas sin espacios (ej. AMB_URB_II).</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Denominación del Tipo <span class="text-danger">*</span></label>
                    <input type="text" name="nombre" class="form-control form-control-sm" placeholder="Ej: Hospital de Día" required maxlength="80">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Descripción / Cobertura Asistencial</label>
                    <textarea name="descripcion" class="form-control form-control-sm" rows="3" placeholder="Descripción de la complejidad y alcance de atención del tipo de ambulatorio" maxlength="255"></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">+ Registrar Tipo</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 3: Crear Recurso / Equipamiento -->
<div class="modal fade" id="modalCrearRecurso" tabindex="-1" aria-labelledby="modalCrearRecursoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="procesar.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_recurso">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearRecursoLabel">
                    <i class="bi bi-tools text-primary me-1"></i>Registrar Equipamiento / Capacidad Operativa
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Código Único <span class="text-danger">*</span></label>
                    <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" placeholder="Ej: PANEL_SOLAR" required maxlength="30">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Nombre del Recurso / Capacidad <span class="text-danger">*</span></label>
                    <input type="text" name="nombre" class="form-control form-control-sm" placeholder="Ej: Respaldo Solar 15kVA" required maxlength="80">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Descripción Operativa / Requerimientos</label>
                    <textarea name="descripcion" class="form-control form-control-sm" rows="3" placeholder="Requerimientos de mantenimiento, capacidad o especificaciones técnicas" maxlength="255"></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">+ Registrar Equipamiento</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 4: Crear Tipo de Documento -->
<div class="modal fade" id="modalCrearTipoDoc" tabindex="-1" aria-labelledby="modalCrearTipoDocLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="procesar.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_tipo_documento">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearTipoDocLabel">
                    <i class="bi bi-card-heading text-primary me-1"></i>Registrar Tipo de Documento de Identidad
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Código Oficial <span class="text-danger">*</span></label>
                    <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" placeholder="Ej: DNI, RUT, P" required maxlength="10">
                    <div class="form-text" style="font-size: 0.70rem;">Abreviatura estándar oficial (ej. V, E, P, DNI, RUT).</div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Denominación del Documento <span class="text-danger">*</span></label>
                    <input type="text" name="nombre" class="form-control form-control-sm" placeholder="Ej: Documento Nacional de Identidad" required maxlength="40">
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">+ Registrar Documento</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 4b: Crear Forma Farmacéutica -->
<div class="modal fade" id="modalCrearForma" tabindex="-1" aria-labelledby="modalCrearFormaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="procesar.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_forma_farmaceutica">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearFormaLabel">
                    <i class="bi bi-capsule text-primary me-1"></i>Registrar Forma Farmacéutica
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Denominación de Presentación <span class="text-danger">*</span></label>
                    <input type="text" name="nombre" class="form-control form-control-sm" placeholder="Ej: Comprimido, Cápsula, Jarabe, Ampolla Inyectable..." required minlength="2" maxlength="60">
                    <div class="form-text" style="font-size: 0.70rem;">Vía o formato físico de administración del principio activo.</div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">+ Registrar Forma</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 5: Crear Atributo Farmacológico -->
<div class="modal fade" id="modalCrearAtributo" tabindex="-1" aria-labelledby="modalCrearAtributoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="procesar.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_atributo_farmacologico">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearAtributoLabel">
                    <i class="bi bi-capsule text-primary me-1"></i>Registrar Atributo Farmacológico
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">Código Único <span class="text-danger">*</span></label>
                        <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" placeholder="Ej: FOTOSENSIBLE" required maxlength="30">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">Distintivo Visual <span class="text-danger">*</span></label>
                        <select name="color_badge" class="form-select form-select-sm">
                            <option value="primary">Azul (Institucional)</option>
                            <option value="info">Celeste (Cadena de Frío / Inocuidad)</option>
                            <option value="success">Verde (Terapéutico / Natural)</option>
                            <option value="warning">Ámbar (Precaución / Advertencia)</option>
                            <option value="danger">Rojo (Control Estricto / Alerta)</option>
                            <option value="purple">Morado (Especializado / Onco-Biológico)</option>
                            <option value="orange">Naranja (Alta Vigilancia)</option>
                            <option value="dark">Oscuro (Reserva / Restringido)</option>
                            <option value="secondary">Gris (Neutral / Genérico)</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Denominación del Atributo <span class="text-danger">*</span></label>
                    <input type="text" name="nombre" class="form-control form-control-sm" placeholder="Ej: Proteger de la Luz Solar" required maxlength="80">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Descripción / Norma Técnica</label>
                    <textarea name="descripcion" class="form-control form-control-sm" rows="3" placeholder="Instrucción técnica para almacenamiento y conservación" maxlength="255"></textarea>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Icono Bootstrap</label>
                    <input type="text" name="icono" class="form-control form-control-sm font-monospace" value="bi-capsule" maxlength="40" placeholder="Ej: bi-capsule, bi-snow2, bi-sun">
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">+ Registrar Atributo</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Registrar Patología CIE-10 -->
<div class="modal fade" id="modalCrearPatologiaCie10" tabindex="-1" aria-labelledby="modalCrearPatologiaCie10Label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="procesar.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_patologia">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearPatologiaCie10Label">
                    <i class="bi bi-clipboard2-pulse text-primary me-1"></i>Registrar Patología CIE-10
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Código CIE-10 (Opcional)</label>
                    <input type="text" name="codigo_cie10" class="form-control form-control-sm text-uppercase font-monospace" placeholder="Ej: I10, E11, J45" maxlength="10">
                    <div class="form-text text-muted" style="font-size: 0.70rem;">Código oficial de la Clasificación Internacional de Enfermedades (CIE-10).</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Diagnóstico / Denominación <span class="text-danger">*</span></label>
                    <input type="text" name="nombre" class="form-control form-control-sm" placeholder="Ej: Hipertensión Arterial Primaria" required minlength="3" maxlength="120">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Clasificación Nosológica <span class="text-danger">*</span></label>
                    <select name="clasificacion_id" class="form-select form-select-sm" required>
                        <option value="">-- Seleccionar Clasificación --</option>
                        <?php foreach ($clasificacionesPatologia as $cl): ?>
                            <?php if ((int) $cl['activo'] === 1): ?>
                                <option value="<?= (int) $cl['id'] ?>">
                                    <?= htmlspecialchars($cl['nombre']) ?> (<?= ((int) $cl['es_recurrente_mensual'] === 1) ? 'Recurrente' : 'Tratamiento Puntual' ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text text-muted" style="font-size: 0.70rem;">Define el régimen de récipe médico y la vigencia asistencial.</div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Descripción o Criterios Clínicos</label>
                    <textarea name="descripcion" class="form-control form-control-sm" rows="3" placeholder="Detalles sobre criterios nosológicos o estadio evolutivo..." maxlength="255"></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">+ Registrar Patología</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 6: Crear Clasificación de Patología -->
<div class="modal fade" id="modalCrearPatologia" tabindex="-1" aria-labelledby="modalCrearPatologiaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="procesar.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_clasificacion_patologia">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearPatologiaLabel">
                    <i class="bi bi-clipboard2-pulse text-primary me-1"></i>Registrar Clasificación de Patología
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Código Único <span class="text-danger">*</span></label>
                    <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" placeholder="Ej: EPIDEMIOLOGICA" required maxlength="30">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Denominación Nosológica <span class="text-danger">*</span></label>
                    <input type="text" name="nombre" class="form-control form-control-sm" placeholder="Ej: Vigilancia Epidemiológica" required maxlength="80">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1">Descripción Clínica</label>
                    <textarea name="descripcion" class="form-control form-control-sm" rows="3" placeholder="Criterio nosológico de inclusión y seguimiento" maxlength="255"></textarea>
                </div>
                <div class="mb-2">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="es_recurrente_mensual" value="1" id="crear_rec_check">
                        <label class="form-check-label small fw-semibold text-dark" for="crear_rec_check">
                            Tratamiento Crónico / Dotación Mensual Recurrente
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">+ Registrar Clasificación</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 7: Crear Médico Prescriptor -->
<div class="modal fade" id="modalCrearMedico" tabindex="-1" aria-labelledby="modalCrearMedicoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="procesar.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_medico">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearMedicoLabel">
                    <i class="bi bi-person-plus text-primary me-1"></i>Registrar Médico Prescriptor Acreditado
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">Nombres <span class="text-danger">*</span></label>
                        <input type="text" name="nombres" class="form-control form-control-sm" placeholder="Ej: Carlos Alberto" required maxlength="100">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">Apellidos <span class="text-danger">*</span></label>
                        <input type="text" name="apellidos" class="form-control form-control-sm" placeholder="Ej: Mendoza Albornoz" required maxlength="100">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">Matrícula Sanitaria MPPS <span class="text-danger">*</span></label>
                        <input type="text" name="matricula_mpps" class="form-control form-control-sm text-uppercase font-monospace" placeholder="Ej: MPPS-78412" required maxlength="50">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">Especialidad Clínica <span class="text-danger">*</span></label>
                        <input type="text" name="especialidad" class="form-control form-control-sm" placeholder="Ej: Medicina Interna" required maxlength="100">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Teléfono de Contacto</label>
                    <input type="text" name="telefono" class="form-control form-control-sm font-monospace" placeholder="Ej: 0414-7841201" maxlength="50">
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">+ Registrar Médico</button>
            </div>
        </form>
    </div>
</div>

<!-- =========================================================================== -->
<!-- MODALES DE EDICIÓN Y GESTIÓN POR ELEMENTO                                    -->
<!-- =========================================================================== -->

<!-- Modales de Permisos RBAC para cada Rol -->
<?php foreach ($todosRoles as $r): ?>
    <?php
        $esAdminRaiz = ((int) $r['id'] === 1);
        $rolNombreHumano = match ($r['nombre']) {
            'rol_admin' => 'Administrador Central',
            'rol_farmaceuta' => 'Farmacéutico Operador',
            'rol_auditor' => 'Auditor Sanitario',
            default => str_starts_with($r['nombre'], 'rol_')
                ? ucwords(str_replace('_', ' ', substr($r['nombre'], 4)))
                : ucwords(str_replace('_', ' ', $r['nombre']))
        };
    ?>
    <?php if ($esAdminRaiz): ?>
        <!-- Pecado 4: Modal limpio para Administrador Central con alcance inmutable -->
        <div class="modal fade" id="modalPermisosRol1" tabindex="-1" aria-labelledby="modalRolLabel1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" style="max-width: 480px;">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark m-0" id="modalRolLabel1">
                            Alcance Institucional: Administrador Central
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body p-4 text-center">
                        <div class="p-3 border rounded bg-light-subtle">
                            <div class="mb-2">
                                <i class="bi bi-shield-check text-success" style="font-size: 2.2rem;"></i>
                            </div>
                            <h6 class="fw-bold text-dark mb-2">Acceso total inmutable a todos los módulos de la red</h6>
                            <p class="text-muted small mb-0" style="font-size: 0.8125rem; line-height: 1.5;">
                                El perfil de Administrador Central posee autorización irrestricta sobre todos los módulos, catálogos maestros y configuraciones del sistema.
                            </p>
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-end">
                        <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Cerrar</button>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <?php $formIdRol = 'form-edit-rol-' . (int) $r['id']; ?>
        <div class="modal fade" id="modalPermisosRol<?= (int) $r['id'] ?>" tabindex="-1" aria-labelledby="modalRolLabel<?= (int) $r['id'] ?>" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" style="max-width: 560px;">
                <form action="procesar.php" method="POST" id="<?= $formIdRol ?>" class="modal-content border-0 shadow">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="actualizar_rol_permisos">
                    <input type="hidden" name="rol_id" value="<?= (int) $r['id'] ?>">

                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <div class="modal-title d-flex align-items-center flex-wrap gap-2" id="modalRolLabel<?= (int) $r['id'] ?>">
                            <span class="fw-bold text-dark">Permisos del Rol:</span>
                            <span class="text-dark fw-bold"><?= htmlspecialchars($rolNombreHumano) ?></span>
                            <?php if ((int) $r['es_personalizado'] === 0): ?>
                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.70rem;">Sistema</span>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border" style="font-size: 0.70rem;">Personalizado</span>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>

                    <div class="modal-body p-3">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Descripción institucional</label>
                            <input type="text" name="descripcion" class="form-control form-control-sm" value="<?= htmlspecialchars($r['descripcion'] ?? '') ?>" required maxlength="255">
                        </div>

                        <!-- Selector Vertical de Módulo Operativo -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary mb-1" for="filtro-rol-<?= (int) $r['id'] ?>">Módulo operativo</label>
                            <select id="filtro-rol-<?= (int) $r['id'] ?>" class="form-select form-select-sm w-100 filtro-modulo-permisos" onchange="filtrarModuloPermisos(this, '<?= $formIdRol ?>')">
                                <?php $primero = true; ?>
                                <?php foreach ($permisosPorModulo as $moduloNom => $perms): ?>
                                    <option value="mod_<?= md5($moduloNom) ?>" <?= $primero ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($moduloNom) ?>
                                    </option>
                                    <?php $primero = false; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Contenedor de Permisos por Módulo con Master Checkbox y Contador -->
                        <div class="permisos-modulos-list border rounded bg-white overflow-hidden">
                            <div class="d-flex align-items-center justify-content-between px-3 py-2 bg-light border-bottom">
                                <div class="form-check m-0 d-flex align-items-center">
                                    <input class="form-check-input master-checkbox-modulo me-2" type="checkbox" id="master_perm_<?= (int) $r['id'] ?>" onchange="toggleMasterModulo(this)">
                                    <label class="form-check-label small fw-medium text-dark cursor-pointer user-select-none" for="master_perm_<?= (int) $r['id'] ?>">Todos los permisos del módulo</label>
                                </div>
                                <span class="small text-muted contador-permisos-modulo font-monospace" style="font-size: 0.8rem;">0 de 0 activos</span>
                            </div>
                            <div class="p-3">
                                <?php $primero = true; ?>
                                <?php foreach ($permisosPorModulo as $moduloNom => $perms): ?>
                                    <div class="modulo-permiso-col" data-modulo="mod_<?= md5($moduloNom) ?>" style="<?= $primero ? 'display: block;' : 'display: none;' ?>">
                                        <div class="d-flex flex-column gap-2">
                                            <?php foreach ($perms as $p): ?>
                                                <?php 
                                                $checked = isset($matrizRolPermisos[(int) $r['id']][(int) $p['id']]); 
                                                $puedeDelegar = $esUsuarioAdmin || !empty($misPermisosUsuario[(int) $p['id']]);
                                                ?>
                                                <div class="form-check m-0">
                                                    <input class="form-check-input permiso-item-cb" type="checkbox" name="permisos[]" value="<?= (int) $p['id'] ?>" id="perm_<?= (int) $r['id'] ?>_<?= (int) $p['id'] ?>" <?= $checked ? 'checked' : '' ?> <?= !$puedeDelegar ? 'disabled' : '' ?> onchange="actualizarEstadoMaster(this)">
                                                    <label class="form-check-label small <?= !$puedeDelegar ? 'text-muted' : 'text-dark cursor-pointer' ?> user-select-none" for="perm_<?= (int) $r['id'] ?>_<?= (int) $p['id'] ?>" title="<?= htmlspecialchars($p['descripcion'] ?? '') ?>">
                                                        <?= htmlspecialchars($p['nombre']) ?>
                                                        <?php if (!$puedeDelegar): ?>
                                                            <span class="badge bg-light text-secondary border ms-1" style="font-size: 0.6875rem; font-weight: normal;">(No delegado)</span>
                                                        <?php endif; ?>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php $primero = false; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-end align-items-center gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar cambios</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endforeach; ?>

<!-- Modal Único Reutilizable de Edición: Tipos de Centro -->
<div class="modal fade" id="modalEditTipoCentro" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="editar_tipo_centro">
                <input type="hidden" name="id" id="edit_tc_id" value="">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark">Editar Tipo de Centro</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Código Único *</label>
                        <input type="text" name="codigo" id="edit_tc_codigo" class="form-control form-control-sm text-uppercase font-monospace" required maxlength="30">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Denominación del Tipo *</label>
                        <input type="text" name="nombre" id="edit_tc_nombre" class="form-control form-control-sm" required maxlength="80">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">Descripción / Cobertura Asistencial</label>
                        <textarea name="descripcion" id="edit_tc_descripcion" class="form-control form-control-sm" rows="3" maxlength="255"></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Único Reutilizable de Edición: Equipamiento y Recursos -->
<div class="modal fade" id="modalEditRecurso" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="editar_recurso">
                <input type="hidden" name="id" id="edit_rec_id" value="">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark">Editar Equipamiento / Capacidad</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Código Único *</label>
                        <input type="text" name="codigo" id="edit_rec_codigo" class="form-control form-control-sm text-uppercase font-monospace" required maxlength="30">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Nombre del Recurso / Capacidad *</label>
                        <input type="text" name="nombre" id="edit_rec_nombre" class="form-control form-control-sm" required maxlength="80">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">Descripción Operativa / Requerimientos</label>
                        <textarea name="descripcion" id="edit_rec_descripcion" class="form-control form-control-sm" rows="3" maxlength="255"></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Único Reutilizable de Edición: Tipos de Documento -->
<div class="modal fade" id="modalEditDoc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="editar_tipo_documento">
                <input type="hidden" name="id" id="edit_doc_id" value="">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark">Editar Tipo de Documento</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Código Oficial *</label>
                        <input type="text" name="codigo" id="edit_doc_codigo" class="form-control form-control-sm text-uppercase font-monospace" required maxlength="10">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">Denominación *</label>
                        <input type="text" name="nombre" id="edit_doc_nombre" class="form-control form-control-sm" required maxlength="40">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Único Reutilizable de Edición: Formas Farmacéuticas -->
<div class="modal fade" id="modalEditForma" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="editar_forma_farmaceutica">
                <input type="hidden" name="id" id="edit_forma_id" value="">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark">Editar Forma Farmacéutica</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Denominación de Presentación *</label>
                        <input type="text" name="nombre" id="edit_forma_nombre" class="form-control form-control-sm" required minlength="2" maxlength="60">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Único Reutilizable de Edición: Atributos Farmacológicos -->
<div class="modal fade" id="modalEditAtr" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="editar_atributo_farmacologico">
                <input type="hidden" name="id" id="edit_atr_id" value="">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark">Editar Atributo Farmacológico</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Código Único *</label>
                            <input type="text" name="codigo" id="edit_atr_codigo" class="form-control form-control-sm text-uppercase font-monospace" required maxlength="30">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Distintivo Visual / Color *</label>
                            <select name="color_badge" id="edit_atr_color_badge" class="form-select form-select-sm">
                                <option value="primary">Azul (Institucional)</option>
                                <option value="info">Celeste (Cadena de Frío / Inocuidad)</option>
                                <option value="success">Verde (Terapéutico / Natural)</option>
                                <option value="warning">Ámbar (Precaución / Advertencia)</option>
                                <option value="danger">Rojo (Control Estricto / Alerta)</option>
                                <option value="purple">Morado (Especializado / Onco-Biológico)</option>
                                <option value="orange">Naranja (Alta Vigilancia)</option>
                                <option value="dark">Oscuro (Reserva / Restringido)</option>
                                <option value="secondary">Gris (Neutral / Genérico)</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Denominación del Atributo *</label>
                        <input type="text" name="nombre" id="edit_atr_nombre" class="form-control form-control-sm" required maxlength="80">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Descripción / Norma Técnica</label>
                        <textarea name="descripcion" id="edit_atr_descripcion" class="form-control form-control-sm" rows="3" maxlength="255"></textarea>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">Icono Bootstrap</label>
                        <input type="text" name="icono" id="edit_atr_icono" class="form-control form-control-sm font-monospace" maxlength="40" placeholder="Ej: bi-capsule, bi-snow2, bi-sun">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Único Reutilizable de Edición: Patologías CIE-10 -->
<div class="modal fade" id="modalEditPatologia" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="editar_patologia">
                <input type="hidden" name="id" id="edit_pat_id" value="">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark" id="modalEditPatologiaTitle">Editar Diagnóstico CIE-10</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Código CIE-10 (Opcional)</label>
                        <input type="text" name="codigo_cie10" id="edit_pat_codigo" class="form-control form-control-sm text-uppercase font-monospace" placeholder="Ej: I10, E11, J45" maxlength="10">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Diagnóstico / Denominación <span class="text-danger">*</span></label>
                        <input type="text" name="nombre" id="edit_pat_nombre" class="form-control form-control-sm" required minlength="3" maxlength="120">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Clasificación Nosológica <span class="text-danger">*</span></label>
                        <select name="clasificacion_id" id="edit_pat_clasificacion_id" class="form-select form-select-sm" required>
                            <option value="">-- Seleccionar Clasificación --</option>
                            <?php foreach ($clasificacionesPatologia as $cl): ?>
                                <option value="<?= (int) $cl['id'] ?>">
                                    <?= htmlspecialchars($cl['nombre']) ?> (<?= ((int) $cl['es_recurrente_mensual'] === 1) ? 'Recurrente' : 'Tratamiento Puntual' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">Descripción o Criterios Clínicos</label>
                        <textarea name="descripcion" id="edit_pat_descripcion" class="form-control form-control-sm" rows="3" maxlength="255"></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Único Reutilizable de Edición: Clasificaciones de Patologías -->
<div class="modal fade" id="modalEditClasifPat" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="editar_clasificacion_patologia">
                <input type="hidden" name="id" id="edit_cp_id" value="">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark">Editar Clasificación Nosológica</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Código Único *</label>
                        <input type="text" name="codigo" id="edit_cp_codigo" class="form-control form-control-sm text-uppercase font-monospace" required maxlength="30">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Denominación Nosológica *</label>
                        <input type="text" name="nombre" id="edit_cp_nombre" class="form-control form-control-sm" required maxlength="80">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Descripción Clínica</label>
                        <textarea name="descripcion" id="edit_cp_descripcion" class="form-control form-control-sm" rows="3" maxlength="255"></textarea>
                    </div>
                    <div class="mb-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="es_recurrente_mensual" value="1" id="edit_cp_recurrente">
                            <label class="form-check-label small fw-semibold" for="edit_cp_recurrente">
                                Tratamiento Crónico / Dotación Mensual Recurrente
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Único Reutilizable de Edición: Médicos Prescriptores -->
<div class="modal fade" id="modalEditMedico" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form action="procesar.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="editar_medico">
                <input type="hidden" name="id" id="edit_med_id" value="">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark">Editar Médico Prescriptor</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Nombres *</label>
                            <input type="text" name="nombres" id="edit_med_nombres" class="form-control form-control-sm" required maxlength="100">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Apellidos *</label>
                            <input type="text" name="apellidos" id="edit_med_apellidos" class="form-control form-control-sm" required maxlength="100">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Matrícula Sanitaria MPPS *</label>
                            <input type="text" name="matricula_mpps" id="edit_med_matricula" class="form-control form-control-sm text-uppercase font-monospace" required maxlength="50">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Especialidad Clínica *</label>
                            <input type="text" name="especialidad" id="edit_med_especialidad" class="form-control form-control-sm" required maxlength="100">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">Teléfono de Contacto</label>
                        <input type="text" name="telefono" id="edit_med_telefono" class="form-control form-control-sm font-monospace" maxlength="50">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-institucional btn-sm fw-semibold">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="public/js/permisos_matrix.js?v=<?= filemtime(dirname(__DIR__, 2) . '/public/js/permisos_matrix.js') ?>"></script>
<script>
/**
 * Conmutación Enfocada de 1 Vista Activa a la Vez para Catálogos Maestros
 */
function conmutarSeccionCatalogo(targetId) {
    const validSections = [
        'sec-roles',
        'sec-tipos-centro',
        'sec-equipamiento',
        'sec-documentos',
        'sec-formas',
        'sec-atributos',
        'sec-patologias',
        'sec-medicos'
    ];
    if (!validSections.includes(targetId)) {
        targetId = 'sec-roles';
    }

    // Mostrar únicamente la sección activa y ocultar las restantes
    document.querySelectorAll('.seccion-catalogo').forEach(sec => {
        if (sec.id === targetId) {
            sec.style.display = 'block';
            sec.classList.add('active');
        } else {
            sec.style.display = 'none';
            sec.classList.remove('active');
        }
    });

    // Actualizar clase activa en el submenú vertical estilo GitHub Settings
    document.querySelectorAll('.settings-nav-item').forEach(item => {
        if (item.getAttribute('data-tab') === targetId) {
            item.classList.add('active');
        } else {
            item.classList.remove('active');
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    // Lectura inicial del hash o parámetro ?sec= para preservar sección activa tras paginar
    const urlParams = new URLSearchParams(window.location.search);
    const initialHash = window.location.hash ? window.location.hash.substring(1) : (urlParams.get('sec') || 'sec-roles');
    conmutarSeccionCatalogo(initialHash);

    // Poblado dinámico de modales únicos reutilizables de edición vía atributos data-*
    const bindUnifiedEditModal = (modalId, populateFn) => {
        const modalEl = document.getElementById(modalId);
        if (!modalEl) return;
        modalEl.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            populateFn(btn.dataset);
        });
    };

    bindUnifiedEditModal('modalEditTipoCentro', (d) => {
        document.getElementById('edit_tc_id').value = d.id || '';
        document.getElementById('edit_tc_codigo').value = d.codigo || '';
        document.getElementById('edit_tc_nombre').value = d.nombre || '';
        document.getElementById('edit_tc_descripcion').value = d.descripcion || '';
    });

    bindUnifiedEditModal('modalEditRecurso', (d) => {
        document.getElementById('edit_rec_id').value = d.id || '';
        document.getElementById('edit_rec_codigo').value = d.codigo || '';
        document.getElementById('edit_rec_nombre').value = d.nombre || '';
        document.getElementById('edit_rec_descripcion').value = d.descripcion || '';
    });

    bindUnifiedEditModal('modalEditDoc', (d) => {
        document.getElementById('edit_doc_id').value = d.id || '';
        document.getElementById('edit_doc_codigo').value = d.codigo || '';
        document.getElementById('edit_doc_nombre').value = d.nombre || '';
    });

    bindUnifiedEditModal('modalEditForma', (d) => {
        document.getElementById('edit_forma_id').value = d.id || '';
        document.getElementById('edit_forma_nombre').value = d.nombre || '';
    });

    bindUnifiedEditModal('modalEditAtr', (d) => {
        document.getElementById('edit_atr_id').value = d.id || '';
        document.getElementById('edit_atr_codigo').value = d.codigo || '';
        document.getElementById('edit_atr_color_badge').value = d.colorBadge || 'primary';
        document.getElementById('edit_atr_nombre').value = d.nombre || '';
        document.getElementById('edit_atr_descripcion').value = d.descripcion || '';
        document.getElementById('edit_atr_icono').value = d.icono || 'bi-capsule';
    });

    bindUnifiedEditModal('modalEditPatologia', (d) => {
        document.getElementById('edit_pat_id').value = d.id || '';
        document.getElementById('edit_pat_codigo').value = d.codigoCie10 || '';
        document.getElementById('edit_pat_nombre').value = d.nombre || '';
        document.getElementById('edit_pat_clasificacion_id').value = d.clasificacionId && d.clasificacionId !== '0' ? d.clasificacionId : '';
        document.getElementById('edit_pat_descripcion').value = d.descripcion || '';
        const titleEl = document.getElementById('modalEditPatologiaTitle');
        if (titleEl) {
            titleEl.textContent = d.nombre ? `Editar Diagnóstico CIE-10 — ${d.nombre}` : 'Editar Diagnóstico CIE-10';
        }
    });

    bindUnifiedEditModal('modalEditClasifPat', (d) => {
        document.getElementById('edit_cp_id').value = d.id || '';
        document.getElementById('edit_cp_codigo').value = d.codigo || '';
        document.getElementById('edit_cp_nombre').value = d.nombre || '';
        document.getElementById('edit_cp_descripcion').value = d.descripcion || '';
        document.getElementById('edit_cp_recurrente').checked = (d.recurrente === '1');
    });

    bindUnifiedEditModal('modalEditMedico', (d) => {
        document.getElementById('edit_med_id').value = d.id || '';
        document.getElementById('edit_med_nombres').value = d.nombres || '';
        document.getElementById('edit_med_apellidos').value = d.apellidos || '';
        document.getElementById('edit_med_matricula').value = d.matricula || '';
        document.getElementById('edit_med_especialidad').value = d.especialidad || '';
        document.getElementById('edit_med_telefono').value = d.telefono || '';
    });

    // Eventos de clic sobre cada ítem del submenú vertical
    document.querySelectorAll('.settings-nav-item').forEach(item => {
        item.addEventListener('click', function (e) {
            e.preventDefault();
            const targetId = this.getAttribute('data-tab');
            conmutarSeccionCatalogo(targetId);
            if (history.replaceState) {
                history.replaceState(null, '', '#' + targetId);
            } else {
                window.location.hash = '#' + targetId;
            }
        });
    });

    // Soporte para cambios dinámicos de hash en el navegador
    window.addEventListener('hashchange', function () {
        const currentHash = window.location.hash ? window.location.hash.substring(1) : 'sec-roles';
        conmutarSeccionCatalogo(currentHash);
    });

    // Búsqueda y paginación asíncrona in-place para Patologías CIE-10 (sin recarga ni salto de scroll)
    const patInputQ = document.getElementById('pat-buscar-q');
    const patSelClasif = document.getElementById('pat-filtro-clasif');
    const patSelEstado = document.getElementById('pat-filtro-estado');
    const patBtnLimpiar = document.getElementById('pat-limpiar-filtros');
    const patTbody = document.getElementById('patologias-tbody');
    const patPagWrap = document.getElementById('patologias-paginacion-wrap');

    if (patInputQ && patSelClasif && patSelEstado && patTbody && patPagWrap) {
        const csrfTokenPat = <?= json_encode(obtenerCsrfToken(), JSON_UNESCAPED_UNICODE) ?>;
        let patTimer = null;
        let patSeq = 0;

        const escPat = (s) => {
            if (typeof window.escapeHtml === 'function') return window.escapeHtml(s);
            return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        };

        const renderPatRows = (rows) => {
            if (!rows || rows.length === 0) {
                patTbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">No se encontraron patologías para los filtros aplicados.</td></tr>';
                return;
            }
            patTbody.innerHTML = rows.map(p => {
                const cieBadge = p.codigo_cie10
                    ? `<span class="badge bg-dark-subtle text-dark border font-monospace">${escPat(p.codigo_cie10)}</span>`
                    : `<span class="text-muted small font-monospace">N/A</span>`;
                const descHtml = p.descripcion
                    ? `<div class="text-muted small" style="font-size: 0.70rem;">${escPat(p.descripcion)}</div>`
                    : '';
                const clasifHtml = p.clasificacion_nombre
                    ? `<span class="badge bg-light text-secondary border">${escPat(p.clasificacion_nombre)}</span>`
                    : `<span class="text-muted small font-monospace">Sin asignar</span>`;
                const regHtml = p.es_recurrente
                    ? `<span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-arrow-repeat me-1"></i>Recurrente</span>`
                    : `<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Tratamiento Puntual</span>`;
                const estHtml = p.activo === 1
                    ? `<span class="badge badge-status-active">Activo</span>`
                    : `<span class="badge badge-status-inactive">Inactivo</span>`;
                const accionTxt = p.activo === 1 ? 'Desactivar' : 'Activar';
                const accionCls = p.activo === 1 ? 'text-danger' : 'text-success';
                const nextEst = p.activo === 1 ? '0' : '1';
                const confirmMsg = `¿Confirma ${p.activo === 1 ? 'desactivar' : 'reactivar'} la patología ${p.nombre}?`;

                return `<tr>
                    <td>${cieBadge}</td>
                    <td><div class="fw-semibold text-dark">${escPat(p.nombre)}</div>${descHtml}</td>
                    <td>${clasifHtml}</td>
                    <td>${regHtml}</td>
                    <td>${estHtml}</td>
                    <td class="text-end pe-3">
                        <div class="d-flex justify-content-end align-items-center gap-1">
                            <button type="button" class="btn-ghost-action me-1 btn-edit-patologia"
                                data-bs-toggle="modal"
                                data-bs-target="#modalEditPatologia"
                                data-id="${p.id}"
                                data-codigo-cie10="${escPat(p.codigo_cie10)}"
                                data-nombre="${escPat(p.nombre)}"
                                data-clasificacion-id="${p.clasificacion_id}"
                                data-descripcion="${escPat(p.descripcion)}"
                                data-cronica="${p.cronica}">Editar</button>
                            <form method="POST" action="procesar.php" class="d-inline" data-confirm="${escPat(confirmMsg)}">
                                <input type="hidden" name="csrf_token" value="${escPat(csrfTokenPat)}">
                                <input type="hidden" name="accion" value="cambiar_estado_patologia">
                                <input type="hidden" name="id" value="${p.id}">
                                <input type="hidden" name="estado" value="${nextEst}">
                                <button type="submit" class="btn-ghost-action ${accionCls}">${accionTxt}</button>
                            </form>
                        </div>
                    </td>
                </tr>`;
            }).join('');
        };

        const renderPatPag = (pagina, totalPaginas, totalFiltrado) => {
            if (totalPaginas <= 1) {
                patPagWrap.innerHTML = `<div class="px-3 py-2 border-top bg-light-subtle d-flex justify-content-between align-items-center small text-muted"><span>Mostrando ${totalFiltrado} patología(s)</span></div>`;
                return;
            }
            const pages = [];
            const win = 2;
            const start = Math.max(1, pagina - win);
            const end = Math.min(totalPaginas, pagina + win);
            if (start > 1) {
                pages.push(`<li class="page-item"><a class="page-link" href="#" data-pat-page="1">1</a></li>`);
                if (start > 2) pages.push(`<li class="page-item disabled"><span class="page-link">...</span></li>`);
            }
            for (let i = start; i <= end; i++) {
                pages.push(`<li class="page-item ${i === pagina ? 'active' : ''}"><a class="page-link" href="#" data-pat-page="${i}">${i}</a></li>`);
            }
            if (end < totalPaginas) {
                if (end < totalPaginas - 1) pages.push(`<li class="page-item disabled"><span class="page-link">...</span></li>`);
                pages.push(`<li class="page-item"><a class="page-link" href="#" data-pat-page="${totalPaginas}">${totalPaginas}</a></li>`);
            }
            const prevDisabled = pagina <= 1 ? 'disabled' : '';
            const nextDisabled = pagina >= totalPaginas ? 'disabled' : '';
            patPagWrap.innerHTML = `<div class="px-3 py-2 border-top bg-light-subtle d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small text-muted">Página ${pagina} de ${totalPaginas} (${totalFiltrado.toLocaleString()} patologías)</span>
                <nav aria-label="Paginación de patologías">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item ${prevDisabled}"><a class="page-link" href="#" data-pat-page="${Math.max(1, pagina - 1)}">Anterior</a></li>
                        ${pages.join('')}
                        <li class="page-item ${nextDisabled}"><a class="page-link" href="#" data-pat-page="${Math.min(totalPaginas, pagina + 1)}">Siguiente</a></li>
                    </ul>
                </nav>
            </div>`;
        };

        const cargarPatologias = (pagina = 1) => {
            const q = patInputQ.value.trim();
            const clasif = patSelClasif.value;
            const estado = patSelEstado.value;
            const hayFiltro = q !== '' || clasif !== '' || estado !== 'todos';
            if (patBtnLimpiar) patBtnLimpiar.classList.toggle('d-none', !hayFiltro);

            const seq = ++patSeq;
            const url = `buscar_catalogo.php?tipo=patologias_tabla&q=${encodeURIComponent(q)}&clasificacion_id=${encodeURIComponent(clasif)}&estado=${encodeURIComponent(estado)}&p=${pagina}`;
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.ok ? r.json() : Promise.reject())
                .then(data => {
                    if (seq !== patSeq) return;
                    renderPatRows(data.rows || []);
                    renderPatPag(data.pagina || 1, data.totalPaginas || 1, data.totalFiltrado || 0);
                })
                .catch(() => {});
        };

        patInputQ.addEventListener('input', () => {
            clearTimeout(patTimer);
            patTimer = setTimeout(() => cargarPatologias(1), 220);
        });
        patSelClasif.addEventListener('change', () => cargarPatologias(1));
        patSelEstado.addEventListener('change', () => cargarPatologias(1));
        if (patBtnLimpiar) {
            patBtnLimpiar.addEventListener('click', () => {
                patInputQ.value = '';
                patSelClasif.value = '';
                patSelEstado.value = 'todos';
                cargarPatologias(1);
            });
        }

        // Interceptar clics de paginación (incluyendo el renderizado inicial de PHP) sin recargar ni saltar arriba
        patPagWrap.addEventListener('click', (e) => {
            const link = e.target.closest('a[data-pat-page], a.page-link');
            if (!link) return;
            const li = link.closest('.page-item');
            if (li && li.classList.contains('disabled')) {
                e.preventDefault();
                return;
            }
            e.preventDefault();
            let targetPage = parseInt(link.getAttribute('data-pat-page') || '', 10);
            if (!targetPage) {
                try {
                    const u = new URL(link.href, window.location.origin);
                    targetPage = parseInt(u.searchParams.get('p_pat') || '1', 10);
                } catch (_) {
                    targetPage = 1;
                }
            }
            if (targetPage >= 1) {
                cargarPatologias(targetPage);
            }
        });

        // Delegación para botones Editar generados dinámicamente en Patologías
        patTbody.addEventListener('click', (e) => {
            const btn = e.target.closest('.btn-edit-patologia');
            if (!btn) return;
            document.getElementById('edit_pat_id').value = btn.dataset.id || '';
            document.getElementById('edit_pat_codigo').value = btn.dataset.codigoCie10 || '';
            document.getElementById('edit_pat_nombre').value = btn.dataset.nombre || '';
            document.getElementById('edit_pat_clasif').value = btn.dataset.clasificacionId || '';
            document.getElementById('edit_pat_descripcion').value = btn.dataset.descripcion || '';
            document.getElementById('edit_pat_cronica').checked = (btn.dataset.cronica === '1');
        });
    }
});
</script>
