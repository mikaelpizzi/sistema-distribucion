<?php
// src/helpers/paginacion.php
// Reusable institutional pagination footer for SICM data tables
declare(strict_types=1);

/**
 * Renders a Bootstrap 5 pagination footer preserving active query filters and optional anchor fragment.
 */
function renderPaginacionSICM(
    int $paginaActual,
    int $totalPaginas,
    int $totalRegistros,
    string $paramPagina,
    array $queryParams,
    string $entidad = 'registros',
    string $fragment = ''
): string {
    if ($totalPaginas <= 1) {
        return '';
    }

    $paginaActual = max(1, min($paginaActual, $totalPaginas));
    $paramsBase = [];
    foreach ($queryParams as $k => $v) {
        if ($k === $paramPagina || $v === null || $v === '') {
            continue;
        }
        $paramsBase[$k] = $v;
    }

    $buildUrl = static function (int $pg) use ($paramsBase, $paramPagina, $fragment): string {
        $params = $paramsBase;
        $params[$paramPagina] = $pg;
        $url = 'index.php?' . http_build_query($params);
        if ($fragment !== '') {
            $url .= '#' . ltrim($fragment, '#');
        }
        return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    };

    $prevDisabled = ($paginaActual <= 1) ? ' disabled' : '';
    $nextDisabled = ($paginaActual >= $totalPaginas) ? ' disabled' : '';
    $entidadEsc = htmlspecialchars($entidad, ENT_QUOTES, 'UTF-8');

    $html = '<div class="card-footer bg-white border-top d-flex flex-wrap justify-content-between align-items-center py-2 px-3 gap-2">';
    $html .= '<span class="text-muted small" style="font-size: 0.74rem;">';
    $html .= 'Página ' . $paginaActual . ' de ' . $totalPaginas . ' (' . number_format($totalRegistros) . ' ' . $entidadEsc . ')';
    $html .= '</span>';
    $html .= '<nav aria-label="Paginación de ' . $entidadEsc . '">';
    $html .= '<ul class="pagination pagination-sm mb-0">';

    $html .= '<li class="page-item' . $prevDisabled . '">';
    if ($paginaActual > 1) {
        $html .= '<a class="page-link" href="' . $buildUrl($paginaActual - 1) . '" aria-label="Anterior"><i class="bi bi-chevron-left"></i></a>';
    } else {
        $html .= '<span class="page-link" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>';
    }
    $html .= '</li>';

    for ($pg = 1; $pg <= $totalPaginas; $pg++) {
        if ($pg === 1 || $pg === $totalPaginas || ($pg >= $paginaActual - 2 && $pg <= $paginaActual + 2)) {
            $activeClass = ($pg === $paginaActual) ? ' active' : '';
            $html .= '<li class="page-item' . $activeClass . '"><a class="page-link" href="' . $buildUrl($pg) . '">' . $pg . '</a></li>';
        } elseif ($pg === $paginaActual - 3 || $pg === $paginaActual + 3) {
            $html .= '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
    }

    $html .= '<li class="page-item' . $nextDisabled . '">';
    if ($paginaActual < $totalPaginas) {
        $html .= '<a class="page-link" href="' . $buildUrl($paginaActual + 1) . '" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></a>';
    } else {
        $html .= '<span class="page-link" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>';
    }
    $html .= '</li>';

    $html .= '</ul>';
    $html .= '</nav>';
    $html .= '</div>';

    return $html;
}
