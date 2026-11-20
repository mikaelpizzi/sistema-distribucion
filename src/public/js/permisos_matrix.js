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
    const selectedValue = selectElement.value;
    const form = document.getElementById(formId);
    if (!form) return;
    const cols = form.querySelectorAll('.modulo-permiso-col');
    cols.forEach(col => {
        if (col.getAttribute('data-modulo') === selectedValue) {
            col.style.display = 'block';
        } else {
            col.style.display = 'none';
        }
    });
}

function seleccionarTodosModuloActivo(formId) {
    const form = document.getElementById(formId);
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
