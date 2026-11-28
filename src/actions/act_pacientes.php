<?php
// src/actions/act_pacientes.php
// SICM | Action Handler: Padrón de Pacientes y Vías de Contacto (1FN)
declare(strict_types=1);

switch ($accion) {
    case 'guardar_paciente':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?tab=pacientes');
            exit;
        }

        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $tipoDocumentoId = (int) ($_POST['tipo_documento_id'] ?? 0);
        $cedula = preg_replace('/[^0-9]/', '', inputStr($_POST, 'cedula'));
        $nombreCompleto = trim(inputStr($_POST, 'nombre_completo'));
        $fechaNacimiento = trim(inputStr($_POST, 'fecha_nacimiento'));
        $direccionResidencia = trim(inputStr($_POST, 'direccion_residencia'));

        if ($tipoDocumentoId <= 0) {
            establecerMensajeError('Debe seleccionar un tipo de documento de identidad válido.');
            header('Location: index.php?tab=pacientes');
            exit;
        }

        if (!preg_match('/^[0-9]{5,12}$/', $cedula)) {
            establecerMensajeError('El número de cédula debe contener únicamente entre 5 y 12 dígitos numéricos sin puntos ni letras.');
            header('Location: index.php?tab=pacientes');
            exit;
        }

        if (mb_strlen($nombreCompleto, 'UTF-8') < 3) {
            establecerMensajeError('El nombre y apellido del paciente debe contener al menos 3 caracteres.');
            header('Location: index.php?tab=pacientes');
            exit;
        }

        if (mb_strlen($nombreCompleto, 'UTF-8') > 120 || mb_strlen($direccionResidencia, 'UTF-8') > 255) {
            establecerMensajeError('El nombre completo (máx. 120) o la dirección de residencia (máx. 255) exceden la longitud permitida.');
            header('Location: index.php?tab=pacientes');
            exit;
        }

        $fechaNacValida = null;
        if ($fechaNacimiento !== '') {
            if (!validarFechaIso($fechaNacimiento)) {
                establecerMensajeError('La fecha de nacimiento no tiene un formato válido (AAAA-MM-DD).');
                header('Location: index.php?tab=pacientes');
                exit;
            }
            if ($fechaNacimiento > date('Y-m-d')) {
                establecerMensajeError('La fecha de nacimiento no puede ser una fecha futura.');
                header('Location: index.php?tab=pacientes');
                exit;
            }
            if ($fechaNacimiento < '1900-01-01') {
                establecerMensajeError('La fecha de nacimiento no puede ser anterior al 01/01/1900.');
                header('Location: index.php?tab=pacientes');
                exit;
            }
            $fechaNacValida = $fechaNacimiento;
        }

        // Validar que el tipo de documento exista y esté activo en catálogo
        $stmtCheckDoc = $pdo->prepare("SELECT id FROM tipos_documento WHERE id = :id AND activo = 1");
        $stmtCheckDoc->execute([':id' => $tipoDocumentoId]);
        if (!$stmtCheckDoc->fetch()) {
            establecerMensajeError('El tipo de documento seleccionado no existe en el catálogo.');
            header('Location: index.php?tab=pacientes');
            exit;
        }

        // Validar unicidad de cédula / documento de identidad
        $sqlUniq = "SELECT id FROM pacientes WHERE tipo_documento_id = :tipo AND cedula = :cedula";
        $paramsUniq = [':tipo' => $tipoDocumentoId, ':cedula' => $cedula];
        if ($id !== null) {
            $sqlUniq .= " AND id != :id";
            $paramsUniq[':id'] = $id;
        }
        $stmtUniq = $pdo->prepare($sqlUniq);
        $stmtUniq->execute($paramsUniq);
        if ($stmtUniq->fetch()) {
            establecerMensajeError('Ya existe un paciente registrado con este documento de identidad.');
            header('Location: index.php?tab=pacientes');
            exit;
        }

        // Catálogo de tipos de contacto válidos y mapa id => código
        $stmtTc = $pdo->query("SELECT id, codigo, nombre FROM tipos_contacto");
        $catalogoTc = $stmtTc->fetchAll(PDO::FETCH_ASSOC);
        $setTiposValidos = [];
        $mapTiposCodigo = [];
        foreach ($catalogoTc as $tcRow) {
            $tid = (int) $tcRow['id'];
            $setTiposValidos[] = $tid;
            $mapTiposCodigo[$tid] = strtoupper((string) ($tcRow['codigo'] ?? ''));
        }
        $tipoDefecto = !empty($setTiposValidos) ? $setTiposValidos[0] : 2;

        // Función de validación y normalización estricta de vías de contacto
        $normalizarContacto = function (int $tipoId, string $val) use ($mapTiposCodigo, $id): string {
            $codigo = $mapTiposCodigo[$tipoId] ?? '';
            $esEmail = ($tipoId === 4 || $codigo === 'EMAIL_ALTERNO' || strpos($codigo, 'EMAIL') !== false);
            $redirUrl = 'index.php?tab=pacientes' . ($id !== null ? '&editar_id=' . $id : '');

            if ($esEmail) {
                if (!filter_var($val, FILTER_VALIDATE_EMAIL)) {
                    establecerMensajeError("El correo electrónico '{$val}' tiene un formato inválido.");
                    header("Location: {$redirUrl}");
                    exit;
                }
                return mb_strtolower(trim($val), 'UTF-8');
            }

            // Vía telefónica (TEL_FIJO, TEL_MOVIL, WHATSAPP, CONTACTO_EMERGENCIA)
            $digits = preg_replace('/\D/', '', $val);
            $len = strlen($digits);
            if ($len < 10 || $len > 11) {
                establecerMensajeError("El número telefónico '{$val}' debe contener entre 10 y 11 dígitos numéricos.");
                header("Location: {$redirUrl}");
                exit;
            }

            if ($len === 11 && $digits[0] === '0') {
                return substr($digits, 0, 4) . '-' . substr($digits, 4);
            }

            return $digits;
        };

        // Procesar arreglo dinámico de contactos (1FN)
        $contactosTipo = (array) ($_POST['contactos_tipo'] ?? []);
        $contactosValor = (array) ($_POST['contactos_valor'] ?? []);
        $contactosDetalle = (array) ($_POST['contactos_detalle'] ?? []);
        $principalIdx = isset($_POST['contacto_principal_radio']) ? (int) $_POST['contacto_principal_radio'] : 0;

        $contactosAInsertar = [];
        $huboPrincipal = false;
        $totalFilas = max(count($contactosTipo), count($contactosValor), count($contactosDetalle));

        for ($i = 0; $i < $totalFilas; $i++) {
            $rawVal = isset($contactosValor[$i]) ? trim((string) $contactosValor[$i]) : '';
            if ($rawVal === '') {
                continue; // Omitir filas vacías
            }

            $rawTipo = isset($contactosTipo[$i]) ? (int) $contactosTipo[$i] : $tipoDefecto;
            if (!in_array($rawTipo, $setTiposValidos, true)) {
                $rawTipo = $tipoDefecto;
            }

            $valorNormalizado = $normalizarContacto($rawTipo, $rawVal);

            $rawDet = isset($contactosDetalle[$i]) ? trim((string) $contactosDetalle[$i]) : '';
            $esPrincipal = ($i === $principalIdx) ? 1 : 0;
            if ($esPrincipal === 1) {
                $huboPrincipal = true;
            }

            $contactosAInsertar[] = [
                'tipo_id' => $rawTipo,
                'valor' => mb_substr($valorNormalizado, 0, 120, 'UTF-8'),
                'detalle' => $rawDet !== '' ? mb_substr($rawDet, 0, 100, 'UTF-8') : null,
                'es_principal' => $esPrincipal
            ];
        }

        // Manejo si se recibe arreglo estructurado $_POST['contactos'] (API o payload normalizado)
        if (isset($_POST['contactos']) && is_array($_POST['contactos'])) {
            foreach ($_POST['contactos'] as $idx => $c) {
                if (!is_array($c))
                    continue;
                $rawVal = trim((string) ($c['valor'] ?? ''));
                if ($rawVal === '') {
                    continue; // Omitir filas vacías sin error
                }
                $rawTipo = isset($c['tipo_id']) ? (int) $c['tipo_id'] : (isset($c['tipo']) ? (int) $c['tipo'] : $tipoDefecto);
                if (!in_array($rawTipo, $setTiposValidos, true)) {
                    $rawTipo = $tipoDefecto;
                }
                $valorNormalizado = $normalizarContacto($rawTipo, $rawVal);
                $rawDet = trim((string) ($c['detalle'] ?? ($c['nombre_contacto_emergencia'] ?? '')));
                $esPrincipal = !empty($c['es_principal']) ? 1 : 0;
                if ($esPrincipal === 1) {
                    $huboPrincipal = true;
                }
                $contactosAInsertar[] = [
                    'tipo_id' => $rawTipo,
                    'valor' => mb_substr($valorNormalizado, 0, 120, 'UTF-8'),
                    'detalle' => $rawDet !== '' ? mb_substr($rawDet, 0, 100, 'UTF-8') : null,
                    'es_principal' => $esPrincipal
                ];
            }
        }

        // Compatibilidad hacia atrás si se envían los campos individuales tradicionales
        $telPrincipalInput = trim(inputStr($_POST, 'telefono_principal'));
        $emergTelInput = trim(inputStr($_POST, 'contacto_emergencia_telefono'));
        if (empty($contactosAInsertar) && ($telPrincipalInput !== '' || $emergTelInput !== '')) {
            if ($telPrincipalInput !== '') {
                $tId = (int) ($_POST['tipo_contacto_principal_id'] ?? $tipoDefecto);
                if (!in_array($tId, $setTiposValidos, true)) {
                    establecerMensajeError('El tipo de contacto principal seleccionado no es válido.');
                    header('Location: index.php?tab=pacientes');
                    exit;
                }
                $valNorm = $normalizarContacto($tId, $telPrincipalInput);
                if (mb_strlen($valNorm, 'UTF-8') > 120) {
                    establecerMensajeError('El valor del contacto principal excede los 120 caracteres permitidos.');
                    header('Location: index.php?tab=pacientes');
                    exit;
                }
                $contactosAInsertar[] = [
                    'tipo_id' => $tId,
                    'valor' => $valNorm,
                    'detalle' => 'Paciente Directo',
                    'es_principal' => 1
                ];
                $huboPrincipal = true;
            }
            if ($emergTelInput !== '') {
                $tId = (int) ($_POST['tipo_contacto_emergencia_id'] ?? $tipoDefecto);
                if (!in_array($tId, $setTiposValidos, true)) {
                    establecerMensajeError('El tipo de contacto de emergencia seleccionado no es válido.');
                    header('Location: index.php?tab=pacientes');
                    exit;
                }
                $valNorm = $normalizarContacto($tId, $emergTelInput);
                $emergNombre = trim(inputStr($_POST, 'contacto_emergencia_nombre')) ?: 'Contacto de Emergencia';
                if (mb_strlen($valNorm, 'UTF-8') > 120 || mb_strlen($emergNombre, 'UTF-8') > 100) {
                    establecerMensajeError('El contacto de emergencia excede la longitud máxima permitida (valor <= 120, nombre <= 100).');
                    header('Location: index.php?tab=pacientes');
                    exit;
                }
                $contactosAInsertar[] = [
                    'tipo_id' => $tId,
                    'valor' => $valNorm,
                    'detalle' => $emergNombre,
                    'es_principal' => empty($contactosAInsertar) ? 1 : 0
                ];
            }
        }

        if (count($contactosAInsertar) > 20) {
            establecerMensajeError('No se pueden registrar más de 20 vías de contacto por paciente.');
            header('Location: index.php?tab=pacientes' . ($id !== null ? '&editar_id=' . $id : ''));
            exit;
        }

        // Asegurar que al menos una vía quede marcada como principal
        if (!$huboPrincipal && !empty($contactosAInsertar)) {
            $contactosAInsertar[0]['es_principal'] = 1;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
        }

        if ($id === null) {
            // CREATE
            $sql = "INSERT INTO pacientes (tipo_documento_id, cedula, nombre_completo, fecha_nacimiento, direccion_residencia)
                    VALUES (:tipo_doc, :cedula, :nombre, :fecha_nac, :direccion)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':tipo_doc' => $tipoDocumentoId,
                ':cedula' => $cedula,
                ':nombre' => $nombreCompleto,
                ':fecha_nac' => $fechaNacValida,
                ':direccion' => $direccionResidencia !== '' ? $direccionResidencia : null
            ]);
            $pacienteId = (int) $pdo->lastInsertId();

            // Sincronizar Contactos 1FN
            if (!empty($contactosAInsertar)) {
                $stmtCont = $pdo->prepare("INSERT INTO paciente_contactos (paciente_id, tipo_contacto_id, valor, es_principal, nombre_contacto_emergencia)
                                           VALUES (:pid, :tid, :valor, :es_p, :detalle)");
                foreach ($contactosAInsertar as $c) {
                    $stmtCont->execute([
                        ':pid' => $pacienteId,
                        ':tid' => $c['tipo_id'],
                        ':valor' => $c['valor'],
                        ':es_p' => $c['es_principal'],
                        ':detalle' => $c['detalle']
                    ]);
                }
            }

            registrarAuditoria($pdo, $usuarioSesionId, 'CREAR_PACIENTE', 'pacientes', $pacienteId, [
                'evento' => 'Registro de paciente en padrón municipal',
                'cedula' => $cedula,
                'nombre_completo' => $nombreCompleto,
                'tipo_documento_id' => $tipoDocumentoId,
                'total_contactos' => count($contactosAInsertar),
                'contactos' => array_map(function ($c) {
                    return "{$c['valor']} [" . ($c['es_principal'] ? 'Principal' : 'Secundario') . ($c['detalle'] ? " - {$c['detalle']}" : '') . "]";
                }, $contactosAInsertar)
            ]);

            $pdo->commit();
            establecerMensajeExito("Paciente '{$nombreCompleto}' registrado exitosamente en el padrón municipal.");
            header('Location: index.php?tab=pacientes');
            exit;

        } else {
            // UPDATE
            $stmtPrev = $pdo->prepare("SELECT * FROM pacientes WHERE id = :id");
            $stmtPrev->execute([':id' => $id]);
            $prev = $stmtPrev->fetch(PDO::FETCH_ASSOC);

            if (!$prev) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                establecerMensajeError('El paciente especificado no existe en el sistema.');
                header('Location: index.php?tab=pacientes');
                exit;
            }

            $sql = "UPDATE pacientes
                    SET tipo_documento_id = :tipo_doc,
                        cedula = :cedula,
                        nombre_completo = :nombre,
                        fecha_nacimiento = :fecha_nac,
                        direccion_residencia = :direccion
                    WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':tipo_doc' => $tipoDocumentoId,
                ':cedula' => $cedula,
                ':nombre' => $nombreCompleto,
                ':fecha_nac' => $fechaNacValida,
                ':direccion' => $direccionResidencia !== '' ? $direccionResidencia : null,
                ':id' => $id
            ]);

            // Eliminar contactos previos del paciente e insertar la nueva colección (1FN Real con permiso DELETE)
            $stmtDel = $pdo->prepare("DELETE FROM paciente_contactos WHERE paciente_id = :pid");
            $stmtDel->execute([':pid' => $id]);

            if (!empty($contactosAInsertar)) {
                $stmtCont = $pdo->prepare("INSERT INTO paciente_contactos (paciente_id, tipo_contacto_id, valor, es_principal, nombre_contacto_emergencia)
                                           VALUES (:pid, :tid, :valor, :es_p, :detalle)");
                foreach ($contactosAInsertar as $c) {
                    $stmtCont->execute([
                        ':pid' => $id,
                        ':tid' => $c['tipo_id'],
                        ':valor' => $c['valor'],
                        ':es_p' => $c['es_principal'],
                        ':detalle' => $c['detalle']
                    ]);
                }
            }

            registrarAuditoria($pdo, $usuarioSesionId, 'EDITAR_PACIENTE', 'pacientes', $id, [
                'evento' => 'Actualización de expediente clínico del paciente',
                'cedula' => $cedula,
                'nombre_completo' => $nombreCompleto,
                'tipo_documento_id' => $tipoDocumentoId,
                'total_contactos' => count($contactosAInsertar),
                'contactos' => array_map(function ($c) {
                    return "{$c['valor']} [" . ($c['es_principal'] ? 'Principal' : 'Secundario') . ($c['detalle'] ? " - {$c['detalle']}" : '') . "]";
                }, $contactosAInsertar)
            ]);

            $pdo->commit();
            establecerMensajeExito("Expediente del paciente '{$nombreCompleto}' actualizado exitosamente.");
            header('Location: index.php?tab=pacientes');
            exit;
        }

    default:
        header('Location: index.php?tab=pacientes');
        exit;
}
