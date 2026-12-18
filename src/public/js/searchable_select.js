/**
 * SICM - Componente de selector con búsqueda (filtro en memoria)
 * Filtrado en el cliente sin sobrecarga en base de datos
 * Apto para catálogos extensos (500+ registros: Medicamentos, Pacientes, Patologías CIE-10)
 */
(function (root, factory) {
    if (typeof define === 'function' && define.amd) {
        define([], factory);
    } else if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.SearchableSelect = factory();
    }
}(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    /**
     * Normaliza cadenas eliminando diacríticos/tildes y convirtiendo a minúsculas
     */
    function normalizeString(str) {
        if (!str) return '';
        return String(str)
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .trim();
    }

    /**
     * Inicializa un elemento <select> como un combobox con buscador
     */
    function enhanceSelect(selectEl) {
        if (!selectEl || selectEl.dataset.searchableInitialized === 'true') {
            return;
        }

        // Marcar como inicializado para prevenir ejecuciones repetidas
        selectEl.dataset.searchableInitialized = 'true';

        // Extraer opciones iniciales del select subyacente
        function extractOptions() {
            const list = [];
            for (let i = 0; i < selectEl.options.length; i++) {
                const opt = selectEl.options[i];
                list.push({
                    index: i,
                    value: opt.value,
                    text: opt.textContent.trim(),
                    normalizedText: normalizeString(opt.textContent),
                    disabled: opt.disabled,
                    selected: opt.selected,
                    preservedOnly: opt.dataset.preservedSelected === 'true'
                });
            }
            return list;
        }

        const remoteUrl = (selectEl.dataset.remoteUrl || '').trim();
        let remoteDebounceTimer = null;
        let remoteFetchSeq = 0;
        let optionsData = extractOptions();

        // Ocultar select visualmente pero mantenerlo en el árbol DOM y accesible para formularios
        selectEl.style.position = 'absolute';
        selectEl.style.width = '1px';
        selectEl.style.height = '1px';
        selectEl.style.padding = '0';
        selectEl.style.margin = '-1px';
        selectEl.style.overflow = 'hidden';
        selectEl.style.clip = 'rect(0, 0, 0, 0)';
        selectEl.style.border = '0';
        selectEl.style.opacity = '0';
        selectEl.style.pointerEvents = 'none';
        selectEl.tabIndex = -1;

        // Crear contenedor principal
        const wrapper = document.createElement('div');
        wrapper.className = 'searchable-select-wrapper position-relative w-100';
        if (selectEl.parentNode && selectEl.parentNode.classList.contains('input-group')) {
            wrapper.style.flex = '1 1 auto';
            wrapper.style.width = '1%';
            wrapper.style.minWidth = '0';
        }

        // Insertar wrapper en el DOM justo antes del select y mover select dentro
        selectEl.parentNode.insertBefore(wrapper, selectEl);
        wrapper.appendChild(selectEl);

        // Crear botón / disparador con apariencia nativa Bootstrap
        const trigger = document.createElement('button');
        trigger.type = 'button';
        const isSm = selectEl.classList.contains('form-select-sm');
        trigger.className = 'form-select ' + (isSm ? 'form-select-sm ' : '') + 'text-start d-flex justify-content-between align-items-center searchable-trigger';
        trigger.style.minHeight = isSm ? '31px' : '38px';
        trigger.style.cursor = 'pointer';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const labelSpan = document.createElement('span');
        labelSpan.className = 'searchable-label text-truncate me-2';
        labelSpan.style.flex = '1 1 auto';

        trigger.appendChild(labelSpan);
        wrapper.appendChild(trigger);

        // Crear panel desplegable flotante
        const dropdown = document.createElement('div');
        dropdown.className = 'dropdown-menu w-100 p-2 shadow-sm border bg-white';
        dropdown.style.position = 'absolute';
        dropdown.style.top = '100%';
        dropdown.style.left = '0';
        dropdown.style.right = '0';
        dropdown.style.zIndex = '1060';
        dropdown.style.marginTop = '2px';
        dropdown.style.display = 'none';

        // Input de búsqueda en vivo
        const searchInput = document.createElement('input');
        searchInput.type = 'search';
        searchInput.className = 'form-control form-control-sm mb-2';
        searchInput.placeholder = 'Escriba para filtrar...';
        searchInput.autocomplete = 'off';
        searchInput.spellcheck = false;

        dropdown.appendChild(searchInput);

        // Contenedor con scroll para lista de opciones
        const listContainer = document.createElement('div');
        listContainer.className = 'searchable-options-list position-relative';
        listContainer.style.maxHeight = '195px';
        listContainer.style.overflowY = 'auto';
        listContainer.setAttribute('role', 'listbox');

        // Mensaje cuando no hay resultados coincidentes
        const emptyState = document.createElement('div');
        emptyState.className = 'text-muted small p-2 text-center';
        emptyState.textContent = 'Sin resultados coincidentes';
        emptyState.style.display = 'none';

        dropdown.appendChild(listContainer);
        dropdown.appendChild(emptyState);
        wrapper.appendChild(dropdown);

        let highlightedIndex = -1;
        let visibleItems = [];

        /**
         * Actualiza el texto visible en el disparador según el option seleccionado
         */
        function updateTriggerText() {
            const selectedOpt = selectEl.options[selectEl.selectedIndex];
            if (selectedOpt && selectedOpt.textContent.trim() !== '') {
                labelSpan.textContent = selectedOpt.textContent.trim();
                labelSpan.classList.remove('text-muted');
            } else {
                // Placeholder predeterminado
                const firstOpt = selectEl.options[0];
                labelSpan.textContent = (firstOpt && firstOpt.textContent.trim()) || '-- Seleccionar --';
                labelSpan.classList.add('text-muted');
            }
            trigger.title = labelSpan.textContent;

            if (selectEl.disabled) {
                trigger.disabled = true;
                trigger.classList.add('disabled');
            } else {
                trigger.disabled = false;
                trigger.classList.remove('disabled');
            }
        }

        /**
         * Renderiza la lista completa de opciones en el contenedor con scroll
         */
        function renderOptions() {
            listContainer.innerHTML = '';
            visibleItems = [];

            optionsData.forEach((item) => {
                const itemEl = document.createElement('div');
                itemEl.className = 'searchable-item px-2 rounded small';
                itemEl.style.paddingTop = '0.35rem';
                itemEl.style.paddingBottom = '0.35rem';
                itemEl.style.whiteSpace = 'normal';
                itemEl.style.lineHeight = '1.35';
                itemEl.style.wordBreak = 'break-word';
                itemEl.style.cursor = item.disabled ? 'not-allowed' : 'pointer';
                itemEl.style.userSelect = 'none';
                itemEl.setAttribute('role', 'option');
                itemEl.setAttribute('data-value', item.value);
                itemEl.setAttribute('data-index', item.index);
                itemEl.textContent = item.text || '(Vacío)';
                itemEl.title = item.text || '';

                if (item.disabled) {
                    itemEl.classList.add('text-muted');
                    itemEl.style.opacity = '0.5';
                } else if (item.value === selectEl.value && item.value !== '') {
                    itemEl.classList.add('bg-light', 'fw-semibold', 'text-dark');
                }

                // Clic en opción
                itemEl.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (item.disabled) return;
                    selectOption(item.index);
                });

                // Hover con el ratón
                itemEl.addEventListener('mouseenter', () => {
                    if (!item.disabled) {
                        setHighlight(visibleItems.indexOf(itemEl));
                    }
                });

                listContainer.appendChild(itemEl);
                visibleItems.push(itemEl);
            });

            filterOptions('');
        }

        /**
         * Aplica filtro por subcadenas multi-término en memoria
         */
        function filterOptions(query) {
            const rawTokens = normalizeString(query).split(/\s+/).filter(Boolean);
            let matchesCount = 0;
            visibleItems = [];

            const allItemEls = listContainer.querySelectorAll('.searchable-item');
            allItemEls.forEach((el) => {
                const idx = parseInt(el.getAttribute('data-index'), 10);
                const optData = optionsData[idx];

                if (!optData) return;

                let matches = true;
                if (remoteUrl !== '' && searchInput.value.trim() !== '' && (optData.preservedOnly || optData.value === '')) {
                    matches = false;
                } else if (rawTokens.length > 0) {
                    matches = rawTokens.every((token) => optData.normalizedText.includes(token));
                }

                if (matches) {
                    el.style.display = '';
                    visibleItems.push(el);
                    matchesCount++;
                } else {
                    el.style.display = 'none';
                }
            });

            if (matchesCount === 0) {
                emptyState.style.display = 'block';
                listContainer.style.display = 'none';
                setHighlight(-1);
            } else {
                emptyState.style.display = 'none';
                listContainer.style.display = 'block';
                listContainer.scrollTop = 0;
                // Resaltar primer elemento coincidente no deshabilitado
                const firstAvailable = visibleItems.findIndex((el) => {
                    const idx = parseInt(el.getAttribute('data-index'), 10);
                    return optionsData[idx] && !optionsData[idx].disabled;
                });
                setHighlight(firstAvailable >= 0 ? firstAvailable : 0);
            }
        }

        /**
         * Gestiona el resaltado visual para navegación por teclado
         */
        function setHighlight(index) {
            visibleItems.forEach((el) => {
                el.classList.remove('active', 'bg-dark', 'text-white');
                const idx = parseInt(el.getAttribute('data-index'), 10);
                if (optionsData[idx] && optionsData[idx].value === selectEl.value && optionsData[idx].value !== '') {
                    el.classList.add('bg-light', 'fw-semibold', 'text-dark');
                } else {
                    el.classList.remove('bg-light', 'fw-semibold', 'text-dark');
                }
            });

            highlightedIndex = index;

            if (index >= 0 && index < visibleItems.length) {
                const target = visibleItems[index];
                target.classList.remove('bg-light', 'text-dark');
                target.classList.add('active', 'bg-dark', 'text-white');

                // Asegurar que el elemento esté visible dentro del scroll
                const listTop = listContainer.scrollTop;
                const listBottom = listTop + listContainer.clientHeight;
                const itemTop = target.offsetTop;
                const itemBottom = itemTop + target.offsetHeight;

                if (itemTop < listTop) {
                    listContainer.scrollTop = itemTop;
                } else if (itemBottom > listBottom) {
                    listContainer.scrollTop = itemBottom - listContainer.clientHeight;
                }
            }
        }

        /**
         * Selecciona una opción por índice y dispara eventos change/input
         */
        function selectOption(index) {
            if (index >= 0 && index < selectEl.options.length) {
                selectEl.selectedIndex = index;
                updateTriggerText();

                // Notificar cambios garantizando compatibilidad con listeners y validaciones (ej. data-frio)
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                selectEl.dispatchEvent(new Event('input', { bubbles: true }));

                trigger.classList.remove('is-invalid');
            }
            closeDropdown();
            trigger.focus();
        }

        /**
         * Abre el menú desplegable
         */
        function openDropdown() {
            if (selectEl.disabled) return;

            // Actualizar opciones si han cambiado dinámicamente en el select original
            optionsData = extractOptions();
            renderOptions();

            dropdown.style.display = 'block';
            trigger.setAttribute('aria-expanded', 'true');
            trigger.classList.add('focus');

            searchInput.value = '';
            filterOptions('');

            // Foco automático en el buscador
            setTimeout(() => {
                searchInput.focus();
            }, 60);
        }

        /**
         * Cierra el menú desplegable
         */
        function closeDropdown() {
            dropdown.style.display = 'none';
            trigger.setAttribute('aria-expanded', 'false');
            trigger.classList.remove('focus');
            highlightedIndex = -1;
        }

        // Alternar al hacer clic en el disparador
        trigger.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (dropdown.style.display === 'block') {
                closeDropdown();
            } else {
                // Cerrar cualquier otro combobox abierto
                document.querySelectorAll('.searchable-select-wrapper').forEach((w) => {
                    const d = w.querySelector('.dropdown-menu');
                    const t = w.querySelector('.searchable-trigger');
                    if (d) d.style.display = 'none';
                    if (t) {
                        t.setAttribute('aria-expanded', 'false');
                        t.classList.remove('focus');
                    }
                });
                openDropdown();
            }
        });

        // Eventos de teclado en el disparador
        trigger.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                openDropdown();
            }
        });

        // Filtrado dinámico mientras se escribe (local o remoto vía AJAX)
        function applyRemoteResults(results, term) {
            const currentValue = selectEl.value;
            let placeholderOpt = null;
            let currentSelectedOpt = null;

            for (let i = 0; i < selectEl.options.length; i++) {
                const o = selectEl.options[i];
                if (o.value === '' && !placeholderOpt) {
                    placeholderOpt = o.cloneNode(true);
                    placeholderOpt.selected = false;
                    delete placeholderOpt.dataset.preservedSelected;
                }
                if (currentValue !== '' && o.value === currentValue && !currentSelectedOpt) {
                    currentSelectedOpt = o.cloneNode(true);
                    currentSelectedOpt.selected = true;
                }
            }

            selectEl.innerHTML = '';
            const addedValues = new Set();

            if (placeholderOpt) {
                if (currentValue === '') {
                    placeholderOpt.selected = true;
                }
                selectEl.appendChild(placeholderOpt);
                addedValues.add('');
            }

            const resultValues = new Set(results.map((item) => String(item.value)));
            if (currentSelectedOpt && currentValue !== '' && !resultValues.has(String(currentValue))) {
                // Conservar el valor seleccionado fuera de los resultados actuales para no perderlo al enviar el formulario
                currentSelectedOpt.dataset.preservedSelected = 'true';
                selectEl.appendChild(currentSelectedOpt);
                addedValues.add(String(currentValue));
            }

            results.forEach((item) => {
                const valStr = String(item.value);
                if (addedValues.has(valStr)) return;
                addedValues.add(valStr);

                const opt = document.createElement('option');
                opt.value = valStr;
                opt.textContent = item.text;
                if (item.data_frio !== undefined && item.data_frio !== null) {
                    opt.setAttribute('data-frio', String(item.data_frio));
                }
                if (currentValue !== '' && valStr === String(currentValue)) {
                    opt.selected = true;
                }
                selectEl.appendChild(opt);
            });

            optionsData = extractOptions();
            renderOptions();
            if (term.trim() !== '') {
                // Mostrar todos los elementos devueltos por el servidor aunque coincidan por un campo no visible
                filterOptions('');
            }
        }

        searchInput.addEventListener('input', () => {
            const term = searchInput.value;
            if (!remoteUrl) {
                filterOptions(term);
                return;
            }

            clearTimeout(remoteDebounceTimer);
            const seq = ++remoteFetchSeq;
            remoteDebounceTimer = setTimeout(async () => {
                try {
                    const sep = remoteUrl.includes('?') ? '&' : '?';
                    const resp = await fetch(remoteUrl + sep + 'q=' + encodeURIComponent(term.trim()), {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (!resp.ok || seq !== remoteFetchSeq) return;
                    const payload = await resp.json();
                    if (!payload || !payload.success || !Array.isArray(payload.results) || seq !== remoteFetchSeq) return;
                    applyRemoteResults(payload.results, term);
                } catch (err) {
                    // Recurrir al filtrado local ante errores transitorios de red
                    if (seq === remoteFetchSeq) {
                        filterOptions(term);
                    }
                }
            }, 220);
        });

        // Navegación por teclado dentro del buscador y lista
        searchInput.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (visibleItems.length > 0) {
                    let next = highlightedIndex + 1;
                    if (next >= visibleItems.length) next = 0;
                    setHighlight(next);
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (visibleItems.length > 0) {
                    let prev = highlightedIndex - 1;
                    if (prev < 0) prev = visibleItems.length - 1;
                    setHighlight(prev);
                }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (highlightedIndex >= 0 && highlightedIndex < visibleItems.length) {
                    const idx = parseInt(visibleItems[highlightedIndex].getAttribute('data-index'), 10);
                    selectOption(idx);
                } else if (visibleItems.length === 1) {
                    const idx = parseInt(visibleItems[0].getAttribute('data-index'), 10);
                    selectOption(idx);
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeDropdown();
                trigger.focus();
            } else if (e.key === 'Tab') {
                closeDropdown();
            }
        });

        // Cerrar al hacer clic fuera del componente
        document.addEventListener('click', (e) => {
            if (!wrapper.contains(e.target)) {
                closeDropdown();
            }
        });

        // Sincronizar el estado de validación (.is-invalid) del <select> oculto al botón visible
        function syncInvalidState() {
            if (selectEl.classList.contains('is-invalid')) {
                trigger.classList.add('is-invalid');
            } else {
                trigger.classList.remove('is-invalid');
            }
        }

        if (typeof MutationObserver !== 'undefined') {
            const classObserver = new MutationObserver(() => {
                syncInvalidState();
            });
            classObserver.observe(selectEl, { attributes: true, attributeFilter: ['class'] });
        }

        selectEl.addEventListener('invalid', () => {
            syncInvalidState();
        });

        // Sincronizar si el select cambia por scripts externos
        selectEl.addEventListener('change', () => {
            updateTriggerText();
            syncInvalidState();
        });

        // Manejo de reset de formulario
        const parentForm = selectEl.closest('form');
        if (parentForm) {
            parentForm.addEventListener('reset', () => {
                setTimeout(() => {
                    updateTriggerText();
                    syncInvalidState();
                }, 10);
            });
        }

        // Inicializar texto y estado de validación
        updateTriggerText();
        syncInvalidState();
    }

    /**
     * Escanea e inicializa todos los selects marcados
     */
    function initAll(context) {
        const rootNode = context || document;
        const selector = 'select.select-searchable, select[data-searchable="true"]';
        const elements = rootNode.querySelectorAll(selector);
        elements.forEach((select) => {
            enhanceSelect(select);
        });
    }

    // Inicialización automática tras cargar el DOM
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initAll());
    } else {
        initAll();
    }

    // Soporte para modales de Bootstrap: asegurar visualización óptima al abrir
    document.addEventListener('shown.bs.modal', (e) => {
        initAll(e.target);
    });

    return {
        init: initAll,
        enhance: enhanceSelect
    };
}));
