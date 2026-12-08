<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Venom\AldoInventoryManagement\Core\Application;

$basePath = dirname(__DIR__);

require $basePath . '/vendor/autoload.php';

Dotenv::createImmutable($basePath)->safeLoad();

$app = Application::boot($basePath);
$response = $app->run();
$response->send();
