<?php

declare(strict_types=1);

namespace App\Modules\Fretboard;

use App\Core\Module;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Services;

/** The interactive fretboard (build step 4). Needs a signed-in user. */
final class FretboardModule implements Module
{
    public function __construct(private readonly ?FretboardRepository $repository = null)
    {
    }

    public function register(Router $router, Services $services): void
    {
        $service = new FretboardService($this->repository ?? new PdoFretboardRepository($services->db));

        $router->get('/fretboard', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $page = $service->page((int) $user['id'], $request->query);
            return $services->page($request, 'fretboard/index', [
                'title' => 'Fretboard',
                'f' => $page,
                'scripts' => ['/assets/js/modules/fretboard-page.js'],
            ]);
        });

        // Saves tuning, fret count, label mode and left-handed view to the user's row (CSRF is checked by App).
        $router->post('/fretboard/settings', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::json(['ok' => false, 'error' => 'Not signed in'], 401);
            }
            $error = $service->saveSettings((int) $user['id'], $request->post);
            return $error === null ? Response::json(['ok' => true]) : Response::json(['ok' => false, 'error' => $error], 422);
        });
    }

    public function nav(): ?array
    {
        return ['label' => 'Fretboard', 'path' => '/fretboard'];
    }
}
