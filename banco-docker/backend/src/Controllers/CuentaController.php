<?php

class CuentaController {
    public static function mias(): void {
        $currentUser = Auth::requireAuth(['CLIENTE', 'ADMIN', 'ASESOR', 'SUPERADMIN']);
        $db = Database::getConnection();

        $idCliente = $currentUser['id_cliente'];
        if (!$idCliente && $currentUser['rol'] === 'CLIENTE') {
            Response::error('El usuario no tiene un cliente asociado', 403);
        }
        if (!$idCliente) {
            // Si es admin/asesor sin cliente asignado, lista todas o vacío
            $stmt = $db->query("
                SELECT c.*, cl.nombres, cl.apellidos 
                FROM cuentas c
                JOIN clientes cl ON c.id_cliente = cl.id_cliente
                ORDER BY c.id_cuenta DESC
            ");
            Response::json($stmt->fetchAll(), 200);
            return;
        }

        $stmt = $db->prepare("
            SELECT * FROM cuentas
            WHERE id_cliente = :id_cliente
            ORDER BY id_cuenta ASC
        ");
        $stmt->execute(['id_cliente' => $idCliente]);
        $cuentas = $stmt->fetchAll();

        Response::json($cuentas, 200);
    }

    public static function porCedula(array $params): void {
        Auth::requireAuth(['ADMIN', 'ASESOR', 'SUPERADMIN']);
        $cedula = $params['cedula'];
        if (!preg_match('/^[0-9]{10}$/D', $cedula)) {
            Response::error('La cédula debe contener 10 dígitos', 400);
        }

        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT id_cliente FROM clientes WHERE identificacion = ?');
        $stmt->execute([$cedula]);
        $idCliente = $stmt->fetchColumn();
        if ($idCliente === false) {
            Response::error('Cliente no encontrado', 404);
        }

        $stmt = $db->prepare(
            'SELECT id_cuenta, numero_cuenta, tipo, moneda, saldo, estado
             FROM cuentas WHERE id_cliente = ? ORDER BY id_cuenta'
        );
        $stmt->execute([$idCliente]);
        Response::json($stmt->fetchAll(), 200);
    }

    public static function show(array $params): void {
        $currentUser = Auth::requireAuth();
        $id = (int)$params['id'];
        $db = Database::getConnection();

        $stmt = $db->prepare("
            SELECT c.*, cl.nombres, cl.apellidos, cl.identificacion
            FROM cuentas c
            JOIN clientes cl ON c.id_cliente = cl.id_cliente
            WHERE c.id_cuenta = :id
        ");
        $stmt->execute(['id' => $id]);
        $cuenta = $stmt->fetch();

        if (!$cuenta) {
            Response::error('Cuenta bancaria no encontrada', 404);
        }

        if ($currentUser['rol'] === 'CLIENTE' && (int)$currentUser['id_cliente'] !== (int)$cuenta['id_cliente']) {
            Response::error('No tienes autorización para consultar esta cuenta', 403);
        }

        Response::json($cuenta, 200);
    }

    public static function create(): void {
        $currentUser = Auth::requireAuth(['CLIENTE', 'ADMIN', 'ASESOR', 'SUPERADMIN']);
        $body = Router::getJsonBody();

        $idCliente = ($currentUser['rol'] === 'CLIENTE')
            ? (int)($currentUser['id_cliente'] ?? 0)
            : (int)($body['id_cliente'] ?? $currentUser['id_cliente'] ?? 0);

        $tipo = strtoupper(trim($body['tipo'] ?? 'AHORROS'));
        $moneda = strtoupper(trim($body['moneda'] ?? 'USD'));
        $saldoInicial = 0.00;

        if ($idCliente <= 0) {
            Response::error('Debe indicar un id_cliente válido', 400);
        }

        if (!in_array($tipo, ['AHORROS', 'CORRIENTE', 'FUTURO'], true)) {
            Response::error('Tipo de cuenta inválido. Permitidos: AHORROS, CORRIENTE, FUTURO', 400);
        }

        if ($tipo === 'FUTURO' && ($currentUser['rol'] !== 'CLIENTE' || $moneda !== 'USD')) {
            Response::error('La cuenta a futuro se abre en USD desde el perfil del titular', 400);
        }

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            // Validar que el cliente exista y esté ACTIVO
            $stmt = $db->prepare("SELECT estado FROM clientes WHERE id_cliente = :id FOR UPDATE");
            $stmt->execute(['id' => $idCliente]);
            $cliente = $stmt->fetch();

            if (!$cliente) {
                $db->rollBack();
                Response::error('El cliente especificado no existe', 404);
            }
            if ($cliente['estado'] !== 'ACTIVO') {
                $db->rollBack();
                Response::error('No se pueden abrir cuentas para un cliente no activo o bloqueado', 400);
            }

            if (in_array($tipo, ['AHORROS', 'FUTURO'], true)) {
                $existing = $db->prepare(
                    "SELECT 1 FROM cuentas WHERE id_cliente = ? AND tipo = ? AND estado <> 'CERRADA' LIMIT 1"
                );
                $existing->execute([$idCliente, $tipo]);
                if ($existing->fetchColumn() !== false) {
                    $db->rollBack();
                    Response::error('El cliente ya tiene una cuenta abierta de este tipo', 409);
                }
            }

            if ($tipo === 'FUTURO') {
                $principal = $db->prepare(
                    "SELECT id_cuenta FROM cuentas
                     WHERE id_cliente = ? AND tipo <> 'FUTURO' AND moneda = 'USD' AND estado = 'ACTIVA'
                     ORDER BY id_cuenta LIMIT 1 FOR UPDATE"
                );
                $principal->execute([$idCliente]);
                $principalId = $principal->fetchColumn();
                if ($principalId === false) {
                    $db->rollBack();
                    Response::error('Necesitas una cuenta principal activa en USD', 409);
                }
            }

            // Generar número de cuenta único de 10 dígitos (ej: 220000000X)
            $numeroCuenta = '22' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);

            $insert = $db->prepare("
                INSERT INTO cuentas (numero_cuenta, id_cliente, tipo, moneda, saldo, estado, abierta_en)
                VALUES (:numero, :id_cliente, :tipo, :moneda, :saldo, 'ACTIVA', NOW())
            ");
            $insert->execute([
                'numero'     => $numeroCuenta,
                'id_cliente' => $idCliente,
                'tipo'       => $tipo,
                'moneda'     => $moneda,
                'saldo'      => $saldoInicial
            ]);

            $idCuenta = (int)$db->lastInsertId();
            if ($tipo === 'FUTURO') {
                $future = $db->prepare(
                    'INSERT INTO ahorro_futuro (id_cuenta_futuro, id_cuenta_principal, id_usuario)
                     VALUES (?, ?, ?)'
                );
                $future->execute([$idCuenta, $principalId, $currentUser['id_usuario']]);
            }
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }

        Response::json([
            'id_cuenta'     => $idCuenta,
            'numero_cuenta' => $numeroCuenta,
            'saldo'         => $saldoInicial
        ], 201, 'Cuenta aperturada exitosamente');
    }
}
