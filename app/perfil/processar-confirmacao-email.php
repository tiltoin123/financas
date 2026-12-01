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
    $tipo = strtolower(trim((string) ($dados['tipo'] ?? '')));
    $token = strtolower(trim((string) ($dados['token'] ?? '')));
    if (!in_array($tipo, ['atual', 'novo'], true) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        Functions::printJson(['success' => false, 'message' => 'O link é inválido, expirou ou já foi utilizado.']);
        exit;
    }
    $ok = Usuario::confirmarAlteracaoEmail($tipo, hash('sha256', $token), new DateTimeImmutable('now'));
    Functions::printJson([
        'success' => $ok,
        'message' => $ok
            ? 'Confirmação registrada. A alteração será concluída após a confirmação dos dois endereços.'
            : 'O link é inválido, expirou ou já foi utilizado.',
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Não foi possível confirmar a alteração.']);
}