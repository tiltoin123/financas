<?php

require_once "../../core/bootstrap.php";

use Models\Lancamento;
use Services\Aut;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Functions::printJson(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

$usuario = Aut::user();
if ($usuario === null) {
    Functions::printJson(['success' => false, 'message' => 'Sessão expirada. Recarregue a página.']);
    exit;
}

$dados = json_decode(file_get_contents('php://input'), true);
if (!is_array($dados)) {
    Functions::printJson(['success' => false, 'message' => 'Requisição inválida.']);
    exit;
}

$id = is_scalar($dados['id'] ?? null) ? (int) $dados['id'] : 0;

try {
    $lancamento = Lancamento::buscarPorId($id, $usuario->id);

    if ($lancamento === null) {
        Functions::printJson(['success' => false, 'message' => 'Lançamento não encontrado.']);
        exit;
    }

    // apagar() devolve false quando já existem ocorrências em meses fechados (FK RESTRICT).
    if (!$lancamento->apagar()) {
        Functions::printJson([
            'success' => false,
            'message' => 'Este lançamento já gerou ocorrências em meses fechados e não pode ser apagado.'
        ]);
        exit;
    }

    Functions::printJson(['success' => true, 'message' => 'Lançamento apagado.']);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Erro ao apagar o lançamento.']);
}
