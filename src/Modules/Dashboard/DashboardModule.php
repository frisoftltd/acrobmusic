<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Module;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Services;
use DateTimeImmutable;
use DateTimeZone;

/** Read-only overview of the learner's progress. */
final class DashboardModule implements Module
{
    public function register(Router $router, Services $services): void
    {
        $service = new DashboardService(new PdoDashboardRepository($services->db));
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
