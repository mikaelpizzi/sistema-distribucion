// src/public/js/validaciones.js
// Validación y sanitización en cliente (Vanilla JS / ES6+)
// Validación preventiva en navegador para mitigar latencia y rechazar inconsistencias antes del procesamiento en backend.
// Reglas: sin dependencias externas, sanitización en tiempo real y tipado consistente.

// Escapa entidades HTML antes de insertar valores dinámicos en innerHTML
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

    // Fecha local YYYY-MM-DD para evitar el desfase de día en UTC al final de la noche (20:00-23:59 UTC-4)
    const getLocalIsoDate = () => {
        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    };

    const focusValidationTarget = (el) => {
        if (!el) return;
        if (el.tagName === 'SELECT') {
            const wrapper = el.closest('.searchable-select-wrapper');
            const trigger = wrapper ? wrapper.querySelector('.searchable-trigger') : null;
            if (trigger) {
                trigger.focus();
                return;
            }
        }
        el.focus();
    };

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

    // Códigos en Tablas Maestras (formato estándar: SNAKE_CASE, mayúsculas)
    document.querySelectorAll('input[name="codigo"]').forEach(input => {
        input.addEventListener('input', () => {
            input.value = input.value.toUpperCase().replace(/[^A-Z0-9_]/g, '_');
        });
    });

    // Muestra el mensaje de validación en línea de Bootstrap en un campo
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
                focusValidationTarget(primerInvalido);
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

        const nombreOperadorRegex = /^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s.-]{4,80}$/;
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        const cedulaRegex = /^[VE]-\d{5,9}$/;
        const telRegex = /^0(2\d{2}|4(12|14|16|24|26))-\d{7}$/;

        const validateNombre = () => {
            const val = nombreInput ? nombreInput.value.trim() : '';
            if (!nombreInput || !nombreOperadorRegex.test(val)) {
                setFieldError(nombreInput, "El nombre debe tener entre 4 y 80 caracteres (solo letras y espacios).");
                return false;
            }
            clearFieldError(nombreInput);
            return true;
        };

        const validateEmail = () => {
            const val = emailInput ? emailInput.value.trim() : '';
            if (!emailInput || !emailRegex.test(val)) {
                setFieldError(emailInput, "Debe ingresar un correo institucional válido.");
                return false;
            }
            clearFieldError(emailInput);
            return true;
        };

        const validateCedula = () => {
            const val = cedulaInput ? cedulaInput.value.trim().toUpperCase() : '';
            if (!cedulaInput || !cedulaRegex.test(val)) {
                setFieldError(cedulaInput, "La cédula debe tener formato V-12345678 o E-12345678.");
                return false;
            }
            clearFieldError(cedulaInput);
            return true;
        };

        const validateTelefono = () => {
            if (!telInput) return true;
            const val = telInput.value.trim();
            if (val !== '' && !telRegex.test(val)) {
                setFieldError(telInput, "Formato nacional inválido (ej. 0414-1234567 o 0251-1234567).");
                return false;
            }
            clearFieldError(telInput);
            return true;
        };

        const validateRolYCentro = () => {
            const rolRaw = (rolSelect && rolSelect.disabled && rolHidden)
                ? rolHidden.value
                : (rolSelect ? rolSelect.value : '');
            const rolVal = parseInt(rolRaw, 10);

            if (!rolSelect || (!rolSelect.disabled && (!rolRaw || isNaN(rolVal) || rolVal <= 0))) {
                setFieldError(rolSelect, "Debe seleccionar un rol operativo.");
                return false;
            }
            clearFieldError(rolSelect);
            if (rolVal === 2 && (!centroSelect || !centroSelect.value || parseInt(centroSelect.value, 10) <= 0)) {
                setFieldError(centroSelect, "Debe asignar un ambulatorio de adscripción.");
                return false;
            }
            clearFieldError(centroSelect);
            return true;
        };

        // Validación al salir del campo (blur) y revalidación al escribir mientras se corrige
        [
            [nombreInput, validateNombre, true],
            [emailInput, validateEmail, false],
            [cedulaInput, validateCedula, false],
            [telInput, validateTelefono, false],
        ].forEach(([el, fn, validateOnFirstInput]) => {
            if (!el) return;
            el.addEventListener('blur', () => {
                if (el.value.trim() !== '' || el.required) {
                    fn();
                }
            });
            el.addEventListener('input', () => {
                if (el.classList.contains('is-invalid') || (validateOnFirstInput && /\d/.test(el.value))) {
                    fn();
                }
            });
        });

        if (rolSelect) rolSelect.addEventListener('change', validateRolYCentro);
        if (centroSelect) centroSelect.addEventListener('change', validateRolYCentro);

        form.addEventListener('submit', (e) => {
            let primerInvalido = null;
            const check = (ok, el) => {
                if (!ok && !primerInvalido && el) primerInvalido = el;
            };

            check(validateNombre(), nombreInput);
            check(validateEmail(), emailInput);
            check(validateCedula(), cedulaInput);
            check(validateTelefono(), telInput);
            if (!validateRolYCentro()) {
                const target = (rolSelect && rolSelect.classList.contains('is-invalid')) ? rolSelect : centroSelect;
                if (!primerInvalido && target) primerInvalido = target;
            }

            if (primerInvalido) {
                e.preventDefault();
                focusValidationTarget(primerInvalido);
            }
        });
    };

    bindOperadorFormValidation('form-nuevo-usuario', 'inv_');
    bindOperadorFormValidation('form-editar-usuario', 'edit_u_');

    // =========================================================================
    // 4. VALIDACIÓN PREVENTIVA DE FORMULARIO DE PACIENTES Y VÍAS DE CONTACTO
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
                const hoyStr = getLocalIsoDate();
                if (fechaNac.value > hoyStr) {
                    erroresP.push("La fecha de nacimiento no puede ser una fecha futura.");
                    fechaNac.classList.add('is-invalid');
                } else {
                    fechaNac.classList.remove('is-invalid');
                }
            }

            // Validación de vías de contacto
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

    const setFieldValidity = (el, message) => {
        if (!el) return;
        const container = el.closest('.input-group') ? el.closest('.input-group').parentElement : el.parentElement;
        const searchableWrapper = el.tagName === 'SELECT' ? el.closest('.searchable-select-wrapper') : null;
        const searchableTrigger = searchableWrapper ? searchableWrapper.querySelector('.searchable-trigger') : null;
        if (message) {
            el.classList.add('is-invalid');
            if (searchableTrigger) {
                searchableTrigger.classList.add('is-invalid');
            }
            if (container) {
                let fb = container.querySelector('.invalid-feedback.sicm-inline-fb');
                if (!fb) {
                    fb = document.createElement('div');
                    fb.className = 'invalid-feedback sicm-inline-fb d-block';
                    container.appendChild(fb);
                }
                fb.textContent = message;
            }
        } else {
            el.classList.remove('is-invalid');
            if (searchableTrigger) {
                searchableTrigger.classList.remove('is-invalid');
            }
            if (container) {
                const fb = container.querySelector('.invalid-feedback.sicm-inline-fb');
                if (fb) fb.remove();
            }
        }
    };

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

            let primerInvalido = null;
            const mark = (el, msg) => {
                setFieldValidity(el, msg);
                if (msg && !primerInvalido && el) primerInvalido = el;
            };

            mark(pacSelect, (!pacSelect || !pacSelect.value || parseInt(pacSelect.value, 10) <= 0)
                ? 'Debe seleccionar un paciente registrado en el padrón.' : '');
            mark(patSelect, (!patSelect || !patSelect.value || parseInt(patSelect.value, 10) <= 0)
                ? 'Debe seleccionar la patología CIE-10 diagnosticada.' : '');
            mark(medSelect, (!medSelect || !medSelect.value || parseInt(medSelect.value, 10) <= 0)
                ? 'Debe seleccionar un medicamento del vademécum.' : '');

            const dosisVal = dosisInput ? parseInt(dosisInput.value, 10) : 0;
            mark(dosisInput, (!dosisInput || isNaN(dosisVal) || dosisVal < 1 || dosisVal > 9999)
                ? 'La dosis mensual autorizada debe estar entre 1 y 9999.' : '');

            mark(emision, (!emision || !emision.value)
                ? 'Debe ingresar la fecha de emisión del récipe.' : '');

            let vencMsg = '';
            if (!vencimiento || !vencimiento.value) {
                vencMsg = 'Debe ingresar la fecha de vencimiento del récipe.';
            } else if (emision && emision.value && vencimiento.value < emision.value) {
                vencMsg = 'La fecha de vencimiento no puede ser anterior a la fecha de emisión.';
            }
            mark(vencimiento, vencMsg);

            const medicoInvalido = !medico || !medico.value
                || (medico.tagName === 'SELECT' && parseInt(medico.value, 10) <= 0)
                || (medico.tagName === 'INPUT' && medico.value.trim().length < 3);
            mark(medico, medicoInvalido ? 'Debe seleccionar un médico prescriptor acreditado.' : '');

            if (primerInvalido) {
                e.preventDefault();
                focusValidationTarget(primerInvalido);
            }
        });
    }

    const bindInlineFormValidation = (formId, validator) => {
        const form = document.getElementById(formId);
        if (!form) return;
        form.addEventListener('submit', (e) => {
            let firstInvalid = null;
            const check = (el, msg) => {
                setFieldValidity(el, msg);
                if (msg && !firstInvalid && el) firstInvalid = el;
            };
            validator(form, check);
            if (firstInvalid) {
                e.preventDefault();
                focusValidationTarget(firstInvalid);
            }
        });
    };

    bindInlineFormValidation('form-confirmar-entrega', (form, check) => {
        const lote = form.querySelector('#ent_lote_id');
        const cant = form.querySelector('#ent_cantidad');
        const maxCant = cant && cant.max ? parseInt(cant.max, 10) : 9999;
        const cantVal = cant ? parseInt(cant.value, 10) : 0;
        check(lote, (!lote || !lote.value || parseInt(lote.value, 10) <= 0) ? 'Seleccione un lote FEFO válido.' : '');
        check(cant, (!cant || isNaN(cantVal) || cantVal < 1 || cantVal > maxCant) ? `Ingrese una cantidad entre 1 y ${maxCant}.` : '');

        const tipoAut = form.querySelector('input[name="tipo_receptor"][value="AUTORIZADO"]');
        if (tipoAut && tipoAut.checked) {
            const ced = form.querySelector('input[name="receptor_cedula"]');
            const nom = form.querySelector('input[name="receptor_nombre"]');
            const cedVal = ced ? ced.value.trim() : '';
            const nomVal = nom ? nom.value.trim() : '';
            check(ced, !/^[VE]-?\d{5,9}$/i.test(cedVal) ? 'Formato de cédula inválido (ej. V-12345678).' : '');
            check(nom, (nomVal.length < 3 || nomVal.length > 80) ? 'El nombre debe tener entre 3 y 80 caracteres.' : '');
        }
    });

    bindInlineFormValidation('form-reverso-contable', (form, check) => {
        const motivo = form.querySelector('textarea[name="motivo_reverso"]');
        const val = motivo ? motivo.value.trim() : '';
        check(motivo, (val.length < 5 || val.length > 255) ? 'Ingrese un motivo entre 5 y 255 caracteres.' : '');
    });

    bindInlineFormValidation('form-ingreso-lote', (form, check) => {
        const med = form.querySelector('#ingreso_medicamento_id');
        const lote = form.querySelector('input[name="numero_lote"]');
        const venc = form.querySelector('input[name="fecha_vencimiento"]');
        const cant = form.querySelector('input[name="cantidad"]');
        const hoy = getLocalIsoDate();
        const loteVal = lote ? lote.value.trim() : '';
        const cantVal = cant ? parseInt(cant.value, 10) : 0;
        check(med, (!med || !med.value || parseInt(med.value, 10) <= 0) ? 'Seleccione un fármaco.' : '');
        check(lote, (loteVal.length < 2 || loteVal.length > 30) ? 'El lote debe tener entre 2 y 30 caracteres.' : '');
        check(venc, (!venc || !venc.value || venc.value <= hoy) ? 'La fecha de vencimiento debe ser futura.' : '');
        check(cant, (!cant || isNaN(cantVal) || cantVal < 1 || cantVal > 999999) ? 'Cantidad válida: 1 a 999999.' : '');
    });

    bindInlineFormValidation('form-ajuste-merma', (form, check) => {
        const cant = form.querySelector('#merma_cantidad');
        const just = form.querySelector('textarea[name="justificacion"]');
        const maxCant = cant && cant.max ? parseInt(cant.max, 10) : 999999;
        const cantVal = cant ? parseInt(cant.value, 10) : 0;
        const justVal = just ? just.value.trim() : '';
        check(cant, (!cant || isNaN(cantVal) || cantVal < 1 || cantVal > maxCant) ? `Cantidad válida: 1 a ${maxCant}.` : '');
        check(just, (justVal.length < 5 || justVal.length > 500) ? 'La justificación debe tener entre 5 y 500 caracteres.' : '');
    });

    bindInlineFormValidation('form-medicamento', (form, check) => {
        const nom = form.querySelector('input[name="nombre_generico"]');
        const conc = form.querySelector('input[name="concentracion"]');
        const forma = form.querySelector('select[name="forma_farmaceutica_id"]');
        const stock = form.querySelector('input[name="stock_minimo_sugerido"]');
        const nomVal = nom ? nom.value.trim() : '';
        const concVal = conc ? conc.value.trim() : '';
        const stockVal = stock ? parseInt(stock.value, 10) : 0;
        check(nom, (nomVal.length < 2 || nomVal.length > 120) ? 'Nombre genérico: 2 a 120 caracteres.' : '');
        check(conc, (concVal.length < 1 || concVal.length > 50) ? 'Concentración: 1 a 50 caracteres.' : '');
        check(forma, (!forma || !forma.value || parseInt(forma.value, 10) <= 0) ? 'Seleccione una forma farmacéutica.' : '');
        check(stock, (!stock || isNaN(stockVal) || stockVal < 1 || stockVal > 99999) ? 'Stock mínimo: 1 a 99999.' : '');
    });

    ['form-login', 'form-forgot', 'form-reset', 'form-activate'].forEach((authFormId) => {
        bindInlineFormValidation(authFormId, (form, check) => {
            const email = form.querySelector('input[name="email"]');
            const pass = form.querySelector('input[name="password"]');
            const confirmPass = form.querySelector('input[name="confirm_password"]');
            if (email) {
                const ev = email.value.trim();
                check(email, (!ev || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(ev)) ? 'Ingrese un correo electrónico válido.' : '');
            }
            if (pass) {
                const pv = pass.value;
                check(pass, (!pv || pv.length > 72) ? 'Ingrese una contraseña válida (máx. 72 caracteres).' : '');
            }
            if (confirmPass && pass) {
                check(confirmPass, (confirmPass.value !== pass.value) ? 'Las contraseñas no coinciden.' : '');
            }
        });
    });

    // =========================================================================
    // 6. PROTECCIÓN GLOBAL DE ENVÍOS POST Y DOBLE CLIC
    // =========================================================================
    // Evita inserciones duplicadas y condiciones de carrera ante alta latencia de red.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        // Proteger únicamente solicitudes POST que modifican estado
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method !== 'POST') {
            return;
        }

        // Abortar si una validación previa canceló el envío
        if (e.defaultPrevented) {
            return;
        }

        // Verificar restricciones nativas HTML5 antes de bloquear controles
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            return;
        }

        // Interceptar dobles clics rápidos mientras se procesa el primer envío
        if (form.dataset.submitting === 'true') {
            e.preventDefault();
            return;
        }
        form.dataset.submitting = 'true';

        const submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');

        // Diferir el deshabilitado al siguiente ciclo para incluir el name/value del botón pulsado en el POST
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

        // Temporizador de recuperación para acciones de descarga de archivos (ej. respaldo de base de datos)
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

    // Restablecer controles si la página se restaura desde la caché de navegación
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

