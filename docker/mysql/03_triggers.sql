-- ============================================================================
-- SISTEMA INTEGRADO DE CONTROL DE MEDICAMENTOS (SICM) - AMBULATORIOS MUNICIPALES
-- Archivo: docker/mysql/03_triggers.sql
-- Módulo: Triggers Centinela: Seguridad WORM, Integridad Sanitaria y Auditoría Delta
-- ============================================================================

USE control_medicamentos_red;

-- ============================================================================
-- 8. TRIGGERS CENTINELA: SEGURIDAD WORM, INTEGRIDAD SANITARIA Y AUDITORÍA DELTA
-- ============================================================================

DELIMITER $$

-- 8.1 Inmutabilidad WORM en logs_auditoria
DROP TRIGGER IF EXISTS trg_bloquear_update_logs$$
CREATE TRIGGER trg_bloquear_update_logs
BEFORE UPDATE ON logs_auditoria
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Forense Violada: La tabla logs_auditoria es estrictamente inmutable (WORM). No se permiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_logs$$
CREATE TRIGGER trg_bloquear_delete_logs
BEFORE DELETE ON logs_auditoria
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Forense Violada: La tabla logs_auditoria es estrictamente inmutable (WORM). No se permiten eliminaciones físicas.';
END$$

-- 8.2 Inmutabilidad WORM en logs_cambios_campos
DROP TRIGGER IF EXISTS trg_bloquear_update_delta$$
CREATE TRIGGER trg_bloquear_update_delta
BEFORE UPDATE ON logs_cambios_campos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Forense Violada: La tabla logs_cambios_campos es inmutable (WORM). No se permiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_delta$$
CREATE TRIGGER trg_bloquear_delete_delta
BEFORE DELETE ON logs_cambios_campos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Forense Violada: La tabla logs_cambios_campos es inmutable (WORM). No se permiten eliminaciones físicas.';
END$$

-- 8.3 Inmutabilidad WORM en despachos
DROP TRIGGER IF EXISTS trg_bloquear_update_despachos$$
CREATE TRIGGER trg_bloquear_update_despachos
BEFORE UPDATE ON despachos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Los registros de despachos son inmutables (WORM). Queda prohibida toda modificación.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_despachos$$
CREATE TRIGGER trg_bloquear_delete_despachos
BEFORE DELETE ON despachos
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Los registros de despachos son inmutables (WORM). Queda prohibida su eliminación física.';
END$$

-- 8.4 Inmutabilidad WORM en despacho_detalles
DROP TRIGGER IF EXISTS trg_bloquear_update_despacho_detalles$$
CREATE TRIGGER trg_bloquear_update_despacho_detalles
BEFORE UPDATE ON despacho_detalles
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Las líneas de detalle de despacho son inmutables. No se admiten modificaciones.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_despacho_detalles$$
CREATE TRIGGER trg_bloquear_delete_despacho_detalles
BEFORE DELETE ON despacho_detalles
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Las líneas de detalle de despacho son inmutables. No se admiten eliminaciones físicas.';
END$$

-- 8.4.1 Inmutabilidad WORM en movimientos_inventario (Kardex)
DROP TRIGGER IF EXISTS trg_bloquear_update_movimientos_inventario$$
CREATE TRIGGER trg_bloquear_update_movimientos_inventario
BEFORE UPDATE ON movimientos_inventario
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Los asientos de kardex e inventario son inmutables (WORM). Queda prohibida su modificación.';
END$$

DROP TRIGGER IF EXISTS trg_bloquear_delete_movimientos_inventario$$
CREATE TRIGGER trg_bloquear_delete_movimientos_inventario
BEFORE DELETE ON movimientos_inventario
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: Los asientos de kardex e inventario son inmutables (WORM). Queda prohibida su eliminación física.';
END$$

-- 8.5 Centinela de Cadena de Frío en Almacenamiento de Lotes
DROP TRIGGER IF EXISTS trg_lotes_cadena_frio_check$$
CREATE TRIGGER trg_lotes_cadena_frio_check
BEFORE INSERT ON lotes_inventario
FOR EACH ROW
BEGIN
    DECLARE v_req_frio TINYINT(1) DEFAULT 0;
    DECLARE v_med_activo TINYINT(1) DEFAULT NULL;
    DECLARE v_centro_activo TINYINT(1) DEFAULT NULL;
    DECLARE v_tiene_frio INT DEFAULT 0;

    SELECT requiere_cadena_frio, activo INTO v_req_frio, v_med_activo
    FROM medicamentos
    WHERE id = NEW.medicamento_id;

    IF v_med_activo IS NULL OR v_med_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El medicamento especificado no existe o se encuentra inactivo.';
    END IF;

    SELECT activo INTO v_centro_activo
    FROM centros_salud
    WHERE id = NEW.centro_salud_id;

    IF v_centro_activo IS NULL OR v_centro_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El ambulatorio destino no existe o se encuentra inactivo.';
    END IF;

    IF v_req_frio = 1 THEN
        SELECT COUNT(*) INTO v_tiene_frio
        FROM centro_recursos cr
        INNER JOIN recursos_operativos ro ON ro.id = cr.recurso_id
        WHERE cr.centro_salud_id = NEW.centro_salud_id
          AND ro.codigo = 'CADENA_FRIO'
          AND cr.operativo = 1;

        IF v_tiene_frio = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El ambulatorio destino no cuenta con equipo operativo de Cadena de Frío para almacenar este medicamento termolábil.';
        END IF;
    END IF;
END$$

