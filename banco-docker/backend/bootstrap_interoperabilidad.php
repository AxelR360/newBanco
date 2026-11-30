<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/LocalCredentials.php';
require_once __DIR__ . '/src/Router.php';

$username = 'interoperabilidad';
$password = getenv('BANCO_INTEROP_PASSWORD');

if (getenv('DB_HOST') !== 'mysql') {
    fwrite(STDERR, "Solo se permite el entorno local de pruebas.\n");
    exit(1);
}

if (!is_string($password) ||
    !LocalCredentials::validPassword($password)) {
    fwrite(STDERR, "Contraseña no válida.\n");
    exit(1);
}

$db = null;

try {
    $db = Database::getConnection();

    $database = $db->query(
        "SELECT DATABASE()"
    )->fetchColumn();

    if ($database !== 'banco_digital') {
        throw new RuntimeException('Base incorrecta.');
    }

    $column = $db->query(
        "SHOW COLUMNS FROM usuarios LIKE 'rol'"
    )->fetch();

    if (!$column ||
        !str_contains($column['Type'], "'INTEROPERABILIDAD'")) {
        throw new RuntimeException('El rol no existe.');
    }

    $db->beginTransaction();

    $stmt = $db->prepare(
        "SELECT id_usuario FROM usuarios WHERE username = ?"
    );

    $stmt->execute([$username]);

    if ($stmt->fetch()) {
        throw new RuntimeException('El usuario ya existe.');
    }

    $stmt = $db->prepare(
        "INSERT INTO usuarios
        (keycloak_id, username, rol, id_cliente,
         estado, password_hash, session_version)
        VALUES (?, ?, 'INTEROPERABILIDAD', NULL,
                'ACTIVO', ?, 0)"
    );

    $stmt->execute([
        Router::randomUuid(),
        $username,
        password_hash($password, PASSWORD_DEFAULT)
    ]);

    $db->commit();

    echo "Usuario local creado correctamente.\n";
    echo "Usuario: interoperabilidad\n";
    echo "Rol: INTEROPERABILIDAD\n";
    echo "Estado: ACTIVO\n";

} catch (Throwable $error) {
    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }

    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}