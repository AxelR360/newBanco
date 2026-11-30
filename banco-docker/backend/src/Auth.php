<?php

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class Auth {
    private static function sessionCookieName(): string {
        return getenv('BANCO_COOKIE_SECURE') === '1' ? '__Host-banco_session' : 'banco_session';
    }

    private static function signingKey(): string {
        $key = getenv('BANCO_JWT_SECRET');
        if (!is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('BANCO_JWT_SECRET debe tener al menos 32 caracteres');
        }
        return $key;
    }

    public static function generateToken(array $payload, int $expirySeconds = 86400): string {
        $payload['iat'] = time();
        $payload['exp'] = time() + $expirySeconds;
        $payload['session_version'] = (int)($payload['session_version'] ?? 0);
        return JWT::encode($payload, self::signingKey(), 'HS256');
    }

    public static function setSessionCookie(string $token, int $maxAge = 86400): void {
        $secure = getenv('BANCO_COOKIE_SECURE') === '1';
        setcookie(self::sessionCookieName(), $token, [
            'expires' => time() + $maxAge,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => $secure ? 'None' : 'Lax',
        ]);
    }

    public static function clearSessionCookie(): void {
        $secure = getenv('BANCO_COOKIE_SECURE') === '1';
        setcookie(self::sessionCookieName(), '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => $secure ? 'None' : 'Lax',
        ]);
    }

    public static function getCurrentUser(): ?array {
        $requestHeaders = function_exists('getallheaders') ? getallheaders() : [];
        $headers = array_change_key_case(is_array($requestHeaders) ? $requestHeaders : [], CASE_LOWER);
        $authorization = $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(\S+)$/iD', $authorization, $matches)) {
            $token = $matches[1];
        } else {
            $token = $_COOKIE[self::sessionCookieName()] ?? '';
            if (!is_string($token) || $token === '') {
                return null;
            }
        }

        $issuer = rtrim(getenv('KEYCLOAK_REALM_URL') ?: 'http://keycloak:8080/realms/banco-digital', '/');
        $defaultIssuers = $issuer . ',http://localhost:8080/realms/banco-digital,http://127.0.0.1:8080/realms/banco-digital';
        $issuers = array_map('trim', explode(',', getenv('KEYCLOAK_ALLOWED_ISSUERS') ?: $defaultIssuers));
        $isRS256 = false;
        try {
            $segments = explode('.', $token);
            $header = json_decode(JWT::urlsafeB64Decode($segments[0]), false, 512, JSON_THROW_ON_ERROR);
            if (($header->alg ?? null) === 'RS256') {
                $isRS256 = true;
                $context = stream_context_create(['http' => ['timeout' => 5, 'follow_location' => 0]]);
                $jwks = @file_get_contents($issuer . '/protocol/openid-connect/certs', false, $context);
                if ($jwks === false) {
                    return null;
                }
                $keys = JWK::parseKeySet(json_decode($jwks, true, 512, JSON_THROW_ON_ERROR), 'RS256');
                $claims = JWT::decode($token, array_filter($keys, fn(Key $key) => $key->getAlgorithm() === 'RS256'));
                $allowedClients = ['banco-frontend', 'nexobank-digital', 'software-central'];
                $clientValid = in_array($claims->azp ?? null, $allowedClients, true);
                if (!in_array($claims->iss ?? null, $issuers, true)
                    || !$clientValid
                    || !in_array('banco-api', (array)($claims->aud ?? []), true)
                    || !is_string($claims->sub ?? null)) {
                    return null;
                }
                $column = 'keycloak_id';
                $identity = $claims->sub;
            } else {
                $claims = JWT::decode($token, new Key(self::signingKey(), 'HS256'));
                $column = 'id_usuario';
                $identity = $claims->id_usuario ?? null;
            }
            if (!isset($claims->exp) || !$identity) {
                return null;
            }
        } catch (Exception $error) {
            return null;
        }

        $db = Database::getConnection();
        if ($isRS256) {
            $stmt = $db->prepare(
                "SELECT id_usuario, username, rol, id_cliente, keycloak_id, session_version FROM usuarios
                 WHERE keycloak_id = :identity AND estado = 'ACTIVO'
                 LIMIT 1"
            );
            $stmt->execute(['identity' => $identity]);
            $user = $stmt->fetch();
        } else {
            $stmt = $db->prepare(
                "SELECT id_usuario, username, rol, id_cliente, session_version FROM usuarios
                 WHERE {$column} = :identity AND estado = 'ACTIVO'"
            );
            $stmt->execute(['identity' => $identity]);
            $user = $stmt->fetch();
        }

        if (!$user || ($user['rol'] === 'CLIENTE' && !$user['id_cliente'])) {
            return null;
        }
        if (!$isRS256 && (int)($claims->session_version ?? 0) !== (int)$user['session_version']) {
            return null;
        }
        return $user;
    }

   public static function requireAuth(array $allowedRoles = []): array {
    $user = self::getCurrentUser();

    if (!$user) {
        Response::error(
            'No autenticado. Token JWT requerido o expirado.',
            401
        );
    }

    if ($user['rol'] === 'INTEROPERABILIDAD' &&
        !in_array('INTEROPERABILIDAD', $allowedRoles, true)) {

        Response::error(
            'Acceso no permitido para interoperabilidad',
            403
        );
    }

    if ($allowedRoles &&
        !in_array($user['rol'], $allowedRoles, true)) {

        Response::error(
            'Acceso denegado para este rol',
            403
        );
    }

    return $user;
}
}