-- 8.5.1 Centinela de Integridad Territorial e Inmutabilidad de Lotes con Historial
DROP TRIGGER IF EXISTS trg_lotes_inventario_before_update$$
CREATE TRIGGER trg_lotes_inventario_before_update
BEFORE UPDATE ON lotes_inventario
FOR EACH ROW
BEGIN
    DECLARE v_centro_act TINYINT(1) DEFAULT NULL;
    DECLARE v_med_act TINYINT(1) DEFAULT NULL;
    DECLARE v_req_frio TINYINT(1) DEFAULT 0;
    DECLARE v_tiene_frio INT DEFAULT 0;
    DECLARE v_tiene_historial INT DEFAULT 0;

    -- Bloquear mutación de centro o medicamento si el lote tiene despachos o movimientos
    IF (OLD.centro_salud_id <> NEW.centro_salud_id) OR (OLD.medicamento_id <> NEW.medicamento_id) THEN
        SELECT (
            (SELECT COUNT(*) FROM despacho_detalles WHERE lote_id = OLD.id) +
            (SELECT COUNT(*) FROM movimientos_inventario WHERE lote_id = OLD.id)
        ) INTO v_tiene_historial;

        IF v_tiene_historial > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Integridad territorial violada: lote con movimientos historicos no puede transferirse de centro o medicamento';
        END IF;
    END IF;

    -- Validar que el centro de salud destino esté activo
    SELECT activo INTO v_centro_act
    FROM centros_salud
    WHERE id = NEW.centro_salud_id;

    IF v_centro_act IS NULL OR v_centro_act = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El ambulatorio destino no existe o se encuentra inactivo.';
    END IF;

    -- Validar que el medicamento especificado esté activo
    SELECT activo, requiere_cadena_frio INTO v_med_act, v_req_frio
    FROM medicamentos
    WHERE id = NEW.medicamento_id;

    IF v_med_act IS NULL OR v_med_act = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El medicamento especificado no existe o se encuentra inactivo.';
    END IF;

    -- Validar soporte operativo de cadena de frío si el fármaco lo requiere
    IF v_req_frio = 1 THEN
        SELECT COUNT(*) INTO v_tiene_frio
        FROM centro_recursos cr
        INNER JOIN recursos_operativos ro ON ro.id = cr.recurso_id
        WHERE cr.centro_salud_id = NEW.centro_salud_id
          AND ro.codigo = 'CADENA_FRIO'
          AND cr.operativo = 1;

        IF v_tiene_frio = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Violación de Seguridad Sanitaria: El ambulatorio destino no cuenta con equipo operativo de Cadena de Frío para almacenar este medicamento termolábil.';
        END IF;
    END IF;
END$$

-- 8.5b Centinela de Unicidad y Coherencia Clínica de Récipes Activos
DROP TRIGGER IF EXISTS trg_tratamientos_no_duplicados_activos_ins$$
CREATE TRIGGER trg_tratamientos_no_duplicados_activos_ins
BEFORE INSERT ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    DECLARE v_existentes INT DEFAULT 0;
    IF NEW.activo = 1 THEN
        SELECT COUNT(*) INTO v_existentes
        FROM tratamientos_autorizados
        WHERE paciente_id = NEW.paciente_id
          AND medicamento_id = NEW.medicamento_id
          AND activo = 1
          AND fecha_vencimiento_recipe >= CURDATE();

        IF v_existentes > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Conflicto Clínico: El paciente ya posee un récipe activo y vigente para este mismo medicamento. Desactive o expire el anterior antes de emitir uno nuevo.';
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_tratamientos_no_duplicados_activos_upd$$
CREATE TRIGGER trg_tratamientos_no_duplicados_activos_upd
BEFORE UPDATE ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    DECLARE v_existentes INT DEFAULT 0;
    IF NEW.activo = 1 THEN
        SELECT COUNT(*) INTO v_existentes
        FROM tratamientos_autorizados
        WHERE paciente_id = NEW.paciente_id
          AND medicamento_id = NEW.medicamento_id
          AND activo = 1
          AND fecha_vencimiento_recipe >= CURDATE()
          AND id != NEW.id;

        IF v_existentes > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Conflicto Clínico: El paciente ya posee un récipe activo y vigente para este mismo medicamento. Desactive o expire el anterior antes de emitir uno nuevo.';
        END IF;
    END IF;
END$$

-- 8.5c Centinela de Integridad Clínica en Tratamientos Autorizados
DROP TRIGGER IF EXISTS trg_tratamientos_before_update$$
CREATE TRIGGER trg_tratamientos_before_update
BEFORE UPDATE ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    DECLARE v_despachos_count INT DEFAULT 0;

    -- Bloquear reasignación de paciente o medicamento si el tratamiento tiene despachos históricos
    IF (OLD.paciente_id <> NEW.paciente_id) OR (OLD.medicamento_id <> NEW.medicamento_id) THEN
        SELECT COUNT(*) INTO v_despachos_count
        FROM despachos
        WHERE tratamiento_id = OLD.id;

        IF v_despachos_count > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Integridad clinica violada: tratamiento con despachos historicos no puede reasignar paciente o medicamento';
        END IF;
    END IF;
END$$

