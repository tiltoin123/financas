<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Services\Aut;

if (!Aut::check()) {
    header('Location: ../login/');
    exit;
}

$usuario = Aut::user();
require 'index.html.php';