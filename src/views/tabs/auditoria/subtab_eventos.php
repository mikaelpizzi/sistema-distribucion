<?php
// src/views/tabs/auditoria/subtab_eventos.php
// SICM | Subpestaña: Bitácora Forense WORM de Eventos
declare(strict_types=1);
?>

<div class="table-responsive">
    <table class="table table-hover table-sm mb-0 sicm-table" style="font-size: 0.82rem;">
        <thead>
            <tr>
                <th style="width: 145px;">Fecha y Hora</th>
                <th>Responsable</th>
                <th>Evento</th>
                <th>Entidad Afectada</th>
                <th style="width: 160px;">Origen</th>
                <th style="width: 95px;" class="text-end pe-3">Detalle</th>
            </tr>
        </thead>
        <tbody id="forensic-tbody">
            <?php if (empty($logs)): ?>
                <tr class="fila-sin-datos">
                    <td colspan="6" class="text-center py-5">
                        <div class="py-3">
                            <div class="mb-2 text-muted">
                                <i class="bi bi-search text-secondary" style="font-size: 2rem;"></i>
                            </div>
                            <h6 class="text-secondary fw-semibold mb-1">
                                <?= $subtabActiva === 'alertas' ? 'No se registraron incidentes ni alertas de seguridad con los criterios seleccionados.' : 'No se encontraron eventos que coincidan con los criterios de búsqueda.' ?>
                            </h6>
                            <p class="text-muted small mb-3">
                                Intenta cambiar los términos de búsqueda, período o restablece los filtros.
                            </p>
                            <a href="index.php?tab=auditoria&subtab=<?= htmlspecialchars($subtabActiva) ?>"
                                class="btn btn-outline-primary btn-sm px-3 shadow-xs">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Restablecer filtros
                            </a>
                        </div>
                    </td>
                </tr>
            <?php else: ?>
                <?php
                $verificarSecuencia = empty($hayFiltrosActivos) && ($subtabActiva ?? 'eventos') === 'eventos' && ((int) ($paginaActual ?? 1)) === 1;
                $prevLogId = null;
                foreach ($logs as $l):
                    $currLogId = (int) $l['log_id'];

                    // Verificación sutil de continuidad WORM únicamente en vista completa sin filtros (página 1)
                    if ($verificarSecuencia && $prevLogId !== null && ($prevLogId - $currLogId) > 1):
                        $salto = ($prevLogId - 1) - $currLogId;
                        ?>
                        <tr class="table-light">
                            <td colspan="6" class="text-secondary small py-1 px-3 border-start border-warning" style="font-size: 0.75rem;">
                                <i class="bi bi-shield-exclamation text-warning me-1"></i>
                                <span class="fw-semibold">Aviso pericial de secuencia:</span> Salto entre registro #<?= $currLogId ?> e ID #<?= $prevLogId ?> (<?= $salto ?> registro(s) omitido(s) en la secuencia).
                            </td>
                        </tr>
                        <?php
                    endif;
                    $prevLogId = $currLogId;

                    $accion = (string) $l['accion'];
                    $ip = (string) $l['ip_origen'];
                    $infoAccion = traducirAccionAuditoria($accion);

                    $detPreview = [];
                    try {
                        $detPreview = json_decode($l['detalles_json'] ?? '{}', true) ?: [];
                    } catch (Throwable $e) {
                    }

                    $regId = (int) ($l['registro_id'] ?? 0);
                    $esSesion = in_array($accion, ['INICIO_SESION', 'CIERRE_SESION', 'INTENTO_LOGIN_FALLIDO', 'INTENTO_LOGIN_RECHAZADO'], true);
                    $entidadInfo = resolverEntidadLegible($l['tabla_afectada'] ?? '', $regId ?: null, $detPreview, $diccionariosEntidades);
                    $rolTraducido = traducirRolAuditoria($l['rol_operador'] ?? null);
                    $uaRaw = $l['user_agent'] ?? 'CLI / Local';
                    $uaResumen = resumirUserAgent($uaRaw);
                    ?>
                    <tr>
                        <!-- Fecha y Hora -->
                        <td class="small font-monospace text-dark" style="font-size: 0.78rem; white-space: nowrap;">
                            <?= htmlspecialchars($l['fecha_hora']) ?>
                        </td>

                        <!-- Responsable -->
                        <td>
                            <?php if ($l['usuario_id'] === null): ?>
                                <?php if ($ip === 'CONSOLA_DIRECTA'): ?>
                                    <span class="text-danger fw-semibold small" style="font-size: 0.78rem;">Motor BD / Consola</span>
                                    <div class="text-muted font-monospace small" style="font-size: 0.70rem;">Acceso directo</div>
                                <?php else: ?>
                                    <span class="text-muted small" style="font-size: 0.78rem;">No autenticado</span>
                                    <div class="text-muted small" style="font-size: 0.70rem;">Intento fallido</div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="fw-semibold text-dark" style="font-size: 0.82rem;">
                                    <?= htmlspecialchars($l['operador']) ?>
                                </div>
                                <div class="text-muted small" style="font-size: 0.72rem;">
                                    <?= htmlspecialchars($rolTraducido) ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- Evento -->
                        <td>
                            <span class="d-inline-flex align-items-center fw-semibold text-dark" style="font-size: 0.8rem; gap: 6px;">
                                <span class="<?= $infoAccion['dot_class'] ?>" style="font-size: 0.65rem; margin-right: 6px;">●</span>
                                <?= htmlspecialchars($infoAccion['texto']) ?>
                            </span>
                        </td>

                        <!-- Entidad Afectada -->
                        <td>
                            <?php if ($esSesion): ?>
                                <div class="d-flex flex-column">
                                    <span class="fw-semibold text-dark" style="font-size: 0.80rem;">
                                        Sesión de Usuario
                                    </span>
                                    <span class="text-muted small" style="font-size: 0.70rem;">
                                        <?= htmlspecialchars($detPreview['evento'] ?? 'Control de acceso') ?>
                                    </span>
                                </div>
                            <?php else: ?>
                                <div class="d-flex flex-column">
                                    <span class="fw-semibold text-dark text-truncate" style="max-width: 250px; font-size: 0.80rem;" title="<?= htmlspecialchars($entidadInfo['titulo']) ?>">
                                        <?= htmlspecialchars($entidadInfo['titulo']) ?>
                                    </span>
                                    <span class="text-muted small" style="font-size: 0.70rem;">
                                        <?= htmlspecialchars($entidadInfo['subtitulo']) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- Origen -->
                        <td>
                            <?php if ($ip === 'CONSOLA_DIRECTA'): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle font-monospace" style="font-size: 0.72rem;" title="Modificación directa en motor BD">
                                    Motor BD <span class="text-danger">●</span>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.72rem;">Web App</span>
                                <span class="text-muted font-monospace small ms-1" style="font-size: 0.72rem;"><?= htmlspecialchars($ip) ?></span>
                            <?php endif; ?>
                        </td>

                        <!-- Detalle (Ghost button) -->
                        <td class="text-end pe-3">
                            <button type="button"
                                class="btn btn-link text-primary p-0 text-decoration-none fw-semibold btn-ver-json"
                                data-id="<?= $currLogId ?>"
                                data-accion="<?= htmlspecialchars($l['accion']) ?>"
                                data-accion-texto="<?= htmlspecialchars($infoAccion['texto']) ?>"
                                data-tabla="<?= htmlspecialchars($l['tabla_afectada'] ?? '') ?>"
                                data-registro="<?= htmlspecialchars((string) ($l['registro_id'] ?? '')) ?>"
                                data-operador="<?= htmlspecialchars($l['operador'] ?? '') ?>"
                                data-rol="<?= htmlspecialchars($rolTraducido) ?>"
                                data-email="<?= htmlspecialchars($l['email_operador'] ?? '') ?>"
                                data-usuario-id="<?= htmlspecialchars((string) ($l['usuario_id'] ?? '')) ?>"
                                data-fecha="<?= htmlspecialchars($l['fecha_hora']) ?>"
                                data-ip="<?= htmlspecialchars($l['ip_origen']) ?>"
                                data-ua="<?= htmlspecialchars($uaRaw) ?>"
                                data-ua-resumen="<?= htmlspecialchars($uaResumen) ?>"
                                data-entidad-titulo="<?= htmlspecialchars($esSesion ? 'Sesión de Usuario' : $entidadInfo['titulo']) ?>"
                                data-entidad-subtitulo="<?= htmlspecialchars($esSesion ? 'Control de acceso' : $entidadInfo['subtitulo']) ?>"
                                data-json="<?= htmlspecialchars($l['detalles_json'] ?? '{}', ENT_QUOTES, 'UTF-8') ?>"
                                style="font-size: 0.8rem;">Ver detalle</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if ($totalPaginas > 1 || !empty($logs)): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center p-3 border-top bg-light">
        <span class="small text-muted" style="font-size: 0.78rem;">
            Mostrando <strong><?= count($logs) ?></strong> de
            <strong><?= number_format($totalFiltrados) ?></strong> eventos
            (Página <?= $paginaActual ?> de <?= $totalPaginas ?>)
        </span>
        <?php if ($totalPaginas > 1): ?>
            <div class="btn-group btn-group-sm">
                <?php
                $queryParams = "&subtab=" . urlencode($subtabActiva)
                    . "&tabla_filtro=" . urlencode($filtroTabla)
                    . "&usuario_filtro=" . urlencode($filtroUsuario)
                    . "&periodo=" . urlencode($filtroPeriodo)
                    . "&registro_id=" . urlencode($filtroRegistroId)
                    . "&fecha_desde=" . urlencode($filtroFechaDesde)
                    . "&fecha_hasta=" . urlencode($filtroFechaHasta)
                    . "&q_log=" . urlencode($busquedaLog);
                if ($filtroAccion !== 'todas' && $filtroAccion !== '') {
                    $queryParams .= "&accion_filtro=" . urlencode($filtroAccion);
                }
                if ($filtroTipo !== 'todos' && $filtroTipo !== '') {
                    $queryParams .= "&tipo_evento=" . urlencode($filtroTipo);
                }
                ?>
                <?php if ($paginaActual > 1): ?>
                    <a href="index.php?tab=auditoria<?= $queryParams ?>&p=<?= $paginaActual - 1 ?>"
                        class="btn btn-outline-secondary py-0 px-2" style="font-size: 0.75rem;">« Anterior</a>
                <?php else: ?>
                    <button class="btn btn-outline-secondary py-0 px-2" style="font-size: 0.75rem;" disabled>« Anterior</button>
                <?php endif; ?>

                <button class="btn btn-primary py-0 px-2 disabled" style="font-size: 0.75rem;">
                    <?= $paginaActual ?> / <?= $totalPaginas ?>
                </button>

                <?php if ($paginaActual < $totalPaginas): ?>
                    <a href="index.php?tab=auditoria<?= $queryParams ?>&p=<?= $paginaActual + 1 ?>"
                        class="btn btn-outline-secondary py-0 px-2" style="font-size: 0.75rem;">Siguiente »</a>
                <?php else: ?>
                    <button class="btn btn-outline-secondary py-0 px-2" style="font-size: 0.75rem;" disabled>Siguiente »</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
