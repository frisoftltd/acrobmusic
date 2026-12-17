<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Core\Module;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Services;
use App\Modules\Lessons\LessonFile;
use App\Modules\Lessons\Markdown;
use App\Modules\Lessons\WidgetHtml;
use App\Modules\Lessons\Widgets;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** The AI tutor (build step 8): conversations with Claude, theory through the app's own engine, draft lessons. */
final class TutorModule implements Module
{
    private const FLASH = 'tutor_flash';
    public const CSS = '/assets/css/tutor.css';

    /** @param (Closure():DateTimeImmutable)|null $clock */
    public function __construct(
        private readonly ?TutorRepository $repository = null,
        private readonly ?TutorClient $client = null,
        private readonly ?Closure $clock = null,
    ) {
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function register(Router $router, Services $services): void
    {
        $repo = $this->repository ?? new PdoTutorRepository($services->db);
        $config = $services->config;
        $lazy = null;
        // Built on first use, so pages that never touch the tutor never load its reference data.
        $service = static function () use (&$lazy, $repo, $config): TutorService {
            if ($lazy === null) {
                // TUTOR_ENGINE=local (the default) is the built-in coach: no AI model, nothing leaves the server.
                // TUTOR_ENGINE=claude uses the Anthropic API and needs ANTHROPIC_API_KEY.
                if (strtolower(trim((string) $config->get('TUTOR_ENGINE', 'local'))) !== 'claude') {
                    $lazy = new TutorService($repo, new LocalCoach($repo->catalog()), UsageGuard::fromConfig($repo, $config), LocalCoach::MODEL);
                    return $lazy;
                }
                $key = (string) $config->get('ANTHROPIC_API_KEY', '');
                $client = $key !== '' ? new AnthropicTutorClient($key, 300.0) : null;
                $model = trim((string) $config->get('ANTHROPIC_MODEL', '')) ?: 'claude-opus-5-5';
                $effort = (string) $config->get('TUTOR_EFFORT', 'medium');
                $lazy = new TutorService($repo, $client, UsageGuard::fromConfig($repo, $config), $model,
                    in_array($effort, ['low', 'medium', 'high', 'xhigh', 'max'], true) ? $effort : 'medium');
            }
            return $lazy;
        };
        if ($this->client !== null) {
            $lazy = new TutorService($repo, $this->client, UsageGuard::fromConfig($repo, $config));
        }
        $flash = static function () use ($services): ?array {
            $f = $services->session->get(self::FLASH);
            $services->session->remove(self::FLASH);
            return is_array($f) ? $f : null;
        };
        $page = function (Request $request, array $user, ?int $id) use ($services, $service, $flash, $repo): Response {
            $x = $service()->page($user, $id, $this->now());
            if ($x === null) {
                return $services->page($request, 'errors/404', ['title' => 'Not found'], 404);
            }
            $context = null;
            if ($id === null) {
                $slug = $request->query['lesson'] ?? null;
                $sid = $request->query['session'] ?? null;
                if (is_string($slug) && ($l = $repo->lessonBySlug($slug)) !== null) {
                    $context = ['type' => 'lesson', 'ref' => $l['slug'], 'label' => 'About the lesson “' . $l['title'] . '”'];
                } elseif (is_string($sid) && ctype_digit($sid) && ($s = $repo->practiceSession((int) $user['id'], (int) $sid)) !== null) {
                    $context = ['type' => 'practice_session', 'ref' => (string) $s['id'], 'label' => 'About your practice session on ' . $s['session_date']];
                }
            }
            return $services->page($request, 'tutor/index', [
                'title' => $x['conversation']['title'] ?? 'Tutor',
                'styles' => [self::CSS],
                'scripts' => ['/assets/js/modules/lesson-page.js', '/assets/js/modules/tutor-page.js'],
                'x' => $x,
                'context' => $context,
                'flash' => $flash(),
            ]);
        };

        $router->get('/tutor', function (Request $request) use ($services, $page): Response {
            $user = $services->auth->user();
            return $user === null ? Response::redirect('/login') : $page($request, $user, null);
        });

        $router->get('/tutor/c/{id}', function (Request $request, array $params) use ($services, $page): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            if (!ctype_digit($params['id'])) {
                return $services->page($request, 'errors/404', ['title' => 'Not found'], 404);
            }
            return $page($request, $user, (int) $params['id']);
        });

        $router->post('/tutor/new', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $r = $service()->start($user, self::post($request, 'message'), self::post($request, 'context'), self::post($request, 'ref'));
            if (is_string($r)) {
                $services->session->set(self::FLASH, ['ok' => false, 'message' => $r]);
                return Response::redirect('/tutor');
            }
            return Response::redirect('/tutor/c/' . $r . '#latest');
        });