-- 8.6 Centinela de Vigencia de Récipe y Cadena de Frío en Despachos
DROP TRIGGER IF EXISTS trg_despachos_vigencia_recipe$$
CREATE TRIGGER trg_despachos_vigencia_recipe
BEFORE INSERT ON despachos
FOR EACH ROW
BEGIN
    DECLARE v_activo TINYINT(1);
    DECLARE v_vencimiento DATE;
    DECLARE v_req_frio TINYINT(1) DEFAULT 0;
    DECLARE v_med_activo TINYINT(1) DEFAULT NULL;
    DECLARE v_centro_activo TINYINT(1) DEFAULT NULL;
    DECLARE v_tiene_frio INT DEFAULT 0;

    SELECT ta.activo, ta.fecha_vencimiento_recipe, m.requiere_cadena_frio, m.activo
    INTO v_activo, v_vencimiento, v_req_frio, v_med_activo
    FROM tratamientos_autorizados ta
    INNER JOIN medicamentos m ON m.id = ta.medicamento_id
    WHERE ta.id = NEW.tratamiento_id;

    IF v_activo IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Incoherencia Prescriptiva: El tratamiento autorizado especificado no existe.';
    ELSEIF v_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Prescripción Inactiva: El récipe médico autorizado se encuentra suspendido o inactivo.';
    ELSEIF v_vencimiento < CURDATE() THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Prescripción Caducada: El récipe médico presentado ha superado su fecha de vigencia y no puede recibir nuevos suministros.';
    ELSEIF v_med_activo IS NULL OR v_med_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: El medicamento prescrito no se encuentra activo en el vademécum.';
    END IF;

    SELECT activo INTO v_centro_activo
    FROM centros_salud
    WHERE id = NEW.centro_salud_id;

    IF v_centro_activo IS NULL OR v_centro_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: El ambulatorio de despacho no existe o se encuentra inactivo.';
    END IF;

    -- Validación Sanitaria de Cadena de Frío en Despacho
    IF v_req_frio = 1 THEN
        SELECT COUNT(*) INTO v_tiene_frio
        FROM centro_recursos cr
        INNER JOIN recursos_operativos ro ON ro.id = cr.recurso_id
        WHERE cr.centro_salud_id = NEW.centro_salud_id
          AND ro.codigo = 'CADENA_FRIO'
          AND cr.operativo = 1;

        IF v_tiene_frio = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Alerta Sanitaria: El ambulatorio no cuenta con refrigeración operativa para dispensar este fármaco.';
        END IF;
    END IF;
END$$

-- 8.6b Centinela de Doble Retiro Mensual compatible con Reversos Contables WORM
DROP TRIGGER IF EXISTS trg_despachos_bloqueo_doble_retiro$$
CREATE TRIGGER trg_despachos_bloqueo_doble_retiro
BEFORE INSERT ON despachos
FOR EACH ROW
BEGIN
    DECLARE v_retiros_activos INT DEFAULT 0;
    SELECT COUNT(*) INTO v_retiros_activos
    FROM despachos d
    WHERE d.tratamiento_id = NEW.tratamiento_id
      AND d.periodo_mes_anio = NEW.periodo_mes_anio
      AND NOT EXISTS (
          SELECT 1 FROM movimientos_inventario m
          WHERE m.despacho_id = d.id
            AND m.tipo_movimiento = 'REVERSO_CONTABLE'
      );
    IF v_retiros_activos > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Doble retiro mensual bloqueado (uk_retiro_mensual): El paciente ya retiró su dotación vigente para este tratamiento en el periodo actual.';
    END IF;
END$$

-- 8.7 Centinela de Coherencia Territorial, Farmacológica, Inocuidad y Sobredosis en Detalle de Despacho
DROP TRIGGER IF EXISTS trg_despacho_detalles_coherencia$$
CREATE TRIGGER trg_despacho_detalles_coherencia
BEFORE INSERT ON despacho_detalles
FOR EACH ROW
BEGIN
    DECLARE v_centro_despacho INT;
    DECLARE v_tratamiento_id INT;
    DECLARE v_med_recipe INT;
    DECLARE v_dosis_autorizada INT;
    DECLARE v_centro_lote INT;
    DECLARE v_med_lote INT;
    DECLARE v_vencimiento_lote DATE;
    DECLARE v_stock_lote INT;

    SELECT centro_salud_id, tratamiento_id
    INTO v_centro_despacho, v_tratamiento_id
    FROM despachos
    WHERE id = NEW.despacho_id;

    SELECT medicamento_id, dosis_mensual
    INTO v_med_recipe, v_dosis_autorizada
    FROM tratamientos_autorizados
    WHERE id = v_tratamiento_id;

    SELECT centro_salud_id, medicamento_id, fecha_vencimiento, cantidad_actual
    INTO v_centro_lote, v_med_lote, v_vencimiento_lote, v_stock_lote
    FROM lotes_inventario
    WHERE id = NEW.lote_id;

    -- 1. Coherencia territorial: El lote debe pertenecer al ambulatorio del despacho
    IF v_centro_lote <> v_centro_despacho THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Incoherencia Territorial: El lote seleccionado no pertenece al ambulatorio donde se realiza el despacho.';
    END IF;

    -- 2. Coherencia farmacológica: El lote debe corresponder al principio activo recetado
    IF v_med_lote <> v_med_recipe THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Incoherencia Farmacológica: El medicamento del lote no coincide con el récipe autorizado.';
    END IF;

    -- 3. Inocuidad: No se puede despachar medicamento vencido
    IF v_vencimiento_lote < CURDATE() THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Inocuidad: El lote seleccionado se encuentra vencido y no puede ser dispensado.';
    END IF;

    -- 4. Control de Sobredespacho / Sobredosis: La cantidad no puede exceder la dosis autorizada en el récipe
    IF v_dosis_autorizada IS NOT NULL AND NEW.cantidad_entregada > v_dosis_autorizada THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Violación de Prescripción: La cantidad excede la dosis mensual autorizada en el récipe.';
    END IF;

    -- 5. Control de Disponibilidad: El lote debe poseer saldo suficiente
    IF v_stock_lote IS NOT NULL AND v_stock_lote < NEW.cantidad_entregada THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Stock Insuficiente: La cantidad requerida supera el inventario disponible en el lote.';
    END IF;
END$$

