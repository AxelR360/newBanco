-- Ejecutar en banco_digital después de migrar y habilitar event_scheduler.
DELIMITER $$
CREATE EVENT IF NOT EXISTS aporte_mensual_ahorro_futuro
ON SCHEDULE EVERY 1 DAY
DO
BEGIN
  DECLARE fin BOOLEAN DEFAULT FALSE;
  DECLARE ignorado BOOLEAN DEFAULT FALSE;
  DECLARE origen, destino, titular INT UNSIGNED;
  DECLARE periodo CHAR(7);
  DECLARE mes DATE;
  DECLARE candidatos CURSOR FOR
    SELECT f.id_cuenta_principal, f.id_cuenta_futuro, f.id_usuario
    FROM ahorro_futuro f
    JOIN cuentas p ON p.id_cuenta = f.id_cuenta_principal
    JOIN cuentas a ON a.id_cuenta = f.id_cuenta_futuro
    JOIN usuarios u ON u.id_usuario = f.id_usuario AND u.id_cliente = a.id_cliente
    WHERE p.estado = 'ACTIVA' AND a.estado = 'ACTIVA' AND u.estado = 'ACTIVO'
      AND p.saldo >= 10 AND a.abierta_en < mes
      AND NOT EXISTS (
        SELECT 1 FROM movimientos m WHERE m.id_usuario = f.id_usuario
          AND m.idempotency_key = CONCAT('ahorro-futuro:', f.id_cuenta_futuro, ':', periodo)
      );
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET fin = TRUE;

  SET periodo = DATE_FORMAT(UTC_TIMESTAMP() - INTERVAL 5 HOUR, '%Y-%m');
  SET mes = STR_TO_DATE(CONCAT(periodo, '-01'), '%Y-%m-%d');
  OPEN candidatos;
  aportes: LOOP
    FETCH candidatos INTO origen, destino, titular;
    IF fin THEN LEAVE aportes; END IF;
    BEGIN
      -- Otro débito pudo cambiar el saldo o una ejecución previa registrar el aporte.
      DECLARE CONTINUE HANDLER FOR SQLSTATE '45000', 1062 SET ignorado = TRUE;
      CALL sp_transferir(origen, destino, 10.00, UUID(), titular,
        'Aporte mensual a cuenta a futuro', CONCAT('ahorro-futuro:', destino, ':', periodo));
    END;
  END LOOP;
  CLOSE candidatos;
END$$
DELIMITER ;
