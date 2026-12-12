<?php

declare(strict_types=1);

namespace App\Core;

/** A feature area. Enabled modules are listed in config/modules.php. */
interface Module
{
    public function register(Router $router, Services $services): void;

    /** @return array{label:string,path:string}|null Null = no navigation entry. */
    public function nav(): ?array;
}