        $router->post('/tutor/c/{id}/send', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            if (!ctype_digit($params['id'])) {
                return Response::text('Not Found', 404);
            }
            $error = $service()->send($user, (int) $params['id'], self::post($request, 'message'));
            if ($error !== null) {
                $services->session->set(self::FLASH, ['ok' => false, 'message' => $error]);
            }
            return Response::redirect('/tutor/c/' . (int) $params['id'] . '#latest');
        });

        // One step of a reply, for the page script. Answers JSON.
        $router->post('/tutor/c/{id}/step', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::json(['state' => 'error', 'error' => 'Sign in again.'], 401);
            }
            if (!ctype_digit($params['id'])) {
                return Response::json(['state' => 'error', 'error' => 'Not found'], 404);
            }
            self::releaseSession();
            @set_time_limit(330);
            $r = $service()->step($user, (int) $params['id'], $this->now());
            return Response::json($r);
        });

        // The coach panel on lesson and practice session pages (JSON for coach-panel.js).
        $router->get('/tutor/panel', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::json(['error' => 'Sign in again.'], 401);
            }
            $q = static fn (string $k): string => is_string($request->query[$k] ?? null) ? (string) $request->query[$k] : '';
            $c = $q('c');
            $p = $service()->panel($user, $q('context'), $q('ref'), ctype_digit($c) ? (int) $c : null);
            return Response::json([
                'conversation' => $p['conversation'],
                'href' => $p['conversation'] !== null ? '/tutor/c/' . $p['conversation'] . '#latest' : null,
                'pending' => $p['pending'],
                'html' => $services->view->render('tutor/panel_turns', ['turns' => $p['turns'], 'local' => $p['local']]),
                'widgets' => (object) $p['widgets'],
            ]);
        });

        // A question from the panel: starts a conversation about the page, or continues the given one.
        $router->post('/tutor/panel/ask', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::json(['error' => 'Sign in again.'], 401);
            }
            $c = self::post($request, 'conversation');
            if (ctype_digit($c)) {
                $error = $service()->send($user, (int) $c, self::post($request, 'message'));
                $id = (int) $c;
            } else {
                $r = $service()->start($user, self::post($request, 'message'), self::post($request, 'context'), self::post($request, 'ref'));
                [$id, $error] = is_int($r) ? [$r, null] : [null, $r];
            }
            if ($error !== null) {
                return Response::json(['error' => $error], 422);
            }
            return Response::json(['conversation' => $id, 'step' => '/tutor/c/' . $id . '/step']);
        });

        // The whole reply in one request, for browsers without JavaScript.
        $router->post('/tutor/c/{id}/run', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            if (!ctype_digit($params['id'])) {
                return Response::text('Not Found', 404);
            }
            @set_time_limit(900);
            $r = $service()->run($user, (int) $params['id'], $this->now());
            if ($r['state'] === 'error') {
                $services->session->set(self::FLASH, ['ok' => false, 'message' => $r['error'] ?? 'The tutor did not finish.']);
            }
            return Response::redirect('/tutor/c/' . (int) $params['id'] . '#latest');
        });

        $router->post('/tutor/c/{id}/delete', function (Request $request, array $params) use ($services, $repo): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $ok = ctype_digit($params['id']) && $repo->deleteConversation((int) $user['id'], (int) $params['id']);
            $services->session->set(self::FLASH, ['ok' => $ok, 'message' => $ok ? 'Conversation deleted.' : 'That conversation does not exist.']);
            return Response::redirect('/tutor');
        });

        $router->get('/tutor/drafts', function (Request $request) use ($services, $repo, $flash): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            return $services->page($request, 'tutor/drafts', [
                'title' => 'Draft lessons',
                'styles' => [self::CSS],
                'drafts' => $repo->drafts((int) $user['id']),
                'flash' => $flash(),
            ]);
        });

        $router->get('/tutor/drafts/{id}', function (Request $request, array $params) use ($services, $repo, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $d = ctype_digit($params['id']) ? $repo->draft((int) $user['id'], (int) $params['id']) : null;
            if ($d === null) {
                return $services->page($request, 'errors/404', ['title' => 'Not found'], 404);
            }
            $catalog = $service()->toolbox()->theoryCatalog();
            $widgets = [];
            $render = static function (string $name, array $attrs) use (&$widgets, $catalog): string {
                try {
                    $model = Widgets::build($name, $attrs, $catalog);
                } catch (InvalidArgumentException $e) {
                    return '<p class="empty">This diagram could not be drawn: ' . e($e->getMessage()) . '</p>';
                }
                $n = count($widgets);
                $widgets[] = $model;
                return WidgetHtml::render($n, $model);
            };
            $sections = [];
            foreach (LessonFile::SECTIONS as $kind => $heading) {
                if (isset($d['sections'][$kind])) {
                    $sections[] = ['heading' => $heading, 'html' => Markdown::render($d['sections'][$kind], $render)];
                }
            }
            $folder = self::contentFolder($d['track']);
            return $services->page($request, 'tutor/draft', [
                'title' => $d['title'] . ' (draft)',
                'styles' => [self::CSS],
                'scripts' => ['/assets/js/modules/lesson-page.js'],
                'd' => $d,
                'sections' => $sections,
                'widgets' => $widgets,
                'tuning' => $catalog->tuning,
                'suggestedPath' => 'content/' . $folder . '/' . $d['file_slug'] . '.md',
            ]);
        });

        $router->post('/tutor/drafts/{id}/delete', function (Request $request, array $params) use ($services, $repo): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $ok = ctype_digit($params['id']) && $repo->deleteDraft((int) $user['id'], (int) $params['id']);
            $services->session->set(self::FLASH, ['ok' => $ok, 'message' => $ok ? 'Draft deleted.' : 'That draft does not exist.']);
            return Response::redirect('/tutor/drafts');
        });
    }

    public function nav(): ?array
    {
        return ['label' => 'Tutor', 'path' => '/tutor'];
    }

    /** The content/ folder that already holds lessons of this track, else one named after the track. */
    private static function contentFolder(string $track): string
    {
        foreach (glob(dirname(__DIR__, 3) . '/content/*/*.md') ?: [] as $file) {
            $head = (string) file_get_contents($file, false, null, 0, 600);
            if (preg_match('/^track:\s*' . preg_quote($track, '/') . '\s*$/m', $head) === 1) {
                return basename(dirname($file));
            }
        }
        return $track;
    }

    private static function post(Request $request, string $key): string
    {
        $v = $request->post[$key] ?? '';
        return is_string($v) ? $v : '';
    }

    /** Lets other pages of the same browser load while a step waits for the API (PHP locks the session). */
    private static function releaseSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
