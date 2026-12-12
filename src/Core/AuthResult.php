<?php

declare(strict_types=1);

namespace App\Core;

final class AuthResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly string $message = '',
        public readonly bool $locked = false
    ) {
    }
}
