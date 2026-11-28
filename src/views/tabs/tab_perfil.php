<?php
// src/views/tabs/tab_perfil.php
// SICM | Perfil del Funcionario y Seguridad de Acceso
declare(strict_types=1);

$seccionNombre = 'Cuenta Institucional';
$moduloNombre  = 'Mi Perfil';

$usuarioSesionId = (int)($usuarioSesionId ?? ($usuario['id'] ?? ($_SESSION['usuario_id'] ?? 0)));
if ($usuarioSesionId <= 0) {
    echo '<div class="alert alert-danger">Error de autenticación: sesión de usuario no válida.</div>';
    return;
}

// Cargar datos del usuario desde la base de datos
$stmtPerfil = $pdo->prepare("
    SELECT u.id, u.nombre, u.cedula, u.email, u.telefono, u.matricula_sacs,
           u.rol_id, r.nombre AS rol_nombre,
           u.centro_salud_id, cs.nombre AS centro_nombre, cs.codigo_sicm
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
    ? htmlspecialchars((string)$perfil['centro_nombre']) . ' <span class="font-monospace text-muted">(' . htmlspecialchars((string)$perfil['codigo_sicm']) . ')</span>'
    : '<span class="text-secondary fw-semibold">Sede Central / Red Municipal</span>';

$csrfTokenVal = htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8');
?>

<div class="row justify-content-center">
    <div class="col-xl-8 col-lg-10">

        <!-- BLOQUE 1: DATOS PERSONALES -->
        <div class="card border-light-subtle shadow-sm mb-4">
            <div class="card-header bg-white py-3 border-bottom border-light-subtle">
                <h2 class="h6 mb-0 fw-bold text-dark">Información del Funcionario</h2>
            </div>
            <div class="list-group list-group-flush">
                
                <!-- Nombre Completo -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                    <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Nombre Completo</span>
                    <span class="fw-bold text-dark text-sm-end"><?= htmlspecialchars((string)$perfil['nombre']) ?></span>
                </div>

                <!-- Cédula de Identidad -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                    <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Cédula de Identidad</span>
                    <span class="font-monospace text-dark text-sm-end fw-semibold">
                        <?= !empty($perfil['cedula']) ? htmlspecialchars((string)$perfil['cedula']) : '<span class="text-muted">No asignada</span>' ?>
                    </span>
                </div>

                <!-- Correo Institucional -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                    <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Correo Institucional</span>
                    <span class="font-monospace text-dark text-sm-end"><?= htmlspecialchars((string)$perfil['email']) ?></span>
                </div>

                <!-- Rol -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                    <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Rol Asignado</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1 text-sm-end align-self-start align-self-sm-center">
                        <?= htmlspecialchars($rolLabel) ?>
                    </span>
                </div>

                <!-- Sede de Adscripción -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                    <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Sede de Adscripción</span>
                    <span class="text-sm-end"><?= $centroLabel ?></span>
                </div>

                <!-- Matrícula SACS (si aplica) -->
                <?php if (!empty($perfil['matricula_sacs'])): ?>
                    <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                        <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Matrícula Sanitaria (SACS / MPPS)</span>
                        <span class="font-monospace text-dark text-sm-end fw-semibold"><?= htmlspecialchars((string)$perfil['matricula_sacs']) ?></span>
                    </div>
                <?php endif; ?>

                <!-- Teléfono con Edición Revelada -->
                <div class="list-group-item py-3 px-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                        <div>
                            <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Número Telefónico</span>
                            <div class="font-monospace text-dark mt-1" id="telefono-display">
                                <?= !empty($perfil['telefono']) ? htmlspecialchars((string)$perfil['telefono']) : '<span class="text-muted fst-italic">No registrado</span>' ?>
                            </div>
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3 align-self-start align-self-sm-center" id="btn-toggle-telefono">
                            <i class="bi bi-pencil me-1"></i>Modificar
                        </button>
                    </div>

                    <!-- Formulario de Edición de Teléfono (Oculto por defecto) -->
                    <div class="mt-3 pt-3 border-top d-none" id="seccion-editar-telefono">
                        <form action="procesar.php" method="POST">
                            <input type="hidden" name="csrf_token" value="<?= $csrfTokenVal ?>">
                            <input type="hidden" name="accion" value="actualizar_telefono">
                            <div class="row g-2 align-items-center">
                                <div class="col-sm-8">
                                    <input type="tel" class="form-control form-control-sm font-monospace" name="telefono" id="input-telefono"
                                        placeholder="Ej: 0414-1234567" maxlength="12"
                                        pattern="^0(2\d{2}|4(12|14|16|24|26))-\d{7}$"
                                        title="Formato nacional de 11 dígitos con operadora (ej. 0414-1234567 o 0251-1234567)"
                                        inputmode="numeric" autocomplete="off"
                                        value="<?= htmlspecialchars((string)($perfil['telefono'] ?? '')) ?>">
                                    <div class="form-text text-muted" style="font-size: 0.72rem;">Formato nacional (ej: 0414-1234567 o 0251-1234567)</div>
                                </div>
                                <div class="col-sm-4 d-flex gap-2 align-self-start">
                                    <button type="submit" class="btn btn-primary-institucional btn-sm flex-fill justify-content-center">Guardar</button>
                                    <button type="button" class="btn btn-light btn-sm border" id="btn-cancelar-telefono">Cancelar</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        </div>

        <!-- BLOQUE 2: SEGURIDAD Y ACCESO -->
        <div class="card border-light-subtle shadow-sm mb-4">
            <div class="card-header bg-white py-3 border-bottom border-light-subtle">
                <h2 class="h6 mb-0 fw-bold text-dark">Seguridad de la Cuenta</h2>
            </div>
            <div class="list-group list-group-flush">
                
                <!-- Fila: Contraseña Personal -->
                <div class="list-group-item py-3 px-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                        <div>
                            <div class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Contraseña</div>
                            <div class="text-muted mt-1 font-monospace" style="letter-spacing: 0.15em;">••••••••••••</div>
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3 align-self-start align-self-sm-center" id="btn-toggle-password">
                            <i class="bi bi-key me-1"></i>Cambiar contraseña
                        </button>
                    </div>

                    <!-- Formulario de Cambio de Contraseña (Oculto por defecto) -->
                    <div class="mt-3 pt-3 border-top d-none" id="seccion-cambiar-password">
                        <form action="procesar.php" method="POST">
                            <input type="hidden" name="csrf_token" value="<?= $csrfTokenVal ?>">
                            <input type="hidden" name="accion" value="cambiar_password_propia">

                            <div class="mb-3">
                                <label for="password_actual" class="form-label small fw-semibold text-dark">Contraseña actual</label>
                                <div class="input-group input-group-sm">
                                    <input type="password" class="form-control" id="password_actual" name="password_actual" required autocomplete="current-password" maxlength="72">
                                    <button class="btn btn-outline-secondary" type="button" data-toggle-target="password_actual">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <label for="password_nueva" class="form-label small fw-semibold text-dark">Nueva contraseña</label>
                                    <div class="input-group input-group-sm">
                                        <input type="password" class="form-control" id="password_nueva" name="password_nueva" required autocomplete="new-password" maxlength="72">
                                        <button class="btn btn-outline-secondary" type="button" data-toggle-target="password_nueva">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <label for="password_confirm" class="form-label small fw-semibold text-dark">Confirmar nueva contraseña</label>
                                    <div class="input-group input-group-sm">
                                        <input type="password" class="form-control" id="password_confirm" name="password_confirm" required autocomplete="new-password" maxlength="72">
                                        <button class="btn btn-outline-secondary" type="button" data-toggle-target="password_confirm">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="small text-muted mb-3 bg-light p-2.5 rounded border border-light-subtle" style="font-size: 0.75rem;">
                                La nueva contraseña debe tener mínimo 8 caracteres, incluyendo mayúsculas, minúsculas, números y al menos un símbolo especial.
                            </div>

                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-light btn-sm border" id="btn-cancelar-password">Cancelar</button>
                                <button type="submit" class="btn btn-primary-institucional btn-sm">Actualizar Contraseña</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Fila: Desconexión de Sesiones Remotas -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
                    <div>
                        <div class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Sesiones activas</div>
                        <div class="small text-muted mt-0.5">
                            Cierra el acceso de tu cuenta en cualquier otra computadora o navegador manteniendo abierta únicamente esta sesión.
                        </div>
                    </div>
                    <form action="procesar.php" method="POST" id="form-cerrar-sesiones"
                        data-confirm="¿Desea cerrar la sesión de su cuenta en todos los demás dispositivos y navegadores?"
                        data-confirm-title="Cerrar Sesiones Remotas"
                        data-confirm-btn="Cerrar sesiones"
                        data-confirm-variant="danger">
                        <input type="hidden" name="csrf_token" value="<?= $csrfTokenVal ?>">
                        <input type="hidden" name="accion" value="cerrar_sesiones_remotas">
                        <button type="submit" class="btn btn-outline-danger btn-sm text-nowrap px-3 align-self-start align-self-sm-center">
                            <i class="bi bi-box-arrow-right me-1"></i>Cerrar otras sesiones
                        </button>
                    </form>
                </div>

            </div>
        </div>

        <!-- BLOQUE 3: APARIENCIA DE LA INTERFAZ -->
        <div class="card border-light-subtle shadow-sm mb-4">
            <div class="card-header bg-white py-3 px-4 border-bottom border-light-subtle">
                <h2 class="h6 mb-0 fw-bold text-dark">Apariencia de la Interfaz</h2>
            </div>
            <div class="list-group list-group-flush">
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
                    <div>
                        <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Tema Visual del Sistema</span>
                        <div class="small text-muted mt-0.5">
                            Seleccione el esquema de color de la consola operativa. La preferencia se guarda en este navegador.
                        </div>
                    </div>
                    <div class="btn-group btn-group-sm theme-choice-group flex-shrink-0" role="group" aria-label="Selector de tema visual">
                        <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center justify-content-center gap-1.5" data-theme-choice="light" aria-pressed="false">
                            <i class="bi bi-sun"></i>
                            <span>Claro</span>
                        </button>
                        <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center justify-content-center gap-1.5" data-theme-choice="dark" aria-pressed="false">
                            <i class="bi bi-moon"></i>
                            <span>Oscuro</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // 1. Alternar formulario de edición de teléfono
    const btnToggleTel = document.getElementById('btn-toggle-telefono');
    const formTel = document.getElementById('seccion-editar-telefono');
    const btnCancelTel = document.getElementById('btn-cancelar-telefono');
    const inputTelPerfil = document.getElementById('input-telefono');

    if (inputTelPerfil) {
        inputTelPerfil.addEventListener('keydown', (e) => {
            const allowed = ['Backspace', 'Delete', 'ArrowLeft', 'ArrowRight', 'Tab', 'Home', 'End'];
            if (allowed.includes(e.key) || e.ctrlKey || e.metaKey) return;
            if (!/[0-9]/.test(e.key)) e.preventDefault();
        });
        inputTelPerfil.addEventListener('input', (e) => {
            let digits = e.target.value.replace(/\D/g, '');
            if (digits.startsWith('58')) digits = '0' + digits.substring(2);
            digits = digits.substring(0, 11);
            if (digits.length > 4) {
                e.target.value = digits.substring(0, 4) + '-' + digits.substring(4);
            } else {
                e.target.value = digits;
            }
        });
    }

    if (btnToggleTel && formTel && btnCancelTel) {
        btnToggleTel.addEventListener('click', () => {
            formTel.classList.toggle('d-none');
            if (!formTel.classList.contains('d-none')) {
                document.getElementById('input-telefono')?.focus();
            }
        });
        btnCancelTel.addEventListener('click', () => {
            formTel.classList.add('d-none');
        });
    }

    // 2. Alternar formulario de cambio de contraseña
    const btnTogglePass = document.getElementById('btn-toggle-password');
    const formPass = document.getElementById('seccion-cambiar-password');
    const btnCancelPass = document.getElementById('btn-cancelar-password');

    if (btnTogglePass && formPass && btnCancelPass) {
        btnTogglePass.addEventListener('click', () => {
            formPass.classList.toggle('d-none');
            if (!formPass.classList.contains('d-none')) {
                document.getElementById('password_actual')?.focus();
            }
        });
        btnCancelPass.addEventListener('click', () => {
            formPass.classList.add('d-none');
        });
    }

    // 3. Ver / Ocultar campos de contraseña individuales
    document.querySelectorAll('[data-toggle-target]').forEach(btn => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-target');
            const input = document.getElementById(targetId);
            const icon = btn.querySelector('i');
            if (input) {
                const isPass = input.type === 'password';
                input.type = isPass ? 'text' : 'password';
                if (icon) {
                    icon.className = isPass ? 'bi bi-eye-slash' : 'bi bi-eye';
                }
            }
        });
    });

});
</script>
