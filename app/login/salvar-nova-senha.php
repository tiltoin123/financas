<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Services\RedefinicaoSenha;

try {
    $dados = json_decode(file_get_contents('php://input'), true);
    if (!is_array($dados)) {
        throw new InvalidArgumentException('Requisição inválida.');
    }

    $token = strtolower(trim((string) ($dados['token'] ?? '')));
    $senha = (string) ($dados['senha'] ?? '');
    $confirmacao = (string) ($dados['confirmacao'] ?? '');

    if ($senha === '' || $confirmacao === '') {
        throw new InvalidArgumentException('Preencha e confirme a nova senha.');
    }
    if (!hash_equals($senha, $confirmacao)) {
        throw new InvalidArgumentException('As senhas informadas não são iguais.');
    }

    $redefinido = (new RedefinicaoSenha())->redefinir($token, $senha);
    $resposta = $redefinido
        ? ['success' => true, 'message' => 'Senha redefinida com sucesso. Você já pode entrar no sistema.']
        : ['success' => false, 'message' => 'O link de redefinição é inválido ou expirou. Solicite um novo link.'];
} catch (InvalidArgumentException $e) {
    $mensagem = str_starts_with($e->getMessage(), 'Senha inválida')
        ? $e->getMessage()
        : 'Não foi possível redefinir a senha.';
    $resposta = ['success' => false, 'message' => $mensagem];
} catch (Throwable $e) {
    error_log($e->getMessage());
    $resposta = ['success' => false, 'message' => 'Não foi possível redefinir a senha.'];
}

Functions::printJson($resposta);