<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Core\EmailException;
use Services\LimiteReenvioEmailException;
use Services\RedefinicaoSenha;

$respostaNeutra = [
    'success' => true,
    'message' => 'Se houver uma conta ativa associada a este e-mail, enviaremos um link para redefinir a senha.',
];

try {
    $dados = json_decode(file_get_contents('php://input'), true);
    $email = trim((string) ($dados['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Informe um e-mail válido.');
    }

    (new RedefinicaoSenha())->solicitar($email);
    $resposta = $respostaNeutra;
} catch (LimiteReenvioEmailException $e) {
    $resposta = $respostaNeutra;
} catch (InvalidArgumentException $e) {
    $resposta = ['success' => false, 'message' => $e->getMessage()];
} catch (EmailException $e) {
    error_log($e->getMessage());
    $resposta = [
        'success' => false,
        'message' => 'Não foi possível enviar o e-mail agora. Tente novamente mais tarde.',
    ];
} catch (Throwable $e) {
    error_log($e->getMessage());
    $resposta = [
        'success' => false,
        'message' => 'Não foi possível processar a solicitação.',
    ];
}

Functions::printJson($resposta);