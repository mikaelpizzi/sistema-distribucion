/**
 * SICM - Utilidades globales para matriz RBAC y filtrado de módulos
 */

/**
 * Actualiza el estado visual del Master Checkbox (checked, indeterminate, unchecked)
 * y el contador "X de Y activos" para el módulo visible actualmente.
 */
function actualizarEstadoMaster(elementOrForm) {
    if (!elementOrForm) return;
    const form = (elementOrForm.tagName === 'FORM')
        ? elementOrForm
        : (elementOrForm.closest ? elementOrForm.closest('form') : document.getElementById(elementOrForm));
    if (!form) return;

    const select = form.querySelector('.filtro-modulo-permisos');
    if (!select) return;
    const moduloKey = select.value;

    const container = form.querySelector(`.modulo-permiso-col[data-modulo="${moduloKey}"]`);
    const masterCb = form.querySelector('.master-checkbox-modulo');
    const contador = form.querySelector('.contador-permisos-modulo');

    if (!container || !masterCb) return;

    const checkboxes = container.querySelectorAll('input.permiso-item-cb, input[name="permisos[]"]');
    const total = checkboxes.length;
    let checkedCount = 0;

    checkboxes.forEach(cb => {
        if (cb.checked) {
            checkedCount++;
        }
    });

    if (total > 0 && checkedCount === total) {
        masterCb.checked = true;
        masterCb.indeterminate = false;
    } else if (checkedCount > 0 && checkedCount < total) {
        masterCb.checked = false;
        masterCb.indeterminate = true;
    } else {
        masterCb.checked = false;
        masterCb.indeterminate = false;
    }

    if (contador) {
        contador.textContent = `${checkedCount} de ${total} activos`;
    }
}

/**
 * Conmuta todos los permisos del módulo activo según el estado del master checkbox
 */
function toggleMasterModulo(masterCb) {
    if (!masterCb) return;
    const form = masterCb.closest('form');
    if (!form) return;

    const select = form.querySelector('.filtro-modulo-permisos');
    if (!select) return;
    const moduloKey = select.value;

    const container = form.querySelector(`.modulo-permiso-col[data-modulo="${moduloKey}"]`);
    if (!container) return;

    const shouldCheck = masterCb.checked;
    const checkboxes = container.querySelectorAll('input.permiso-item-cb, input[name="permisos[]"]');
    checkboxes.forEach(cb => {
        if (!cb.disabled) {
            cb.checked = shouldCheck;
        }
    });

    actualizarEstadoMaster(masterCb);
}

/**
 * Filtra la vista del módulo en el modal y sincroniza el master checkbox del módulo visible
 */
function filtrarModuloPermisos(selectElement, formId) {
    if (!selectElement) return;
    const selectedValue = selectElement.value;
    const form = (formId ? document.getElementById(formId) : null) || selectElement.closest('form');
    if (!form) return;

    const cols = form.querySelectorAll('.modulo-permiso-col');
    cols.forEach(col => {
        if (col.getAttribute('data-modulo') === selectedValue) {
            col.style.setProperty('display', 'block', 'important');
        } else {
            col.style.setProperty('display', 'none', 'important');
        }
    });

    actualizarEstadoMaster(selectElement);
}

/**
 * Compatibilidad con marcación de módulo activo
 */
function marcarModuloActivo(elementOrFormId, checkState) {
    const form = typeof elementOrFormId === 'string'
        ? document.getElementById(elementOrFormId)
        : (elementOrFormId ? elementOrFormId.closest('form') : null);
    if (!form) return;
    const select = form.querySelector('.filtro-modulo-permisos');
    if (!select) return;
    const moduloKey = select.value;
    const container = form.querySelector(`.modulo-permiso-col[data-modulo="${moduloKey}"]`);
    if (!container) return;
    const cbs = container.querySelectorAll('input[type="checkbox"][name="permisos[]"]:not(:disabled)');
    cbs.forEach(cb => {
        cb.checked = !!checkState;
    });
    actualizarEstadoMaster(form);
}

function seleccionarTodosModuloActivo(formIdOrBtn) {
    marcarModuloActivo(formIdOrBtn, true);
}

function toggleCheckboxes(formId, checkState) {
    const form = document.getElementById(formId);
    if (!form) return;
    const cbs = form.querySelectorAll('input[type="checkbox"][name="permisos[]"]');
    cbs.forEach(cb => {
        if (!cb.disabled) {
            cb.checked = checkState;
        }
    });
    actualizarEstadoMaster(form);
}

// Delegación global de eventos para selectores de módulo
document.addEventListener('change', function (e) {
    if (e.target && e.target.classList.contains('filtro-modulo-permisos')) {
        filtrarModuloPermisos(e.target);
    }
});

document.addEventListener('input', function (e) {
    if (e.target && e.target.classList.contains('filtro-modulo-permisos')) {
        filtrarModuloPermisos(e.target);
    }
});

// Inicialización y eventos de ciclo de vida de modales
document.addEventListener('DOMContentLoaded', function () {
    // Sincronizar todos los selectores de módulos al cargar la página
    document.querySelectorAll('.filtro-modulo-permisos').forEach(function (select) {
        filtrarModuloPermisos(select);
    });

    // Scope modal reset strictly to RBAC role modals so unrelated creation modals in tab_maestras are untouched
    document.querySelectorAll('.modal[id^="modalCrearRol"], .modal[id^="modalEditRol"]').forEach(function (modalEl) {
        modalEl.addEventListener('show.bs.modal', function () {
            const form = this.querySelector('form');
            if (form) {
                const selectMod = form.querySelector('.filtro-modulo-permisos');
                if (selectMod) {
                    filtrarModuloPermisos(selectMod);
                } else {
                    actualizarEstadoMaster(form);
                }
            }
        });

        modalEl.addEventListener('hidden.bs.modal', function () {
            const form = this.querySelector('form');
            if (form) {
                form.reset();
                const selectMod = form.querySelector('.filtro-modulo-permisos');
                if (selectMod && selectMod.options.length > 0) {
                    selectMod.selectedIndex = 0;
                    filtrarModuloPermisos(selectMod);
                } else {
                    actualizarEstadoMaster(form);
                }
            }
        });
    });
});
