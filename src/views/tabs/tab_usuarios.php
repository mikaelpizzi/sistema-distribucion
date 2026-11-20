<?php
// src/views/tabs/tab_usuarios.php
// SICM | Módulo Autosuficiente: Operadores y Roles
declare(strict_types=1);

if (!tienePermiso('USR_VER')) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/../../helpers/mailer.php';

$moduloNombre = 'Operadores y Roles';
$seccionNombre = 'Seguridad y Control';

$ultimoEnlaceInvitacion = obtenerUltimoEnlaceGenerado();

$filtroEstadoU = $_GET['estado_u'] ?? 'activos';
$busquedaU = trim($_GET['q_u'] ?? '');
$condU = [];
$paramsU = [];

if ($filtroEstadoU === 'inactivos') {
    $condU[] = 'u.activo = 0';
} elseif ($filtroEstadoU !== 'todos') {
    $condU[] = 'u.activo = 1';
}

if ($busquedaU !== '') {
    $condU[] = '(u.nombre LIKE :qu1 OR u.email LIKE :qu2 OR u.cedula LIKE :qu3 OR cs.nombre LIKE :qu4)';
    $paramsU[':qu1'] = '%' . $busquedaU . '%';
    $paramsU[':qu2'] = '%' . $busquedaU . '%';
    $paramsU[':qu3'] = '%' . $busquedaU . '%';
    $paramsU[':qu4'] = '%' . $busquedaU . '%';
}

$whereU = !empty($condU) ? 'WHERE ' . implode(' AND ', $condU) : '';