-- 8.8 Descuento Atómico y Único de Stock por Detalle de Despacho y Asiento de Salida en Kardex
DROP TRIGGER IF EXISTS trg_despacho_detalles_descontar_stock$$
CREATE TRIGGER trg_despacho_detalles_descontar_stock
AFTER INSERT ON despacho_detalles
FOR EACH ROW
BEGIN
    DECLARE v_centro_id INT;
    DECLARE v_usuario_id INT;
    DECLARE v_tratamiento_id INT;
    DECLARE v_saldo_res INT;
    DECLARE v_paciente_nom VARCHAR(120);
    DECLARE v_paciente_ced VARCHAR(20);
    DECLARE v_ref VARCHAR(255);

    -- 1. Descuento físico de existencias
    UPDATE lotes_inventario
    SET cantidad_actual = cantidad_actual - NEW.cantidad_entregada
    WHERE id = NEW.lote_id;

    -- 2. Obtención de saldo resultante
    SELECT cantidad_actual INTO v_saldo_res
    FROM lotes_inventario WHERE id = NEW.lote_id;

    -- 3. Obtención de metadatos del despacho y paciente
    SELECT d.centro_salud_id, d.usuario_id, d.tratamiento_id, p.nombre_completo, p.cedula
    INTO v_centro_id, v_usuario_id, v_tratamiento_id, v_paciente_nom, v_paciente_ced
    FROM despachos d
    JOIN tratamientos_autorizados t ON d.tratamiento_id = t.id
    JOIN pacientes p ON t.paciente_id = p.id
    WHERE d.id = NEW.despacho_id;

    SET v_ref = CONCAT('Dispensación Tratamiento #', v_tratamiento_id, ' - Paciente: ', COALESCE(v_paciente_ced, ''), ' ', COALESCE(v_paciente_nom, ''));

    -- 4. Registro inmutable en Kardex (movimientos_inventario)
    INSERT INTO movimientos_inventario (
        centro_salud_id,
        lote_id,
        tipo_movimiento,
        cantidad,
        saldo_resultante,
        despacho_id,
        usuario_id,
        motivo_referencia,
        created_at
    ) VALUES (
        v_centro_id,
        NEW.lote_id,
        'DISPENSACION_FEFO',
        NEW.cantidad_entregada,
        v_saldo_res,
        NEW.despacho_id,
        v_usuario_id,
        LEFT(v_ref, 255),
        NOW()
    );
END$$

-- 8.9 Sincronización Automática 1FN de Teléfono de Ambulatorio (Cero IDs quemados)
DROP TRIGGER IF EXISTS trg_centros_salud_sync_telefono$$
CREATE TRIGGER trg_centros_salud_sync_telefono
AFTER INSERT ON centros_salud
FOR EACH ROW
BEGIN
    DECLARE v_tipo_id INT;

    IF NEW.telefono_principal IS NOT NULL AND TRIM(NEW.telefono_principal) <> '' THEN
        SELECT id INTO v_tipo_id 
        FROM tipos_contacto 
        WHERE codigo IN ('TEL_FIJO', 'TEL_MOVIL') 
        ORDER BY id ASC 
        LIMIT 1;

        IF v_tipo_id IS NOT NULL THEN
            INSERT INTO telefonos_centro_salud (centro_salud_id, tipo_contacto_id, numero, es_principal, observaciones)
            VALUES (NEW.id, v_tipo_id, TRIM(NEW.telefono_principal), 1, 'Teléfono Principal de Contacto');
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_centros_salud_sync_telefono_update$$
CREATE TRIGGER trg_centros_salud_sync_telefono_update
AFTER UPDATE ON centros_salud
FOR EACH ROW
BEGIN
    DECLARE v_tipo_id INT;
    DECLARE v_tel_id INT;

    -- Solo sincronizar si el teléfono principal fue modificado
    IF NOT (OLD.telefono_principal <=> NEW.telefono_principal) THEN
        IF NEW.telefono_principal IS NOT NULL AND TRIM(NEW.telefono_principal) <> '' THEN
            SELECT id INTO v_tel_id
            FROM telefonos_centro_salud
            WHERE centro_salud_id = NEW.id AND es_principal = 1
            LIMIT 1;

            IF v_tel_id IS NOT NULL THEN
                UPDATE telefonos_centro_salud
                SET numero = TRIM(NEW.telefono_principal)
                WHERE id = v_tel_id;
            ELSE
                SELECT id INTO v_tipo_id 
                FROM tipos_contacto 
                WHERE codigo IN ('TEL_FIJO', 'TEL_MOVIL') 
                ORDER BY id ASC 
                LIMIT 1;

                IF v_tipo_id IS NOT NULL THEN
                    INSERT INTO telefonos_centro_salud (centro_salud_id, tipo_contacto_id, numero, es_principal, observaciones)
                    VALUES (NEW.id, v_tipo_id, TRIM(NEW.telefono_principal), 1, 'Teléfono Principal de Contacto');
                END IF;
            END IF;
        ELSE
            DELETE FROM telefonos_centro_salud 
            WHERE centro_salud_id = NEW.id AND es_principal = 1;
        END IF;
    END IF;
END$$

-- 8.10 Protección de Roles Nativos del Sistema (Seguridad RBAC)
DROP TRIGGER IF EXISTS trg_proteger_roles_sistema$$
CREATE TRIGGER trg_proteger_roles_sistema
BEFORE DELETE ON roles
FOR EACH ROW
BEGIN
    IF OLD.es_personalizado = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Seguridad RBAC: No se permite eliminar roles nativos del sistema.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_proteger_roles_sistema_update$$
