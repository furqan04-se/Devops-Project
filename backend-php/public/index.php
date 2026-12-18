<?php

declare(strict_types=1);

use App\App;
use App\Http\Request;

require __DIR__ . '/../vendor/autoload.php';

App::fromEnvironment()->handle(Request::fromGlobals())->send();
