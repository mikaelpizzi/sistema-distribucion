/**
 * SICM - Utilidades globales para matriz RBAC y filtrado de módulos
 */
function toggleCheckboxes(formId, checkState) {
    const form = document.getElementById(formId);
    if (!form) return;
    const cbs = form.querySelectorAll('input[type="checkbox"][name="permisos[]"]');
    cbs.forEach(cb => {
        if (!cb.disabled) {
            cb.checked = checkState;
        }
    });
}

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
}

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
}

function seleccionarTodosModuloActivo(formIdOrBtn) {
    marcarModuloActivo(formIdOrBtn, true);
}

// Delegación global de eventos para filtrado reactivo instantáneo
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

// Al cerrar cualquier modal sin guardar (Cancelar, X o clic en fondo), restablecer al estado original
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.modal').forEach(function (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', function () {
            const form = this.querySelector('form');
            if (form) {
                form.reset();
                const selectMod = form.querySelector('.filtro-modulo-permisos');
                if (selectMod && selectMod.options.length > 0) {
                    selectMod.selectedIndex = 0;
                    filtrarModuloPermisos(selectMod);
                }
            }
        });
    });
});
