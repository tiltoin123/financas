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
    $dados = json_decode(file_get_contents('php://input'), true);
    if (!is_array($dados)) {
        throw new InvalidArgumentException('Requisição inválida.');
    }
    $nome = is_scalar($dados['nome'] ?? null) ? (string) $dados['nome'] : '';
    $ok = Aut::user()->alterarNome($nome);
    Functions::printJson(['success' => $ok, 'message' => $ok ? 'Nome atualizado.' : 'Não foi possível atualizar o nome.']);
} catch (InvalidArgumentException $e) {
    Functions::printJson(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Não foi possível atualizar o nome.']);
}