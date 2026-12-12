<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    public readonly string $method;
    public readonly string $path;

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $post
     * @param array<string,string> $cookies
     */
    public function __construct(
        string $method,
        string $uri,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $cookies = [],
        public readonly string $ip = '',
        public readonly bool $isHttps = false
    ) {
        $this->method = strtoupper($method);
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? rawurldecode($path) : '/';
        $this->path = $path === '/' ? '/' : '/' . trim($path, '/');
    }

    public static function fromGlobals(): self
    {
        $https = $_SERVER['HTTPS'] ?? '';
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $_SERVER['REQUEST_URI'] ?? '/',
            $_GET,
            $_POST,
            $_COOKIE,
            // REMOTE_ADDR only: X-Forwarded-For is client-controlled and is not trusted.
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            $https !== '' && $https !== 'off'
        );
    }
}
