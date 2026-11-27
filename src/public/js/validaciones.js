// src/public/js/validaciones.js
// Validación y sanitización en cliente (Vanilla JS / ES6+)
// Validación preventiva en navegador para mitigar latencia y rechazar inconsistencias antes del procesamiento en backend.
// Reglas: Cero dependencias externas, sanitización en tiempo real y tipado estricto.

// Helper to escape HTML entities before inserting dynamic values into innerHTML
function escapeHtml(val) {
    if (val === null || val === undefined) {
        return '';
    }
    return String(val)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
window.escapeHtml = escapeHtml;

document.addEventListener('DOMContentLoaded', () => {

    // =========================================================================
    // 1. SANITIZACIÓN EN TIEMPO REAL (Evitar datos inconsistentes)
    // =========================================================================

    // Código SICM en Formulario Principal: Mayúsculas y sin espacios descontrolados
    const codigoSicm = document.getElementById('codigo_sicm');
    if (codigoSicm) {
        codigoSicm.addEventListener('input', () => {
            codigoSicm.value = codigoSicm.value.toUpperCase().replace(/\s+/g, '-');
        });
    }

    // Códigos en Tablas Maestras (Slugs canónicos: SNAKE_CASE, mayúsculas)
    document.querySelectorAll('input[name="codigo"]').forEach(input => {
        input.addEventListener('input', () => {
            input.value = input.value.toUpperCase().replace(/[^A-Z0-9_]/g, '_');
        });
    });

    // Helper to render inline Bootstrap validation feedback on a field
    const setFieldError = (el, msg) => {
        if (!el) return;
        el.classList.add('is-invalid');
        const parent = el.parentElement;
        if (!parent) return;
        let feedback = parent.querySelector(':scope > .invalid-feedback');
        if (!feedback) {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            parent.appendChild(feedback);
        }
        feedback.textContent = msg;
    };

    const clearFieldError = (el) => {
        if (!el) return;
        el.classList.remove('is-invalid');
        const parent = el.parentElement;
        if (!parent) return;
        const feedback = parent.querySelector(':scope > .invalid-feedback');
        if (feedback) {
            feedback.textContent = '';
        }
    };

    // =========================================================================
    // 2. VALIDACIÓN DEL FORMULARIO DE AMBULATORIOS
    // =========================================================================
    const formCentro = document.getElementById('form-centro');
    if (formCentro) {
        formCentro.addEventListener('submit', (e) => {
            const codigo = document.getElementById('codigo_sicm');
            const nombre = document.getElementById('nombre');
            const tipo   = document.getElementById('tipo_centro_id');
            const direccion = document.getElementById('direccion');

            let primerInvalido = null;
            const markInvalid = (el, msg) => {
                setFieldError(el, msg);
                if (!primerInvalido && el) primerInvalido = el;
            };

            // Validación de Código Sanitario SICM
            if (!codigo || codigo.value.trim().length < 3) {
                markInvalid(codigo, "El Código Sanitario (SICM) debe contener al menos 3 caracteres (ej: AMB-MER-001).");
            } else {
                clearFieldError(codigo);
            }

            // Validación de Nombre del Centro
            if (!nombre || nombre.value.trim().length < 4) {
                markInvalid(nombre, "El nombre del centro de salud debe contener al menos 4 caracteres.");
            } else {
                clearFieldError(nombre);
            }

            // Validación de Tipo de Centro (Tabla Maestra)
            if (!tipo || !tipo.value || parseInt(tipo.value, 10) <= 0) {
                markInvalid(tipo, "Debe seleccionar una clasificación válida de la tabla maestra.");
            } else {
                clearFieldError(tipo);
            }

            // Validación de Dirección Física
            if (!direccion || direccion.value.trim().length < 8) {
                markInvalid(direccion, "La dirección física debe ser descriptiva (mínimo 8 caracteres).");
            } else {
                clearFieldError(direccion);
            }

            if (primerInvalido) {
                e.preventDefault();
                primerInvalido.focus();
            }
        });
    }

    // =========================================================================
    // 3. VALIDACIÓN DE FORMULARIOS DE OPERADORES (INVITAR / EDITAR)
    // =========================================================================
    const bindOperadorFormValidation = (formId, prefix) => {
        const form = document.getElementById(formId);
        if (!form) return;

        const nombreInput = document.getElementById(`${prefix}nombre`);
        const emailInput  = document.getElementById(`${prefix}email`);
        const cedulaInput = document.getElementById(`${prefix}cedula`);
        const telInput    = document.getElementById(`${prefix}telefono`);
        const rolSelect   = document.getElementById(`${prefix}rol_id`);
        const rolHidden   = document.getElementById(`${prefix}rol_id_hidden`);
        const centroSelect = document.getElementById(`${prefix}centro_salud_id`);

        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        const cedulaRegex = /^[VE]-\d{5,9}$/;
        const telRegex = /^0(2\d{2}|4(12|14|16|24|26))-\d{7}$/;

        form.addEventListener('submit', (e) => {
            let primerInvalido = null;
            const markInvalid = (el, msg) => {
                setFieldError(el, msg);
                if (!primerInvalido && el) primerInvalido = el;
            };

            if (!nombreInput || nombreInput.value.trim().length < 4) {
                markInvalid(nombreInput, "El nombre completo debe contener al menos 4 caracteres.");
            } else {
                clearFieldError(nombreInput);
            }

            if (!emailInput || !emailRegex.test(emailInput.value.trim())) {
                markInvalid(emailInput, "Debe ingresar un correo institucional válido.");
            } else {
                clearFieldError(emailInput);
            }

            const cedVal = cedulaInput ? cedulaInput.value.trim().toUpperCase() : '';
            if (!cedulaInput || !cedulaRegex.test(cedVal)) {
                markInvalid(cedulaInput, "La cédula debe tener formato V-12345678 o E-12345678.");
            } else {
                clearFieldError(cedulaInput);
            }

            if (telInput) {
                const telVal = telInput.value.trim();
                if (telVal !== '' && !telRegex.test(telVal)) {
                    markInvalid(telInput, "Formato nacional inválido (ej. 0414-1234567 o 0251-1234567).");
                } else {
                    clearFieldError(telInput);
                }
            }

            // Read role from hidden input if select is disabled (self-edit protection)
            const rolRaw = (rolSelect && rolSelect.disabled && rolHidden)
                ? rolHidden.value
                : (rolSelect ? rolSelect.value : '');
            const rolVal = parseInt(rolRaw, 10);

            if (!rolSelect || (!rolSelect.disabled && (!rolRaw || isNaN(rolVal) || rolVal <= 0))) {
                markInvalid(rolSelect, "Debe seleccionar un rol operativo.");
            } else {
                clearFieldError(rolSelect);
                if (rolVal === 2 && (!centroSelect || !centroSelect.value || parseInt(centroSelect.value, 10) <= 0)) {
                    markInvalid(centroSelect, "Debe asignar un ambulatorio de adscripción.");
                } else {
                    clearFieldError(centroSelect);
                }
            }

            if (primerInvalido) {
                e.preventDefault();
                primerInvalido.focus();
            }
        });
    };

    bindOperadorFormValidation('form-nuevo-usuario', 'inv_');
    bindOperadorFormValidation('form-editar-usuario', 'edit_u_');

    // =========================================================================
    // 4. VALIDACIÓN PREVENTIVA DE FORMULARIO DE PACIENTES Y VÍAS DE CONTACTO (1FN)
    // =========================================================================
    const formPaciente = document.getElementById('form-paciente');
    if (formPaciente) {
        formPaciente.addEventListener('submit', (e) => {
            const erroresP = [];

            const cedula = document.getElementById('paciente_cedula');
            const nombre = document.getElementById('paciente_nombre');
            const tipoDoc = document.getElementById('paciente_tipo_doc');
            const fechaNac = document.getElementById('paciente_fecha_nac');

            if (!tipoDoc || !tipoDoc.value || parseInt(tipoDoc.value, 10) <= 0) {
                erroresP.push("Debe seleccionar un tipo de documento de identidad válido.");
                tipoDoc?.classList.add('is-invalid');
            } else {
                tipoDoc?.classList.remove('is-invalid');
            }

            const cedulaVal = cedula ? cedula.value.trim() : '';
            if (!/^[0-9]{5,12}$/.test(cedulaVal)) {
                erroresP.push("La cédula o documento debe contener únicamente entre 5 y 12 dígitos numéricos.");
                cedula?.classList.add('is-invalid');
            } else {
                cedula?.classList.remove('is-invalid');
            }

            const nombreVal = nombre ? nombre.value.trim() : '';
            if (nombreVal.length < 3) {
                erroresP.push("El nombre completo del paciente debe contener al menos 3 caracteres.");
                nombre?.classList.add('is-invalid');
            } else {
                nombre?.classList.remove('is-invalid');
            }

            if (fechaNac && fechaNac.value) {
                const hoyStr = new Date().toISOString().split('T')[0];
                if (fechaNac.value > hoyStr) {
                    erroresP.push("La fecha de nacimiento no puede ser una fecha futura.");
                    fechaNac.classList.add('is-invalid');
                } else {
                    fechaNac.classList.remove('is-invalid');
                }
            }

            // Validación de vías de contacto (1FN)
            const filasContacto = formPaciente.querySelectorAll('.fila-contacto');
            filasContacto.forEach((fila, idx) => {
                const select = fila.querySelector('select[name="contactos_tipo[]"]');
                const inputVal = fila.querySelector('input[name="contactos_valor[]"]');
                if (!inputVal) return;

                const val = inputVal.value.trim();
                if (val === '') {
                    inputVal.classList.remove('is-invalid');
                    return;
                }

                const opt = select ? select.options[select.selectedIndex] : null;
                const codigo = opt ? (opt.dataset.codigo || opt.getAttribute('data-codigo') || '').toUpperCase() : '';
                const texto = opt ? opt.textContent.toUpperCase() : '';
                const esEmail = (select && String(select.value) === '4') || codigo === 'EMAIL_ALTERNO' || codigo.includes('EMAIL') || texto.includes('CORREO');

                if (esEmail) {
                    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (!emailRegex.test(val)) {
                        erroresP.push(`El correo electrónico '${val}' (vía de contacto #${idx + 1}) tiene un formato inválido.`);
                        inputVal.classList.add('is-invalid');
                    } else {
                        inputVal.classList.remove('is-invalid');
                    }
                } else {
                    const digits = val.replace(/\D/g, '');
                    if (digits.length < 10 || digits.length > 11) {
                        erroresP.push(`El número telefónico '${val}' (vía de contacto #${idx + 1}) debe contener entre 10 y 11 dígitos numéricos.`);
                        inputVal.classList.add('is-invalid');
                    } else {
                        inputVal.classList.remove('is-invalid');
                    }
                }
            });

            if (erroresP.length > 0) {
                e.preventDefault();
                let contenedor = document.getElementById('alerta-paciente-js');
                if (!contenedor) {
                    contenedor = document.createElement('div');
                    contenedor.id = 'alerta-paciente-js';
                    const modalBody = formPaciente.querySelector('.modal-body');
                    if (modalBody) {
                        modalBody.prepend(contenedor);
                    }
                }
                contenedor.innerHTML = `
                    <div class="alert alert-danger alert-dismissible fade show shadow-sm py-2 mb-2" role="alert">
                        <strong>Validación de Paciente (JS):</strong>
                        <ul class="mb-0 mt-1 ps-3">
                            ${erroresP.map(err => `<li>${escapeHtml(err)}</li>`).join('')}
                        </ul>
                        <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                    </div>
                `;
                contenedor.classList.remove('d-none');
                contenedor.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                const contenedor = document.getElementById('alerta-paciente-js');
                if (contenedor) {
                    contenedor.classList.add('d-none');
                }
            }
        });
    }

    // =========================================================================
    // 5. VALIDACIÓN Y COHERENCIA DE FECHAS EN RÉCIPES MÉDICOS
    // =========================================================================
    const emisionInput     = document.getElementById('recipe_fecha_emision');
    const vencimientoInput = document.getElementById('recipe_fecha_vencimiento');
    if (emisionInput && vencimientoInput) {
        const syncFechasRecipe = () => {
            if (emisionInput.value) {
                vencimientoInput.min = emisionInput.value;
                if (vencimientoInput.value && vencimientoInput.value < emisionInput.value) {
                    vencimientoInput.value = emisionInput.value;
                }
            }
        };
        emisionInput.addEventListener('change', syncFechasRecipe);
        emisionInput.addEventListener('input', syncFechasRecipe);
        syncFechasRecipe();
    }

    const formRecipe = document.getElementById('form-recipe');
    if (formRecipe) {
        formRecipe.addEventListener('submit', (e) => {
            const pacSelect   = document.getElementById('recipe_paciente_id');
            const medSelect   = document.getElementById('recipe_medicamento_id');
            const patSelect   = document.getElementById('recipe_patologia_id');
            const dosisInput  = document.getElementById('recipe_dosis_mensual');
            const emision     = document.getElementById('recipe_fecha_emision');
            const vencimiento = document.getElementById('recipe_fecha_vencimiento');
            const medico      = document.getElementById('recipe_medico_id') || document.getElementById('recipe_medico_prescriptor');

            const erroresR = [];

            if (!pacSelect || !pacSelect.value || parseInt(pacSelect.value, 10) <= 0) {
                erroresR.push("Debe seleccionar un paciente registrado en el padrón.");
                pacSelect?.classList.add('is-invalid');
            } else {
                pacSelect?.classList.remove('is-invalid');
            }

            if (!patSelect || !patSelect.value || parseInt(patSelect.value, 10) <= 0) {
                erroresR.push("Debe seleccionar la patología CIE-10 diagnosticada.");
                patSelect?.classList.add('is-invalid');
            } else {
                patSelect?.classList.remove('is-invalid');
            }

            if (!medSelect || !medSelect.value || parseInt(medSelect.value, 10) <= 0) {
                erroresR.push("Debe seleccionar un medicamento del vademécum.");
                medSelect?.classList.add('is-invalid');
            } else {
                medSelect?.classList.remove('is-invalid');
            }

            const dosisVal = dosisInput ? parseInt(dosisInput.value, 10) : 0;
            if (!dosisInput || isNaN(dosisVal) || dosisVal <= 0) {
                erroresR.push("La dosis mensual autorizada debe ser un número entero mayor a cero.");
                dosisInput?.classList.add('is-invalid');
            } else {
                dosisInput?.classList.remove('is-invalid');
            }

            if (!emision || !emision.value) {
                erroresR.push("Debe ingresar la fecha de emisión del récipe.");
                emision?.classList.add('is-invalid');
            } else {
                emision?.classList.remove('is-invalid');
            }

            if (!vencimiento || !vencimiento.value) {
                erroresR.push("Debe ingresar la fecha de vencimiento del récipe.");
                vencimiento?.classList.add('is-invalid');
            } else if (emision && emision.value && vencimiento.value < emision.value) {
                erroresR.push("La fecha de vencimiento no puede ser anterior a la fecha de emisión.");
                vencimiento.classList.add('is-invalid');
            } else {
                vencimiento?.classList.remove('is-invalid');
            }

            if (!medico || !medico.value || (medico.tagName === 'SELECT' && parseInt(medico.value, 10) <= 0) || (medico.tagName === 'INPUT' && medico.value.trim().length < 3)) {
                erroresR.push("Debe seleccionar un médico prescriptor acreditado en el padrón oficial.");
                medico?.classList.add('is-invalid');
            } else {
                medico?.classList.remove('is-invalid');
            }

            if (erroresR.length > 0) {
                e.preventDefault();
                alert("Verifique los siguientes datos del récipe:\n• " + erroresR.join("\n• "));
            }
        });
    }

    // =========================================================================
    // 4. GLOBAL POST SUBMISSION & DOUBLE-CLICK PROTECTION
    // =========================================================================
    // Prevents redundant record insertion and race conditions under high network latency.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        // Only guard state-mutating POST requests
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method !== 'POST') {
            return;
        }

        // Abort if prior validation handler canceled the submission
        if (e.defaultPrevented) {
            return;
        }

        // Check native HTML5 form constraints before locking controls
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            return;
        }

        // Intercept rapid double-clicks while the first submission is being dispatched
        if (form.dataset.submitting === 'true') {
            e.preventDefault();
            return;
        }
        form.dataset.submitting = 'true';

        const submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');

        // Defer disabling to the next event-loop tick so the clicked button's name/value is sent in the POST payload
        setTimeout(() => {
            if (e.defaultPrevented) {
                delete form.dataset.submitting;
                return;
            }
            submitButtons.forEach(btn => {
                btn.disabled = true;
                if (btn.tagName === 'BUTTON') {
                    btn.dataset.originalHtml = btn.innerHTML;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Procesando...';
                } else if (btn.tagName === 'INPUT') {
                    btn.dataset.originalVal = btn.value;
                    btn.value = 'Procesando...';
                }
            });
        }, 0);

        // Fallback recovery timer for file download actions (e.g., database backup downloads)
        setTimeout(() => {
            delete form.dataset.submitting;
            submitButtons.forEach(btn => {
                if (btn.disabled) {
                    btn.disabled = false;
                    if (btn.dataset.originalHtml) {
                        btn.innerHTML = btn.dataset.originalHtml;
                    } else if (btn.dataset.originalVal) {
                        btn.value = btn.dataset.originalVal;
                    }
                }
            });
        }, 8000);
    }, false);

    // Reset controls if restored from back-forward navigation cache
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-submitting="true"]').forEach(form => {
            delete form.dataset.submitting;
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(btn => {
                btn.disabled = false;
                if (btn.dataset.originalHtml) {
                    btn.innerHTML = btn.dataset.originalHtml;
                } else if (btn.dataset.originalVal) {
                    btn.value = btn.dataset.originalVal;
                }
            });
        });
    });
});
