<?php

declare(strict_types=1);

define('TEST_ROOT', dirname(__DIR__));

require_once TEST_ROOT . '/vendor/autoload.php';
require_once TEST_ROOT . '/core/Autoloader.php';
require_once TEST_ROOT . '/core/Functions.php';

\Core\Autoloader::register('Models\\', TEST_ROOT . '/Models/');
\Core\Autoloader::register('Services\\', TEST_ROOT . '/Services/');
\Core\Autoloader::register('Core\\', TEST_ROOT . '/core/');
\Core\Autoloader::register('Tests\\', TEST_ROOT . '/tests/');