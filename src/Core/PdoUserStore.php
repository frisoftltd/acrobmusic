<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

final class PdoUserStore implements UserStore
{
    public function __construct(private readonly Db $db)
    {
    }

    private static function utc(DateTimeImmutable $t): string
    {
        return $t->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public function findByEmail(string $email): ?array
    {
        $st = $this->db->pdo()->prepare(
            'SELECT id, email, password_hash, display_name, timezone FROM users WHERE email = :email'
        );
        $st->execute(['email' => $email]);
        $row = $st->fetch();
        return $row === false ? null : $this->normalise($row);
    }

    public function findByUsername(string $username): ?array
    {
        $st = $this->db->pdo()->prepare(
            'SELECT id, email, password_hash, display_name, timezone FROM users WHERE username = :username'
        );
        $st->execute(['username' => $username]);
        $row = $st->fetch();
        return $row === false ? null : $this->normalise($row);
    }

    public function findById(int $id): ?array
    {
        $st = $this->db->pdo()->prepare(
            'SELECT id, email, display_name, timezone FROM users WHERE id = :id'
        );
        $st->execute(['id' => $id]);
        $row = $st->fetch();
        return $row === false ? null : $this->normalise($row);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function normalise(array $row): array
    {
        $row['id'] = (int) $row['id'];
        return $row;
    }

    public function recordAttempt(string $ip, ?string $email, bool $succeeded, DateTimeImmutable $at): void
    {
        $this->db->pdo()->prepare(
            'INSERT INTO login_attempts (ip, email, succeeded, attempted_at)
             VALUES (:ip, :email, :ok, :at)'
        )->execute([
            'ip' => substr($ip, 0, 45),
            'email' => $email === null ? null : substr($email, 0, 190),
            'ok' => $succeeded ? 1 : 0,
            'at' => self::utc($at),
        ]);
    }

    public function countFailures(string $ip, DateTimeImmutable $since): int
    {
        $st = $this->db->pdo()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip = :ip AND succeeded = 0 AND attempted_at >= :since'
        );
        $st->execute(['ip' => substr($ip, 0, 45), 'since' => self::utc($since)]);
        return (int) $st->fetchColumn();
    }

    public function touchLogin(int $userId, DateTimeImmutable $at): void
    {
        $this->db->pdo()->prepare('UPDATE users SET last_login_at = :at WHERE id = :id')
            ->execute(['at' => self::utc($at), 'id' => $userId]);
    }
}
