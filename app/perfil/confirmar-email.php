<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

$token = strtolower(trim((string) ($_GET['token'] ?? '')));
$linkValido = preg_match('/^[a-f0-9]{64}$/', $token) === 1;

require 'confirmar-email.html.php';