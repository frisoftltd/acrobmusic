<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Sign-in names: 3 to 40 characters of letters, digits, dot, underscore and hyphen.
 * Never contains @ (so a username cannot look like an email). Stored lowercase.
 */
final class Username
{
    public const PATTERN = '/^[A-Za-z0-9._-]{3,40}$/D';
    public const RULES = 'Use 3 to 40 letters, digits, dots, underscores or hyphens (no spaces, no @).';

    public static function isValid(string $name): bool
    {
        return preg_match(self::PATTERN, $name) === 1;
    }

    public static function normalise(string $name): string
    {
        return strtolower(trim($name));
    }
}
