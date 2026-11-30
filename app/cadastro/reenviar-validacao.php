<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Core\EmailException;
use Services\LimiteReenvioEmailException;
use Services\ValidacaoEmail;

$resposta = [
    'success' => true,
    'message' => 'Se houver uma conta pendente para este e-mail, enviaremos um novo link de validação.',
];

try {
    $dados = json_decode(file_get_contents('php://input'), true);
    $email = trim((string) ($dados['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Informe um e-mail válido.');
    }

    (new ValidacaoEmail())->reenviar($email);
} catch (LimiteReenvioEmailException $e) {
    $minutos = max(1, (int) ceil($e->getSegundosRestantes() / 60));
    $resposta = [
        'success' => false,
        'message' => "Aguarde aproximadamente {$minutos} minuto(s) antes de solicitar novamente.",
    ];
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