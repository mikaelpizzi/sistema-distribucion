<header class="sicm-topbar d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center">
                    <button class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1.5 px-2.5 py-1 me-2"
                        id="btn-toggle-sidebar" type="button" title="Ocultar o mostrar menú lateral"
                        aria-label="Alternar menú lateral">
                        <i class="bi bi-list fs-5" id="icon-toggle-sidebar"></i>
                        <span class="d-none d-md-inline small fw-semibold text-secondary">Menú</span>
                    </button>
                    <nav class="sicm-breadcrumb" aria-label="breadcrumb">
                        <span class="text-secondary"><?= htmlspecialchars($seccionNombre ?? 'Vademécum y Red') ?></span>
                        <i class="bi bi-chevron-right text-muted" style="font-size: 0.65rem;"></i>
                        <span class="sicm-breadcrumb-active"><?= htmlspecialchars($moduloNombre ?? 'Red Asistencial') ?></span>
                    </nav>
                </div>

                <!-- Indicador de Sede Activa -->
                <div class="d-none d-sm-flex align-items-center">
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fw-normal px-2.5 py-1 d-inline-flex align-items-center gap-1.5" style="font-size: 0.74rem;">
                        <i class="bi bi-geo-alt-fill text-primary"></i>
                        <span><?= htmlspecialchars($puedeVerTodaLaRed ? 'Sede Central Municipal' : ($usuario['centro_nombre'] ?? 'Red Municipal')) ?></span>
                    </span>
                </div>
            </header>
