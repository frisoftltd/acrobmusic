<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Reads settings from a .env file. Real environment variables win over the file.
 */
final class Config
{
    /** @param array<string,string> $values */
    public function __construct(private array $values = [])
    {
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            return new self();
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException("Cannot read {$path}");
        }
        return new self(self::parse($lines));
    }

    /**
     * @param string[] $lines
     * @return array<string,string>
     */
    public static function parse(array $lines): array
    {
        $values = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if (!preg_match('/^[A-Z_][A-Z0-9_]*$/i', $key)) {
                continue;
            }
            $values[$key] = self::unquote(trim($value));
        }
        return $values;
    }

    private static function unquote(string $value): string
    {
        $len = strlen($value);
        if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
            return substr($value, 1, -1);
        }
        return $value;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $env = getenv($key);
        if ($env !== false) {
            return $env;
        }
        return $this->values[$key] ?? $default;
    }

    /** Returns the value, or throws when it is missing or empty. */
    public function require(string $key): string
    {
        $value = $this->get($key);
        if ($value === null || $value === '') {
            throw new RuntimeException("Missing required setting {$key}");
        }
        return $value;
    }

    public function isLocal(): bool
    {
        return $this->get('APP_ENV', 'production') === 'local';
    }
}
