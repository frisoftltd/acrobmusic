<?php

declare(strict_types=1);

namespace App\Modules\Progressions;

use App\Core\Module;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Services;

/** Progressions in any key with chord diagrams and playback (build step 5). Needs a signed-in user. */
final class ProgressionsModule implements Module
{
    public function __construct(private readonly ?ProgressionsRepository $repository = null)
    {
    }

    public function register(Router $router, Services $services): void
    {
        $service = new ProgressionsService($this->repository ?? new PdoProgressionsRepository($services->db));

        $router->get('/progressions', function (Request $request) use ($services, $service): Response {
            if ($services->auth->user() === null) {
                return Response::redirect('/login');
            }
            return $services->page($request, 'progressions/index', [
                'title' => 'Progressions',
                'g' => $service->page($request->query),
                'scripts' => ['/assets/js/modules/progressions-page.js'],
            ]);
        });
    }

    public function nav(): ?array
    {
        return ['label' => 'Progressions', 'path' => '/progressions'];
    }
}
