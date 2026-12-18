<?php
// src/procesar.php - Action Router Modular (<100 líneas)
declare(strict_types=1);
define('SICM_CONTROLADOR', true);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/helpers/auditoria.php';
require_once __DIR__ . '/helpers/configuracion.php';

$pdo = getDB();
$accion = trim(inputStr($_REQUEST, 'accion'));
$usuario = requerirAutenticacion($pdo);
$usuarioSesionId = $usuario['id'];
$esAdmin = ((int) $usuario['rol_id'] === 1);

establecerContextoAuditoriaSQL($pdo, $usuarioSesionId, $_SESSION['sesion_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null), $_SESSION['sesion_user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null));

$archivoSubidoRuta = null;
$rutas = [
    'guardar_centro' => 'act_centros.php', 'cambiar_estado_centro' => 'act_centros.php',
    'crear_medicamento' => 'act_medicamentos.php', 'editar_medicamento' => 'act_medicamentos.php', 'guardar_medicamento' => 'act_medicamentos.php', 'cambiar_estado_medicamento' => 'act_medicamentos.php',
    'crear_tipo_centro' => 'act_maestras.php', 'editar_tipo_centro' => 'act_maestras.php', 'toggle_tipo_centro' => 'act_maestras.php',
    'crear_medico' => 'act_maestras.php', 'editar_medico' => 'act_maestras.php', 'toggle_medico' => 'act_maestras.php',
    'crear_recurso' => 'act_maestras.php', 'editar_recurso' => 'act_maestras.php', 'toggle_recurso' => 'act_maestras.php',
    'crear_tipo_documento' => 'act_maestras.php', 'editar_tipo_documento' => 'act_maestras.php', 'toggle_tipo_documento' => 'act_maestras.php',
    'crear_atributo_farmacologico' => 'act_maestras.php', 'editar_atributo_farmacologico' => 'act_maestras.php', 'toggle_atributo_farmacologico' => 'act_maestras.php',
    'crear_clasificacion_patologia' => 'act_maestras.php', 'editar_clasificacion_patologia' => 'act_maestras.php', 'toggle_clasificacion_patologia' => 'act_maestras.php',
    'crear_forma_farmaceutica' => 'act_maestras.php', 'editar_forma_farmaceutica' => 'act_maestras.php', 'guardar_forma' => 'act_maestras.php',
    'crear_patologia' => 'act_maestras.php', 'editar_patologia' => 'act_maestras.php', 'guardar_patologia' => 'act_maestras.php',
    'cambiar_estado_patologia' => 'act_maestras.php', 'crear_rol' => 'act_maestras.php', 'actualizar_rol_permisos' => 'act_maestras.php', 'eliminar_rol' => 'act_maestras.php',
    'guardar_paciente' => 'act_pacientes.php',
    'guardar_recipe' => 'act_recipes.php', 'desactivar_recipe' => 'act_recipes.php', 'toggle_estado_recipe' => 'act_recipes.php',
    'procesar_despacho_fefo' => 'act_despachos.php', 'procesar_despacho_multiple' => 'act_despachos.php', 'reversar_despacho' => 'act_despachos.php', 'registrar_entrada_lote' => 'act_inventario.php', 'ajustar_merma' => 'act_inventario.php', 'guardar_usuario' => 'act_usuarios.php', 'cambiar_estado_usuario' => 'act_usuarios.php', 'reenviar_invitacion' => 'act_usuarios.php', 'enviar_recuperacion_usuario' => 'act_usuarios.php',
    'exportar_auditoria_csv' => 'act_auditoria.php', 'descargar_respaldo' => 'act_configuracion.php', 'guardar_identidad_institucional' => 'act_configuracion.php',
    'actualizar_telefono' => 'act_perfil.php', 'cambiar_password_propia' => 'act_perfil.php', 'cerrar_sesiones_remotas' => 'act_perfil.php',
    'logout' => 'act_auth.php',
];

