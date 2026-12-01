<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

$tipo = strtolower(trim((string) ($_GET['tipo'] ?? '')));
$token = strtolower(trim((string) ($_GET['token'] ?? '')));
$linkValido = in_array($tipo, ['atual', 'novo'], true)
    && preg_match('/^[a-f0-9]{64}$/', $token) === 1;

require 'confirmar-email.html.php';