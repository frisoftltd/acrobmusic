<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Email + password login with a per-IP throttle.
 * Unknown email and wrong password give the same message and take similar time.
 */
final class Auth
{
    public const MAX_FAILURES = 5;
    public const WINDOW_MINUTES = 15;
    public const BAD_CREDENTIALS = 'Email or password is incorrect.';
    public const LOCKED = 'Too many failed sign-in attempts. Try again in 15 minutes.';

    private const SESSION_KEY = 'uid';

    private Closure $clock;
    /** @var array<string,mixed>|null */
    private ?array $user = null;

    public function __construct(
        private readonly Session $session,
        private readonly UserStore $users,
        ?callable $clock = null
    ) {
        $this->clock = $clock !== null
            ? Closure::fromCallable($clock)
            : static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function now(): DateTimeImmutable
    {
        return ($this->clock)();
    }

    /**
     * @param string $identifier an email address (contains @) or a username
     */
    public function attempt(string $identifier, string $password, string $ip): AuthResult
    {
        $typed = trim($identifier);
        $key = strtolower($typed);
        $now = $this->now();

        $since = $now->modify('-' . self::WINDOW_MINUTES . ' minutes');
        if ($this->users->countFailures($ip, $since) >= self::MAX_FAILURES) {
            return new AuthResult(false, self::LOCKED, true);
        }

        // A username can never contain @, so the two kinds of identifier cannot collide.
        $row = str_contains($key, '@')
            ? $this->users->findByEmail($key)
            : $this->users->findByUsername($key);
        // Always run one password_verify so a missing account costs the same time as a wrong password.
        $hash = $row['password_hash'] ?? password_hash('not-a-real-password', PASSWORD_DEFAULT);
        $valid = password_verify($password, $hash) && $row !== null;

        if (!$valid) {
            $this->users->recordAttempt($ip, $typed, false, $now);
            return new AuthResult(false, self::BAD_CREDENTIALS);
        }

        $this->session->regenerate();
        $this->session->set(self::SESSION_KEY, $row['id']);
        $this->users->recordAttempt($ip, $typed, true, $now);
        $this->users->touchLogin($row['id'], $now);
        $this->user = null;
        return new AuthResult(true);
    }

    /** @return array{id:int,email:string,display_name:string,timezone:string}|null */
    public function user(): ?array
    {
        if ($this->user !== null) {
            return $this->user;
        }
        $id = $this->session->get(self::SESSION_KEY);
        if (!is_int($id)) {
            return null;
        }
        $user = $this->users->findById($id);
        if ($user === null) {
            $this->session->remove(self::SESSION_KEY);
            return null;
        }
        return $this->user = $user;
    }

    public function logout(): void
    {
        $this->user = null;
        $this->session->destroy();
    }
}
