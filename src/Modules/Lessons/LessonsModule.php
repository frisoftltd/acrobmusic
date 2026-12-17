<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

use App\Core\Module;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Services;

/** The lesson engine (build step 6): lesson list, lesson pages, section progress and completion. */
final class LessonsModule implements Module
{
    private const FLASH = 'lesson_flash';

    public function __construct(private readonly ?LessonsRepository $repository = null)
    {
    }

    public function register(Router $router, Services $services): void
    {
        $service = new LessonsService($this->repository ?? new PdoLessonsRepository($services->db));

        $router->get('/lessons', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            return $services->page($request, 'lessons/index', ['title' => 'Lessons', 'x' => $service->index((int) $user['id'])]);
        });

        $router->get('/lessons/{slug}', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $page = $service->page((int) $user['id'], $params['slug']);
            if ($page === null) {
                return $services->page($request, 'errors/404', ['title' => 'Not found'], 404);
            }
            $flash = $services->session->get(self::FLASH);
            $services->session->remove(self::FLASH);
            $flash = is_array($flash) && ($flash['slug'] ?? null) === $params['slug'] ? $flash : null;
            return $services->page($request, 'lessons/lesson', [
                'title' => $page['lesson']['title'],
                'x' => $page,
                'flash' => $flash,
                'styles' => ['/assets/css/coach-panel.css'],
                'scripts' => ['/assets/js/modules/lesson-page.js', '/assets/js/modules/coach-panel.js'],
            ]);
        });

        $router->post('/lessons/{slug}/sections', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $kind = $request->post['section'] ?? '';
            $done = ($request->post['done'] ?? '1') !== '0';
            $anchor = is_string($kind) ? $service->markSection((int) $user['id'], $params['slug'], $kind, $done) : null;
            if ($anchor === null) {
                return Response::text('Not Found', 404);
            }
            return Response::redirect('/lessons/' . rawurlencode($params['slug']) . '#' . $anchor);
        });

        $router->post('/lessons/{slug}/complete', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $result = $service->complete((int) $user['id'], $params['slug'], $request->post);
            if ($result === null) {
                return Response::text('Not Found', 404);
            }
            $services->session->set(self::FLASH, $result + ['slug' => $params['slug']]);
            return Response::redirect('/lessons/' . rawurlencode($params['slug']) . '#s-self-assessment');
        });
    }

    public function nav(): ?array
    {
        return ['label' => 'Lessons', 'path' => '/lessons'];
    }
}
