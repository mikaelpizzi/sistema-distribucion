<?php
// src/views/tabs/auditoria/subtab_deltas.php
// SICM | Subpestaña: Historial de Modificaciones Celda por Celda (Deltas)
declare(strict_types=1);
?>

<div class="table-responsive">
    <table class="table table-hover table-sm mb-0 sicm-table" style="font-size: 0.82rem;">
        <thead>
            <tr>
                <th style="width: 145px;">Fecha y Hora</th>
                <th>Responsable</th>
                <th>Elemento Modificado</th>
                <th>Cambio Realizado</th>
                <th style="width: 130px;">Origen</th>
                <th style="width: 95px;" class="text-end pe-3">Detalle</th>
            </tr>
        </thead>
        <tbody id="forensic-tbody">
            <?php if (empty($deltas)): ?>
                <tr class="fila-sin-datos">
                    <td colspan="6" class="text-center py-5">
                        <div class="py-3">
                            <div class="mb-2 text-muted">
                                <i class="bi bi-search text-secondary" style="font-size: 2rem;"></i>
                            </div>
                            <h6 class="text-secondary fw-semibold mb-1">
                                No se encontraron modificaciones que coincidan con los criterios de búsqueda.
                            </h6>
                            <p class="text-muted small mb-3">
                                Intenta cambiar el campo, período o restablece los filtros para ver todo el historial.
                            </p>
                            <a href="index.php?tab=auditoria&subtab=deltas"
                                class="btn btn-outline-primary btn-sm px-3 shadow-xs">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Restablecer filtros
                            </a>
                        </div>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($deltas as $d): ?>
                    <?php
                    $esDirecto = ($d['ip_origen'] === 'CONSOLA_DIRECTA' || $d['usuario_app_id'] === null);
                    $entidadMod = resolverEntidadLegible($d['tabla_nombre'] ?? '', (int) $d['registro_id'], [], $diccionariosEntidades);
                    $rolTraducido = traducirRolAuditoria($d['rol_app'] ?? null);

                    $campoRaw = (string) ($d['campo_modificado'] ?? '');
                    $campoTraducido = function_exists('traducirCampoAuditoria')
                        ? traducirCampoAuditoria($campoRaw)
                        : ucfirst(str_replace('_', ' ', $campoRaw));

                    $valAntRaw = $d['valor_anterior'] ?? '(Vacío)';
                    $valDesRaw = $d['valor_nuevo'] ?? '(Vacío)';

                    $esSensible = function_exists('esCampoCredencialSensible')
                        ? esCampoCredencialSensible($campoRaw, $valAntRaw, $valDesRaw)
                        : (in_array(strtolower($campoRaw), ['password_hash', 'password', 'token', 'secret'], true)
                            || str_contains($valAntRaw, '[REDACTED]')
                            || str_contains($valDesRaw, '[CREDENCIAL_ACTUALIZADA]')
                            || str_contains($valDesRaw, '[PROTEGIDO]'));

                    $valAntFmt = function_exists('formatearValorAuditoria')
                        ? formatearValorAuditoria($campoRaw, $valAntRaw)
                        : $valAntRaw;
                    $valDesFmt = function_exists('formatearValorAuditoria')
                        ? formatearValorAuditoria($campoRaw, $valDesRaw)
                        : $valDesRaw;
                    ?>
                    <tr>
                        <!-- 1. Fecha y Hora -->
                        <td class="small font-monospace text-dark" style="font-size: 0.78rem; white-space: nowrap;">
                            <?= htmlspecialchars($d['created_at']) ?>
                        </td>

                        <!-- 2. Responsable -->
                        <td>
                            <?php if ($d['usuario_app_id'] !== null): ?>
                                <div class="fw-semibold text-dark" style="font-size: 0.82rem;">
                                    <?= htmlspecialchars($d['operador_app']) ?>
                                </div>
                                <div class="text-muted small" style="font-size: 0.72rem;">
                                    <?= htmlspecialchars($rolTraducido) ?>
                                </div>
                            <?php else: ?>
                                <span class="text-danger small fw-semibold" style="font-size: 0.78rem;">Sin sesión (Motor BD)</span>
                                <div class="text-muted font-monospace small" style="font-size: 0.70rem;">
                                    <?= htmlspecialchars($d['db_user']) ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- 3. Elemento Modificado -->
                        <td>
                            <div class="fw-semibold text-dark text-truncate" style="max-width: 250px; font-size: 0.80rem;" title="<?= htmlspecialchars($entidadMod['titulo']) ?>">
                                <?= htmlspecialchars($entidadMod['titulo']) ?>
                            </div>
                            <div class="text-muted small mt-0.5" style="font-size: 0.70rem;">
                                <span><?= htmlspecialchars($entidadMod['entidad']) ?></span>
                                <?php if (empty($entidadMod['nombre_descriptivo'])): ?>
                                    <span class="font-monospace text-secondary ms-1">(Ref. #<?= (int) $d['registro_id'] ?>)</span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- 4. Cambio Realizado -->
                        <td>
                            <?php if ($esSensible): ?>
                                <div class="d-flex align-items-center flex-wrap gap-1" style="font-size: 0.78rem;">
                                    <span class="fw-semibold text-dark" title="<?= htmlspecialchars($campoRaw) ?>"><?= htmlspecialchars($campoTraducido) ?>:</span>
                                    <span class="badge bg-light text-secondary border font-monospace fw-normal py-1 px-2" style="font-size: 0.75rem;">Credencial actualizada (protegida)</span>
                                </div>
                            <?php else: ?>
                                <div class="d-flex align-items-center flex-wrap gap-1 font-monospace" style="font-size: 0.78rem;">
                                    <span class="fw-semibold text-dark" title="<?= htmlspecialchars($campoRaw) ?>"><?= htmlspecialchars($campoTraducido) ?>:</span>
                                    <del class="text-danger bg-danger-subtle px-1.5 py-0.5 rounded text-decoration-line-through"><?= htmlspecialchars($valAntFmt) ?></del>
                                    <span class="text-muted mx-0.5">→</span>
                                    <ins class="text-success fw-bold bg-success-subtle px-1.5 py-0.5 rounded text-decoration-none"><?= htmlspecialchars($valDesFmt) ?></ins>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- 5. Origen -->
                        <td>
                            <?php if ($esDirecto): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle font-monospace" style="font-size: 0.72rem;" title="Modificación directa en base de datos">
                                    Motor BD <span class="text-danger" style="margin-left: 2px;">●</span>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.72rem;">
                                    Web App
                                </span>
                            <?php endif; ?>
                        </td>

                        <!-- 6. Detalle (Ghost button) -->
                        <td class="text-end pe-3">
                            <button type="button"
                                class="btn btn-link text-primary p-0 text-decoration-none fw-semibold btn-ver-delta"
                                data-id="<?= (int) $d['id'] ?>"
                                data-fecha="<?= htmlspecialchars($d['created_at']) ?>"
                                data-tabla="<?= htmlspecialchars($d['tabla_nombre']) ?>"
                                data-registro="<?= (int) $d['registro_id'] ?>"
                                data-campo="<?= htmlspecialchars($campoRaw) ?>"
                                data-campo-texto="<?= htmlspecialchars($campoTraducido) ?>"
                                data-anterior="<?= htmlspecialchars($valAntFmt) ?>"
                                data-nuevo="<?= htmlspecialchars($valDesFmt) ?>"
                                data-sensible="<?= $esSensible ? '1' : '0' ?>"
                                data-operador="<?= htmlspecialchars($d['operador_app'] ?? 'Sin sesión') ?>"
                                data-rol="<?= htmlspecialchars($rolTraducido) ?>"
                                data-email="<?= htmlspecialchars($d['email_app'] ?? '') ?>"
                                data-usuario-id="<?= htmlspecialchars((string) ($d['usuario_app_id'] ?? '')) ?>"
                                data-db-user="<?= htmlspecialchars($d['db_user']) ?>"
                                data-connection-id="<?= htmlspecialchars((string) ($d['connection_id'] ?? '')) ?>"
                                data-ip="<?= htmlspecialchars($d['ip_origen']) ?>"
                                data-entidad-titulo="<?= htmlspecialchars($entidadMod['titulo']) ?>"
                                data-entidad-subtitulo="<?= htmlspecialchars($entidadMod['subtitulo']) ?>"
                                style="font-size: 0.8rem;">Ver detalle</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if ($totalPaginas > 1 || !empty($deltas)): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center p-3 border-top bg-light">
        <span class="small text-muted" style="font-size: 0.78rem;">
            Mostrando <strong><?= count($deltas) ?></strong> de
            <strong><?= number_format($totalFiltrados) ?></strong> modificaciones
            (Página <?= $paginaActual ?> de <?= $totalPaginas ?>)
        </span>
        <?php if ($totalPaginas > 1): ?>
            <div class="btn-group btn-group-sm">
                <?php
                $queryParams = "&subtab=deltas"
                    . "&tabla_filtro=" . urlencode($filtroTabla)
                    . "&usuario_filtro=" . urlencode($filtroUsuario)
                    . "&campo_filtro=" . urlencode($filtroCampo)
                    . "&periodo=" . urlencode($filtroPeriodo)
                    . "&registro_id=" . urlencode($filtroRegistroId)
                    . "&fecha_desde=" . urlencode($filtroFechaDesde)
                    . "&fecha_hasta=" . urlencode($filtroFechaHasta)
                    . "&q_log=" . urlencode($busquedaLog);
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
