<?php
// src/views/layout/footer.php
// SICM | Cierre del Layout y Scripts Globales
declare(strict_types=1);
?>
            </main>
        </div>
    </div>

    <!-- Scripts Globales de la Plataforma -->
    <script src="public/js/validaciones.js"></script>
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

            // 3. Anti-doble submit en formularios de confirmación y registro tras validar novalidate
            const selectorFormsAntiDoble = '#form-entrega-dotacion, #form-ingreso-lote, #form-recipe, #form-confirmar-entrega';
            document.querySelectorAll(selectorFormsAntiDoble).forEach((form) => {
                form.addEventListener('submit', (e) => {
                    setTimeout(() => {
                        if (!e.defaultPrevented && (!form.checkValidity || form.checkValidity())) {
                            const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
                            if (submitBtn && !submitBtn.disabled) {
                                submitBtn.disabled = true;
                                submitBtn.classList.add('disabled');
                            }
                        }
                    }, 0);
                });
            });
        });
    </script>
</body>

</html>
