<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Services\Aut;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Functions::printJson(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}
if (!Aut::check()) {
    Functions::printJson(['success' => false, 'message' => 'Sessão expirada. Recarregue a página.']);
    exit;
}

try {
    Aut::user()->cancelarAlteracaoEmail();
    Functions::printJson(['success' => true, 'message' => 'Alteração de e-mail cancelada.']);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Não foi possível cancelar a alteração.']);
}