CREATE TRIGGER trg_proteger_roles_sistema_update
BEFORE UPDATE ON roles
FOR EACH ROW
BEGIN
    IF OLD.es_personalizado = 0 AND NEW.es_personalizado <> 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Seguridad RBAC: No se permite alterar la condición de rol nativo del sistema.';
    END IF;
END$$

-- 8.11 Auditoría Delta Celda por Celda en Catálogo de Medicamentos
DROP TRIGGER IF EXISTS trg_medicamentos_audit_delta$$
CREATE TRIGGER trg_medicamentos_audit_delta
AFTER UPDATE ON medicamentos
FOR EACH ROW
BEGIN
    IF NOT (OLD.nombre_generico <=> NEW.nombre_generico) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'nombre_generico', OLD.nombre_generico, NEW.nombre_generico);
    END IF;

    IF NOT (OLD.concentracion <=> NEW.concentracion) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'concentracion', OLD.concentracion, NEW.concentracion);
    END IF;

    IF NOT (OLD.forma_farmaceutica_id <=> NEW.forma_farmaceutica_id) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'forma_farmaceutica_id', CAST(OLD.forma_farmaceutica_id AS CHAR), CAST(NEW.forma_farmaceutica_id AS CHAR));
    END IF;

    IF NOT (OLD.requiere_cadena_frio <=> NEW.requiere_cadena_frio) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'requiere_cadena_frio', CAST(OLD.requiere_cadena_frio AS CHAR), CAST(NEW.requiere_cadena_frio AS CHAR));
    END IF;

    IF NOT (OLD.stock_minimo_sugerido <=> NEW.stock_minimo_sugerido) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'stock_minimo_sugerido', CAST(OLD.stock_minimo_sugerido AS CHAR), CAST(NEW.stock_minimo_sugerido AS CHAR));
    END IF;

    IF NOT (OLD.activo <=> NEW.activo) THEN
        CALL sp_registrar_cambio_campo('medicamentos', NEW.id, 'activo', CAST(OLD.activo AS CHAR), CAST(NEW.activo AS CHAR));
    END IF;
END$$

-- 8.12 Auditoría Delta Celda por Celda en Centros de Salud
DROP TRIGGER IF EXISTS trg_centros_salud_audit_delta$$
CREATE TRIGGER trg_centros_salud_audit_delta
AFTER UPDATE ON centros_salud
FOR EACH ROW
BEGIN
    IF NOT (OLD.codigo_sicm <=> NEW.codigo_sicm) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'codigo_sicm', OLD.codigo_sicm, NEW.codigo_sicm);
    END IF;

    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'nombre', OLD.nombre, NEW.nombre);
    END IF;

    IF NOT (OLD.tipo_centro_id <=> NEW.tipo_centro_id) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'tipo_centro_id', CAST(OLD.tipo_centro_id AS CHAR), CAST(NEW.tipo_centro_id AS CHAR));
    END IF;

    IF NOT (OLD.medico_director <=> NEW.medico_director) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'medico_director', OLD.medico_director, NEW.medico_director);
    END IF;

    IF NOT (OLD.horario_atencion <=> NEW.horario_atencion) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'horario_atencion', OLD.horario_atencion, NEW.horario_atencion);
    END IF;

    IF NOT (OLD.direccion <=> NEW.direccion) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'direccion', OLD.direccion, NEW.direccion);
    END IF;

    IF NOT (OLD.telefono_principal <=> NEW.telefono_principal) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'telefono_principal', OLD.telefono_principal, NEW.telefono_principal);
    END IF;

    IF NOT (OLD.activo <=> NEW.activo) THEN
        CALL sp_registrar_cambio_campo('centros_salud', NEW.id, 'activo', CAST(OLD.activo AS CHAR), CAST(NEW.activo AS CHAR));
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_pacientes_audit_delta$$
CREATE TRIGGER trg_pacientes_audit_delta
AFTER UPDATE ON pacientes
FOR EACH ROW
BEGIN
    IF NOT (OLD.tipo_documento_id <=> NEW.tipo_documento_id) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'tipo_documento_id', CAST(OLD.tipo_documento_id AS CHAR), CAST(NEW.tipo_documento_id AS CHAR));
    END IF;

    IF NOT (OLD.cedula <=> NEW.cedula) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'cedula', OLD.cedula, NEW.cedula);
    END IF;

    IF NOT (OLD.nombre_completo <=> NEW.nombre_completo) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'nombre_completo', OLD.nombre_completo, NEW.nombre_completo);
    END IF;

    IF NOT (OLD.fecha_nacimiento <=> NEW.fecha_nacimiento) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'fecha_nacimiento', CAST(OLD.fecha_nacimiento AS CHAR), CAST(NEW.fecha_nacimiento AS CHAR));
    END IF;

    IF NOT (OLD.direccion_residencia <=> NEW.direccion_residencia) THEN
        CALL sp_registrar_cambio_campo('pacientes', NEW.id, 'direccion_residencia', OLD.direccion_residencia, NEW.direccion_residencia);
    END IF;
END$$

