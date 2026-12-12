<?php

declare(strict_types=1);

namespace App\Modules\Library;

use App\Core\Module;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Services;

/** Pillar and skill pages built from the seeded reference data. Needs a signed-in user. */
final class LibraryModule implements Module
{
    public function __construct(private readonly ?LibraryRepository $repository = null)
    {
    }

    public function register(Router $router, Services $services): void
    {
        $service = new LibraryService($this->repository ?? new PdoLibraryRepository($services->db));

        $router->get('/pillars/{code}', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $page = $service->pillarPage((int) $user['id'], $params['code']);
            if ($page === null) {
                return self::notFound($services, $request);
            }
            return $services->page($request, 'library/pillar', ['title' => $page['pillar']['name'], 'p' => $page]);
        });

        $router->get('/skills/{code}', function (Request $request, array $params) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $page = $service->skillPage((int) $user['id'], $params['code']);
            if ($page === null) {
                return self::notFound($services, $request);
            }
            return $services->page($request, 'library/skill', ['title' => $page['skill']['name'], 'k' => $page]);
        });
    }

    /** No navigation entry: these pages are reached from the dashboard. */
    public function nav(): ?array
    {
        return null;
    }

    private static function notFound(Services $services, Request $request): Response
    {
        return $services->page($request, 'errors/404', ['title' => 'Not found'], 404);
    }
}
