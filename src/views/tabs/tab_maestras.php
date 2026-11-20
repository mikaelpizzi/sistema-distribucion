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

// 5. Clasificaciones de Patologias
$clasificacionesPatologia = $pdo->query("
    SELECT cp.id, cp.codigo, cp.nombre, cp.descripcion, cp.es_recurrente_mensual, cp.activo, COUNT(p.id) AS total_patologias
    FROM clasificaciones_patologia cp
    LEFT JOIN patologias p ON p.clasificacion_id = cp.id
    GROUP BY cp.id, cp.codigo, cp.nombre, cp.descripcion, cp.es_recurrente_mensual, cp.activo
    ORDER BY cp.id ASC
")->fetchAll();

// 6. Padron de Medicos Prescriptores Acreditados
$todosMedicos = $pdo->query("
    SELECT m.id, m.nombres, m.apellidos, m.matricula_mpps, m.especialidad, m.telefono, m.activo, m.created_at,
           COUNT(t.id) AS total_recipes
    FROM medicos m
    LEFT JOIN tratamientos_autorizados t ON t.medico_id = m.id
    GROUP BY m.id, m.nombres, m.apellidos, m.matricula_mpps, m.especialidad, m.telefono, m.activo, m.created_at
    ORDER BY m.activo DESC, m.apellidos ASC, m.nombres ASC
")->fetchAll();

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

$permisosPorModulo = [];
foreach ($permisosCatalogo as $p) {
    $permisosPorModulo[$p['modulo_nombre']][] = $p;
}
?>

<style>
.tab-underline-item {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.625rem 0.85rem;
    font-size: 0.875rem;
    color: #475569;
    text-decoration: none;
    background: transparent;
    border: none;
    border-bottom: 2px solid transparent;
    cursor: pointer;
    white-space: nowrap;
    transition: color 0.15s ease, border-color 0.15s ease;
}
.tab-underline-item:hover {
    color: #0f172a;
}
.tab-underline-item.active {
    color: #2563EB;
    font-weight: 600;
    border-bottom: 2px solid #2563EB;
}
.tab-underline-item .badge-tab {
    font-size: 0.72rem;
    padding: 0.15rem 0.5rem;
    border-radius: 9999px;
    background-color: #f1f5f9;
    color: #475569;
    font-family: var(--bs-font-monospace);
    font-weight: 500;
}
.tab-underline-item.active .badge-tab {
    background-color: #EFF6FF;
    color: #2563EB;
}
.btn-primary-institucional {
    background-color: #0F172A;
    color: #FFFFFF;
    border: 1px solid #0F172A;
    font-size: 0.8125rem;
    font-weight: 500;
    height: 34px;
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
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.btn-ghost-action:hover, tr:hover .btn-ghost-action:hover {
    background-color: #F1F5F9;
    border-color: #E2E8F0;
    color: #0F172A;
}
.sicm-table th {
    background-color: #FFFFFF !important;
    color: #64748B !important;
    font-size: 0.6875rem !important;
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
    padding-top: 11px;
    padding-bottom: 11px;
}
.sicm-table tbody tr:last-child td {
    border-bottom: none;
}
.seccion-catalogo {
    display: none;
}
.seccion-catalogo.active {
    display: block;
}
</style>

<!-- Barra Superior de Pestanas Underline -->
<div class="card border-light-subtle shadow-sm bg-white mb-3">
    <div class="px-3 bg-white border-bottom d-flex align-items-center justify-content-between overflow-x-auto">
        <nav class="d-flex align-items-center gap-1" id="tabs-catalogos-maestros" aria-label="Navegación de Catálogos Maestros">
            <a href="#sec-roles" class="tab-underline-item active" data-tab="sec-roles">
                <i class="bi bi-shield-lock me-1"></i>Roles y Permisos
                <span class="badge-tab"><?= count($todosRoles) ?></span>
            </a>
            <a href="#sec-tipos-centro" class="tab-underline-item" data-tab="sec-tipos-centro">
                <i class="bi bi-hospital me-1"></i>Tipos de Centro
                <span class="badge-tab"><?= count($tiposCentro) ?></span>
            </a>
            <a href="#sec-equipamiento" class="tab-underline-item" data-tab="sec-equipamiento">
                <i class="bi bi-tools me-1"></i>Equipamiento
                <span class="badge-tab"><?= count($todosRecursos) ?></span>
            </a>
            <a href="#sec-documentos" class="tab-underline-item" data-tab="sec-documentos">
                <i class="bi bi-card-heading me-1"></i>Documentos de Identidad
                <span class="badge-tab"><?= count($tiposDocumento) ?></span>
            </a>
            <a href="#sec-atributos" class="tab-underline-item" data-tab="sec-atributos">
                <i class="bi bi-capsule me-1"></i>Atributos Farmacológicos
                <span class="badge-tab"><?= count($atributosFarmacologicos) ?></span>
            </a>
            <a href="#sec-patologias" class="tab-underline-item" data-tab="sec-patologias">
                <i class="bi bi-clipboard2-pulse me-1"></i>Clasificaciones de Patologías
                <span class="badge-tab"><?= count($clasificacionesPatologia) ?></span>
            </a>
            <a href="#sec-medicos" class="tab-underline-item" data-tab="sec-medicos">
                <i class="bi bi-person-badge me-1"></i>Padrón de Médicos
                <span class="badge-tab"><?= count($todosMedicos) ?></span>
            </a>
        </nav>
    </div>
</div>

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
                    <i class="bi bi-shield-plus me-1"></i>+ Registrar Nuevo Rol
                </button>
            </div>
            <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                Administración de perfiles institucionales y asignación de permisos para los operadores de la red de salud municipal.
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm sicm-table mb-0">
                    <thead>
                        <tr>
                            <th style="width: 190px;">Rol Operativo</th>
                            <th style="width: 150px;">Tipo</th>
                            <th>Descripción Institucional</th>
                            <th style="width: 120px;" class="text-center">Operadores</th>
                            <th style="width: 120px;" class="text-center">Permisos</th>
                            <th style="width: 160px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($todosRoles as $r): ?>
                            <tr>
                                <td><span class="code-tag font-monospace"><?= htmlspecialchars($r['nombre']) ?></span></td>
                                <td>
                                    <?php if ((int) $r['es_personalizado'] === 0): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">[ Base del Sistema ]</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">[ Personalizado ]</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= htmlspecialchars($r['descripcion'] ?? 'Sin descripción') ?></td>
                                <td class="text-center">
                                    <?php if ((int) $r['total_usuarios'] > 0): ?>
                                        <span class="badge bg-light text-primary border" title="Operadores activos vinculados">
                                            <?= (int) $r['total_usuarios'] ?> <?= (int) $r['total_usuarios'] === 1 ? 'operador' : 'operadores' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small" style="font-size: 0.72rem;">0 operadores</span>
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
                                                <i class="bi bi-eye me-1"></i>Ver alcance
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="btn-ghost-action text-primary" data-bs-toggle="modal" data-bs-target="#modalPermisosRol<?= (int) $r['id'] ?>" title="Modificar Matriz de Permisos">
                                                <i class="bi bi-gear me-1"></i>Permisos
                                            </button>
                                        <?php endif; ?>

                                        <?php if ((int) $r['es_personalizado'] === 1 && (int) $r['total_usuarios'] === 0): ?>
                                            <form method="POST" action="procesar.php" class="d-inline" onsubmit="return confirm('¿Confirma la eliminación definitiva del rol personalizado <?= htmlspecialchars($r['nombre']) ?>?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="accion" value="eliminar_rol">
                                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                                <button type="submit" class="btn-ghost-action text-danger" title="Eliminar Rol sin operadores vinculados">
                                                    <i class="bi bi-trash me-1"></i>Eliminar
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
                    <i class="bi bi-plus-lg me-1"></i>+ Registrar Tipo de Centro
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
                                        <button type="button" class="btn-ghost-action me-1" data-bs-toggle="modal" data-bs-target="#modalEditTipoCentro<?= (int) $t['id'] ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" onsubmit="return confirm('¿Confirma cambiar el estado de este tipo de centro?');">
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
                    <i class="bi bi-plus-lg me-1"></i>+ Registrar Equipamiento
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
                                        <button type="button" class="btn-ghost-action me-1" data-bs-toggle="modal" data-bs-target="#modalEditRecurso<?= (int) $r['id'] ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" onsubmit="return confirm('¿Confirma cambiar el estado de este equipamiento/recurso?');">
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
                    <i class="bi bi-plus-lg me-1"></i>+ Registrar Documento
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
                                        <button type="button" class="btn-ghost-action me-1" data-bs-toggle="modal" data-bs-target="#modalEditDoc<?= (int) $td['id'] ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" onsubmit="return confirm('¿Confirma cambiar el estado de este tipo de documento?');">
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
                    <i class="bi bi-plus-lg me-1"></i>+ Registrar Atributo
                </button>
            </div>
            <div class="px-3 py-2 bg-light-subtle text-muted border-bottom" style="font-size: 0.78rem;">
                Catálogo de condiciones técnicas de almacenamiento, custodia legal y manejo clínico de medicamentos en relación N:M normalizada en 3FN.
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
                                        <button type="button" class="btn-ghost-action me-1" data-bs-toggle="modal" data-bs-target="#modalEditAtr<?= (int) $af['id'] ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" onsubmit="return confirm('¿Confirma cambiar el estado de este atributo farmacológico?');">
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
    <!-- 6. CLASIFICACIONES DE PATOLOGÍAS                                        -->
    <!-- ======================================================================= -->
    <section id="sec-patologias" class="seccion-catalogo">
        <div class="card border-light-subtle shadow-sm bg-white mb-4">
            <div class="p-3 d-flex flex-wrap justify-content-between align-items-center border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold text-dark m-0">Clasificaciones de Patologías</h6>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= count($clasificacionesPatologia) ?> clasificaciones</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearPatologia">
                    <i class="bi bi-plus-lg me-1"></i>+ Registrar Clasificación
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
                                        <button type="button" class="btn-ghost-action me-1" data-bs-toggle="modal" data-bs-target="#modalEditClasifPat<?= (int) $cp['id'] ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" onsubmit="return confirm('¿Confirma cambiar el estado de esta clasificación?');">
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
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small font-monospace"><?= count($todosMedicos) ?> facultativos</span>
                </div>
                <button type="button" class="btn btn-primary-institucional" data-bs-toggle="modal" data-bs-target="#modalCrearMedico">
                    <i class="bi bi-person-plus me-1"></i>+ Registrar Médico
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
                                        <button type="button" class="btn-ghost-action me-1" data-bs-toggle="modal" data-bs-target="#modalEditMedico<?= (int) $m['id'] ?>">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </button>
                                        <form method="POST" action="procesar.php" class="d-inline" onsubmit="return confirm('¿Confirma conmutar el estado del médico prescriptor?');">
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
        </div>
    </section>

</div>

<!-- =========================================================================== -->
<!-- MODALES DE CREACIÓN DEDICADOS (MODAL-FIRST)                                 -->
<!-- =========================================================================== -->

<!-- Modal 1: Crear Nuevo Rol Personalizado -->
<div class="modal fade" id="modalCrearRol" tabindex="-1" aria-labelledby="modalCrearRolLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form action="procesar.php" method="POST" id="form-crear-rol" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="crear_rol">

            <div class="modal-header bg-light py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark" id="modalCrearRolLabel">
                    <i class="bi bi-shield-plus text-primary me-1"></i>Registrar Nuevo Rol Personalizado
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body p-3">
                <div class="row g-2 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold mb-1">Nombre Técnico del Rol <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text font-monospace bg-light">rol_</span>
                            <input type="text" name="nombre" class="form-control form-control-sm font-monospace" placeholder="coordinador_epidemiologico" required maxlength="45" pattern="^[a-zA-Z0-9_]+$">
                        </div>
                        <div class="form-text" style="font-size: 0.70rem;">Se almacena con prefijo <code>rol_</code> en minúsculas y sin espacios.</div>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold mb-1">Descripción y Alcance Institucional <span class="text-danger">*</span></label>
                        <input type="text" name="descripcion" class="form-control form-control-sm" placeholder="Ej: Coordinación epidemiológica y dispensación especializada" required maxlength="255">
                        <div class="form-text" style="font-size: 0.70rem;">Propósito asistencial u operativo asignado al perfil.</div>
                    </div>
                </div>

                <!-- Barra de Filtro de Módulo y Controles de Selección -->
                <div class="card border mb-2">
                    <div class="card-header bg-light py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex align-items-center gap-2 flex-grow-1" style="max-width: 420px;">
                            <label class="form-label small fw-bold text-dark text-nowrap m-0" for="filtro-crear-rol">Módulo:</label>
                            <select id="filtro-crear-rol" class="form-select form-select-sm filtro-modulo-permisos" onchange="filtrarModuloPermisos(this, 'form-crear-rol')">
                                <option value="all">Todos los Módulos (<?= $totalPermisosCatalogo ?> permisos)</option>
                                <?php foreach ($permisosPorModulo as $moduloNom => $perms): ?>
                                    <option value="mod_<?= md5($moduloNom) ?>"><?= htmlspecialchars($moduloNom) ?> (<?= count($perms) ?> permisos)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.70rem;" onclick="toggleCheckboxes('form-crear-rol', true)">Marcar Todos</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.70rem;" onclick="toggleCheckboxes('form-crear-rol', false)">Desmarcar Todos</button>
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-2">
                            <?php foreach ($permisosPorModulo as $moduloNom => $perms): ?>
                                <div class="col-md-6 modulo-permiso-col" data-modulo="mod_<?= md5($moduloNom) ?>">
                                    <div class="border rounded p-2 h-100 bg-light">
                                        <div class="fw-bold text-primary small border-bottom pb-1 mb-2 d-flex align-items-center justify-content-between">
                                            <span><i class="bi bi-folder2-open me-1"></i><?= htmlspecialchars($moduloNom) ?></span>
                                            <span class="badge bg-white text-secondary border font-monospace" style="font-size: 0.65rem;"><?= count($perms) ?></span>
                                        </div>
                                        <?php foreach ($perms as $p): ?>
                                            <div class="form-check mb-1">
                                                <input class="form-check-input" type="checkbox" name="permisos[]" value="<?= (int) $p['id'] ?>" id="perm_new_<?= (int) $p['id'] ?>">
                                                <label class="form-check-label small" for="perm_new_<?= (int) $p['id'] ?>" title="<?= htmlspecialchars($p['descripcion'] ?? '') ?>">
                                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($p['nombre']) ?></span>
                                                    <br><span class="code-tag font-monospace" style="font-size: 0.65rem;"><?= htmlspecialchars($p['codigo']) ?></span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i>Guardar Rol y Asignar Permisos
                </button>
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
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">+ Registrar Tipo</button>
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
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">+ Registrar Equipamiento</button>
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
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">+ Registrar Documento</button>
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
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">+ Registrar Atributo</button>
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
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">+ Registrar Clasificación</button>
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
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">+ Registrar Médico</button>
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
        $formIdRol = $esAdminRaiz ? 'form-view-rol-1' : 'form-edit-rol-' . (int) $r['id'];
        $conteoPermisosRol = (int) $r['total_permisos'];
    ?>
    <div class="modal fade" id="modalPermisosRol<?= (int) $r['id'] ?>" tabindex="-1" aria-labelledby="modalRolLabel<?= (int) $r['id'] ?>" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form action="procesar.php" method="POST" id="<?= $formIdRol ?>" class="modal-content border-0 shadow">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="actualizar_rol_permisos">
                <input type="hidden" name="rol_id" value="<?= (int) $r['id'] ?>">

                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <div class="modal-title d-flex align-items-center flex-wrap gap-2" id="modalRolLabel<?= (int) $r['id'] ?>">
                        <i class="bi bi-shield-lock text-primary"></i>
                        <span class="fw-bold text-dark">Permisos del Rol:</span>
                        <span class="font-monospace text-dark fw-bold"><?= htmlspecialchars($r['nombre']) ?></span>
                        <?php if ((int) $r['es_personalizado'] === 0): ?>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.70rem;">Base del Sistema</span>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.70rem;">Personalizado</span>
                        <?php endif; ?>
                        <span class="badge bg-light text-dark border font-monospace" style="font-size: 0.72rem;">
                            <?= $esAdminRaiz ? $totalPermisosCatalogo : $conteoPermisosRol ?> de <?= $totalPermisosCatalogo ?> permisos activos
                        </span>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body p-3" style="max-height: calc(85vh - 120px); overflow-y: auto;">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Descripción y Alcance Institucional</label>
                        <input type="text" name="descripcion" class="form-control form-control-sm" value="<?= htmlspecialchars($r['descripcion'] ?? '') ?>" <?= $esAdminRaiz ? 'readonly' : 'required' ?> maxlength="255">
                    </div>

                    <?php if ($esAdminRaiz): ?>
                        <div class="alert alert-info py-2 px-3 small mb-3 border border-info-subtle">
                            <i class="bi bi-shield-check me-1"></i>
                            <strong>Rol raíz inmutable:</strong> El Administrador Central de Seguridad posee por diseño institucional la totalidad de los permisos del sistema (<?= $totalPermisosCatalogo ?> de <?= $totalPermisosCatalogo ?> activos). Por razones de integridad institucional, su alcance no puede ser revocado.
                        </div>
                    <?php endif; ?>

                    <!-- Barra de Filtro de Modulo para la Matriz -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                        <div class="d-flex align-items-center gap-2 flex-grow-1" style="max-width: 420px;">
                            <label class="form-label small fw-bold text-dark text-nowrap m-0" for="filtro-rol-<?= (int) $r['id'] ?>">Módulo:</label>
                            <select id="filtro-rol-<?= (int) $r['id'] ?>" class="form-select form-select-sm filtro-modulo-permisos" onchange="filtrarModuloPermisos(this, '<?= $formIdRol ?>')">
                                <option value="all">Todos los Módulos (<?= $totalPermisosCatalogo ?> permisos)</option>
                                <?php foreach ($permisosPorModulo as $moduloNom => $perms): ?>
                                    <?php
                                        $activosEnModulo = 0;
                                        foreach ($perms as $p) {
                                            if ($esAdminRaiz || isset($matrizRolPermisos[(int) $r['id']][(int) $p['id']])) {
                                                $activosEnModulo++;
                                            }
                                        }
                                    ?>
                                    <option value="mod_<?= md5($moduloNom) ?>"><?= htmlspecialchars($moduloNom) ?> (<?= $activosEnModulo ?>/<?= count($perms) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if (!$esAdminRaiz): ?>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.70rem;" onclick="toggleCheckboxes('<?= $formIdRol ?>', true)">Marcar Todos</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.70rem;" onclick="toggleCheckboxes('<?= $formIdRol ?>', false)">Desmarcar Todos</button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="row g-2">
                        <?php foreach ($permisosPorModulo as $moduloNom => $perms): ?>
                            <div class="col-md-6 modulo-permiso-col" data-modulo="mod_<?= md5($moduloNom) ?>">
                                <div class="border rounded p-2 h-100 bg-light">
                                    <div class="fw-bold text-primary small border-bottom pb-1 mb-2 d-flex align-items-center justify-content-between">
                                        <span><i class="bi bi-folder2-open me-1"></i><?= htmlspecialchars($moduloNom) ?></span>
                                        <span class="badge bg-white text-secondary border font-monospace" style="font-size: 0.65rem;"><?= count($perms) ?></span>
                                    </div>
                                    <?php foreach ($perms as $p): ?>
                                        <?php $checked = $esAdminRaiz || isset($matrizRolPermisos[(int) $r['id']][(int) $p['id']]); ?>
                                        <div class="form-check mb-1">
                                            <input class="form-check-input" type="checkbox" name="permisos[]" value="<?= (int) $p['id'] ?>" id="perm_<?= (int) $r['id'] ?>_<?= (int) $p['id'] ?>" <?= $checked ? 'checked' : '' ?> <?= $esAdminRaiz ? 'disabled' : '' ?>>
                                            <label class="form-check-label small" for="perm_<?= (int) $r['id'] ?>_<?= (int) $p['id'] ?>" title="<?= htmlspecialchars($p['descripcion'] ?? '') ?>">
                                                <span class="fw-semibold text-dark"><?= htmlspecialchars($p['nombre']) ?></span>
                                                <br><span class="code-tag font-monospace" style="font-size: 0.65rem;"><?= htmlspecialchars($p['codigo']) ?></span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                    <?php if ($esAdminRaiz): ?>
                        <span class="text-muted small" style="font-size: 0.72rem;">Configuración inmutable por seguridad de la plataforma.</span>
                        <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Cerrar</button>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Actualizar Permisos
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<!-- Modales de Edición: Tipos de Centro -->
<?php foreach ($tiposCentro as $t): ?>
    <div class="modal fade" id="modalEditTipoCentro<?= (int) $t['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form action="procesar.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="editar_tipo_centro">
                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">

                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark">Editar Tipo de Centro</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-3">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Código Único *</label>
                            <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" value="<?= htmlspecialchars($t['codigo']) ?>" required maxlength="30">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Denominación del Tipo *</label>
                            <input type="text" name="nombre" class="form-control form-control-sm" value="<?= htmlspecialchars($t['nombre']) ?>" required maxlength="80">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Descripción / Cobertura Asistencial</label>
                            <textarea name="descripcion" class="form-control form-control-sm" rows="3" maxlength="255"><?= htmlspecialchars($t['descripcion'] ?? '') ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- Modales de Edición: Equipamiento y Recursos -->
<?php foreach ($todosRecursos as $r): ?>
    <div class="modal fade" id="modalEditRecurso<?= (int) $r['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form action="procesar.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="editar_recurso">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">

                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark">Editar Equipamiento / Capacidad</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-3">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Código Único *</label>
                            <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" value="<?= htmlspecialchars($r['codigo']) ?>" required maxlength="30">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Nombre del Recurso / Capacidad *</label>
                            <input type="text" name="nombre" class="form-control form-control-sm" value="<?= htmlspecialchars($r['nombre']) ?>" required maxlength="80">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Descripción Operativa / Requerimientos</label>
                            <textarea name="descripcion" class="form-control form-control-sm" rows="3" maxlength="255"><?= htmlspecialchars($r['descripcion'] ?? '') ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- Modales de Edición: Tipos de Documento -->
<?php foreach ($tiposDocumento as $td): ?>
    <div class="modal fade" id="modalEditDoc<?= (int) $td['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form action="procesar.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="editar_tipo_documento">
                    <input type="hidden" name="id" value="<?= (int) $td['id'] ?>">

                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark">Editar Tipo de Documento</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-3">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Código Oficial *</label>
                            <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" value="<?= htmlspecialchars($td['codigo']) ?>" required maxlength="10">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Denominación *</label>
                            <input type="text" name="nombre" class="form-control form-control-sm" value="<?= htmlspecialchars($td['nombre']) ?>" required maxlength="40">
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- Modales de Edición: Atributos Farmacológicos -->
<?php foreach ($atributosFarmacologicos as $af): ?>
    <div class="modal fade" id="modalEditAtr<?= (int) $af['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form action="procesar.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="editar_atributo_farmacologico">
                    <input type="hidden" name="id" value="<?= (int) $af['id'] ?>">

                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark">Editar Atributo Farmacológico</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-3">
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Código Único *</label>
                                <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" value="<?= htmlspecialchars($af['codigo']) ?>" required maxlength="30">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Distintivo Visual / Color *</label>
                                <select name="color_badge" class="form-select form-select-sm">
                                    <option value="primary" <?= $af['color_badge'] === 'primary' ? 'selected' : '' ?>>Azul (Institucional)</option>
                                    <option value="info" <?= $af['color_badge'] === 'info' ? 'selected' : '' ?>>Celeste (Cadena de Frío / Inocuidad)</option>
                                    <option value="success" <?= $af['color_badge'] === 'success' ? 'selected' : '' ?>>Verde (Terapéutico / Natural)</option>
                                    <option value="warning" <?= $af['color_badge'] === 'warning' ? 'selected' : '' ?>>Ámbar (Precaución / Advertencia)</option>
                                    <option value="danger" <?= $af['color_badge'] === 'danger' ? 'selected' : '' ?>>Rojo (Control Estricto / Alerta)</option>
                                    <option value="purple" <?= $af['color_badge'] === 'purple' ? 'selected' : '' ?>>Morado (Especializado / Onco-Biológico)</option>
                                    <option value="orange" <?= $af['color_badge'] === 'orange' ? 'selected' : '' ?>>Naranja (Alta Vigilancia)</option>
                                    <option value="dark" <?= $af['color_badge'] === 'dark' ? 'selected' : '' ?>>Oscuro (Reserva / Restringido)</option>
                                    <option value="secondary" <?= $af['color_badge'] === 'secondary' ? 'selected' : '' ?>>Gris (Neutral / Genérico)</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Denominación del Atributo *</label>
                            <input type="text" name="nombre" class="form-control form-control-sm" value="<?= htmlspecialchars($af['nombre']) ?>" required maxlength="80">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Descripción / Norma Técnica</label>
                            <textarea name="descripcion" class="form-control form-control-sm" rows="3" maxlength="255"><?= htmlspecialchars($af['descripcion'] ?? '') ?></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Icono Bootstrap</label>
                            <input type="text" name="icono" class="form-control form-control-sm font-monospace" value="<?= htmlspecialchars($af['icono'] ?? 'bi-capsule') ?>" maxlength="40" placeholder="Ej: bi-capsule, bi-snow2, bi-sun">
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- Modales de Edición: Clasificaciones de Patologías -->
<?php foreach ($clasificacionesPatologia as $cp): ?>
    <div class="modal fade" id="modalEditClasifPat<?= (int) $cp['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form action="procesar.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="editar_clasificacion_patologia">
                    <input type="hidden" name="id" value="<?= (int) $cp['id'] ?>">

                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark">Editar Clasificación Nosológica</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-3">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Código Único *</label>
                            <input type="text" name="codigo" class="form-control form-control-sm text-uppercase font-monospace" value="<?= htmlspecialchars($cp['codigo']) ?>" required maxlength="30">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Denominación Nosológica *</label>
                            <input type="text" name="nombre" class="form-control form-control-sm" value="<?= htmlspecialchars($cp['nombre']) ?>" required maxlength="80">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Descripción Clínica</label>
                            <textarea name="descripcion" class="form-control form-control-sm" rows="3" maxlength="255"><?= htmlspecialchars($cp['descripcion'] ?? '') ?></textarea>
                        </div>
                        <div class="mb-2">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="es_recurrente_mensual" value="1" id="edit_rec_<?= (int) $cp['id'] ?>" <?= (int) $cp['es_recurrente_mensual'] === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-semibold" for="edit_rec_<?= (int) $cp['id'] ?>">
                                    Tratamiento Crónico / Dotación Mensual Recurrente
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- Modales de Edición: Médicos Prescriptores -->
<?php foreach ($todosMedicos as $m): ?>
    <div class="modal fade" id="modalEditMedico<?= (int) $m['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form action="procesar.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="editar_medico">
                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">

                    <div class="modal-header bg-light py-2 px-3 border-bottom">
                        <h6 class="modal-title fw-bold text-dark">Editar Médico Prescriptor</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-3">
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Nombres *</label>
                                <input type="text" name="nombres" class="form-control form-control-sm" value="<?= htmlspecialchars($m['nombres']) ?>" required maxlength="100">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Apellidos *</label>
                                <input type="text" name="apellidos" class="form-control form-control-sm" value="<?= htmlspecialchars($m['apellidos']) ?>" required maxlength="100">
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Matrícula Sanitaria MPPS *</label>
                                <input type="text" name="matricula_mpps" class="form-control form-control-sm text-uppercase font-monospace" value="<?= htmlspecialchars($m['matricula_mpps']) ?>" required maxlength="50">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Especialidad Clínica *</label>
                                <input type="text" name="especialidad" class="form-control form-control-sm" value="<?= htmlspecialchars($m['especialidad']) ?>" required maxlength="100">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Teléfono de Contacto</label>
                            <input type="text" name="telefono" class="form-control form-control-sm font-monospace" value="<?= htmlspecialchars($m['telefono'] ?? '') ?>" maxlength="50">
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<script src="public/js/permisos_matrix.js"></script>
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

    // Actualizar clase activa en la barra de pestañas
    document.querySelectorAll('#tabs-catalogos-maestros .tab-underline-item').forEach(tab => {
        if (tab.getAttribute('data-tab') === targetId) {
            tab.classList.add('active');
        } else {
            tab.classList.remove('active');
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    // Lectura inicial del hash o selección de pestaña por defecto
    const initialHash = window.location.hash ? window.location.hash.substring(1) : 'sec-roles';
    conmutarSeccionCatalogo(initialHash);

    // Eventos de clic sobre cada pestaña underline
    document.querySelectorAll('#tabs-catalogos-maestros .tab-underline-item').forEach(tab => {
        tab.addEventListener('click', function (e) {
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
});
</script>
