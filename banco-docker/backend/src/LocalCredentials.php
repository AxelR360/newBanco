<?php

class LocalCredentials {
    public static function verify(array $user, string $password): bool {
        if (!empty($user['password_hash'])) {
            return password_verify($password, $user['password_hash']);
        }

        return false;
    }

    public static function validPassword(string $password): bool {
        return preg_match('/\A.{12,}\z/us', $password) === 1
            && strlen($password) <= 72
            && !str_contains($password, "\0");
    }
}
