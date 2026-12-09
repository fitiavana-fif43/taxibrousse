<?php

declare(strict_types=1);

namespace App\Utils;

use flight\Session;

final class CsrfToken
{
    public static function ensure(Session $session): string
    {
        $token = $session->get('csrf_token');
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $session->set('csrf_token', $token);
        }

        return $token;
    }

    public static function isValid(Session $session, string $submitted): bool
    {
        $expected = $session->get('csrf_token');

        return is_string($expected)
            && $expected !== ''
            && $submitted !== ''
            && hash_equals($expected, $submitted);
    }
}
