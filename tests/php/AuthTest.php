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
        $this->store->addUser(7, 'alex@example.com', 'correct horse battery', 'Alex', 'Africa/Kigali', 'alex_g');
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

    public function testAnIdentifierWithAtSignIsLookedUpByEmail(): void
    {
        $this->auth->attempt('Alex@Example.com', 'correct horse battery', '10.0.0.1');
        $this->assertSame(['email:alex@example.com'], $this->store->lookups);
    }

    public function testAnIdentifierWithoutAtSignIsLookedUpByUsername(): void
    {
        $this->auth->attempt('alex_g', 'correct horse battery', '10.0.0.1');
        $this->assertSame(['username:alex_g'], $this->store->lookups);
    }

    public function testRightPasswordWithAUsernameLogsIn(): void
    {
        $result = $this->auth->attempt('alex_g', 'correct horse battery', '10.0.0.1');
        $this->assertTrue($result->ok);
        $this->assertSame(7, $this->auth->user()['id']);
        $this->assertSame(1, $this->session->regenerations);
    }

    public function testUsernameMatchIsCaseInsensitiveAndTrimmed(): void
    {
        $this->assertTrue($this->auth->attempt('  ALEX_G ', 'correct horse battery', '10.0.0.1')->ok);
        $this->assertSame(['username:alex_g'], $this->store->lookups);
    }

    public function testUnknownUsernameAndWrongPasswordGiveTheSameMessage(): void
    {
        $unknown = $this->auth->attempt('nobody_here', 'nope', '10.0.0.1');
        $wrong = $this->auth->attempt('alex_g', 'nope', '10.0.0.1');
        $wrongEmail = $this->auth->attempt('alex@example.com', 'nope', '10.0.0.1');

        $this->assertFalse($unknown->ok);
        $this->assertSame($wrong->message, $unknown->message);
        $this->assertSame($wrongEmail->message, $unknown->message);
        $this->assertSame(Auth::BAD_CREDENTIALS, $unknown->message);
        $this->assertFalse($unknown->locked);
        $this->assertNull($this->auth->user());
    }

    public function testAUsernameCannotBeUsedToReachAnEmailAccount(): void
    {
        // The email local part is not a username unless that user chose it as one.
        $this->assertFalse($this->auth->attempt('alex', 'correct horse battery', '10.0.0.1')->ok);
    }

    public function testFailedUsernameAttemptsCountTowardsTheIpLock(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->auth->attempt('alex_g', 'bad', '10.0.0.1');
        }
        // The lock applies to every identifier from that IP, email or username.
        $byEmail = $this->auth->attempt('alex@example.com', 'correct horse battery', '10.0.0.1');
        $byName = $this->auth->attempt('alex_g', 'correct horse battery', '10.0.0.1');
        $this->assertTrue($byEmail->locked);
        $this->assertTrue($byName->locked);
        $this->assertCount(5, $this->store->attempts);
    }

    public function testTheTypedIdentifierIsRecordedInTheAttemptLog(): void
    {
        $this->auth->attempt('  Alex_G ', 'bad', '10.0.0.1');
        $this->auth->attempt('Alex@Example.com', 'correct horse battery', '10.0.0.1');
        $this->assertSame('Alex_G', $this->store->attempts[0]['email']);
        $this->assertSame('Alex@Example.com', $this->store->attempts[1]['email']);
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
