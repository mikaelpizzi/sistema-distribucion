<?php
declare(strict_types=1);

/**
 * Action Handler: Auditoría del Sistema y Exportación de Registros
 * Sistema Integrado de Control de Medicamentos (SICM)
 */

if (!defined('SICM_CONTROLADOR')) {
    http_response_code(403);
    exit('Acceso denegado.');
}

if (!function_exists('sanitizeCsvCell')) {
    /**
     * Neutralizes spreadsheet formula injection prefixes in exported CSV cells.
     */
    function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }
        $trimmed = ltrim($str);
        $firstChar = $str[0];
        $firstTrimmedChar = $trimmed !== '' ? $trimmed[0] : '';
        $formulaStarters = ['=', '+', '-', '@', "\t", "\r"];
        if (in_array($firstChar, $formulaStarters, true) || in_array($firstTrimmedChar, $formulaStarters, true)) {
            return "'" . $str;
        }
        return $str;
    }
}

switch ($accion) {
    case 'exportar_acta_pericial':
        set_time_limit(0);
        if (!tienePermiso('AUDIT_EXPORTAR')) {
            establecerMensajeError('Acceso denegado: Se requieren permisos para exportar trazabilidad de auditoría.');
            header('Location: index.php?tab=auditoria');
            exit;
        }

        $subtab = $_GET['subtab'] ?? 'eventos';
        if (!in_array($subtab, ['eventos', 'deltas', 'alertas'], true)) {
            $subtab = 'eventos';
        }

        // Registrar trazabilidad en auditoría
        registrarAuditoria($pdo, $usuarioSesionId, 'EXPORTAR_AUDITORIA_CSV', 'logs_auditoria', null, [
            'evento' => 'Exportación pericial de auditoría en formato CSV (Streaming O(1))',
            'subtab' => $subtab,
            'filtros' => $_GET,
            'ip_remota' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'CLI / Local'
        ]);

        // Limpieza exhaustiva de búfer de salida
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $fechaArchivo = date('Ymd_His');
        $filename = match ($subtab) {
            'alertas' => "auditoria_alertas_{$fechaArchivo}.csv",
            'deltas' => "auditoria_cambios_bd_{$fechaArchivo}.csv",
            default => "auditoria_aplicacion_{$fechaArchivo}.csv",
        };

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        // Inserción de BOM UTF-8 para compatibilidad universal con Excel y herramientas periciales
        fwrite($output, "\xEF\xBB\xBF");

        // Parámetros compartidos de filtrado
        $filtroTabla = inputStr($_GET, 'tabla_filtro', inputStr($_GET, 'tabla', 'todas'));
        $filtroUsuario = trim(inputStr($_GET, 'usuario_filtro'));
        if ($filtroUsuario === '') {
            $filtroUsuario = trim(inputStr($_GET, 'q_operador', 'todos'));
        }
        if ($filtroUsuario === '') {
            $filtroUsuario = 'todos';
        }
        $filtroRegistroId = trim(inputStr($_GET, 'registro_id'));
        $filtroFechaDesde = trim(inputStr($_GET, 'fecha_desde'));
        $filtroFechaHasta = trim(inputStr($_GET, 'fecha_hasta'));
        $filtroFechaDesde = validarFechaIso($filtroFechaDesde) ? $filtroFechaDesde : '';
        $filtroFechaHasta = validarFechaIso($filtroFechaHasta) ? $filtroFechaHasta : '';
        $filtroPeriodo = trim(inputStr($_GET, 'periodo'));
        if ($filtroPeriodo === 'hoy') {
            $filtroFechaDesde = date('Y-m-d');
            $filtroFechaHasta = date('Y-m-d');
        } elseif ($filtroPeriodo === '7dias') {
            $filtroFechaDesde = date('Y-m-d', strtotime('-6 days'));
            $filtroFechaHasta = date('Y-m-d');
        } elseif ($filtroPeriodo === 'mes') {
            $filtroFechaDesde = date('Y-m-01');
            $filtroFechaHasta = date('Y-m-t');
        }
        $busquedaLog = trim(inputStr($_GET, 'q_log'));
        $filtroCampo = trim(inputStr($_GET, 'campo_filtro', 'todos'));
        if ($filtroCampo === '') {
            $filtroCampo = 'todos';
        }
        $filtroTipo = inputStr($_GET, 'tipo_evento');
        if ($subtab === 'alertas') {
            $filtroTipo = 'alertas';
        } elseif ($filtroTipo === '') {
            if (!empty($_GET['solo_alertas'])) {
                $filtroTipo = 'alertas';
            } elseif (!empty($_GET['solo_consola'])) {
                $filtroTipo = 'cli';
            } else {
                $filtroTipo = 'todos';
            }
        }

        if ($subtab === 'eventos' || $subtab === 'alertas') {
            $filtroAccion = inputStr($_GET, 'accion_filtro', 'todas');
            $condLogs = [];
            $paramsLogs = [];

            if ($filtroAccion !== 'todas' && $filtroAccion !== '') {
                $condLogs[] = 'l.accion = :acc';
                $paramsLogs[':acc'] = $filtroAccion;
            }
            if ($filtroTabla !== 'todas' && $filtroTabla !== '') {
                $condLogs[] = 'l.tabla_afectada = :tbl';
                $paramsLogs[':tbl'] = $filtroTabla;
            }
            if ($filtroUsuario !== 'todos' && $filtroUsuario !== '') {
                if ($filtroUsuario === 'anonimo') {
                    $condLogs[] = 'l.usuario_id IS NULL';
                } elseif ($filtroUsuario === 'consola') {
                    $condLogs[] = "l.ip_origen = 'CONSOLA_DIRECTA'";
                } elseif (is_numeric($filtroUsuario)) {
                    $condLogs[] = 'l.usuario_id = :uid_filtro';
                    $paramsLogs[':uid_filtro'] = (int) $filtroUsuario;
                } else {
                    $opTexto = mb_strtolower(trim((string) preg_replace('/[\s_-]+/', ' ', $filtroUsuario)), 'UTF-8');
                    if (in_array($opTexto, ['anonimo', 'anónimo', 'no autenticado', 'sin usuario', 'sin sesion', 'sin sesión'], true)) {
                        $condLogs[] = 'l.usuario_id IS NULL';
                    } elseif ($opTexto === 'consola') {
                        $condLogs[] = "l.ip_origen = 'CONSOLA_DIRECTA'";
                    } else {
                        $likeOp = '%' . escapeLike($filtroUsuario) . '%';
                        $condLogs[] = '(l.operador LIKE :q_op1 OR l.email_operador LIKE :q_op2)';
                        $paramsLogs[':q_op1'] = $likeOp;
                        $paramsLogs[':q_op2'] = $likeOp;
                    }
                }
            }
            if ($filtroRegistroId !== '' && is_numeric($filtroRegistroId)) {
                $condLogs[] = 'l.registro_id = :reg_id';
                $paramsLogs[':reg_id'] = (int) $filtroRegistroId;
            }
            if ($filtroFechaDesde !== '') {
                $condLogs[] = 'l.fecha_hora >= :f_desde';
                $paramsLogs[':f_desde'] = $filtroFechaDesde . ' 00:00:00';
            }
            if ($filtroFechaHasta !== '') {
                $condLogs[] = 'l.fecha_hora <= :f_hasta';
                $paramsLogs[':f_hasta'] = $filtroFechaHasta . ' 23:59:59';
            }
            if ($filtroTipo === 'alertas') {
                $condLogs[] = "(l.accion IN ('INTENTO_LOGIN_FALLIDO', 'INTENTO_DOBLE_RETIRO', 'VIOLACION_REGLA_TRIGGER', 'ERROR_GENERAL_BD', 'ACCESO_DENEGADO', 'MODIFICACION_DIRECTA_BD') OR l.ip_origen = 'CONSOLA_DIRECTA' OR l.accion LIKE '%FALLID%' OR l.accion LIKE '%TRIGGER%' OR l.accion LIKE '%VIOLACION%')";
            } elseif ($filtroTipo === 'cli') {
                $condLogs[] = "l.ip_origen = 'CONSOLA_DIRECTA'";
            } elseif ($filtroTipo === 'info') {
                $condLogs[] = "(l.accion NOT IN ('INTENTO_LOGIN_FALLIDO', 'INTENTO_DOBLE_RETIRO', 'VIOLACION_REGLA_TRIGGER', 'ERROR_GENERAL_BD', 'ACCESO_DENEGADO') AND l.ip_origen != 'CONSOLA_DIRECTA' AND l.accion NOT LIKE '%FALLID%' AND l.accion NOT LIKE '%TRIGGER%' AND l.accion NOT LIKE '%VIOLACION%')";
            } elseif ($filtroTipo === 'anonimo') {
                $condLogs[] = 'l.usuario_id IS NULL';
            }
            if ($busquedaLog !== '') {
                $likeLog = '%' . escapeLike($busquedaLog) . '%';
                $condOr = [
                    'l.accion LIKE :ql1',
                    'l.tabla_afectada LIKE :ql2',
                    'l.ip_origen LIKE :ql3',
                    'l.operador LIKE :ql4',
                    'l.email_operador LIKE :ql5',
                    'l.detalles_json LIKE :ql6'
                ];
                $paramsLogs[':ql1'] = $likeLog;
                $paramsLogs[':ql2'] = $likeLog;
                $paramsLogs[':ql3'] = $likeLog;
                $paramsLogs[':ql4'] = $likeLog;
                $paramsLogs[':ql5'] = $likeLog;
                $paramsLogs[':ql6'] = $likeLog;

                if (is_numeric($busquedaLog)) {
                    $condOr[] = 'l.registro_id = :ql_num';
                    $paramsLogs[':ql_num'] = (int) $busquedaLog;
                } else {
                    $condOr[] = 'CAST(l.registro_id AS CHAR) = :ql_str';
                    $paramsLogs[':ql_str'] = $busquedaLog;
                }
                $condLogs[] = '(' . implode(' OR ', $condOr) . ')';
            }

            $whereLogs = !empty($condLogs) ? 'WHERE ' . implode(' AND ', $condLogs) : '';

            fputcsv($output, [
                'ID',
                'Fecha y Hora',
                'ID Usuario',
                'Operador',
                'Rol Operador',
                'Email Operador',
                'Acción',
                'Tabla Afectada',
                'ID Registro',
                'IP Origen',
                'User Agent',
                'Detalles JSON'
            ]);

            $stmtExport = $pdo->prepare("
                SELECT l.log_id, l.fecha_hora, l.usuario_id, l.operador, l.rol_operador, l.email_operador,
                       l.accion, l.tabla_afectada, l.registro_id, l.ip_origen, l.user_agent, l.detalles_json
                FROM vw_logs_auditoria l
                {$whereLogs}
                ORDER BY l.log_id DESC
            ");
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            try {
                $stmtExport->execute($paramsLogs);

                while ($row = $stmtExport->fetch(PDO::FETCH_ASSOC)) {
                    fputcsv($output, [
                        $row['log_id'],
                        sanitizeCsvCell($row['fecha_hora']),
                        sanitizeCsvCell($row['usuario_id'] ?? 'N/A'),
                        sanitizeCsvCell($row['operador'] ?? 'Anónimo / Sistema'),
                        sanitizeCsvCell($row['rol_operador'] ?? 'N/A'),
                        sanitizeCsvCell($row['email_operador'] ?? 'N/A'),
                        sanitizeCsvCell($row['accion']),
                        sanitizeCsvCell($row['tabla_afectada'] ?? ''),
                        sanitizeCsvCell($row['registro_id'] ?? ''),
                        sanitizeCsvCell($row['ip_origen']),
                        sanitizeCsvCell($row['user_agent'] ?? ''),
                        sanitizeCsvCell($row['detalles_json'] ?? '')
                    ]);
                }
            } finally {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }

        } else {
            $condDeltas = [];
            $paramsDeltas = [];

            if ($filtroTabla !== 'todas' && $filtroTabla !== '') {
                $condDeltas[] = 'lcc.tabla_nombre = :tbl';
                $paramsDeltas[':tbl'] = $filtroTabla;
            }
            if ($filtroCampo !== 'todos' && $filtroCampo !== '') {
                $condDeltas[] = 'lcc.campo_modificado = :campo_modificado';
                $paramsDeltas[':campo_modificado'] = $filtroCampo;
            }
            if ($filtroRegistroId !== '' && is_numeric($filtroRegistroId)) {
                $condDeltas[] = 'lcc.registro_id = :reg_id';
                $paramsDeltas[':reg_id'] = (int) $filtroRegistroId;
            }
            if ($filtroUsuario !== 'todos' && $filtroUsuario !== '') {
                if ($filtroUsuario === 'anonimo') {
                    $condDeltas[] = 'lcc.usuario_app_id IS NULL';
                } elseif ($filtroUsuario === 'consola') {
                    $condDeltas[] = "lcc.ip_origen = 'CONSOLA_DIRECTA'";
                } elseif (is_numeric($filtroUsuario)) {
                    $condDeltas[] = 'lcc.usuario_app_id = :uid_filtro';
                    $paramsDeltas[':uid_filtro'] = (int) $filtroUsuario;
                } else {
                    $opTexto = mb_strtolower(trim((string) preg_replace('/[\s_-]+/', ' ', $filtroUsuario)), 'UTF-8');
                    if (in_array($opTexto, ['anonimo', 'anónimo', 'no autenticado', 'sin usuario', 'sin sesion', 'sin sesión'], true)) {
                        $condDeltas[] = 'lcc.usuario_app_id IS NULL';
                    } elseif ($opTexto === 'consola') {
                        $condDeltas[] = "lcc.ip_origen = 'CONSOLA_DIRECTA'";
                    } else {
                        $likeOpDelta = '%' . escapeLike($filtroUsuario) . '%';
                        $condDeltas[] = '(u.nombre LIKE :q_op1 OR u.email LIKE :q_op2 OR lcc.db_user LIKE :q_op3)';
                        $paramsDeltas[':q_op1'] = $likeOpDelta;
                        $paramsDeltas[':q_op2'] = $likeOpDelta;
                        $paramsDeltas[':q_op3'] = $likeOpDelta;
                    }
                }
            }
            if ($filtroFechaDesde !== '') {
                $condDeltas[] = 'lcc.created_at >= :f_desde';
                $paramsDeltas[':f_desde'] = $filtroFechaDesde . ' 00:00:00';
            }
            if ($filtroFechaHasta !== '') {
                $condDeltas[] = 'lcc.created_at <= :f_hasta';
                $paramsDeltas[':f_hasta'] = $filtroFechaHasta . ' 23:59:59';
            }
            if ($filtroTipo === 'alertas') {
                $condDeltas[] = "(lcc.ip_origen = 'CONSOLA_DIRECTA' OR lcc.usuario_app_id IS NULL)";
            } elseif ($filtroTipo === 'cli') {
                $condDeltas[] = "lcc.ip_origen = 'CONSOLA_DIRECTA'";
            } elseif ($filtroTipo === 'info') {
                $condDeltas[] = "(lcc.ip_origen != 'CONSOLA_DIRECTA' AND lcc.usuario_app_id IS NOT NULL)";
            } elseif ($filtroTipo === 'anonimo') {
                $condDeltas[] = 'lcc.usuario_app_id IS NULL';
            }
            if ($busquedaLog !== '') {
                $likeDelta = '%' . escapeLike($busquedaLog) . '%';
                $condOrDelta = [
                    'lcc.tabla_nombre LIKE :qd1',
                    'lcc.campo_modificado LIKE :qd2',
                    'lcc.valor_anterior LIKE :qd3',
                    'lcc.valor_nuevo LIKE :qd4',
                    'lcc.db_user LIKE :qd5',
                    'lcc.ip_origen LIKE :qd6',
                    'u.nombre LIKE :qd7',
                    'u.email LIKE :qd8'
                ];
                $paramsDeltas[':qd1'] = $likeDelta;
                $paramsDeltas[':qd2'] = $likeDelta;
                $paramsDeltas[':qd3'] = $likeDelta;
                $paramsDeltas[':qd4'] = $likeDelta;
                $paramsDeltas[':qd5'] = $likeDelta;
                $paramsDeltas[':qd6'] = $likeDelta;
                $paramsDeltas[':qd7'] = $likeDelta;
                $paramsDeltas[':qd8'] = $likeDelta;

                if (is_numeric($busquedaLog)) {
                    $condOrDelta[] = 'lcc.registro_id = :qd_num';
                    $paramsDeltas[':qd_num'] = (int) $busquedaLog;
                } else {
                    $condOrDelta[] = 'CAST(lcc.registro_id AS CHAR) = :qd_str';
                    $paramsDeltas[':qd_str'] = $busquedaLog;
                }
                $condDeltas[] = '(' . implode(' OR ', $condOrDelta) . ')';
            }

            $whereDeltas = !empty($condDeltas) ? 'WHERE ' . implode(' AND ', $condDeltas) : '';

            fputcsv($output, [
                'ID',
                'Fecha y Hora',
                'Tabla',
                'ID Registro',
                'Campo Modificado',
                'Valor Anterior',
                'Valor Nuevo',
                'ID Usuario App',
                'Operador App',
                'Email Operador',
                'Rol Operador',
                'Usuario BD',
                'Connection ID',
                'IP Origen'
            ]);

            $stmtExport = $pdo->prepare("
                SELECT lcc.id, lcc.tabla_nombre, lcc.registro_id, lcc.campo_modificado,
                       lcc.valor_anterior, lcc.valor_nuevo, lcc.usuario_app_id,
                       lcc.db_user, lcc.connection_id, lcc.ip_origen, lcc.created_at,
                       u.nombre AS operador_app, u.email AS email_app, r.nombre AS rol_app
                FROM logs_cambios_campos lcc
                LEFT JOIN usuarios u ON u.id = lcc.usuario_app_id
                LEFT JOIN roles r ON r.id = u.rol_id
                {$whereDeltas}
                ORDER BY lcc.id DESC
            ");
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            try {
                $stmtExport->execute($paramsDeltas);

                while ($row = $stmtExport->fetch(PDO::FETCH_ASSOC)) {
                    fputcsv($output, [
                        $row['id'],
                        sanitizeCsvCell($row['created_at']),
                        sanitizeCsvCell($row['tabla_nombre']),
                        sanitizeCsvCell($row['registro_id']),
                        sanitizeCsvCell($row['campo_modificado']),
                        sanitizeCsvCell($row['valor_anterior'] ?? ''),
                        sanitizeCsvCell($row['valor_nuevo'] ?? ''),
                        sanitizeCsvCell($row['usuario_app_id'] ?? 'N/A'),
                        sanitizeCsvCell($row['operador_app'] ?? 'Anónimo / Triggers / Sistema'),
                        sanitizeCsvCell($row['email_app'] ?? 'N/A'),
                        sanitizeCsvCell($row['rol_app'] ?? 'N/A'),
                        sanitizeCsvCell($row['db_user'] ?? ''),
                        sanitizeCsvCell($row['connection_id'] ?? ''),
                        sanitizeCsvCell($row['ip_origen'])
                    ]);
                }
            } finally {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }
        }

        fclose($output);
        exit;

    default:
        header('Location: index.php?tab=auditoria');
        exit;
}
