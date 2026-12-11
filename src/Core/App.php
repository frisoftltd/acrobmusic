<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Wires config, database and router together and turns exceptions into 500 responses.
 */
final class App
{
    public readonly Router $router;

    public function __construct(private readonly Config $config, private readonly Db $db)
    {
        $this->router = new Router();
        $this->router->get('/health', fn (): Response => $this->health());
    }

    public static function boot(string $root): self
    {
        $config = Config::fromFile($root . '/.env');
        return new self($config, new Db($config));
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->router->dispatch($request);
        } catch (Throwable $e) {
            error_log((string) $e);
            return Response::text(
                $this->config->isLocal() ? $e->getMessage() : 'Server error',
                500
            );
        }
    }

    private function health(): Response
    {
        try {
            $ok = $this->db->ping();
        } catch (Throwable $e) {
            error_log('health: database check failed: ' . $e->getMessage());
            $ok = false;
        }
        return Response::json(
            ['status' => $ok ? 'ok' : 'error', 'php' => PHP_VERSION, 'database' => $ok ? 'ok' : 'error'],
            $ok ? 200 : 503
        );
    }
}
