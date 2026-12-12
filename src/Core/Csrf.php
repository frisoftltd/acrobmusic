<?php

declare(strict_types=1);

namespace App\Core;

/** One random token per session, sent as a hidden form field named _csrf. */
final class Csrf
{
    public const FIELD = '_csrf';
    private const KEY = 'csrf_token';

    public function __construct(private readonly Session $session)
    {
        require_once __DIR__ . "/functions.php";
    }

    public function token(): string
    {
        $token = $this->session->get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::KEY, $token);
        }
        return $token;
    }

    /** Hidden input to place inside every POST form. */
    public function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . e($this->token()) . '">';
    }

    public function check(Request $request): bool
    {
        $expected = $this->session->get(self::KEY);
        $given = $request->post[self::FIELD] ?? null;
        return is_string($expected) && $expected !== '' && is_string($given)
            && hash_equals($expected, $given);
    }
}
