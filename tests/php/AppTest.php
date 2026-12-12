<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\ArraySession;
use App\Core\Config;
use App\Core\Db;
use App\Core\Request;
use App\Core\Services;
use App\Modules\Dashboard\DashboardModule;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\FakeUserStore;

final class AppTest extends TestCase
{
    private ArraySession $session;
    private FakeUserStore $store;

    protected function setUp(): void
    {
        $this->session = new ArraySession();
        $this->store = new FakeUserStore();
        $this->store->addUser(7, 'alex@example.com', 'correct horse battery', 'Alex', 'Africa/Kigali', 'alex_g');
    }

    /** @param class-string[] $modules */
    private function app(?bool $dbOk = true, string $env = 'production', array $modules = [DashboardModule::class]): App
    {
        $config = new Config(['APP_ENV' => $env]);
        $db = new class ($config, $dbOk) extends Db {
            public function __construct(Config $config, private ?bool $ok)
            {
                parent::__construct($config);
            }

            public function ping(): bool
            {
                if ($this->ok === null) {
                    throw new RuntimeException('secret connection detail');
                }
                return $this->ok;
            }
        };
        $services = new Services($config, $db, $this->session, $this->store, dirname(__DIR__, 2) . '/templates');
        return new App($config, $services, $modules);
    }

    private function token(App $app): string
    {
        // Rendering the login form issues the session's CSRF token.
        $app->handle(new Request('GET', '/login'));
        return (string) $this->session->get('csrf_token');
    }

    private function post(string $uri, array $post, string $ip = '10.0.0.1'): Request
    {
        return new Request('POST', $uri, [], $post, [], $ip);
    }

    public function testHealthOkWhenDatabaseAnswers(): void
    {
        $res = $this->app(true)->handle(new Request('GET', '/health'));
        $this->assertSame(200, $res->status);
        $data = json_decode($res->body, true);
        $this->assertSame('ok', $data['status']);
        $this->assertSame('ok', $data['database']);
        $this->assertSame(PHP_VERSION, $data['php']);
    }

    public function testHealth503WhenDatabaseFailsAndHidesDetail(): void
    {
        $res = $this->app(null)->handle(new Request('GET', '/health'));
        $this->assertSame(503, $res->status);
        $this->assertStringNotContainsString('secret', $res->body);
        $this->assertSame('error', json_decode($res->body, true)['database']);
    }

    public function testUnknownRouteIs404(): void
    {
        $this->assertSame(404, $this->app()->handle(new Request('GET', '/nope'))->status);
    }

    public function testRootRedirectsToLoginWhenLoggedOut(): void
    {
        $res = $this->app()->handle(new Request('GET', '/'));
        $this->assertSame(303, $res->status);
        $this->assertSame('/login', $res->headers['Location']);
    }

    public function testRootRedirectsToDashboardWhenLoggedIn(): void
    {
        $this->session->set('uid', 7);
        $res = $this->app()->handle(new Request('GET', '/'));
        $this->assertSame(303, $res->status);
        $this->assertSame('/dashboard', $res->headers['Location']);
    }

    public function testDashboardWithoutASessionRedirectsToLogin(): void
    {
        $res = $this->app()->handle(new Request('GET', '/dashboard'));
        $this->assertSame(303, $res->status);
        $this->assertSame('/login', $res->headers['Location']);
    }

    public function testLogoutWithoutACsrfTokenIsBadRequest(): void
    {
        $this->session->set('uid', 7);
        $res = $this->app()->handle($this->post('/logout', []));
        $this->assertSame(400, $res->status);
        $this->assertSame(7, $this->session->get('uid'));
    }

    public function testLogoutWithAWrongTokenIsBadRequest(): void
    {
        $app = $this->app();
        $this->token($app);
        $this->assertSame(400, $app->handle($this->post('/logout', ['_csrf' => 'wrong']))->status);
    }

    public function testLogoutWithTheRightTokenEndsTheSession(): void
    {
        $app = $this->app();
        $token = $this->token($app);
        $this->session->set('uid', 7);

        $res = $app->handle($this->post('/logout', ['_csrf' => $token]));

        $this->assertSame(303, $res->status);
        $this->assertSame('/login', $res->headers['Location']);
        $this->assertNull($this->session->get('uid'));
    }

    public function testLoginFormHasACsrfFieldAndSecurityHeaders(): void
    {
        $res = $this->app()->handle(new Request('GET', '/login'));
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('name="_csrf"', $res->body);
        $this->assertStringContainsString('name="identifier"', $res->body);
        $this->assertStringContainsString('Email or username', $res->body);
        $this->assertStringContainsString('type="text"', $res->body);
        $this->assertArrayHasKey('Content-Security-Policy', $res->headers);
        $this->assertSame('no-store', $res->headers['Cache-Control']);
    }

