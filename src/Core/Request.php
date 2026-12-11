<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    public readonly string $method;
    public readonly string $path;

    /** @param array<string,mixed> $query */
    public function __construct(string $method, string $uri, public readonly array $query = [])
    {
        $this->method = strtoupper($method);
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? rawurldecode($path) : '/';
        $this->path = $path === '/' ? '/' : '/' . trim($path, '/');
    }

    public static function fromGlobals(): self
    {
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $_SERVER['REQUEST_URI'] ?? '/',
            $_GET
        );
    }
}
