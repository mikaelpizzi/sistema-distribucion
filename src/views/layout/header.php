<?php
// src/views/layout/header.php
// SICM | Encabezado Institucional y Apertura del Layout
declare(strict_types=1);

$faviconRuta = (!empty($configInst['logotipo_ruta']) && file_exists(__DIR__ . '/../../' . $configInst['logotipo_ruta']))
    ? $configInst['logotipo_ruta']
    : 'public/img/favicon.svg';
$faviconMime = str_ends_with(strtolower($faviconRuta), '.svg') ? 'image/svg+xml' : 'image/png';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($configInst['siglas_sistema']) ?> - <?= htmlspecialchars($configInst['nombre_sistema']) ?></title>
    <link rel="icon" type="<?= $faviconMime ?>" href="<?= htmlspecialchars($faviconRuta) ?>">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('sicm_theme');
                var theme = (saved === 'dark' || saved === 'light')
                    ? saved
                    : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-bs-theme', theme);
            } catch (e) {
                document.documentElement.setAttribute('data-bs-theme', 'light');
            }
        })();
    </script>
    <link href="public/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="public/vendor/bootstrap-icons/font/bootstrap-icons.min.css">
    <link href="public/css/app.css?v=<?= filemtime(__DIR__ . '/../../public/css/app.css') ?>" rel="stylesheet">
</head>

<body>

    <div class="sicm-layout" id="sicm-layout">
        <!-- BARRA LATERAL INSTITUCIONAL (SIDEBAR) -->
        <?php require __DIR__ . '/sidebar.php'; ?>

        <!-- ÁREA DE CONTENIDO PRINCIPAL -->
        <div class="sicm-main">
            <!-- BARRA SUPERIOR MINIMALISTA -->
            <?php require __DIR__ . '/topbar.php'; ?>

            <!-- CONTENEDOR FLUIDO DE TRABAJO -->
            <main class="container-fluid py-3 px-3 px-md-4">
                <!-- Alertas de Flash Session -->
                <?php if (!empty($mensajeExito)): ?>
                    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 py-2.5 px-3 mb-3 border shadow-sm"
                        role="alert">
                        <i class="bi bi-check-circle-fill text-success fs-5 flex-shrink-0"></i>
                        <div class="small fw-medium">
                            <?= htmlspecialchars((string) $mensajeExito, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($mensajeError)): ?>
                    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 py-2.5 px-3 mb-3 border shadow-sm"
                        role="alert">
                        <i class="bi bi-exclamation-octagon-fill text-danger fs-5 flex-shrink-0"></i>
                        <div class="small fw-medium">
                            <?= htmlspecialchars((string) $mensajeError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                    </div>
                <?php endif; ?>
