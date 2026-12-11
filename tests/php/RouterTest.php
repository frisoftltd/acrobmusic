<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testMatchesStaticAndParameterRoutes(): void
    {
        $router = new Router();
        $router->get('/ping', fn () => Response::text('pong'));
        $router->get('/lessons/{id}', fn ($req, array $p) => Response::text('lesson ' . $p['id']));

        $this->assertSame('pong', $router->dispatch(new Request('GET', '/ping'))->body);
        $this->assertSame('lesson 42', $router->dispatch(new Request('GET', '/lessons/42'))->body);
    }

    public function testUnknownPathIs404(): void
    {
        $this->assertSame(404, (new Router())->dispatch(new Request('GET', '/nope'))->status);
    }

    public function testWrongMethodIs405(): void
    {
        $router = new Router();
        $router->get('/ping', fn () => Response::text('pong'));
        $this->assertSame(405, $router->dispatch(new Request('POST', '/ping'))->status);
    }

    public function testParameterDoesNotCrossSlashes(): void
    {
        $router = new Router();
        $router->get('/lessons/{id}', fn () => Response::text('x'));
        $this->assertSame(404, $router->dispatch(new Request('GET', '/lessons/1/2'))->status);
    }
}
