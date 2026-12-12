<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/** Everything Auth needs from storage, so tests can use an in-memory fake. */
interface UserStore
{
    /** @return array{id:int,email:string,password_hash:string,display_name:string,timezone:string}|null */
    public function findByEmail(string $email): ?array;

    /** @return array{id:int,email:string,password_hash:string,display_name:string,timezone:string}|null */
    public function findByUsername(string $username): ?array;

    /** Never includes the password hash. @return array{id:int,email:string,display_name:string,timezone:string}|null */
    public function findById(int $id): ?array;

    public function recordAttempt(string $ip, ?string $email, bool $succeeded, DateTimeImmutable $at): void;

    /** Failed attempts from this IP at or after $since. */
    public function countFailures(string $ip, DateTimeImmutable $since): int;

    public function touchLogin(int $userId, DateTimeImmutable $at): void;
}
