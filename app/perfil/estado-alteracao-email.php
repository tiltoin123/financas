<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Services\Aut;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Functions::printJson(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}
if (!Aut::check()) {
    Functions::printJson(['success' => false, 'state' => 'sessao_expirada', 'message' => 'Sessão expirada.']);
    exit;
}

try {
    $estado = Aut::user()->estadoAlteracaoEmail(new DateTimeImmutable('now'));
    Functions::printJson(['success' => true, 'state' => $estado]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Não foi possível consultar a alteração.']);
}