-- 8.14 Auditoría Delta Celda por Celda en Lotes de Inventario
DROP TRIGGER IF EXISTS trg_lotes_audit_delta$$
CREATE TRIGGER trg_lotes_audit_delta
AFTER UPDATE ON lotes_inventario
FOR EACH ROW
BEGIN
    IF NOT (OLD.centro_salud_id <=> NEW.centro_salud_id) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'centro_salud_id', CAST(OLD.centro_salud_id AS CHAR), CAST(NEW.centro_salud_id AS CHAR));
    END IF;

    IF NOT (OLD.medicamento_id <=> NEW.medicamento_id) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'medicamento_id', CAST(OLD.medicamento_id AS CHAR), CAST(NEW.medicamento_id AS CHAR));
    END IF;

    IF NOT (OLD.numero_lote <=> NEW.numero_lote) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'numero_lote', OLD.numero_lote, NEW.numero_lote);
    END IF;

    IF NOT (OLD.fecha_vencimiento <=> NEW.fecha_vencimiento) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'fecha_vencimiento', CAST(OLD.fecha_vencimiento AS CHAR), CAST(NEW.fecha_vencimiento AS CHAR));
    END IF;

    IF NOT (OLD.cantidad_actual <=> NEW.cantidad_actual) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'cantidad_actual', CAST(OLD.cantidad_actual AS CHAR), CAST(NEW.cantidad_actual AS CHAR));
    END IF;

    IF NOT (OLD.laboratorio_proveedor <=> NEW.laboratorio_proveedor) THEN
        CALL sp_registrar_cambio_campo('lotes_inventario', NEW.id, 'laboratorio_proveedor', OLD.laboratorio_proveedor, NEW.laboratorio_proveedor);
    END IF;
END$$


-- 8.15 Auditoría Delta Celda por Celda en Tratamientos Autorizados
DROP TRIGGER IF EXISTS trg_tratamientos_audit_delta$$
CREATE TRIGGER trg_tratamientos_audit_delta
AFTER UPDATE ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    IF NOT (OLD.paciente_id <=> NEW.paciente_id) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'paciente_id', CAST(OLD.paciente_id AS CHAR), CAST(NEW.paciente_id AS CHAR));
    END IF;

    IF NOT (OLD.medicamento_id <=> NEW.medicamento_id) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'medicamento_id', CAST(OLD.medicamento_id AS CHAR), CAST(NEW.medicamento_id AS CHAR));
    END IF;

    IF NOT (OLD.patologia_id <=> NEW.patologia_id) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'patologia_id', CAST(OLD.patologia_id AS CHAR), CAST(NEW.patologia_id AS CHAR));
    END IF;

    IF NOT (OLD.medico_id <=> NEW.medico_id) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'medico_id', CAST(OLD.medico_id AS CHAR), CAST(NEW.medico_id AS CHAR));
    END IF;

    IF NOT (OLD.dosis_mensual <=> NEW.dosis_mensual) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'dosis_mensual', CAST(OLD.dosis_mensual AS CHAR), CAST(NEW.dosis_mensual AS CHAR));
    END IF;

    IF NOT (OLD.fecha_emision_recipe <=> NEW.fecha_emision_recipe) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'fecha_emision_recipe', CAST(OLD.fecha_emision_recipe AS CHAR), CAST(NEW.fecha_emision_recipe AS CHAR));
    END IF;

    IF NOT (OLD.fecha_vencimiento_recipe <=> NEW.fecha_vencimiento_recipe) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'fecha_vencimiento_recipe', CAST(OLD.fecha_vencimiento_recipe AS CHAR), CAST(NEW.fecha_vencimiento_recipe AS CHAR));
    END IF;

    IF NOT (OLD.medico_prescriptor <=> NEW.medico_prescriptor) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'medico_prescriptor', OLD.medico_prescriptor, NEW.medico_prescriptor);
    END IF;

    IF NOT (OLD.codigo_recipe <=> NEW.codigo_recipe) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'codigo_recipe', OLD.codigo_recipe, NEW.codigo_recipe);
    END IF;

    IF NOT (OLD.activo <=> NEW.activo) THEN
        CALL sp_registrar_cambio_campo('tratamientos_autorizados', NEW.id, 'activo', CAST(OLD.activo AS CHAR), CAST(NEW.activo AS CHAR));
    END IF;
END$$

-- 8.16 Centinela Anti-Lockout en Cuentas Administrativas (Protección de Superadministrador)
DROP TRIGGER IF EXISTS trg_usuarios_anti_lockout_update$$
CREATE TRIGGER trg_usuarios_anti_lockout_update
BEFORE UPDATE ON usuarios
FOR EACH ROW
BEGIN
    DECLARE v_admins_activos INT DEFAULT 0;

    -- Si se intenta desactivar, suspender o degradar a un Administrador que estaba activo
    IF OLD.rol_id = 1 AND OLD.activo = 1 AND OLD.estado_cuenta = 'ACTIVO' THEN
        IF NEW.activo = 0 OR NEW.estado_cuenta = 'SUSPENDIDO' OR NEW.rol_id <> 1 THEN
            SELECT COUNT(*) INTO v_admins_activos
            FROM usuarios
            WHERE rol_id = 1 AND activo = 1 AND estado_cuenta = 'ACTIVO' AND id <> OLD.id;

            IF v_admins_activos = 0 THEN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Integridad de Seguridad Violada: No es posible desactivar, suspender ni degradar al único Administrador activo del sistema.';
            END IF;
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_usuarios_anti_lockout_delete$$
DROP TRIGGER IF EXISTS trg_usuarios_before_delete$$
CREATE TRIGGER trg_usuarios_before_delete
BEFORE DELETE ON usuarios
FOR EACH ROW
BEGIN
    DECLARE v_admins_activos INT DEFAULT 0;
    DECLARE v_user_historial INT DEFAULT 0;

    -- 1. Anti-lockout: No es posible eliminar al único Administrador activo del sistema
    IF OLD.rol_id = 1 AND OLD.activo = 1 AND OLD.estado_cuenta = 'ACTIVO' THEN
        SELECT COUNT(*) INTO v_admins_activos
        FROM usuarios
        WHERE rol_id = 1 AND activo = 1 AND estado_cuenta = 'ACTIVO' AND id <> OLD.id;

        IF v_admins_activos = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Integridad de Seguridad Violada: No es posible eliminar al único Administrador activo del sistema.';
        END IF;
    END IF;

    -- 2. Trazabilidad: Bloquear eliminación física si el usuario posee registros en logs_auditoria o despachos
    SELECT (
        (SELECT COUNT(*) FROM logs_auditoria WHERE usuario_id = OLD.id) +
        (SELECT COUNT(*) FROM despachos WHERE usuario_id = OLD.id)
    ) INTO v_user_historial;

    IF v_user_historial > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Forense Violada: El usuario posee actividad forense o despachos firmados y no puede eliminarse físicamente (utilice soft-delete con activo = 0).';
    END IF;
