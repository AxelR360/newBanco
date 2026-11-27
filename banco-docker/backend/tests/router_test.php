<?php

require_once __DIR__ . '/../src/Router.php';
require_once __DIR__ . '/../src/LocalCredentials.php';

$cases = [
    '0' => null,
    '-1' => null,
    '1.234' => null,
    '10' => '10.00',
    '10.5' => '10.50',
];

foreach ($cases as $input => $expected) {
    $actual = Router::getDecimalAmount($input);
    if ($actual !== $expected) {
        fwrite(STDERR, "Monto inválido: {$input}\n");
        exit(1);
    }
}

$passwordCases = [
    str_repeat('a', 11) => false,
    str_repeat('a', 12) => true,
    str_repeat('a', 73) => false,
    str_repeat('ñ', 12) => true,
    str_repeat('😀', 4) => false,
];

foreach ($passwordCases as $password => $expected) {
    if (LocalCredentials::validPassword($password) !== $expected) {
        fwrite(STDERR, "Política de contraseña inválida para longitud Unicode.\n");
        exit(1);
    }
}

$nulPassword = str_repeat('a', 11) . "\0";
if (LocalCredentials::validPassword($nulPassword)) {
    fwrite(STDERR, "La contraseña no debe aceptar bytes NUL.\n");
    exit(1);
}

$uuid = Router::randomUuid();
if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid)) {
    fwrite(STDERR, "UUID inválido\n");
    exit(1);
}

fwrite(STDOUT, "Router tests passed\n");
