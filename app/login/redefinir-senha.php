<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

$token = strtolower(trim((string) ($_GET['token'] ?? '')));
$tokenValido = preg_match('/^[a-f0-9]{64}$/', $token) === 1;

require 'redefinir-senha.html.php';