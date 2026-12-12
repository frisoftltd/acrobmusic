<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Wires config, services and modules together, checks CSRF on every POST,
 * and turns exceptions into 500 responses.
 */
final class App
{
    public readonly Router $router;
    /** @var Module[] */
    private array $modules = [];

    /** @param array<int,class-string<Module>|Module> $moduleClasses module class names, or ready-made instances (used by tests) */
    public function __construct(
        private readonly Config $config,
        private readonly Services $services,
        array $moduleClasses = []
    ) {
        $this->router = new Router();
        $this->router->get('/health', fn (): Response => $this->health());
        $this->router->get('/', fn (): Response => $this->home());
        $this->router->get('/login', fn (Request $r): Response => $this->loginForm($r));
        $this->router->post('/login', fn (Request $r): Response => $this->login($r));
        $this->router->post('/logout', fn (): Response => $this->logout());

        $nav = [];
        foreach ($moduleClasses as $class) {
            $module = $class instanceof Module ? $class : new $class();
            $module->register($this->router, $services);
            $this->modules[] = $module;
            $entry = $module->nav();
            if ($entry !== null) {
                $nav[] = $entry;
            }
        }
        $services->setNav($nav);
    }

    public static function boot(string $root): self
    {
        $config = Config::fromFile($root . '/.env');
        $db = new Db($config);
        $secure = str_starts_with((string) $config->get('APP_URL', ''), 'https');
        $services = new Services(
            $config,
            $db,
            new NativeSession($secure),
            new PdoUserStore($db),
            $root . '/templates'
        );
        $modules = is_file($root . '/config/modules.php') ? require $root . '/config/modules.php' : [];
        return new self($config, $services, $modules);
    }

    public function handle(Request $request): Response
    {
        try {
            if ($request->method === 'POST' && !$this->services->csrf->check($request)) {
                return Response::text('Bad Request', 400);
            }
            return $this->router->dispatch($request);
        } catch (Throwable $e) {
            error_log((string) $e);
            return Response::text(
                $this->config->isLocal() ? $e->getMessage() : 'Server error',
                500
            );
        }
    }

    private function home(): Response
    {
        return Response::redirect($this->services->auth->user() !== null ? '/dashboard' : '/login');
    }

    private function loginForm(Request $request): Response
    {
        if ($this->services->auth->user() !== null) {
            return Response::redirect('/dashboard');
        }
        return $this->services->page($request, 'auth/login', ['title' => 'Sign in', 'error' => null, 'identifier' => '']);
    }

    private function login(Request $request): Response
    {
        $identifier = $request->post['identifier'] ?? '';
        $password = $request->post['password'] ?? '';
        $identifier = is_string($identifier) ? $identifier : '';
        $password = is_string($password) ? $password : '';

        $result = $this->services->auth->attempt($identifier, $password, $request->ip);
        if ($result->ok) {
            return Response::redirect('/dashboard');
        }
        return $this->services->page(
            $request,
            'auth/login',
            ['title' => 'Sign in', 'error' => $result->message, 'identifier' => $identifier],
            $result->locked ? 429 : 401
        );
    }

    private function logout(): Response
    {
        $this->services->auth->logout();
        return Response::redirect('/login');
    }

    private function health(): Response
    {
        try {
            $ok = $this->services->db->ping();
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