END$$

-- 8.16.2 Validación Centinela de Datos Críticos y Estándar Sanitario en Usuarios
DROP TRIGGER IF EXISTS trg_usuarios_validar_datos_insert$$
CREATE TRIGGER trg_usuarios_validar_datos_insert
BEFORE INSERT ON usuarios
FOR EACH ROW
BEGIN
    -- Validar formato de cédula de identidad nacional (V- o E- seguido de 5 a 9 dígitos)
    IF NEW.cedula IS NOT NULL AND TRIM(NEW.cedula) <> '' AND NEW.cedula NOT REGEXP '^[VE]-[0-9]{5,9}$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Formato de cédula de identidad inválido (debe iniciar con V- o E- seguido de 5 a 9 dígitos).';
    END IF;

    -- Validar formato estricto de número telefónico nacional venezolano
    IF NEW.telefono IS NOT NULL AND TRIM(NEW.telefono) <> '' AND NEW.telefono NOT REGEXP '^0(2[0-9]{2}|4(12|14|16|24|26))-[0-9]{7}$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Formato de número telefónico no interoperable con telecomunicaciones nacionales (debe ser 04XX-XXXXXXX o 02XX-XXXXXXX).';
    END IF;

    -- Validar estado de cuenta admitido
    IF NEW.estado_cuenta NOT IN ('INVITADO', 'ACTIVO', 'SUSPENDIDO') THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Estado de cuenta inválido. Valores admitidos: INVITADO, ACTIVO, SUSPENDIDO.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_usuarios_validar_datos_update$$
CREATE TRIGGER trg_usuarios_validar_datos_update
BEFORE UPDATE ON usuarios
FOR EACH ROW
BEGIN
    -- Validar formato de cédula de identidad nacional
    IF NEW.cedula IS NOT NULL AND TRIM(NEW.cedula) <> '' AND NEW.cedula NOT REGEXP '^[VE]-[0-9]{5,9}$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Formato de cédula de identidad inválido (debe iniciar con V- o E- seguido de 5 a 9 dígitos).';
    END IF;

    -- Validar formato estricto de número telefónico nacional venezolano
    IF NEW.telefono IS NOT NULL AND TRIM(NEW.telefono) <> '' AND NEW.telefono NOT REGEXP '^0(2[0-9]{2}|4(12|14|16|24|26))-[0-9]{7}$' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Formato de número telefónico no interoperable con telecomunicaciones nacionales (debe ser 04XX-XXXXXXX o 02XX-XXXXXXX).';
    END IF;

    -- Validar estado de cuenta admitido
    IF NEW.estado_cuenta NOT IN ('INVITADO', 'ACTIVO', 'SUSPENDIDO') THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'SICM_ERROR: Estado de cuenta inválido. Valores admitidos: INVITADO, ACTIVO, SUSPENDIDO.';
    END IF;
END$$

-- 8.17 Auditoría Delta Celda por Celda en Usuarios (Protección Criptográfica y RBAC)
DROP TRIGGER IF EXISTS trg_usuarios_audit_delta$$
CREATE TRIGGER trg_usuarios_audit_delta
AFTER UPDATE ON usuarios
FOR EACH ROW
BEGIN
    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'nombre', OLD.nombre, NEW.nombre);
    END IF;

    IF NOT (OLD.email <=> NEW.email) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'email', OLD.email, NEW.email);
    END IF;

    IF NOT (OLD.cedula <=> NEW.cedula) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'cedula', OLD.cedula, NEW.cedula);
    END IF;

    IF NOT (OLD.telefono <=> NEW.telefono) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'telefono', OLD.telefono, NEW.telefono);
    END IF;

    IF NOT (OLD.matricula_sacs <=> NEW.matricula_sacs) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'matricula_sacs', OLD.matricula_sacs, NEW.matricula_sacs);
    END IF;

    IF NOT (OLD.rol_id <=> NEW.rol_id) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'rol_id', CAST(OLD.rol_id AS CHAR), CAST(NEW.rol_id AS CHAR));
    END IF;

    IF NOT (OLD.centro_salud_id <=> NEW.centro_salud_id) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'centro_salud_id', CAST(OLD.centro_salud_id AS CHAR), CAST(NEW.centro_salud_id AS CHAR));
    END IF;

    IF NOT (OLD.activo <=> NEW.activo) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'activo', CAST(OLD.activo AS CHAR), CAST(NEW.activo AS CHAR));
    END IF;

    IF NOT (OLD.estado_cuenta <=> NEW.estado_cuenta) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'estado_cuenta', OLD.estado_cuenta, NEW.estado_cuenta);
    END IF;

    -- Auditoría segura de credenciales: registrar cambio sin exponer el hash sensible
    IF NOT (OLD.password_hash <=> NEW.password_hash) THEN
        CALL sp_registrar_cambio_campo('usuarios', NEW.id, 'password_hash', '[REDACTED]', '[CREDENCIAL_ACTUALIZADA]');
    END IF;
END$$

-- ============================================================================
-- 8.18 Centinelas de Integridad Referencial y Bloqueo de Eliminación Física (CLI Tampering Protection)
-- ============================================================================

