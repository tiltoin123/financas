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

// Texto do JSON; qualquer coisa que não seja valor simples vira string vazia
$campo = fn(string $nome): string => is_scalar($dados[$nome] ?? null) ? trim((string) $dados[$nome]) : '';

try {
    // 0 = lançamento novo; qualquer outro valor precisa ser um inteiro positivo.
    $id = filter_var($dados['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

    if ($id === false) {
        throw new InvalidArgumentException('Lançamento inválido.');
    }

    // 0 devolve um lançamento novo; um id que não seja do usuário logado lança exceção.
    $lancamento = new Lancamento($id, $usuario->id);

    // Cada atribuição é validada pela própria classe
    $lancamento->nome          = $campo('nome');
    $lancamento->descricao     = $campo('descricao');
    $lancamento->categoriaId   = $campo('categoria_id') !== '' ? (int) $campo('categoria_id') : null;
    $lancamento->periodicidade = $campo('periodicidade');
    $lancamento->dataInicio    = $campo('data_inicio');
    $lancamento->dataFim       = $campo('data_fim') !== '' ? $campo('data_fim') : null;
    $lancamento->definirValor($campo('tipo'), $campo('valor'));

    $lancamento->salvar();

    Functions::printJson(['success' => true, 'message' => 'Lançamento salvo.']);
} catch (InvalidArgumentException | DomainException $e) {
    // Dado inválido, id que não é do usuário, mês fechado, fora do hardcap
    Functions::printJson(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Erro ao salvar o lançamento.']);
}
