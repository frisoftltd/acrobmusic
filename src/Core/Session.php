<?php

declare(strict_types=1);

namespace App\Core;

interface Session
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    /** New session id, same data (call after login to prevent session fixation). */
    public function regenerate(): void;

    /** Removes all data and the session itself. */
    public function destroy(): void;
}
