<?php
// src/views/tabs/tab_configuracion.php
// SICM | Module: Institutional Identity and System Parameters
declare(strict_types=1);

if (!tienePermiso('CONFIG_SISTEMA')) {
    header('Location: index.php');
    exit;
}

$moduloNombre = 'Identidad Institucional';
$seccionNombre = 'Administración Central';

$configInst = $configInst ?? obtenerConfiguracionInstitucional($pdo);
$csrfTokenVal = htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8');
?>

<div class="row justify-content-center">
    <div class="col-xl-8 col-lg-10">

        <!-- TARJETA 1: IDENTIDAD INSTITUCIONAL Y JURISDICCIÓN -->
        <div class="card border-light-subtle shadow-sm mb-4">
            <div class="card-header bg-white py-3 px-4 border-bottom border-light-subtle d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-bold text-dark">Información Institucional</h2>
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btn-toggle-identidad">
                    <i class="bi bi-pencil me-1"></i>Modificar
                </button>
            </div>
            <div class="list-group list-group-flush">
                <!-- Nombre oficial del sistema -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                    <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Nombre Oficial del Sistema</span>
                    <span class="fw-bold text-dark text-sm-end"><?= htmlspecialchars((string)($configInst['nombre_sistema'] ?? '')) ?></span>
                </div>

                <!-- Siglas oficiales -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                    <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Siglas Oficiales</span>
                    <span class="font-monospace text-dark text-sm-end fw-semibold text-uppercase"><?= htmlspecialchars((string)($configInst['siglas_sistema'] ?? '')) ?></span>
                </div>

                <!-- Ente rector / Autoridad -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                    <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Ente Rector / Autoridad</span>
                    <span class="text-dark text-sm-end"><?= htmlspecialchars((string)($configInst['ente_rector'] ?? '')) ?></span>
                </div>

                <!-- Municipio / Jurisdicción -->
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1">
                    <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Municipio / Jurisdicción</span>
                    <span class="text-dark text-sm-end"><?= htmlspecialchars((string)($configInst['municipio'] ?? '')) ?></span>
                </div>
            </div>

            <!-- Formulario colapsado de edición -->
            <div class="card-body border-top p-4 d-none" id="seccion-editar-identidad">
                <form action="procesar.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrfTokenVal ?>">
                    <input type="hidden" name="accion" value="guardar_identidad_institucional">

                    <div class="row g-3 mb-3">
                        <div class="col-md-8">
                            <label for="nombre_sistema" class="form-label small fw-semibold text-dark">Nombre oficial del sistema</label>
                            <input type="text" class="form-control form-control-sm" id="nombre_sistema" name="nombre_sistema"
                                value="<?= htmlspecialchars((string)($configInst['nombre_sistema'] ?? '')) ?>" required maxlength="120"
                                placeholder="Ej: Sistema Integrado de Control de Medicamentos">
                        </div>

                        <div class="col-md-4">
                            <label for="siglas_sistema" class="form-label small fw-semibold text-dark">Siglas oficiales</label>
                            <input type="text" class="form-control form-control-sm font-monospace text-uppercase" id="siglas_sistema" name="siglas_sistema"
                                value="<?= htmlspecialchars((string)($configInst['siglas_sistema'] ?? '')) ?>" required maxlength="20"
                                placeholder="Ej: SICM">
                        </div>

                        <div class="col-md-7">
                            <label for="ente_rector" class="form-label small fw-semibold text-dark">Ente rector / Autoridad sanitaria</label>
                            <input type="text" class="form-control form-control-sm" id="ente_rector" name="ente_rector"
                                value="<?= htmlspecialchars((string)($configInst['ente_rector'] ?? '')) ?>" required maxlength="150"
                                placeholder="Ej: Dirección de Salud Municipal - Alcaldía del Municipio Libertador">
                        </div>

                        <div class="col-md-5">
                            <label for="municipio" class="form-label small fw-semibold text-dark">Municipio / Jurisdicción</label>
                            <input type="text" class="form-control form-control-sm" id="municipio" name="municipio"
                                value="<?= htmlspecialchars((string)($configInst['municipio'] ?? '')) ?>" required maxlength="100"
                                placeholder="Ej: Municipio Libertador · Estado Mérida">
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-light btn-sm border" id="btn-cancelar-identidad">Cancelar</button>
                        <button type="submit" class="btn btn-primary-institucional btn-sm">Guardar cambios</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- TARJETA 2: POLÍTICAS DE ALMACENAMIENTO Y SEMÁFORO FEFO -->
        <div class="card border-light-subtle shadow-sm mb-4">
            <div class="card-header bg-white py-3 px-4 border-bottom border-light-subtle d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-bold text-dark">Políticas de Caducidad y Rotación FEFO</h2>
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btn-toggle-fefo">
                    <i class="bi bi-pencil me-1"></i>Modificar
                </button>
            </div>
            <div class="list-group list-group-flush">
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
                    <div>
                        <span class="text-secondary small fw-semibold text-uppercase" style="letter-spacing: 0.03em;">Alerta de Caducidad Temprana</span>
                        <div class="small text-muted mt-0.5">
                            Los lotes farmacéuticos cuya vigencia sea inferior a este plazo activan el semáforo crítico y exigen dispensación prioritaria.
                        </div>
                    </div>
                    <div class="text-sm-end flex-shrink-0">
                        <span class="font-monospace fw-bold text-dark fs-6"><?= (int)($configInst['dias_alerta_fefo'] ?? 60) ?> días previos</span>
                    </div>
                </div>
            </div>

            <!-- Formulario colapsado de edición FEFO -->
            <div class="card-body border-top p-4 d-none" id="seccion-editar-fefo">
                <form action="procesar.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrfTokenVal ?>">
                    <input type="hidden" name="accion" value="guardar_identidad_institucional">

                    <div class="row g-2 align-items-center mb-3">
                        <div class="col-sm-7 col-md-6 col-lg-5">
                            <label for="dias_alerta_fefo" class="form-label small fw-semibold text-dark">Anticipación de alerta (días)</label>
                            <div class="input-group input-group-sm">
                                <input type="number" class="form-control font-monospace" id="dias_alerta_fefo" name="dias_alerta_fefo"
                                    value="<?= (int)($configInst['dias_alerta_fefo'] ?? 60) ?>" min="1" max="365" required>
                                <span class="input-group-text bg-white text-secondary">días previos</span>
                            </div>
                            <div class="form-text text-muted" style="font-size: 0.72rem;">Rango operativo permitido: 1 a 365 días</div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-light btn-sm border" id="btn-cancelar-fefo">Cancelar</button>
                        <button type="submit" class="btn btn-primary-institucional btn-sm">Guardar</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- TARJETA 3: LOGOTIPO Y MEMBRETE OFICIAL -->
        <div class="card border-light-subtle shadow-sm mb-4">
            <div class="card-header bg-white py-3 px-4 border-bottom border-light-subtle">
                <h2 class="h6 mb-0 fw-bold text-dark">Logotipo y Membrete Oficial</h2>
            </div>
            <div class="list-group list-group-flush">
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded border bg-light d-flex align-items-center justify-content-center p-1" style="width: 48px; height: 48px; min-width: 48px;">
                            <?php $logoUrlConfig = obtenerLogoInstitucionalUrl($configInst); ?>
                            <?php if ($logoUrlConfig !== 'public/img/favicon.svg'): ?>
                                <img src="<?= htmlspecialchars($logoUrlConfig) ?>" alt="Logotipo actual" class="img-fluid" style="max-height: 40px; max-width: 40px; object-fit: contain;">
                            <?php else: ?>
                                <i class="bi bi-shield text-secondary fs-4"></i>
                            <?php endif; ?>
                        </div>
                        <div>
                            <div class="fw-semibold text-dark small">Logotipo de membrete</div>
                            <div class="mt-0.5">
                                <?php if ($logoUrlConfig !== 'public/img/favicon.svg'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.70rem; font-weight: 500;">Logotipo Personalizado</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.70rem; font-weight: 500;">Escudo Estándar</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 align-self-start align-self-sm-center">
                        <?php if ($logoUrlConfig !== 'public/img/favicon.svg'): ?>
                            <form action="procesar.php" method="POST" id="form-restablecer-escudo" class="d-inline m-0"
                                data-confirm="¿Desea restablecer el escudo oficial predeterminado?"
                                data-confirm-title="Restablecer Escudo Oficial"
                                data-confirm-btn="Restablecer"
                                data-confirm-variant="danger">
                                <input type="hidden" name="csrf_token" value="<?= $csrfTokenVal ?>">
                                <input type="hidden" name="accion" value="guardar_identidad_institucional">
                                <input type="hidden" name="eliminar_logo" value="1">
                                <button type="submit" class="btn btn-outline-danger btn-sm text-nowrap px-3">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Restablecer escudo
                                </button>
                            </form>
                        <?php endif; ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3 text-nowrap" id="btn-toggle-logo">
                            <i class="bi bi-upload me-1"></i>Cambiar logotipo
                        </button>
                    </div>
                </div>
            </div>

            <!-- Formulario colapsado de cambio de logotipo -->
            <div class="card-body border-top p-4 d-none" id="seccion-editar-logo">
                <form action="procesar.php" method="POST" enctype="multipart/form-data" id="form-subir-logo">
                    <input type="hidden" name="csrf_token" value="<?= $csrfTokenVal ?>">
                    <input type="hidden" name="accion" value="guardar_identidad_institucional">

                    <div class="mb-3">
                        <input type="file" class="d-none" id="logotipo_archivo" name="logotipo_archivo" accept="image/png,image/jpeg,image/webp">
                        <div id="dropzone-logo" class="dropzone-minimal p-3 text-center">
                            <div id="dropzone-content-default">
                                <i class="bi bi-upload text-secondary fs-5 d-block mb-1"></i>
                                <div class="fw-semibold text-dark mb-1" style="font-size: 0.8125rem;">
                                    Arrastra y suelta el logotipo aquí, o haz clic para seleccionarlo
                                </div>
                                <div class="text-secondary" style="font-size: 0.75rem;">
                                    Formatos admitidos: PNG, JPG o WEBP (máximo 2 MB). Se sugiere fondo transparente.
                                </div>
                            </div>

                            <div id="dropzone-preview" class="d-none">
                                <div class="d-flex align-items-center justify-content-center gap-3 flex-wrap">
                                    <img id="preview-img" src="" alt="Previsualización" class="img-fluid rounded border bg-white p-1" style="max-height: 65px; max-width: 120px; object-fit: contain;">
                                    <div class="text-start">
                                        <div id="preview-filename" class="fw-semibold text-dark text-truncate" style="max-width: 240px; font-size: 0.8125rem;"></div>
                                        <div id="preview-filesize" class="text-muted font-monospace" style="font-size: 0.72rem;"></div>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle mt-1" style="font-size: 0.68rem; font-weight: 500;">Listo para guardar</span>
                                    </div>
                                    <button type="button" class="btn btn-ghost-action text-danger ms-2" id="btn-cancelar-archivo" title="Cancelar selección">
                                        <i class="bi bi-trash3 me-1"></i> Quitar
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-light btn-sm border" id="btn-cancelar-logo">Cancelar</button>
                        <button type="submit" class="btn btn-primary-institucional btn-sm" id="btn-guardar-logo" disabled>Guardar logotipo</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- TARJETA 4: APARIENCIA DE LA INTERFAZ -->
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

        <?php if (tienePermiso('SISTEMA_RESPALDO')): ?>
        <!-- TARJETA 5: RESPALDO DE BASE DE DATOS -->
        <div class="card border-light-subtle shadow-sm mb-4">
            <div class="card-header bg-white py-3 px-4 border-bottom border-light-subtle">
                <h2 class="h6 mb-0 fw-bold text-dark">Mantenimiento y Respaldo de Base de Datos</h2>
            </div>
            <div class="list-group list-group-flush">
                <div class="list-group-item py-3 px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
                    <div>
                        <div class="fw-semibold text-dark small">Copia de seguridad completa (.sql.gz)</div>
                        <div class="small text-muted">
                            Genera y descarga un respaldo consistente de tablas, rutinas, triggers y vistas del sistema.
                        </div>
                    </div>
                    <form action="procesar.php" method="POST" class="m-0 flex-shrink-0">
                        <input type="hidden" name="csrf_token" value="<?= $csrfTokenVal ?>">
                        <input type="hidden" name="accion" value="descargar_respaldo">
                        <button type="submit" class="btn btn-outline-primary btn-sm px-3 text-nowrap d-inline-flex align-items-center gap-2">
                            <i class="bi bi-cloud-arrow-down"></i>
                            <span>Crear Respaldo</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // 1. Toggle formulario de Identidad Institucional
    const btnToggleIdentidad = document.getElementById('btn-toggle-identidad');
    const formIdentidad = document.getElementById('seccion-editar-identidad');
    const btnCancelIdentidad = document.getElementById('btn-cancelar-identidad');

    if (btnToggleIdentidad && formIdentidad && btnCancelIdentidad) {
        btnToggleIdentidad.addEventListener('click', () => {
            formIdentidad.classList.toggle('d-none');
            if (!formIdentidad.classList.contains('d-none')) {
                document.getElementById('nombre_sistema')?.focus();
            }
        });
        btnCancelIdentidad.addEventListener('click', () => {
            formIdentidad.classList.add('d-none');
        });
    }

    // 2. Toggle formulario de Políticas FEFO
    const btnToggleFefo = document.getElementById('btn-toggle-fefo');
    const formFefo = document.getElementById('seccion-editar-fefo');
    const btnCancelFefo = document.getElementById('btn-cancelar-fefo');

    if (btnToggleFefo && formFefo && btnCancelFefo) {
        btnToggleFefo.addEventListener('click', () => {
            formFefo.classList.toggle('d-none');
            if (!formFefo.classList.contains('d-none')) {
                document.getElementById('dias_alerta_fefo')?.focus();
            }
        });
        btnCancelFefo.addEventListener('click', () => {
            formFefo.classList.add('d-none');
        });
    }

    // 3. Toggle formulario de Logotipo y Membrete
    const btnToggleLogo = document.getElementById('btn-toggle-logo');
    const formLogo = document.getElementById('seccion-editar-logo');
    const btnCancelLogo = document.getElementById('btn-cancelar-logo');

    if (btnToggleLogo && formLogo && btnCancelLogo) {
        btnToggleLogo.addEventListener('click', () => {
            formLogo.classList.toggle('d-none');
        });
        btnCancelLogo.addEventListener('click', () => {
            formLogo.classList.add('d-none');
            limpiarSeleccionLogo();
        });
    }

    // 4. Drag & Drop y Previsualización de Logotipo
    const dropzone = document.getElementById('dropzone-logo');
    const fileInput = document.getElementById('logotipo_archivo');
    const contentDefault = document.getElementById('dropzone-content-default');
    const contentPreview = document.getElementById('dropzone-preview');
    const previewImg = document.getElementById('preview-img');
    const previewFilename = document.getElementById('preview-filename');
    const previewFilesize = document.getElementById('preview-filesize');
    const btnCancelarArchivo = document.getElementById('btn-cancelar-archivo');
    const btnGuardarLogo = document.getElementById('btn-guardar-logo');

    function limpiarSeleccionLogo() {
        if (fileInput) fileInput.value = '';
        if (previewImg) previewImg.src = '';
        if (previewFilename) previewFilename.textContent = '';
        if (previewFilesize) previewFilesize.textContent = '';
        if (contentPreview) contentPreview.classList.add('d-none');
        if (contentDefault) contentDefault.classList.remove('d-none');
        if (btnGuardarLogo) btnGuardarLogo.disabled = true;
    }

    function mostrarPrevisualizacion(file) {
        const tiposPermitidos = ['image/png', 'image/jpeg', 'image/webp'];
        if (!tiposPermitidos.includes(file.type)) {
            alert('Formato no permitido. Por favor seleccione un archivo PNG, JPG o WEBP.');
            limpiarSeleccionLogo();
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            alert('El archivo seleccionado supera el límite de 2 MB.');
            limpiarSeleccionLogo();
            return;
        }

        const reader = new FileReader();
        reader.onload = (e) => {
            previewImg.src = e.target.result;
            previewFilename.textContent = file.name;
            const sizeKB = file.size / 1024;
            previewFilesize.textContent = sizeKB > 1024 ? (sizeKB / 1024).toFixed(2) + ' MB' : sizeKB.toFixed(1) + ' KB';
            contentDefault.classList.add('d-none');
            contentPreview.classList.remove('d-none');
            if (btnGuardarLogo) btnGuardarLogo.disabled = false;
        };
        reader.readAsDataURL(file);
    }

    if (dropzone && fileInput) {
        dropzone.addEventListener('click', (e) => {
            if (e.target.closest('#btn-cancelar-archivo')) return;
            fileInput.click();
        });

        ['dragenter', 'dragover'].forEach(eventName => {
            dropzone.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.add('dragover');
            }, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropzone.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.remove('dragover');
            }, false);
        });

        dropzone.addEventListener('drop', (e) => {
            const files = e.dataTransfer ? e.dataTransfer.files : null;
            if (files && files.length > 0) {
                fileInput.files = files;
                mostrarPrevisualizacion(files[0]);
            }
        });

        fileInput.addEventListener('change', () => {
            if (fileInput.files && fileInput.files.length > 0) {
                mostrarPrevisualizacion(fileInput.files[0]);
            }
        });
    }

    if (btnCancelarArchivo) {
        btnCancelarArchivo.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            limpiarSeleccionLogo();
        });
    }

});
</script>