$permisos = [
    'guardar_centro' => !empty($_POST['id']) ? 'CENTROS_EDITAR' : 'CENTROS_CREAR', 'cambiar_estado_centro' => 'CENTROS_ESTADO',
    'guardar_usuario' => 'USR_GESTIONAR', 'cambiar_estado_usuario' => 'USR_GESTIONAR', 'reenviar_invitacion' => 'USR_GESTIONAR', 'enviar_recuperacion_usuario' => 'USR_GESTIONAR', 'descargar_respaldo' => 'SISTEMA_RESPALDO',
    'exportar_auditoria_csv' => 'AUDIT_EXPORTAR', 'guardar_identidad_institucional' => 'CONFIG_SISTEMA',
    'crear_medicamento' => 'MED_CREAR', 'editar_medicamento' => 'MED_EDITAR', 'guardar_medicamento' => 'MED_EDITAR', 'cambiar_estado_medicamento' => 'MED_EDITAR',
    'guardar_paciente' => 'PACIENTES_GESTIONAR', 'guardar_recipe' => 'RECIPES_GESTIONAR', 'desactivar_recipe' => 'RECIPES_GESTIONAR',
    'toggle_estado_recipe' => 'RECIPES_GESTIONAR', 'procesar_despacho_fefo' => 'DESP_PROCESAR', 'procesar_despacho_multiple' => 'DESP_PROCESAR', 'reversar_despacho' => 'INV_AJUSTAR', 'registrar_entrada_lote' => 'INV_REGISTRAR_LOTE', 'ajustar_merma' => 'INV_AJUSTAR',
    'crear_medico' => 'MAESTRAS_GESTIONAR', 'editar_medico' => 'MAESTRAS_GESTIONAR', 'toggle_medico' => 'MAESTRAS_GESTIONAR',
    'crear_patologia' => 'MAESTRAS_GESTIONAR', 'editar_patologia' => 'MAESTRAS_GESTIONAR', 'guardar_patologia' => 'MAESTRAS_GESTIONAR', 'cambiar_estado_patologia' => 'MAESTRAS_GESTIONAR',
    'actualizar_telefono' => null, 'cambiar_password_propia' => null, 'cerrar_sesiones_remotas' => null, 'logout' => null,
];

$tabDestino = match (true) {
    str_contains($accion, 'perfil') || str_contains($accion, 'telefono') || str_contains($accion, 'password_propia') || str_contains($accion, 'sesiones_remotas') => 'perfil',
    str_contains($accion, 'medico') || str_contains($accion, 'tipo') || str_contains($accion, 'recurso') || str_contains($accion, 'rol') || str_contains($accion, 'atributo') || str_contains($accion, 'clasificacion') || str_contains($accion, 'documento') || str_contains($accion, 'patologia') || str_contains($accion, 'forma') => 'maestras',
    str_contains($accion, 'usuario') || str_contains($accion, 'invitacion') || str_contains($accion, 'recuperacion') => 'usuarios', str_contains($accion, 'paciente') => 'pacientes',
    str_contains($accion, 'recipe') => 'recipes', str_contains($accion, 'configuracion') || str_contains($accion, 'identidad') => 'configuracion',
    str_contains($accion, 'medicamento') => 'medicamentos&subtab=vademecum',
    str_contains($accion, 'lote') || str_contains($accion, 'merma') || str_contains($accion, 'inventario') => 'inventario',
    str_contains($accion, 'reversar') => 'despachos&subtab=historial',
    str_contains($accion, 'despacho') => 'despachos',
    default => 'centros',
};

$accionesGetPermitidas = ['exportar_auditoria_csv'];
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !in_array($accion, $accionesGetPermitidas, true)) {
    establecerMensajeError('Método HTTP no permitido para esta operación.');
    header("Location: index.php?tab={$tabDestino}");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !validarCsrfToken(inputStr($_POST, 'csrf_token'))) {
    establecerMensajeError('Sesión de formulario expirada o inválida. Intente de nuevo.');
    header("Location: index.php?tab={$tabDestino}");
    exit;
}

