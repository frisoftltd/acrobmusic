<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Lazy PDO connection (utf8mb4, exceptions on error, real prepared statements).
 */
class Db
{
    private ?PDO $pdo = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $this->config->require('DB_HOST'),
                $this->config->get('DB_PORT') ?: '3306',
                $this->config->require('DB_NAME')
            );
            $this->pdo = new PDO(
                $dsn,
                $this->config->require('DB_USER'),
                $this->config->get('DB_PASS') ?? '',
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        }
        return $this->pdo;
    }

    /** True when the database answers a trivial query. */
    public function ping(): bool
    {
        return (int) $this->pdo()->query('SELECT 1')->fetchColumn() === 1;
    }
}