$stmtUsers = $pdo->prepare("
    SELECT u.id, u.nombre, u.email, u.cedula, u.telefono, u.matricula_sacs, u.estado_cuenta,
           u.rol_id, r.nombre AS rol_nombre, 
           u.centro_salud_id, cs.nombre AS centro_nombre, cs.codigo_sicm AS centro_codigo, 
           u.activo, u.created_at, u.updated_at
    FROM usuarios u
    INNER JOIN roles r ON r.id = u.rol_id
    LEFT JOIN centros_salud cs ON cs.id = u.centro_salud_id
    {$whereU}
    ORDER BY u.id ASC
");
$stmtUsers->execute($paramsU);
$listaUsuarios = $stmtUsers->fetchAll();

// Catálogos para el formulario de usuarios
$rolesCatalogo = $pdo->query("SELECT id, nombre, descripcion, es_personalizado FROM roles ORDER BY id ASC")->fetchAll();
$centrosDisponibles = $pdo->query("SELECT id, codigo_sicm, nombre FROM centros_salud WHERE activo = 1 ORDER BY nombre ASC")->fetchAll();

// Modo Edición
$usuarioEdicion = null;
$editarUId = filter_input(INPUT_GET, 'editar_u', FILTER_VALIDATE_INT);
if ($editarUId) {
    $stmtUEd = $pdo->prepare("SELECT id, nombre, email, cedula, telefono, matricula_sacs, rol_id, centro_salud_id, activo, estado_cuenta FROM usuarios WHERE id = :id");
    $stmtUEd->execute([':id' => $editarUId]);
    $usuarioEdicion = $stmtUEd->fetch();
}
?>
<div class="row g-3">
    <?php if (tienePermiso('USR_GESTIONAR')): ?>
        <!-- Formulario Operador -->
        <div class="col-xl-4 col-lg-5">
            <div class="card-sicm">
                <div class="card-header-sicm d-flex justify-content-between align-items-center">
                    <span><?= $usuarioEdicion ? 'Editar Operador #' . (int) $usuarioEdicion['id'] : 'Nuevo Operador Sanitario' ?></span>
                    <?php if ($usuarioEdicion): ?>
                        <a href="index.php?tab=usuarios" class="small text-decoration-none text-muted">Cancelar edición</a>
                    <?php endif; ?>
                </div>
                <div class="p-3">
                    <form id="form-usuario" action="procesar.php" method="POST" novalidate>
                        <input type="hidden" name="csrf_token"
                            value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="accion" value="guardar_usuario">
                        <input type="hidden" id="u_id" name="id"
                            value="<?= $usuarioEdicion ? (int) $usuarioEdicion['id'] : '' ?>">

                        <div class="mb-2">
                            <label for="u_cedula" class="form-label small fw-semibold mb-1">Cédula de Identidad <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm font-monospace" id="u_cedula"
                                name="cedula" placeholder="V-12345678" required maxlength="12"
                                pattern="^[VE]-\d{5,9}$"
                                title="Formato de cédula válido con prefijo V- o E- (ej. V-12345678)"
                                autocomplete="off"
                                value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['cedula'] ?? '') : '' ?>">
                        </div>

                        <div class="mb-2">
                            <label for="u_nombre" class="form-label small fw-semibold mb-1">Nombre Completo del Funcionario <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="u_nombre"
                                name="nombre" placeholder="Ej: Lcda. María Rivas" required maxlength="80"
                                value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['nombre']) : '' ?>">
                        </div>

                        <div class="mb-2">
                            <label for="u_email" class="form-label small fw-semibold mb-1">Correo Institucional Oficial <span class="text-danger">*</span></label>
                            <input type="email" class="form-control form-control-sm" id="u_email"
                                name="email" placeholder="ej: mrivas@salud.prueba.ve" required
                                maxlength="120"
                                value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['email']) : '' ?>">
                        </div>

                        <div class="mb-2">
                            <label for="u_telefono" class="form-label small fw-semibold mb-1">Número Telefónico <span class="text-muted fw-normal">(Opcional)</span></label>
                            <input type="tel" class="form-control form-control-sm font-monospace" id="u_telefono"
                                name="telefono" placeholder="Ej: 0414-1234567" maxlength="12"
                                pattern="^0(2\d{2}|4(12|14|16|24|26))-\d{7}$"
                                title="Formato nacional de 11 dígitos con operadora (ej. 0414-1234567 o 0251-1234567)"
                                inputmode="numeric" autocomplete="off"
                                value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['telefono'] ?? '') : '' ?>">
                            <div class="form-text text-muted" style="font-size: 0.72rem;">Formato nacional (ej: 0414-1234567 o 0251-1234567)</div>
                        </div>

                        <div class="mb-2">
                            <label for="u_rol_id" class="form-label small fw-semibold mb-1">Rol Operativo <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm" id="u_rol_id" name="rol_id" required>
                                <option value="">-- Seleccionar Rol --</option>
                                <?php foreach ($rolesCatalogo as $ro): ?>
                                    <?php $selR = ($usuarioEdicion && (int) $usuarioEdicion['rol_id'] === (int) $ro['id']) ? 'selected' : ''; ?>
                                    <option value="<?= (int) $ro['id'] ?>" <?= $selR ?>>
                                        <?php
                                        if ((int) $ro['id'] === 1) {
                                            echo 'Administrador Central (Acceso Global)';
                                        } elseif ((int) $ro['id'] === 2) {
                                            echo 'Farmaceuta (Dispensación Sectorial)';
                                        } elseif ((int) $ro['id'] === 3) {
                                            echo 'Auditor Sanitario (Control Forense)';
                                        } else {
                                            echo htmlspecialchars($ro['nombre']) . (!empty($ro['descripcion']) ? ' - ' . htmlspecialchars($ro['descripcion']) : ' [Personalizado]');
                                        }
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-2" id="wrap_matricula_sacs" style="display: none;">
                            <label for="u_matricula_sacs" class="form-label small fw-semibold mb-1">
                                Matrícula SACS / MPPS <span class="text-muted fw-normal">(Facultativo)</span>
                            </label>
                            <input type="text" class="form-control form-control-sm font-monospace" id="u_matricula_sacs"
                                name="matricula_sacs" placeholder="SACS-FAR-00000" maxlength="50"
                                value="<?= $usuarioEdicion ? htmlspecialchars($usuarioEdicion['matricula_sacs'] ?? '') : '' ?>">
                            <div class="text-muted small mt-1" style="font-size: 0.70rem;">
                                Registro sanitario oficial para profesionales farmacéuticos y médicos.
                            </div>
                        </div>

                        <div class="mb-2" id="wrap_centro_salud">
                            <label for="u_centro_salud_id" class="form-label small fw-semibold mb-1">
                                Ambulatorio de Adscripción <span class="text-danger">*</span>
                            </label>
                            <select class="form-select form-select-sm" id="u_centro_salud_id"
                                name="centro_salud_id">
                                <option value="">-- Seleccionar Ambulatorio --</option>
                                <?php foreach ($centrosDisponibles as $cs): ?>
                                    <?php $selC = ($usuarioEdicion && (int) $usuarioEdicion['centro_salud_id'] === (int) $cs['id']) ? 'selected' : ''; ?>
                                    <option value="<?= (int) $cs['id'] ?>" <?= $selC ?>>
                                        <?= htmlspecialchars($cs['nombre']) ?>
                                        (<?= htmlspecialchars($cs['codigo_sicm']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="text-muted small mt-1" style="font-size: 0.70rem;">
                                Delimita la visibilidad estricta de inventario y dispensación del farmaceuta.
                            </div>
                        </div>

                        <?php if ($usuarioEdicion): ?>
                            <div class="mb-3">
                                <label for="u_password" class="form-label small fw-semibold mb-1">
                                    Contraseña <span class="text-muted fw-normal">(Solo si se desea forzar una nueva clave)</span>
                                </label>
                                <input type="password" class="form-control form-control-sm" id="u_password"
                                    name="password"
                                    placeholder="Dejar en blanco para conservar clave actual"
                                    maxlength="72">
                            </div>
                        <?php endif; ?>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                                <?= $usuarioEdicion ? 'Actualizar Operador' : 'Invitar Funcionario y Generar Acceso' ?>
                            </button>
                        </div>
                        <?php if (!$usuarioEdicion): ?>
                            <div class="mt-2 text-muted small" style="font-size: 0.72rem; line-height: 1.35;">
                                El sistema generará una credencial efímera de activación válida por 48 horas sin requerir que el administrador conozca la contraseña personal del funcionario.
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Tabla Operadores -->
    <div class="<?= tienePermiso('USR_GESTIONAR') ? 'col-xl-8 col-lg-7' : 'col-12' ?>">
        <?php if (!empty($ultimoEnlaceInvitacion)): ?>
            <div class="alert alert-secondary border border-secondary-subtle d-flex flex-column flex-md-row align-items-md-center justify-content-between p-3 mb-3 gap-2" role="alert">
                <div>
                    <div class="fw-semibold text-dark small">Invitación lista para activación directa:</div>
                    <div class="text-muted" style="font-size: 0.76rem;">Credencial efímera de activación (48h) generada para evaluación local o contingencia.</div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-grow-1 flex-md-grow-0" style="min-width: 320px; max-width: 520px;">
                    <input type="text" class="form-control form-control-sm font-monospace" id="input_enlace_invitacion" readonly value="<?= htmlspecialchars($ultimoEnlaceInvitacion, ENT_QUOTES, 'UTF-8') ?>">
                    <button type="button" class="btn btn-outline-primary btn-sm px-3 text-nowrap" onclick="copiarEnlaceInvitacion(this)">Copiar Enlace</button>
                </div>
            </div>
        <?php endif; ?>

        <div class="card-sicm">
            <div class="card-header-sicm d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span>Padrón de Operadores y Seguridad</span>
                    <span class="badge bg-primary rounded-pill"><?= count($listaUsuarios) ?></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="btn-group btn-group-sm btn-filter-group" role="group">
                        <a href="index.php?tab=usuarios&estado_u=activos<?= $busquedaU !== '' ? '&q_u=' . urlencode($busquedaU) : '' ?>"
                            class="btn btn-outline-secondary <?= $filtroEstadoU === 'activos' ? 'active' : '' ?>">Activos</a>
                        <a href="index.php?tab=usuarios&estado_u=inactivos<?= $busquedaU !== '' ? '&q_u=' . urlencode($busquedaU) : '' ?>"
                            class="btn btn-outline-secondary <?= $filtroEstadoU === 'inactivos' ? 'active' : '' ?>">Inactivos</a>
                        <a href="index.php?tab=usuarios&estado_u=todos<?= $busquedaU !== '' ? '&q_u=' . urlencode($busquedaU) : '' ?>"
                            class="btn btn-outline-secondary <?= $filtroEstadoU === 'todos' ? 'active' : '' ?>">Todos</a>
                    </div>

                    <form method="GET" action="index.php" class="d-flex m-0">
                        <input type="hidden" name="tab" value="usuarios">
                        <input type="hidden" name="estado_u"
                            value="<?= htmlspecialchars($filtroEstadoU) ?>">
                        <input type="text" name="q_u" class="form-control form-control-sm"
                            style="width: 140px;" placeholder="Buscar..."
                            value="<?= htmlspecialchars($busquedaU) ?>">
                        <?php if ($busquedaU !== ''): ?>
                            <a href="index.php?tab=usuarios&estado_u=<?= htmlspecialchars($filtroEstadoU) ?>"
                                class="btn btn-outline-secondary btn-sm ms-1">✕</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover table-sm table-sicm mb-0">
                    <thead>
                        <tr>
                            <th style="width: 45px;">ID</th>
                            <th>Funcionario / Email</th>
                            <th style="width: 130px;">Rol</th>
                            <th>Jurisdicción Sanitaria</th>
                            <th style="width: 95px;">Estado</th>
                            <th style="width: 140px;" class="text-end pe-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($listaUsuarios)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No hay operadores registrados con ese criterio.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($listaUsuarios as $u): ?>
                                <tr>
                                    <td class="text-muted fw-bold">#<?= (int) $u['id'] ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($u['nombre']) ?></div>
                                        <?php if (!empty($u['cedula'])): ?>
                                            <div class="font-monospace text-secondary" style="font-size: 0.74rem;">
                                                <?= htmlspecialchars($u['cedula']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="text-muted small font-monospace" style="font-size: 0.72rem;">
                                            <?= htmlspecialchars($u['email']) ?>
                                        </div>
                                        <?php if (!empty($u['telefono'])): ?>
                                            <div class="text-secondary font-monospace" style="font-size: 0.72rem;">
                                                <i class="bi bi-telephone-fill me-1" style="font-size: 0.65rem;"></i><?= htmlspecialchars((string)$u['telefono']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $badgeRolClass = match ((int) $u['rol_id']) {
                                            1 => 'bg-primary-subtle text-primary border border-primary-subtle',
                                            2 => 'bg-success-subtle text-success border border-success-subtle',
                                            3 => 'bg-info-subtle text-info border border-info-subtle',
                                            default => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
                                        };
                                        ?>
                                        <span class="badge <?= $badgeRolClass ?>">
                                            <?= htmlspecialchars($u['rol_nombre']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (empty($u['centro_salud_id'])): ?>
                                            <span class="badge bg-light text-secondary border">Red Municipal Completa</span>
                                        <?php else: ?>
                                            <div class="fw-semibold text-dark" style="font-size: 0.80rem;">
                                                <?= htmlspecialchars($u['centro_nombre'] ?? 'Ambulatorio') ?>
                                            </div>
                                            <?php if (!empty($u['centro_codigo'])): ?>
                                                <span class="code-tag"
                                                    style="font-size: 0.68rem;"><?= htmlspecialchars($u['centro_codigo']) ?></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (!empty($u['matricula_sacs'])): ?>
                                            <div class="mt-1">
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle font-monospace" style="font-size: 0.68rem;">
                                                    SACS: <?= htmlspecialchars($u['matricula_sacs']) ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ((int) $u['activo'] === 0): ?>
                                            <span class="badge badge-status-inactive">Inactivo</span>
                                        <?php elseif (($u['estado_cuenta'] ?? '') === 'INVITADO'): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Pendiente Activación</span>
                                        <?php else: ?>
                                            <span class="badge badge-status-active">Activo</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-3">
                                        <div class="d-flex justify-content-end align-items-center gap-1">
                                            <?php if (tienePermiso('AUDIT_VER')): ?>
                                                <a href="index.php?tab=auditoria&subtab=deltas&tabla=usuarios&registro_id=<?= (int) $u['id'] ?>"
                                                    class="btn btn-outline-info btn-sm py-0 px-2 text-decoration-none"
                                                    style="font-size: 0.74rem;" title="Auditoría Delta">
                                                    <i class="bi bi-clock-history me-1"></i>Historial
                                                </a>
                                            <?php endif; ?>
                                            <?php if (tienePermiso('USR_GESTIONAR')): ?>
                                                <?php if ((int) $u['activo'] === 1 && ($u['estado_cuenta'] ?? '') === 'INVITADO'): ?>
                                                    <form method="POST" action="procesar.php" class="d-inline"
                                                        onsubmit="return confirm('¿Reenviar invitación de acceso institucional a <?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?>?');">
                                                        <input type="hidden" name="csrf_token"
                                                            value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="accion" value="reenviar_invitacion">
                                                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                        <button type="submit" class="btn btn-outline-warning btn-sm py-0 px-2"
                                                            style="font-size: 0.74rem;" title="Reenviar invitación">Reenviar</button>
                                                    </form>
                                                <?php endif; ?>
                                                <a href="index.php?tab=usuarios&editar_u=<?= (int) $u['id'] ?>&estado_u=<?= htmlspecialchars($filtroEstadoU) ?>"
                                                    class="btn btn-outline-primary btn-sm py-0 px-2"
                                                    style="font-size: 0.74rem;">Editar</a>
                                                <?php if ((int) $u['id'] !== (int) $usuario['id']): ?>
                                                    <?php if ((int) $u['activo'] === 1): ?>
                                                        <form method="POST" action="procesar.php" class="d-inline"
                                                            onsubmit="return confirm('¿Desactivar operador?');">
                                                            <input type="hidden" name="csrf_token"
                                                                value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                            <input type="hidden" name="accion"
                                                                value="cambiar_estado_usuario">
                                                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                            <input type="hidden" name="estado" value="0">
                                                            <button type="submit"
                                                                class="btn btn-link text-danger p-0 ms-1 text-decoration-none"
                                                                title="Desactivar"
                                                                style="font-size: 0.85rem; line-height: 1;">✕</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form method="POST" action="procesar.php" class="d-inline"
                                                            onsubmit="return confirm('¿Reactivar operador?');">
                                                            <input type="hidden" name="csrf_token"
                                                                value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                            <input type="hidden" name="accion"
                                                                value="cambiar_estado_usuario">
                                                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                            <input type="hidden" name="estado" value="1">
                                                            <button type="submit"
                                                                class="btn btn-outline-success btn-sm py-0 px-1 ms-1"
                                                                style="font-size: 0.74rem;"
                                                                title="Reactivar">Reactivar</button>
                                                        </form>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted small ms-1" style="font-size: 0.70rem;"
                                                        title="Tu sesión actual">(Tú)</span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const rolSelect = document.getElementById('u_rol_id');
    const wrapCentro = document.getElementById('wrap_centro_salud');
    const wrapSacs = document.getElementById('wrap_matricula_sacs');
    const centroSelect = document.getElementById('u_centro_salud_id');

    function actualizarCamposDinamicos() {
        if (!rolSelect) return;
        const rolVal = parseInt(rolSelect.value, 10);
        const optText = rolSelect.options[rolSelect.selectedIndex]?.text.toLowerCase() || '';
        const esFacultativo = (rolVal === 2) || optText.includes('farmac') || optText.includes('médic') || optText.includes('facultativ');

        if (wrapCentro && centroSelect) {
            if (rolVal === 2) {
                wrapCentro.style.display = 'block';
                centroSelect.setAttribute('required', 'required');
            } else {
                wrapCentro.style.display = 'none';
                centroSelect.removeAttribute('required');
            }
        }

        if (wrapSacs) {
            if (esFacultativo) {
                wrapSacs.style.display = 'block';
            } else {
                wrapSacs.style.display = 'none';
            }
        }
    }

    if (rolSelect) {
        rolSelect.addEventListener('change', actualizarCamposDinamicos);
        actualizarCamposDinamicos();
    }

    // 1. Máscara estricta y filtro de caracteres no numéricos en tiempo real para Teléfono
    const inputTel = document.getElementById('u_telefono');
    if (inputTel) {
        inputTel.addEventListener('keydown', function (e) {
            const allowed = ['Backspace', 'Delete', 'ArrowLeft', 'ArrowRight', 'Tab', 'Home', 'End'];
            if (allowed.includes(e.key) || e.ctrlKey || e.metaKey) {
                return;
            }
            if (!/[0-9]/.test(e.key)) {
                e.preventDefault();
            }
        });

        inputTel.addEventListener('input', function (e) {
            let digits = e.target.value.replace(/\D/g, '');
            if (digits.startsWith('58')) {
                digits = '0' + digits.substring(2);
            }
            digits = digits.substring(0, 11);
            if (digits.length > 4) {
                e.target.value = digits.substring(0, 4) + '-' + digits.substring(4);
            } else {
                e.target.value = digits;
            }
        });
    }

    // 2. Máscara estricta y formateo automático de Cédula de Identidad
    const inputCed = document.getElementById('u_cedula');
    if (inputCed) {
        inputCed.addEventListener('input', function (e) {
            let raw = e.target.value.toUpperCase();
            let prefix = 'V-';
            if (raw.startsWith('E')) {
                prefix = 'E-';
            }
            let digits = raw.replace(/\D/g, '').substring(0, 9);
            if (digits.length > 0) {
                e.target.value = prefix + digits;
            } else if (raw === 'E' || raw === 'E-' || raw === 'V' || raw === 'V-') {
                e.target.value = prefix;
            } else {
                e.target.value = '';
            }
        });
    }

    // 3. Validación pre-submit contra valores truncados o incompletos
    const formUsuario = document.getElementById('form-usuario');
    if (formUsuario) {
        formUsuario.addEventListener('submit', function (e) {
            if (inputTel && inputTel.value.trim() !== '') {
                const regexTel = /^0(2\d{2}|4(12|14|16|24|26))-\d{7}$/;
                if (!regexTel.test(inputTel.value.trim())) {
                    e.preventDefault();
                    alert('El número telefónico ingresado no es válido. Debe contener 11 dígitos y código nacional (ej. 0414-1234567 o 0251-1234567).');
                    inputTel.focus();
                    return false;
                }
            }
            if (inputCed && inputCed.value.trim() !== '') {
                const regexCed = /^[VE]-\d{5,9}$/;
                if (!regexCed.test(inputCed.value.trim())) {
                    e.preventDefault();
                    alert('La cédula de identidad debe tener formato V-12345678 o E-12345678.');
                    inputCed.focus();
                    return false;
                }
            }
        });
    }
});

function copiarEnlaceInvitacion(btn) {
    const inp = document.getElementById('input_enlace_invitacion');
    if (!inp) return;
    navigator.clipboard.writeText(inp.value).then(function () {
        const txtOriginal = btn.textContent;
        btn.textContent = 'Copiado';
        btn.classList.replace('btn-outline-primary', 'btn-success');
        setTimeout(function () {
            btn.textContent = txtOriginal;
            btn.classList.replace('btn-success', 'btn-outline-primary');
        }, 2000);
    }).catch(function () {
        inp.select();
        document.execCommand('copy');
    });
}
</script>