if (in_array($accion, ['crear_rol', 'actualizar_rol_permisos', 'eliminar_rol'], true) && !$esAdmin) {
    registrarAuditoria($pdo, $usuarioSesionId, 'ACCESO_DENEGADO', 'seguridad', null, ['accion_solicitada' => $accion, 'motivo' => 'Requiere rol_admin']);
    establecerMensajeError('Acceso denegado: Solo el Administrador del sistema puede gestionar roles y permisos RBAC.');
    header('Location: index.php?tab=maestras');
    exit;
}

$permisoReq = array_key_exists($accion, $permisos) ? $permisos[$accion] : (isset($rutas[$accion]) ? 'MAESTRAS_GESTIONAR' : null);
if ($permisoReq && !tienePermiso($permisoReq)) {
    registrarAuditoria($pdo, $usuarioSesionId, 'ACCESO_DENEGADO', 'seguridad', null, ['accion_solicitada' => $accion, 'permiso_requerido' => $permisoReq]);
    establecerMensajeError("Acceso denegado: Su rol no posee el permiso atómico requerido [{$permisoReq}].");
    header('Location: index.php');
    exit;
}

if (!isset($rutas[$accion]) || !file_exists(__DIR__ . '/actions/' . $rutas[$accion])) {
    header('Location: index.php');
    exit;
}

try {
    require __DIR__ . '/actions/' . $rutas[$accion];
} catch (PDOException $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    if (!empty($archivoSubidoRuta) && file_exists($archivoSubidoRuta)) { @unlink($archivoSubidoRuta); }
    $code = (int) ($e->errorInfo[1] ?? 0);
    $msg = match (true) {
        $code === 1062 && str_contains($e->getMessage(), 'uk_retiro_mensual') => 'El paciente ya retiró su dotación para este tratamiento en el periodo actual.',
        $code === 1062 && str_contains($e->getMessage(), 'email') => 'El correo electrónico ya se encuentra registrado por otro usuario.',
        $code === 1062 => 'Ya existe un registro con los datos ingresados.',
        $code === 1451 => 'No es posible modificar este registro porque tiene datos vinculados.',
        $code === 1452 => 'El registro hace referencia a un elemento que no existe.',
        $code === 1048 => 'Falta un dato obligatorio requerido por la estructura de la base de datos.',
        $code === 1264 => 'El valor numérico ingresado está fuera del rango permitido por la base de datos.',
        $code === 4025 => 'Los datos no cumplen las reglas de validación de la base de datos (' . ($e->errorInfo[2] ?? 'CHECK') . ').',
        $e->getCode() === '45000' || $code === 1644 => !empty($e->errorInfo[2]) ? $e->errorInfo[2] : 'Operación rechazada por reglas de auditoría.',
        default => 'Ocurrió un error al procesar la solicitud en la base de datos.'
    };
    establecerMensajeError($msg);
    $qRetorno = trim(inputStr($_POST, 'q_paciente_retorno'));
    $extra = ($tabDestino === 'despachos' && $qRetorno !== '') ? '&q_paciente=' . urlencode($qRetorno) : '';
    header("Location: index.php?tab={$tabDestino}{$extra}");
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    if (!empty($archivoSubidoRuta) && file_exists($archivoSubidoRuta)) { @unlink($archivoSubidoRuta); }
    error_log('[SICM CONTROLLER ERROR]: ' . $e->getMessage());
    establecerMensajeError('Ocurrió un error inesperado al procesar la solicitud. Intente nuevamente o contacte al administrador.');
    header('Location: index.php?tab=' . $tabDestino);
    exit;
}

// Cleanly release database connection at controller termination
unset($pdo);
cerrarConexionDB();


