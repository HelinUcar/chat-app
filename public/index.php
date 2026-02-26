<?php

declare(strict_types=1);

/**
 * HTTP entry point. All requests are routed through Slim (see App::create() for routes).
 */
use App\App;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = App::create();
$app->run();
