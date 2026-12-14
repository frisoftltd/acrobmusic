<?php

declare(strict_types=1);

namespace App\Modules\Assessments;

use App\Core\Module;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Services;
use Closure;
use DateTimeImmutable;
use DateTimeZone;

/** Tests (build step 9): theory tests, ear tests and playing checks that move skills to Proficient and Mastered. */
final class AssessmentsModule implements Module
{
    private const FLASH = 'tests_flash';
    public const CSS = '/assets/css/tests.css';

    /** @param (Closure():DateTimeImmutable)|null $clock */
    public function __construct(
        private readonly ?AssessmentsRepository $repository = null,
        private readonly ?Closure $clock = null
    ) {
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function register(Router $router, Services $services): void
    {
        $service = new AssessmentsService($this->repository ?? new PdoAssessmentsRepository($services->db));
        $notFound = static fn (Request $request): Response => $services->page($request, 'errors/404', ['title' => 'Not found'], 404);

        $router->get('/tests', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            return $services->page($request, 'tests/index', [
                'title' => 'Tests',
                'styles' => [self::CSS],
                'x' => $service->hub($user, $this->now()),
            ]);
        });

        $router->get('/tests/attempt/{id}', function (Request $request, array $params) use ($services, $service, $notFound): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $page = ctype_digit($params['id']) ? $service->attemptPage($user, (int) $params['id'], $this->now()) : null;
            if ($page === null) {
                return $notFound($request);
            }
            $flash = $services->session->get(self::FLASH);
            $services->session->remove(self::FLASH);
            return $services->page($request, 'tests/attempt', [
                'title' => $page['title'],
                'styles' => [self::CSS],
                'scripts' => ['/assets/js/modules/tests-page.js'],
                'x' => $page,
                'flash' => is_array($flash) && ($flash['attempt'] ?? null) === $page['id'] ? $flash : null,
            ]);
        });

        $router->post('/tests/attempt/{id}', function (Request $request, array $params) use ($services, $service, $notFound): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $r = ctype_digit($params['id']) ? $service->submit($user, (int) $params['id'], $request->post) : null;
            if ($r === null) {
                return $notFound($request);
            }
            $services->session->set(self::FLASH, $r + ['attempt' => (int) $params['id']]);
            return Response::redirect('/tests/attempt/' . (int) $params['id']);
        });

        $router->get('/tests/{code}', function (Request $request, array $params) use ($services, $service, $notFound): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $page = $service->testPage($user, $params['code'], $this->now());
            if ($page === null) {
                return $notFound($request);
            }
            return $services->page($request, 'tests/test', [
                'title' => $page['title'],
                'styles' => [self::CSS],
                'x' => $page,
            ]);
        });

        $router->post('/tests/{code}/start', function (Request $request, array $params) use ($services, $service, $notFound): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $id = $service->start($user, $params['code']);
            return $id === null ? $notFound($request) : Response::redirect('/tests/attempt/' . $id);
        });
    }

    public function nav(): ?array
    {
        return ['label' => 'Tests', 'path' => '/tests'];
    }
}
