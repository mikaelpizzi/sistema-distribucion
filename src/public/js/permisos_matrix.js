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

function seleccionarTodosModuloActivo(formIdOrBtn) {
    const form = typeof formIdOrBtn === 'string'
        ? document.getElementById(formIdOrBtn)
        : (formIdOrBtn ? formIdOrBtn.closest('form') : null);
    if (!form) return;
    const select = form.querySelector('.filtro-modulo-permisos');
    if (!select) return;
    const moduloKey = select.value;
    const container = form.querySelector(`.modulo-permiso-col[data-modulo="${moduloKey}"]`);
    if (!container) return;
    const cbs = container.querySelectorAll('input[type="checkbox"][name="permisos[]"]:not(:disabled)');
    if (cbs.length === 0) return;
    const allChecked = Array.from(cbs).every(cb => cb.checked);
    cbs.forEach(cb => {
        cb.checked = !allChecked;
    });
}

// Delegación global de eventos para garantizar reactividad instantánea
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
