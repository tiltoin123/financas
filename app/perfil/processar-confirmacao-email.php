<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Core\Usuario;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Functions::printJson(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

try {
    $dados = json_decode(file_get_contents('php://input'), true);
    if (!is_array($dados)) throw new InvalidArgumentException('Requisição inválida.');
    $token = strtolower(trim((string) ($dados['token'] ?? '')));
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        Functions::printJson(['success' => false, 'message' => 'O link é inválido, expirou ou já foi utilizado.']);
        exit;
    }
    $ok = Usuario::confirmarNovoEmail(hash('sha256', $token), new DateTimeImmutable('now'));
    Functions::printJson([
        'success' => $ok,
        'message' => $ok
            ? 'Novo e-mail validado. Volte para a página Minha conta para concluir a alteração.'
            : 'O link é inválido, expirou ou já foi utilizado.',
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Não foi possível confirmar a alteração.']);
}