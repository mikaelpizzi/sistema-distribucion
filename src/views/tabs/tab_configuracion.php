<?php
// src/views/tabs/tab_configuracion.php
// SICM | Module: Institutional Identity and System Parameters
declare(strict_types=1);

if (!tienePermiso('CONFIG_SISTEMA')) {
    header('Location: index.php');
    exit;
}

$moduloNombre = 'Identidad Institucional';
$seccionNombre = 'Configuración';
?>

<style>
.btn-primary-institucional {
    background-color: #0F172A; color: #FFFFFF; border: 1px solid #0F172A;
    font-size: 0.8125rem; font-weight: 500; height: 36px; padding: 0 16px;
    border-radius: 6px; display: inline-flex; align-items: center; justify-content: center;
    gap: 6px; transition: background-color 0.15s ease, border-color 0.15s ease;
}
.btn-primary-institucional:hover { background-color: #1E293B; border-color: #1E293B; color: #FFFFFF; }
.btn-ghost-action {
    background: transparent; border: 1px solid transparent; color: #475569;
    border-radius: 4px; padding: 3px 8px; font-size: 0.80rem; font-weight: 500; line-height: 1.4;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.btn-ghost-action:hover { background-color: #F1F5F9; border-color: #E2E8F0; color: #0F172A; }
.dropzone-minimal {
    border: 1px dashed #CBD5E1; background-color: #F8FAFC; border-radius: 6px;
    cursor: pointer; transition: background-color 0.15s ease, border-color 0.15s ease;
}
.dropzone-minimal:hover, .dropzone-minimal.dragover { border-color: #0F172A; background-color: #F1F5F9; }
.logo-preview-box { background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 6px; min-height: 110px; }
</style>

<div class="row justify-content-center">
    <div class="col-xl-9 col-lg-11">
        <div class="card border-light-subtle shadow-sm bg-white">
            <div class="card-header bg-white py-3 px-4 border-bottom border-light-subtle">
                <h5 class="fw-bold text-dark mb-1" style="font-size: 1.05rem;">Identidad Institucional y Red Sanitaria</h5>
                <div style="color: #64748B; font-size: 0.8125rem;">
                    Configuración de autoridad rectora, semáforo de inventario y membrete oficial del sistema.
                </div>
            </div>

            <div class="card-body p-4">
                <form action="procesar.php?accion=guardar_identidad_institucional" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenerCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">

                    <!-- Bloque 1: Parámetros del sistema y jurisdicción -->
                    <div>
                        <h6 class="fw-bold text-dark mb-1" style="font-size: 0.875rem;">Parámetros del sistema y jurisdicción</h6>
                        <div class="text-secondary small mb-3" style="font-size: 0.80rem;">
                            Denominación oficial del despliegue sanitario y delimitación geográfica administrativa.
                        </div>

                        <div class="row g-3">
                            <div class="col-md-8">
                                <label for="nombre_sistema" class="form-label small fw-semibold text-dark mb-1">Nombre oficial del sistema</label>
                                <input type="text" class="form-control form-control-sm" id="nombre_sistema" name="nombre_sistema"
                                    value="<?= htmlspecialchars((string)($configInst['nombre_sistema'] ?? '')) ?>" required maxlength="120"
                                    placeholder="Ej: Sistema Integrado de Control de Medicamentos">
                            </div>

                            <div class="col-md-4">
                                <label for="siglas_sistema" class="form-label small fw-semibold text-dark mb-1">Siglas oficiales</label>
                                <input type="text" class="form-control form-control-sm font-monospace text-uppercase" id="siglas_sistema" name="siglas_sistema"
                                    value="<?= htmlspecialchars((string)($configInst['siglas_sistema'] ?? '')) ?>" required maxlength="20"
                                    placeholder="Ej: SICM">
                            </div>

                            <div class="col-md-7">
                                <label for="ente_rector" class="form-label small fw-semibold text-dark mb-1">Ente rector / Autoridad sanitaria</label>
                                <input type="text" class="form-control form-control-sm" id="ente_rector" name="ente_rector"
                                    value="<?= htmlspecialchars((string)($configInst['ente_rector'] ?? '')) ?>" required maxlength="150"
                                    placeholder="Ej: Dirección de Salud Municipal - Alcaldía de Baruta">
                            </div>

                            <div class="col-md-5">
                                <label for="municipio" class="form-label small fw-semibold text-dark mb-1">Municipio / Entidad federal</label>
                                <input type="text" class="form-control form-control-sm" id="municipio" name="municipio"
                                    value="<?= htmlspecialchars((string)($configInst['municipio'] ?? '')) ?>" required maxlength="100"
                                    placeholder="Ej: Municipio Autónomo Baruta">
                            </div>
                        </div>
                    </div>

                    <div class="border-top my-4"></div>

                    <!-- Bloque 2: Semáforo y Reglas Operativas FEFO -->
                    <div>
                        <h6 class="fw-bold text-dark mb-1" style="font-size: 0.875rem;">Semáforo y políticas de almacenamiento</h6>
                        <div class="text-secondary small mb-3" style="font-size: 0.80rem;">
                            Parámetros temporales de control para rotación estricta por fecha de vencimiento (FEFO).
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6 col-lg-5">
                                <label for="dias_alerta_fefo" class="form-label small fw-semibold text-dark mb-1">Días de anticipación para alerta de vencimiento</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" class="form-control font-monospace" id="dias_alerta_fefo" name="dias_alerta_fefo"
                                        value="<?= (int)($configInst['dias_alerta_fefo'] ?? 60) ?>" min="1" max="365" required>
                                    <span class="input-group-text bg-white text-secondary" style="font-size: 0.8125rem;">días previos</span>
                                </div>
                                <div class="text-secondary mt-1.5" style="font-size: 0.76rem; line-height: 1.4;">
                                    Los lotes farmacéuticos cuya vigencia sea inferior o igual a este plazo activan el semáforo crítico y exigen dispensación prioritaria.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="border-top my-4"></div>

                    <!-- Bloque 3: Logotipo y Membrete Institucional -->
                    <div>
                        <h6 class="fw-bold text-dark mb-1" style="font-size: 0.875rem;">Logotipo y membrete oficial</h6>
                        <div class="text-secondary small mb-3" style="font-size: 0.80rem;">
                            Identidad gráfica aplicada en encabezados del sistema, reportes periciales y pantallas de autenticación.
                        </div>

                        <div class="row g-3 align-items-start">
                            <div class="col-md-4 col-lg-3">
                                <label class="form-label small fw-semibold text-dark mb-1">Estado actual</label>
                                <div class="logo-preview-box p-3 d-flex flex-column align-items-center justify-content-center text-center">
                                    <?php if (!empty($configInst['logotipo_ruta'])): ?>
                                        <img src="<?= htmlspecialchars((string)$configInst['logotipo_ruta']) ?>" alt="Logotipo actual" class="img-fluid mb-2" style="max-height: 65px; object-fit: contain;">
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.70rem; font-weight: 500;">Logotipo Personalizado</span>
                                    <?php else: ?>
                                        <i class="bi bi-shield text-secondary fs-3 mb-1"></i>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.70rem; font-weight: 500;">Escudo Predeterminado</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($configInst['logotipo_ruta'])): ?>
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" id="eliminar_logo" name="eliminar_logo" value="1">
                                        <label class="form-check-label text-secondary small" for="eliminar_logo" style="font-size: 0.78rem;">
                                            Restablecer escudo oficial
                                        </label>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-8 col-lg-9">
                                <label class="form-label small fw-semibold text-dark mb-1">Cargar o sustituir logotipo</label>
                                <input type="file" class="d-none" id="logotipo_archivo" name="logotipo_archivo" accept="image/png,image/jpeg,image/svg+xml,image/webp">

                                <div id="dropzone-logo" class="dropzone-minimal p-3 text-center">
                                    <div id="dropzone-content-default">
                                        <i class="bi bi-upload text-secondary fs-5 d-block mb-1"></i>
                                        <div class="fw-semibold text-dark mb-1" style="font-size: 0.8125rem;">
                                            Arrastra y suelta el logotipo aquí, o haz clic para seleccionarlo
                                        </div>
                                        <div class="text-secondary" style="font-size: 0.75rem;">
                                            Formatos admitidos: PNG, JPG, SVG o WEBP (máximo 2 MB). Se sugiere transparencia.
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
                        </div>
                    </div>

                    <!-- Barra de acciones inferior -->
                    <div class="d-flex justify-content-end align-items-center pt-3 mt-4 border-top gap-2">
                        <a href="index.php?tab=centros" class="btn btn-link text-secondary text-decoration-none btn-sm px-3">
                            Cancelar
                        </a>
                        <button type="submit" class="btn btn-primary-institucional">
                            Guardar cambios
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const dropzone = document.getElementById('dropzone-logo');
    const fileInput = document.getElementById('logotipo_archivo');
    const contentDefault = document.getElementById('dropzone-content-default');
    const contentPreview = document.getElementById('dropzone-preview');
    const previewImg = document.getElementById('preview-img');
    const previewFilename = document.getElementById('preview-filename');
    const previewFilesize = document.getElementById('preview-filesize');
    const btnCancelar = document.getElementById('btn-cancelar-archivo');
    const eliminarLogoCheck = document.getElementById('eliminar_logo');

    if (!dropzone || !fileInput) return;

    dropzone.addEventListener('click', (e) => {
        if (e.target.closest('#btn-cancelar-archivo')) return;
        fileInput.click();
    });

    ['dragenter', 'dragover'].forEach(eventName => {
        dropzone.addEventListener(eventName, (e) => {
            e.preventDefault(); e.stopPropagation();
            dropzone.classList.add('dragover');
        }, false);
    });

    ['dragleave', 'drop'].forEach(eventName => {
        dropzone.addEventListener(eventName, (e) => {
            e.preventDefault(); e.stopPropagation();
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

    function mostrarPrevisualizacion(file) {
        const tiposPermitidos = ['image/png', 'image/jpeg', 'image/svg+xml', 'image/webp'];
        if (!tiposPermitidos.includes(file.type)) {
            alert('Formato no permitido. Por favor seleccione un archivo PNG, JPG, SVG o WEBP.');
            limpiarSeleccion();
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            alert('El archivo seleccionado supera el límite de 2 MB.');
            limpiarSeleccion();
            return;
        }

        if (eliminarLogoCheck) {
            eliminarLogoCheck.checked = false;
        }

        const reader = new FileReader();
        reader.onload = (e) => {
            previewImg.src = e.target.result;
            previewFilename.textContent = file.name;
            const sizeKB = file.size / 1024;
            previewFilesize.textContent = sizeKB > 1024 ? (sizeKB / 1024).toFixed(2) + ' MB' : sizeKB.toFixed(1) + ' KB';
            contentDefault.classList.add('d-none');
            contentPreview.classList.remove('d-none');
        };
        reader.readAsDataURL(file);
    }

    function limpiarSeleccion() {
        fileInput.value = '';
        previewImg.src = '';
        previewFilename.textContent = '';
        previewFilesize.textContent = '';
        contentPreview.classList.add('d-none');
        contentDefault.classList.remove('d-none');
    }

    if (btnCancelar) {
        btnCancelar.addEventListener('click', (e) => {
            e.preventDefault(); e.stopPropagation();
            limpiarSeleccion();
        });
    }

    if (eliminarLogoCheck) {
        eliminarLogoCheck.addEventListener('change', () => {
            if (eliminarLogoCheck.checked) {
                limpiarSeleccion();
            }
        });
    }
});
</script>
