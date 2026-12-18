<?php
// src/views/layout/footer.php
// SICM | Cierre del Layout y Scripts Globales
declare(strict_types=1);
?>
            </main>
        </div>
    </div>

    <!-- Modal Institucional de Confirmación -->
    <div class="modal fade" id="modalConfirmacionSICM" tabindex="-1" aria-labelledby="modalConfirmacionSICMLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border shadow-sm">
                <div class="modal-header bg-light py-2 px-3 border-bottom">
                    <h6 class="modal-title fw-bold text-dark small mb-0" id="modalConfirmacionSICMLabel">
                        Confirmación de Operación
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body px-3 py-3">
                    <p id="modalConfirmacionSICMTexto" class="mb-0 small text-dark"></p>
                </div>
                <div class="modal-footer bg-light py-2 px-3 border-top d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary-institucional btn-sm fw-semibold px-3" id="btnConfirmarSICM">Confirmar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts Globales de la Plataforma -->
    <script src="public/js/theme.js?v=<?= filemtime(dirname(__DIR__, 2) . '/public/js/theme.js') ?>"></script>
    <script src="public/js/validaciones.js?v=<?= filemtime(dirname(__DIR__, 2) . '/public/js/validaciones.js') ?>"></script>
    <script src="public/js/searchable_select.js?v=<?= filemtime(dirname(__DIR__, 2) . '/public/js/searchable_select.js') ?>"></script>
    <script src="public/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const btnToggleSidebar = document.getElementById('btn-toggle-sidebar');
            const iconToggleSidebar = document.getElementById('icon-toggle-sidebar');
            const layoutEl = document.getElementById('sicm-layout');
            const sidebarEl = document.getElementById('sidebarMenu');

            function actualizarIconoSidebar(colapsado) {
                if (!iconToggleSidebar) return;
                if (colapsado) {
                    iconToggleSidebar.classList.remove('bi-list');
                    iconToggleSidebar.classList.add('bi-layout-sidebar-inset');
                } else {
                    iconToggleSidebar.classList.remove('bi-layout-sidebar-inset');
                    iconToggleSidebar.classList.add('bi-list');
                }
            }

            try {
                if (localStorage.getItem('sicm_sidebar_collapsed') === '1' && window.innerWidth >= 992) {
                    if (layoutEl) layoutEl.classList.add('sidebar-collapsed');
                    actualizarIconoSidebar(true);
                }
            } catch (e) { }

            if (btnToggleSidebar) {
                btnToggleSidebar.addEventListener('click', () => {
                    if (window.innerWidth >= 992) {
                        if (!layoutEl) return;
                        const colapsado = layoutEl.classList.toggle('sidebar-collapsed');
                        try {
                            localStorage.setItem('sicm_sidebar_collapsed', colapsado ? '1' : '0');
                        } catch (e) { }
                        actualizarIconoSidebar(colapsado);
                    } else {
                        if (!sidebarEl) return;
                        const bsOffcanvas = bootstrap.Offcanvas.getOrCreateInstance(sidebarEl);
                        bsOffcanvas.toggle();
                    }
                });
            }

            // 1. Auto-dismiss de alertas flash institucionales tras 4.5 segundos con desvanecimiento
            document.querySelectorAll('.alert.alert-dismissible').forEach((alertEl) => {
                setTimeout(() => {
                    try {
                        const bsAlert = bootstrap.Alert.getOrCreateInstance(alertEl);
                        if (bsAlert) bsAlert.close();
                    } catch (e) {
                        alertEl.classList.remove('show');
                        setTimeout(() => alertEl.remove(), 250);
                    }
                }, 4500);
            });

            // 2. Tecla Escape en buscadores de tablas: limpia el filtro y recarga limpio
            document.querySelectorAll('input[type="search"], input[name^="q_"], input[name="q"]').forEach((searchInput) => {
                searchInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape' || e.key === 'Esc') {
                        const hadValue = searchInput.value.trim() !== '';
                        searchInput.value = '';
                        if (hadValue) {
                            const form = searchInput.closest('form');
                            if (form) {
                                form.submit();
                            } else {
                                const url = new URL(window.location.href);
                                if (searchInput.name) url.searchParams.delete(searchInput.name);
                                window.location.href = url.toString();
                            }
                        }
                    }
                });
            });

            // 3. Confirmación institucional vía modal para formularios con data-confirm
            const modalConfirmEl = document.getElementById('modalConfirmacionSICM');
            const modalConfirmTitle = document.getElementById('modalConfirmacionSICMLabel');
            const modalConfirmTexto = document.getElementById('modalConfirmacionSICMTexto');
            const btnConfirmarSICM = document.getElementById('btnConfirmarSICM');
            let formPendienteConfirm = null;
            const modalConfirmObj = (modalConfirmEl && typeof bootstrap !== 'undefined') ? new bootstrap.Modal(modalConfirmEl) : null;

            document.addEventListener('submit', (e) => {
                const form = e.target;
                if (!(form instanceof HTMLFormElement)) return;
                const msg = form.getAttribute('data-confirm');
                if (!msg || form.dataset.confirmed === '1') return;
                e.preventDefault();
                e.stopImmediatePropagation();
                formPendienteConfirm = form;
                if (modalConfirmTitle) {
                    modalConfirmTitle.textContent = form.getAttribute('data-confirm-title') || 'Confirmación de Operación';
                }
                if (modalConfirmTexto) {
                    modalConfirmTexto.textContent = msg;
                }
                if (btnConfirmarSICM) {
                    btnConfirmarSICM.textContent = form.getAttribute('data-confirm-btn') || 'Confirmar';
                    const variant = form.getAttribute('data-confirm-variant');
                    btnConfirmarSICM.className = variant
                        ? `btn btn-${variant} btn-sm fw-semibold px-3`
                        : 'btn btn-primary-institucional btn-sm fw-semibold px-3';
                }
                if (modalConfirmObj) {
                    modalConfirmObj.show();
                } else if (window.confirm(msg)) {
                    form.dataset.confirmed = '1';
                    HTMLFormElement.prototype.submit.call(form);
                }
            }, true);

            if (btnConfirmarSICM) {
                btnConfirmarSICM.addEventListener('click', () => {
                    if (formPendienteConfirm) {
                        const targetForm = formPendienteConfirm;
                        formPendienteConfirm = null;
                        targetForm.dataset.confirmed = '1';
                        if (modalConfirmObj) modalConfirmObj.hide();
                        HTMLFormElement.prototype.submit.call(targetForm);
                    }
                });
            }
        });
    </script>
</body>

</html>