// Lista de verificación de complejidad de contraseña en tiempo real para activación y restablecimiento
document.addEventListener('DOMContentLoaded', () => {
    const passInput = document.getElementById('password');
    const confirmInput = document.getElementById('confirm_password');
    const strengthBar = document.getElementById('strength-bar');
    const critLen = document.getElementById('crit-len');
    const critUpper = document.getElementById('crit-upper');
    const critLower = document.getElementById('crit-lower');
    const critNum = document.getElementById('crit-num');
    const critSpecial = document.getElementById('crit-special');
    const confirmFeedback = document.getElementById('confirm-feedback');

    if (!passInput || !strengthBar || !critLen || !critUpper || !critLower || !critNum || !critSpecial) {
        return;
    }

    const validarConfirm = () => {
        if (!confirmInput || !confirmFeedback) return true;
        const pass = passInput.value;
        const conf = confirmInput.value;
        if (conf.length === 0) {
            confirmInput.classList.remove('is-valid', 'is-invalid');
            confirmFeedback.className = 'feedback-msg';
            confirmFeedback.textContent = '';
            return false;
        }
        if (pass === conf && pass.length >= 8) {
            confirmInput.classList.remove('is-invalid');
            confirmInput.classList.add('is-valid');
            confirmFeedback.textContent = 'Las contraseñas coinciden.';
            confirmFeedback.className = 'feedback-msg show-valid';
            return true;
        }
        confirmInput.classList.remove('is-valid');
        confirmInput.classList.add('is-invalid');
        confirmFeedback.textContent = 'Las contraseñas no coinciden.';
        confirmFeedback.className = 'feedback-msg show-error';
        return false;
    };

    const validarPassword = () => {
        const pass = passInput.value;
        const hasLen = pass.length >= 8 && pass.length <= 72;
        const hasUpper = /[A-Z]/.test(pass);
        const hasLower = /[a-z]/.test(pass);
        const hasNum = /[0-9]/.test(pass);
        const hasSpecial = /[^a-zA-Z0-9\s]/.test(pass);

        critLen.classList.toggle('met', hasLen);
        critUpper.classList.toggle('met', hasUpper);
        critLower.classList.toggle('met', hasLower);
        critNum.classList.toggle('met', hasNum);
        critSpecial.classList.toggle('met', hasSpecial);

        const score = [hasLen, hasUpper, hasLower, hasNum, hasSpecial].filter(Boolean).length;
        strengthBar.style.width = ((score / 5) * 100) + '%';
        if (score <= 2) {
            strengthBar.style.backgroundColor = 'var(--danger)';
        } else if (score <= 4) {
            strengthBar.style.backgroundColor = 'var(--warning)';
        } else {
            strengthBar.style.backgroundColor = 'var(--success)';
        }

        const isValid = score === 5;
        if (pass.length > 0) {
            passInput.classList.toggle('is-valid', isValid);
            passInput.classList.toggle('is-invalid', !isValid);
        } else {
            passInput.classList.remove('is-valid', 'is-invalid');
        }
        validarConfirm();
        return isValid;
    };

    passInput.addEventListener('input', validarPassword);
    if (confirmInput) {
        confirmInput.addEventListener('input', validarConfirm);
    }

    const form = passInput.closest('form');
    if (form) {
        form.addEventListener('submit', (e) => {
            if (!validarPassword() || (confirmInput && !validarConfirm())) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    }
});
