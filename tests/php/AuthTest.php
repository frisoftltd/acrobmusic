<?php

declare(strict_types=1);

namespace Tests;

use App\Core\ArraySession;
use App\Core\Auth;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeUserStore;

final class AuthTest extends TestCase
{
    private DateTimeImmutable $now;
    private FakeUserStore $store;
    private ArraySession $session;
    private Auth $auth;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-12 10:00:00', new DateTimeZone('UTC'));
        $this->store = new FakeUserStore();
        $this->store->addUser(7, 'alex@example.com', 'correct horse battery');
        $this->session = new ArraySession();
        $this->auth = new Auth($this->session, $this->store, fn (): DateTimeImmutable => $this->now);
    }

    public function testRightPasswordLogsInAndRegeneratesTheSession(): void
    {
        $result = $this->auth->attempt('Alex@Example.com ', 'correct horse battery', '10.0.0.1');

        $this->assertTrue($result->ok);
        $this->assertSame(1, $this->session->regenerations);
        $this->assertSame(7, $this->auth->user()['id']);
        $this->assertArrayNotHasKey('password_hash', $this->auth->user());
        $this->assertEquals($this->now, $this->store->logins[7]);
        $this->assertTrue($this->store->attempts[0]['ok']);
    }

    public function testWrongPasswordAndUnknownEmailGiveTheSameMessage(): void
    {
        $wrong = $this->auth->attempt('alex@example.com', 'nope', '10.0.0.1');
        $unknown = $this->auth->attempt('nobody@example.com', 'nope', '10.0.0.1');

        $this->assertFalse($wrong->ok);
        $this->assertFalse($unknown->ok);
        $this->assertSame($wrong->message, $unknown->message);
        $this->assertSame(Auth::BAD_CREDENTIALS, $wrong->message);
        $this->assertFalse($wrong->locked);
        $this->assertNull($this->auth->user());
        $this->assertSame(0, $this->session->regenerations);
    }

    public function testFiveFailuresInFifteenMinutesLockTheIpEvenForTheRightPassword(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->auth->attempt('alex@example.com', 'bad', '10.0.0.1');
        }
        $result = $this->auth->attempt('alex@example.com', 'correct horse battery', '10.0.0.1');

        $this->assertFalse($result->ok);
        $this->assertTrue($result->locked);
        $this->assertSame(Auth::LOCKED, $result->message);
        $this->assertNull($this->auth->user());
        // A refused attempt is not logged again.
        $this->assertCount(5, $this->store->attempts);
    }

    public function testFourFailuresDoNotLock(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->auth->attempt('alex@example.com', 'bad', '10.0.0.1');
        }
        $this->assertTrue($this->auth->attempt('alex@example.com', 'correct horse battery', '10.0.0.1')->ok);
    }

    public function testFailuresOlderThanFifteenMinutesDoNotCount(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->auth->attempt('alex@example.com', 'bad', '10.0.0.1');
        }
        $this->now = $this->now->modify('+16 minutes');
        $this->assertTrue($this->auth->attempt('alex@example.com', 'correct horse battery', '10.0.0.1')->ok);
    }

    public function testFailuresJustInsideTheWindowStillCount(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->auth->attempt('alex@example.com', 'bad', '10.0.0.1');
        }
        $this->now = $this->now->modify('+14 minutes');
        $this->assertTrue($this->auth->attempt('alex@example.com', 'correct horse battery', '10.0.0.1')->locked);
    }

    public function testTheLockIsPerIp(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->auth->attempt('alex@example.com', 'bad', '10.0.0.1');
        }
        $this->assertTrue($this->auth->attempt('alex@example.com', 'correct horse battery', '10.0.0.2')->ok);
    }

    public function testLogoutClearsTheSession(): void
    {
        $this->auth->attempt('alex@example.com', 'correct horse battery', '10.0.0.1');
        $this->auth->logout();
        $this->assertNull($this->auth->user());
        $this->assertNull($this->session->get('uid'));
    }

    public function testSessionOfADeletedUserIsDropped(): void
    {
        $this->session->set('uid', 99);
        $this->assertNull($this->auth->user());
        $this->assertNull($this->session->get('uid'));
    }
}