DROP TRIGGER IF EXISTS trg_lotes_inventario_before_delete$$
CREATE TRIGGER trg_lotes_inventario_before_delete
BEFORE DELETE ON lotes_inventario
FOR EACH ROW
BEGIN
    DECLARE v_mov_count INT DEFAULT 0;
    SELECT (
        (SELECT COUNT(*) FROM despacho_detalles WHERE lote_id = OLD.id) +
        (SELECT COUNT(*) FROM movimientos_inventario WHERE lote_id = OLD.id)
    ) INTO v_mov_count;

    IF v_mov_count > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Sanitaria Violada: El lote posee despachos o movimientos de inventario históricos y no puede eliminarse físicamente.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_pacientes_before_delete$$
CREATE TRIGGER trg_pacientes_before_delete
BEFORE DELETE ON pacientes
FOR EACH ROW
BEGIN
    DECLARE v_historial_count INT DEFAULT 0;
    SELECT (
        (SELECT COUNT(*) FROM tratamientos_autorizados WHERE paciente_id = OLD.id) +
        (SELECT COUNT(*) FROM despachos d JOIN tratamientos_autorizados t ON d.tratamiento_id = t.id WHERE t.paciente_id = OLD.id)
    ) INTO v_historial_count;

    IF v_historial_count > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Clínica Violada: El paciente posee tratamientos autorizados o despachos registrados y no puede eliminarse físicamente.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_tratamientos_before_delete$$
CREATE TRIGGER trg_tratamientos_before_delete
BEFORE DELETE ON tratamientos_autorizados
FOR EACH ROW
BEGIN
    DECLARE v_despachos_count INT DEFAULT 0;
    SELECT COUNT(*) INTO v_despachos_count
    FROM despachos
    WHERE tratamiento_id = OLD.id;

    IF v_despachos_count > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Clínica Violada: El tratamiento posee despachos históricos asociados y no puede eliminarse físicamente (utilice desactivación activo = 0).';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_medicamentos_before_delete$$
CREATE TRIGGER trg_medicamentos_before_delete
BEFORE DELETE ON medicamentos
FOR EACH ROW
BEGIN
    DECLARE v_med_historial INT DEFAULT 0;
    SELECT (
        (SELECT COUNT(*) FROM lotes_inventario WHERE medicamento_id = OLD.id) +
        (SELECT COUNT(*) FROM tratamientos_autorizados WHERE medicamento_id = OLD.id)
    ) INTO v_med_historial;

    IF v_med_historial > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Farmacológica Violada: El medicamento posee lotes en almacén o prescripciones activas y no puede eliminarse físicamente (utilice soft-delete con activo = 0).';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_centros_salud_before_delete$$
CREATE TRIGGER trg_centros_salud_before_delete
BEFORE DELETE ON centros_salud
FOR EACH ROW
BEGIN
    DECLARE v_centro_historial INT DEFAULT 0;
    SELECT (
        (SELECT COUNT(*) FROM lotes_inventario WHERE centro_salud_id = OLD.id) +
        (SELECT COUNT(*) FROM despachos WHERE centro_salud_id = OLD.id)
    ) INTO v_centro_historial;

    IF v_centro_historial > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Integridad Territorial Violada: El centro de salud posee inventario o despachos registrados y no puede eliminarse físicamente (utilice soft-delete con activo = 0).';
    END IF;
END$$

-- ============================================================================
-- 8.19 Centinelas de Auditoría en Eliminación Física Directa (paciente_contactos y centro_recursos)
-- ============================================================================

DROP TRIGGER IF EXISTS trg_paciente_contactos_audit_delete$$
CREATE TRIGGER trg_paciente_contactos_audit_delete
AFTER DELETE ON paciente_contactos
FOR EACH ROW
BEGIN
    INSERT INTO logs_auditoria (
        usuario_id, accion, tabla_afectada, registro_id,
        detalles_json, ip_origen, user_agent, fecha_hora
    ) VALUES (
        @app_user_id,
        'ELIMINAR_CONTACTO_PACIENTE',
        'paciente_contactos',
        OLD.id,
        JSON_OBJECT(
            'paciente_id', OLD.paciente_id,
            'tipo_contacto_id', OLD.tipo_contacto_id,
            'valor', OLD.valor,
            'es_principal', OLD.es_principal,
            'nombre_contacto_emergencia', OLD.nombre_contacto_emergencia,
            'db_user', CURRENT_USER(),
            'connection_id', CONNECTION_ID()
        ),
        COALESCE(@app_client_ip, 'CONSOLA_DIRECTA'),
        COALESCE(@app_user_agent, 'RDBMS / CLI'),
        NOW()
    );
END$$

DROP TRIGGER IF EXISTS trg_centro_recursos_audit_delete$$
CREATE TRIGGER trg_centro_recursos_audit_delete
AFTER DELETE ON centro_recursos
FOR EACH ROW
BEGIN
    INSERT INTO logs_auditoria (
        usuario_id, accion, tabla_afectada, registro_id,
        detalles_json, ip_origen, user_agent, fecha_hora
    ) VALUES (
        @app_user_id,
        'ELIMINAR_RECURSO_CENTRO',
        'centro_recursos',
        OLD.centro_salud_id,
        JSON_OBJECT(
            'centro_salud_id', OLD.centro_salud_id,
            'recurso_id', OLD.recurso_id,
            'operativo', OLD.operativo,
            'detalle_capacidad', OLD.detalle_capacidad,
            'db_user', CURRENT_USER(),
            'connection_id', CONNECTION_ID()
        ),
        COALESCE(@app_client_ip, 'CONSOLA_DIRECTA'),
        COALESCE(@app_user_agent, 'RDBMS / CLI'),
        NOW()
    );
END$$

DELIMITER ;
