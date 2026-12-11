<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\Config;
use App\Core\Db;
use App\Core\Request;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AppTest extends TestCase
{
    private function app(?bool $dbOk, string $env = 'production'): App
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
        return new App($config, $db);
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
        $this->assertSame(404, $this->app(true)->handle(new Request('GET', '/'))->status);
    }

    public function testExceptionBecomes500WithoutDetailInProduction(): void
    {
        $app = $this->app(true);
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
