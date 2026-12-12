<?php

declare(strict_types=1);

$root = require dirname(__DIR__) . '/bootstrap.php';

use App\Core\App;
use App\Core\Request;

App::boot($root)->handle(Request::fromGlobals())->send();
