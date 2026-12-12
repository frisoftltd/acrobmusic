<?php

declare(strict_types=1);

if (!function_exists('e')) {
    /** Escapes a value for HTML output (text and quoted attributes). */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('asset')) {
    /**
     * URL of a file under public/ with a content version, e.g. "/assets/css/app.css?v=3f2a9c1b0d".
     * The web server caches static files for a long time, so the URL must change when the file does.
     * Falls back to the plain path when the file is missing.
     */
    function asset(string $path, ?string $publicDir = null): string
    {
        static $cache = [];
        $dir = $publicDir ?? dirname(__DIR__, 2) . '/public';
        $file = $dir . '/' . ltrim($path, '/');
        $key = $file . '|' . (is_file($file) ? (string) filemtime($file) : '');
        if (!array_key_exists($key, $cache)) {
            $hash = is_file($file) ? sha1_file($file) : false;
            $cache[$key] = $hash === false ? $path : $path . '?v=' . substr($hash, 0, 10);
        }
        return $cache[$key];
    }
}
