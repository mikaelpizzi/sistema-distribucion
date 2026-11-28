<?php
// src/index.php
// SICM | Sistema Integrado de Control de Medicamentos - Front Controller
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/modules.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/auditoria.php';
require_once __DIR__ . '/helpers/configuracion.php';
require_once __DIR__ . '/helpers/paginacion.php';

$pdo = getDB();
$usuario = requerirAutenticacion($pdo);
$usuarioSesionId = (int) $usuario['id'];
establecerContextoAuditoriaSQL($pdo, $usuarioSesionId);
$esAdmin = ((int) $usuario['rol_id'] === 1);
$centroUsuarioId = $usuario['centro_salud_id'];
$puedeVerTodaLaRed = puedeSupervisarTodaLaRed();
$configInst = obtenerConfiguracionInstitucional($pdo);

$mensajeExito = $_SESSION['mensaje_exito'] ?? null;
$mensajeError = $_SESSION['mensaje_error'] ?? null;
unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

// Mapeo de Pestañas a Permisos Atómicos de la Matriz RBAC
$permisosPorTab = [
    'centros'       => 'CENTROS_VER',
    'medicamentos'  => 'MED_VER',
    'pacientes'     => 'PACIENTES_VER',
    'recipes'       => 'RECIPES_VER',
    'despachos'     => 'DESP_VER',
    'inventario'    => 'INV_VER',
    'auditoria'     => 'AUDIT_VER',
    'usuarios'      => 'USR_VER',
    'maestras'      => 'MAESTRAS_GESTIONAR',
    'configuracion' => 'CONFIG_SISTEMA',
    'perfil'        => null
];

$tabsValidas = array_keys(array_filter(obtenerModulosDisponibles()));
$primeraTabAutorizada = null;
foreach ($permisosPorTab as $tKey => $pReq) {
    if ($pReq !== null && esModuloActivo($tKey) && tienePermiso($pReq)) {
        $primeraTabAutorizada = $tKey;
        break;
    }
}

if ($primeraTabAutorizada === null) {
    if (esModuloActivo('perfil')) {
        $primeraTabAutorizada = 'perfil';
    } else {
        die('No posee permisos activos para acceder a ningún módulo del sistema o todos los módulos autorizados se encuentran inactivos.');
    }
}

// Aterrizaje dinámico: evitar redirección HTTP 302 extra cuando no se especifica tab
if (!isset($_GET['tab'])) {
    if (esModuloActivo('centros') && tienePermiso('CENTROS_VER')) {
        $tabActiva = 'centros';
    } else {
        $tabActiva = $primeraTabAutorizada;
    }
} else {
    $tabSolicitada = inputStr($_GET, 'tab');
    $esValidaYActiva = in_array($tabSolicitada, $tabsValidas, true) && esModuloActivo($tabSolicitada);
    $tienePermisoTab = !array_key_exists($tabSolicitada, $permisosPorTab)
        || $permisosPorTab[$tabSolicitada] === null
        || tienePermiso($permisosPorTab[$tabSolicitada]);

    if (!$esValidaYActiva || !$tienePermisoTab) {
        header("Location: index.php?tab={$primeraTabAutorizada}");
        exit;
    }
    $tabActiva = $tabSolicitada;
}

// Carga modular y ejecución de la vista activa con búfer para breadcrumbs reactivos
ob_start();
$tabFile = __DIR__ . "/views/tabs/tab_{$tabActiva}.php";
if (file_exists($tabFile) && esModuloActivo($tabActiva)) {
    require $tabFile;
} else {
    require __DIR__ . '/views/tabs/tab_404.php';
}
$tabContenido = ob_get_clean();

require __DIR__ . '/views/layout/header.php';
echo $tabContenido;
require __DIR__ . '/views/layout/footer.php';

// Release database connection and free SQL thread resources
unset($pdo);
cerrarConexionDB();

