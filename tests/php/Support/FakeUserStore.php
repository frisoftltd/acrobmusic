<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\UserStore;
use DateTimeImmutable;

final class FakeUserStore implements UserStore
{
    /** @var array<int,array<string,mixed>> */
    public array $users = [];
    /** @var array<int,array{ip:string,email:?string,ok:bool,at:DateTimeImmutable}> */
    public array $attempts = [];
    /** @var array<int,DateTimeImmutable> */
    public array $logins = [];
    /** @var string[] which lookup ran, e.g. "email:a@b.c" or "username:alex" */
    public array $lookups = [];

    public function addUser(int $id, string $email, string $password, string $name = 'Alex', string $tz = 'Africa/Kigali', ?string $username = null): void
    {
        $this->users[$id] = [
            'id' => $id,
            'email' => $email,
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'display_name' => $name,
            'timezone' => $tz,
        ];
    }

    public function findByEmail(string $email): ?array
    {
        $this->lookups[] = 'email:' . $email;
        foreach ($this->users as $u) {
            if ($u['email'] === $email) {
                return $u;
            }
        }
        return null;
    }

    public function findByUsername(string $username): ?array
    {
        $this->lookups[] = 'username:' . $username;
        foreach ($this->users as $u) {
            if ($u['username'] !== null && $u['username'] === $username) {
                return $u;
            }
        }
        return null;
    }

    public function findById(int $id): ?array
    {
        if (!isset($this->users[$id])) {
            return null;
        }
        $u = $this->users[$id];
        unset($u['password_hash'], $u['username']);
        return $u;
    }

    public function recordAttempt(string $ip, ?string $email, bool $succeeded, DateTimeImmutable $at): void
    {
        $this->attempts[] = ['ip' => $ip, 'email' => $email, 'ok' => $succeeded, 'at' => $at];
    }

    public function countFailures(string $ip, DateTimeImmutable $since): int
    {
        $n = 0;
        foreach ($this->attempts as $a) {
            if ($a['ip'] === $ip && !$a['ok'] && $a['at'] >= $since) {
                $n++;
            }
        }
        return $n;
    }

    public function touchLogin(int $userId, DateTimeImmutable $at): void
    {
        $this->logins[$userId] = $at;
    }
}
