<?php
// src/views/tabs/tab_perfil.php
// SICM | Mi Perfil Institucional y Control de Sesiones
declare(strict_types=1);

$seccionNombre = 'Cuenta Institucional';
$moduloNombre  = 'Mi Perfil';

$usuarioSesionId = (int)($usuarioSesionId ?? ($usuario['id'] ?? ($_SESSION['usuario_id'] ?? 0)));
if ($usuarioSesionId <= 0) {
    echo '<div class="alert alert-danger">Error de autenticación: sesión de usuario no válida.</div>';
    return;
}

// Cargar datos frescos del usuario desde la base de datos
$stmtPerfil = $pdo->prepare("
    SELECT u.id, u.nombre, u.cedula, u.email, u.telefono, u.matricula_sacs,
           u.rol_id, r.nombre AS rol_nombre,
           u.centro_salud_id, cs.nombre AS centro_nombre, cs.codigo_sicm,
           u.session_version, u.estado_cuenta, u.created_at, u.updated_at
    FROM usuarios u
    INNER JOIN roles r ON r.id = u.rol_id
    LEFT JOIN centros_salud cs ON cs.id = u.centro_salud_id
    WHERE u.id = :uid
    LIMIT 1
");
$stmtPerfil->execute([':uid' => $usuarioSesionId]);
$perfil = $stmtPerfil->fetch();

if (!$perfil) {
    echo '<div class="alert alert-danger">Error al cargar la información del perfil del funcionario.</div>';
    return;
}

$rolLabel = match ((string)$perfil['rol_nombre']) {
    'rol_admin' => 'Administrador Central',
    'rol_farmaceuta' => 'Farmacéutico Operador',
    'rol_auditor' => 'Auditor Sanitario',
    default => ucwords(str_replace(['rol_', '_'], ['', ' '], (string)$perfil['rol_nombre']))
};

$centroLabel = !empty($perfil['centro_nombre'])
    ? htmlspecialchars($perfil['centro_nombre']) . ' <span class="font-monospace text-muted">(' . htmlspecialchars((string)$perfil['codigo_sicm']) . ')</span>'
    : '<span class="text-secondary fw-semibold">Sede Central / Red Municipal Completa</span>';
?>

<div class="row g-4">
    <!-- COLUMNA 1: Ficha de Identidad Institucional y Seguridad de Sesión -->
    <div class="col-lg-5">
        <!-- Tarjeta de Ficha de Identidad (Solo Lectura) -->
        <div class="card border-light-subtle shadow-sm mb-4">
            <div class="card-header bg-white py-3 border-bottom border-light-subtle d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-person-badge fs-5 text-primary"></i>
                    <h2 class="h6 mb-0 fw-bold text-dark">Ficha de Identidad Institucional</h2>
                </div>
                <span class="badge bg-secondary-subtle text-secondary border font-monospace" style="font-size: 0.7rem;">
                    <i class="bi bi-lock-fill me-1"></i>Solo Lectura
                </span>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.03em;">Nombre Completo</div>
                    <div class="fs-6 fw-bold text-dark"><?= htmlspecialchars((string)$perfil['nombre']) ?></div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.03em;">Cédula de Identidad</div>
                        <div class="font-monospace fw-semibold text-dark">
                            <?= !empty($perfil['cedula']) ? htmlspecialchars((string)$perfil['cedula']) : '<span class="text-muted">No asignada</span>' ?>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.03em;">Rol Asignado</div>
                        <div><span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= htmlspecialchars($rolLabel) ?></span></div>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.03em;">Correo Institucional</div>
                    <div class="font-monospace text-dark"><?= htmlspecialchars((string)$perfil['email']) ?></div>
                </div>

                <div class="mb-3">
                    <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.03em;">Ambulatorio de Adscripción</div>
                    <div class="small"><?= $centroLabel ?></div>
                </div>

                <?php if (!empty($perfil['matricula_sacs'])): ?>
                    <div class="mb-3">
                        <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.03em;">Matrícula SACS / MPPS</div>
                        <div class="font-monospace text-dark fw-semibold"><?= htmlspecialchars((string)$perfil['matricula_sacs']) ?></div>
                    </div>
                <?php endif; ?>

                <div class="row g-3 pt-2 border-top border-light-subtle" style="font-size: 0.75rem;">
                    <div class="col-6">
                        <span class="text-muted">Estado de Cuenta:</span>
                        <span class="badge bg-success-subtle text-success border border-success-subtle"><?= htmlspecialchars((string)$perfil['estado_cuenta']) ?></span>
                    </div>
                    <div class="col-6">
                        <span class="text-muted">Alta en Sistema:</span>
                        <span class="font-monospace text-secondary"><?= htmlspecialchars(substr((string)$perfil['created_at'], 0, 10)) ?></span>
                    </div>
                </div>

                <div class="alert alert-secondary py-2 px-2.5 mt-3 mb-0 d-flex align-items-start gap-2 border-secondary-subtle" style="font-size: 0.75rem;">
                    <i class="bi bi-info-circle-fill text-secondary flex-shrink-0 mt-0.5"></i>
                    <div>Datos de identidad jurídica sujetos a trazabilidad farmacéutica estricta. Modificaciones reservadas a la administración central.</div>
                </div>
            </div>
        </div>

        <!-- Tarjeta de Seguridad de Sesiones y Revocación Remota -->
        <div class="card border-light-subtle shadow-sm">
            <div class="card-header bg-white py-3 border-bottom border-light-subtle d-flex align-items-center gap-2">
                <i class="bi bi-shield-lock fs-5 text-primary"></i>
                <h2 class="h6 mb-0 fw-bold text-dark">Sesiones y Control de Acceso</h2>
            </div>
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3 p-2 bg-light rounded border border-light-subtle">
                    <div>
                        <div class="small fw-semibold text-dark">Versión de Sesión Activa</div>
                        <div class="text-muted" style="font-size: 0.75rem;">Contador de revocación de tokens concurrentes</div>
                    </div>
                    <span class="badge bg-dark font-monospace fs-6 px-2.5 py-1">v<?= (int)$perfil['session_version'] ?></span>
                </div>

                <p class="small text-secondary mb-3" style="font-size: 0.8125rem;">
                    Si sospecha que su cuenta fue abierta en un equipo no confiable o extravió un dispositivo móvil, puede invalidar de inmediato todas las sesiones activas en otros equipos manteniendo únicamente abierta su sesión actual.
                </p>

                <form action="procesar.php" method="POST" id="form-revocar-sesiones">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="cerrar_sesiones_remotas">
                    <button type="submit" class="btn btn-outline-danger btn-sm w-100 d-flex align-items-center justify-content-center py-2 fw-semibold"
                        id="btn-revocar-remotas">
                        <i class="bi bi-power me-2"></i>Cerrar sesiones en otros dispositivos
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- COLUMNA 2: Actualización de Contacto y Cambio de Contraseña -->
    <div class="col-lg-7">
        <!-- Formulario 1: Contacto Directo -->
        <div class="card border-light-subtle shadow-sm mb-4">
            <div class="card-header bg-white py-3 border-bottom border-light-subtle d-flex align-items-center gap-2">
                <i class="bi bi-telephone fs-5 text-primary"></i>
                <h2 class="h6 mb-0 fw-bold text-dark">Contacto Institucional Directo</h2>
            </div>
            <div class="card-body">
                <form action="procesar.php" method="POST" id="form-contacto">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="actualizar_telefono">

                    <div class="mb-3">
                        <label for="telefono" class="form-label small fw-semibold text-dark">Teléfono Móvil / Contacto</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-telephone-fill"></i></span>
                            <input type="text" class="form-control font-monospace" id="telefono" name="telefono"
                                placeholder="0414-1234567 o +58 412 1234567" maxlength="25"
                                value="<?= htmlspecialchars((string)($perfil['telefono'] ?? '')) ?>">
                        </div>
                        <div class="form-text text-muted" style="font-size: 0.75rem;">
                            Número de contacto utilizado para notificaciones operativas y emergencias del servicio farmacéutico.
                        </div>
                    </div>

                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary btn-sm px-3 py-1.5 fw-semibold">
                            <i class="bi bi-check2 me-1"></i>Actualizar Teléfono
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Formulario 2: Cambio de Contraseña Personal -->
        <div class="card border-light-subtle shadow-sm">
            <div class="card-header bg-white py-3 border-bottom border-light-subtle d-flex align-items-center gap-2">
                <i class="bi bi-key fs-5 text-primary"></i>
                <h2 class="h6 mb-0 fw-bold text-dark">Actualización de Contraseña Personal</h2>
            </div>
            <div class="card-body">
                <form action="procesar.php" method="POST" id="form-cambio-pass">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="cambiar_password_propia">

                    <!-- Contraseña Actual (Step-Up Verification) -->
                    <div class="mb-3">
                        <label for="password_actual" class="form-label small fw-semibold text-dark">Contraseña Actual</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="password_actual" name="password_actual"
                                placeholder="Ingrese su contraseña actual para validar su identidad" required autocomplete="current-password"
                                style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                            <button class="btn btn-outline-secondary" type="button" id="btn-toggle-actual" title="Mostrar contraseña" aria-label="Mostrar contraseña">
                                <i class="bi bi-eye" id="eye-icon-actual"></i>
                            </button>
                        </div>
                        <div class="form-text text-muted" style="font-size: 0.75rem;">
                            Verificación de identidad requerida antes de aplicar cambios a su credencial institucional.
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="password_nueva" class="form-label small fw-semibold text-dark">Nueva Contraseña</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="password_nueva" name="password_nueva"
                                    placeholder="Mínimo 8 caracteres" required autocomplete="new-password"
                                    style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                                <button class="btn btn-outline-secondary" type="button" id="btn-toggle-nueva" title="Mostrar contraseña" aria-label="Mostrar contraseña">
                                    <i class="bi bi-eye" id="eye-icon-nueva"></i>
                                </button>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="password_confirm" class="form-label small fw-semibold text-dark">Confirmar Nueva Contraseña</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="password_confirm" name="password_confirm"
                                    placeholder="Repita la nueva contraseña" required autocomplete="new-password"
                                    style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                                <button class="btn btn-outline-secondary" type="button" id="btn-toggle-confirm" title="Mostrar contraseña" aria-label="Mostrar contraseña">
                                    <i class="bi bi-eye" id="eye-icon-confirm"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="p-2.5 mb-3 bg-light rounded border border-light-subtle" style="font-size: 0.74rem; color: #475569;">
                        <div class="fw-semibold mb-1">Criterios de seguridad institucional:</div>
                        <ul class="mb-0 ps-3">
                            <li>Longitud entre 8 y 72 caracteres.</li>
                            <li>Al menos una mayúscula y una minúscula.</li>
                            <li>Al menos un número y un carácter especial.</li>
                            <li>No puede ser idéntica a su contraseña actual.</li>
                        </ul>
                    </div>

                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary btn-sm px-3 py-1.5 fw-semibold">
                            <i class="bi bi-shield-check me-1"></i>Actualizar Contraseña
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // Alternar visibilidad de campos de contraseña
    function enlazarToggle(inputId, btnId, iconId) {
        const input = document.getElementById(inputId);
        const btn = document.getElementById(btnId);
        const icon = document.getElementById(iconId);
        if (input && btn) {
            btn.addEventListener('click', () => {
                const isPass = input.getAttribute('type') === 'password';
                input.setAttribute('type', isPass ? 'text' : 'password');
                if (icon) {
                    icon.classList.toggle('bi-eye', !isPass);
                    icon.classList.toggle('bi-eye-slash', isPass);
                }
            });
        }
    }

    enlazarToggle('password_actual', 'btn-toggle-actual', 'eye-icon-actual');
    enlazarToggle('password_nueva', 'btn-toggle-nueva', 'eye-icon-nueva');
    enlazarToggle('password_confirm', 'btn-toggle-confirm', 'eye-icon-confirm');

    // Confirmación para revocar sesiones remotas
    const formRevocar = document.getElementById('form-revocar-sesiones');
    if (formRevocar) {
        formRevocar.addEventListener('submit', (e) => {
            const ok = confirm('¿Está seguro de cerrar todas las sesiones activas en otros dispositivos? Las sesiones abiertas en otros navegadores o computadoras se cerrarán inmediatamente.');
            if (!ok) {
                e.preventDefault();
            }
        });
    }
});
</script>
