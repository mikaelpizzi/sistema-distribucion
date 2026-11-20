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
        if (selectedValue === 'all' || col.getAttribute('data-modulo') === selectedValue) {
            col.style.display = 'block';
        } else {
            col.style.display = 'none';
        }
    });
}