    public function testLoginPostWithoutATokenIsBadRequest(): void
    {
        $res = $this->app()->handle($this->post('/login', ['identifier' => 'alex@example.com', 'password' => 'correct horse battery']));
        $this->assertSame(400, $res->status);
        $this->assertNull($this->session->get('uid'));
    }

    public function testLoginWithTheRightPasswordRedirectsToTheDashboard(): void
    {
        $app = $this->app();
        $token = $this->token($app);
        $res = $app->handle($this->post('/login', [
            '_csrf' => $token, 'identifier' => 'alex@example.com', 'password' => 'correct horse battery',
        ]));
        $this->assertSame(303, $res->status);
        $this->assertSame('/dashboard', $res->headers['Location']);
        $this->assertSame(7, $this->session->get('uid'));
    }

    public function testLoginWithAUsernameRedirectsToTheDashboard(): void
    {
        $app = $this->app();
        $token = $this->token($app);
        $res = $app->handle($this->post('/login', [
            '_csrf' => $token, 'identifier' => 'Alex_G', 'password' => 'correct horse battery',
        ]));
        $this->assertSame(303, $res->status);
        $this->assertSame('/dashboard', $res->headers['Location']);
        $this->assertSame(7, $this->session->get('uid'));
    }

    public function testFailedLoginKeepsWhatWasTypedInTheField(): void
    {
        $app = $this->app();
        $token = $this->token($app);
        $res = $app->handle($this->post('/login', ['_csrf' => $token, 'identifier' => 'alex_g', 'password' => 'nope']));
        $this->assertStringContainsString('value="alex_g"', $res->body);
    }

    public function testLoginWithAWrongPasswordShowsTheGenericMessage(): void
    {
        $app = $this->app();
        $token = $this->token($app);
        $res = $app->handle($this->post('/login', ['_csrf' => $token, 'identifier' => 'alex@example.com', 'password' => 'nope']));
        $this->assertSame(401, $res->status);
        $this->assertStringContainsString('Email or password is incorrect.', $res->body);
        $this->assertNull($this->session->get('uid'));
    }

    public function testSixthFailureFromAnIpIsRefusedWith429(): void
    {
        $app = $this->app();
        $token = $this->token($app);
        $bad = ['_csrf' => $token, 'identifier' => 'alex@example.com', 'password' => 'nope'];
        for ($i = 0; $i < 5; $i++) {
            $app->handle($this->post('/login', $bad));
        }
        $res = $app->handle($this->post('/login', ['password' => 'correct horse battery'] + $bad));
        $this->assertSame(429, $res->status);
        $this->assertStringContainsString('Too many failed sign-in attempts', $res->body);
    }

    public function testModuleNavEntriesAppearOnlyForSignedInUsers(): void
    {
        $this->session->set('uid', 7);
        $app = $this->app(true, 'production', [DashboardModule::class]);
        // Any layout page shows the nav; the login form redirects when signed in, so render via logout form check.
        $services = (new \ReflectionProperty($app, 'services'))->getValue($app);
        $html = $services->page(new Request('GET', '/dashboard'), 'auth/login', ['error' => null, 'identifier' => ''])->body;
        $this->assertStringContainsString('href="/dashboard"', $html);

        $services->auth->logout();
        $html = $services->page(new Request('GET', '/login'), 'auth/login', ['error' => null, 'identifier' => ''])->body;
        $this->assertStringNotContainsString('href="/dashboard"', $html);
    }

    public function testNoModulesMeansNoNavEntries(): void
    {
        $this->session->set('uid', 7);
        $app = $this->app(true, 'production', []);
        $services = (new \ReflectionProperty($app, 'services'))->getValue($app);
        $html = $services->page(new Request('GET', '/x'), 'auth/login', ['error' => null, 'identifier' => ''])->body;
        $this->assertStringNotContainsString('href="/dashboard"', $html);
        $this->assertStringContainsString('Sign out', $html);
    }

    public function testExceptionBecomes500WithoutDetailInProduction(): void
    {
        $app = $this->app();
        $app->router->get('/boom', function (): never {
            throw new RuntimeException('internal detail');
        });
        $prev = ini_set('error_log', sys_get_temp_dir() . '/acrobmusic-test.log');
        try {
            $res = $app->handle(new Request('GET', '/boom'));
        } finally {
            ini_set('error_log', (string) $prev);
        }
        $this->assertSame(500, $res->status);
        $this->assertSame('Server error', $res->body);
    }
}
