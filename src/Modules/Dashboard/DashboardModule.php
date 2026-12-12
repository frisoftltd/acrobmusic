<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Module;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Services;
use App\Modules\Library\LibraryRepository;
use App\Modules\Library\PdoLibraryRepository;
use DateTimeImmutable;
use DateTimeZone;

/** Read-only overview of the learner's progress. */
final class DashboardModule implements Module
{
    public function __construct(
        private readonly ?DashboardRepository $dashboard = null,
        private readonly ?LibraryRepository $library = null
    ) {
    }

    public function register(Router $router, Services $services): void
    {
        $service = new DashboardService(
            $this->dashboard ?? new PdoDashboardRepository($services->db),
            $this->library ?? new PdoLibraryRepository($services->db)
        );
        $router->get('/dashboard', function (Request $request) use ($services, $service): Response {
            $user = $services->auth->user();
            if ($user === null) {
                return Response::redirect('/login');
            }
            $model = $service->build($user, new DateTimeImmutable('now', new DateTimeZone('UTC')));
            return $services->page($request, 'dashboard/index', ['title' => 'Dashboard', 'd' => $model]);
        });
    }

    public function nav(): ?array
    {
        return ['label' => 'Dashboard', 'path' => '/dashboard'];
    }
}
