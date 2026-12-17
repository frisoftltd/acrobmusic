<?php

declare(strict_types=1);

namespace App\Modules\Practice;

use App\Core\Module;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Services;
use Closure;
use DateTimeImmutable;
use DateTimeZone;

/** Practice planner and tracking (build step 7): the weekly plan, timed sessions, logging and history. */
final class PracticeModule implements Module
{
    private const FLASH = 'practice_flash';
    public const CSS = '/assets/css/practice.css';

    /** @param (Closure():DateTimeImmutable)|null $clock */
    public function __construct(
        private readonly ?PracticeRepository $repository = null,
        private readonly ?Closure $clock = null
    ) {
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function register(Router $router, Services $services): void
    {
        $service = new PracticeService($this->repository ?? new PdoPracticeRepository($services->db));
        $flash = static function () use ($services): ?array {
            $f = $services->session->get(self::FLASH);
            $services->session->remove(self::FLASH);
            return is_array($f) ? $f : null;
        };

        $router->get('/practice', function (Request $request) use ($services, $service, $flash): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            return $services->page($request, 'practice/index', [
                'title' => 'Practice',
                'styles' => [self::CSS],
                'x' => $service->overview($user, $this->now()),
                'flash' => $flash(),
            ]);
        });

        $router->post('/practice/plan', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $error = $service->savePlan((int) $user['id'], $request->post['days'] ?? [], PracticeService::today($user, $this->now()));
            $services->session->set(self::FLASH, $error === null
                ? ['ok' => true, 'message' => 'Practice days saved.']
                : ['ok' => false, 'message' => $error]);
            return Response::redirect('/practice' . ($error === null ? '' : '#plan'));
        });

        $router->post('/practice/week', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $which = $request->post['week'] ?? null;
            $reset = ($request->post['reset'] ?? '') === '1';
            $error = $service->saveWeek($user, $this->now(), $which, $request->post['days'] ?? [], $reset);
            $what = $which === 'next' ? 'Next week' : 'This week';
            $services->session->set(self::FLASH, $error === null
                ? ['ok' => true, 'message' => $reset
                    ? $what . ' is back to your usual days.'
                    : ($which === 'next'
                        ? 'Next week\'s days are saved. Your usual days stay as they are.'
                        : 'This week\'s days are saved. The sessions still owed this week are shared out over the days left.')]
                : ['ok' => false, 'message' => $error]);
            return Response::redirect('/practice#weeks');
        });

        $router->post('/practice/today', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $id = $service->extraDay($user, $this->now());
            return Response::redirect($id === null ? '/practice' : '/practice/session/' . $id);
        });

        $router->get('/practice/session/{id}', function (Request $request, array $params) use ($services, $service, $flash): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $page = ctype_digit($params['id']) ? $service->sessionPage((int) $user['id'], (int) $params['id']) : null;
            if ($page === null) {
                return $services->page($request, 'errors/404', ['title' => 'Not found'], 404);
            }
            $f = $flash();
            return $services->page($request, 'practice/session', [
                'title' => $page['title'],
                'styles' => [self::CSS, '/assets/css/coach-panel.css'],
                'x' => $page,
                'flash' => is_array($f) && ($f['session'] ?? null) === $page['id'] ? $f : null,
                'scripts' => ['/assets/js/modules/practice-page.js', '/assets/js/modules/lesson-page.js', '/assets/js/modules/coach-panel.js'],
            ]);
        });

        $router->post('/practice/session/{id}/start', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::json(['ok' => false], 401);
            }
            $ok = ctype_digit($params['id']) && $service->start((int) $user['id'], (int) $params['id']);
            return Response::json(['ok' => $ok], $ok ? 200 : 404);
        });

        $router->post('/practice/session/{id}/finish', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $result = ctype_digit($params['id']) ? $service->finish((int) $user['id'], (int) $params['id'], $request->post, $this->now()) : null;
            if ($result === null) {
                return Response::text('Not Found', 404);
            }
            $services->session->set(self::FLASH, $result + ['session' => (int) $params['id']]);
            return Response::redirect('/practice/session/' . (int) $params['id'] . '#log');
        });

        $router->post('/practice/session/{id}/known', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $r = ctype_digit($params['id']) ? $service->markKnown((int) $user['id'], (int) $params['id'], $request->post['known_item'] ?? null) : null;
            if ($r === null) {
                return Response::text('Not Found', 404);
            }
            $services->session->set(self::FLASH, [
                'ok' => true, 'session' => (int) $params['id'], 'changes' => [],
                'message' => $r['skill'] . ' is now at ' . $r['level'] . '. The planner will give it short refreshers instead of full practice.',
            ]);
            return Response::redirect('/practice/session/' . (int) $params['id']);
        });

        $router->post('/practice/ear', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::json(['ok' => false], 401);
            }
            $r = $service->earAnswer((int) $user['id'], $request->post);
            return $r === null ? Response::json(['ok' => false], 422) : Response::json(['ok' => true] + $r);
        });
    }

    public function nav(): ?array
    {
        return ['label' => 'Practice', 'path' => '/practice'];
    }
}
