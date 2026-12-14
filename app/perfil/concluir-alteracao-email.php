<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Services\Aut;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Functions::printJson(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}
if (!Aut::check()) {
    Functions::printJson(['success' => false, 'message' => 'Sessão expirada. A troca não foi realizada.']);
    exit;
}

try {
    $dados = json_decode(file_get_contents('php://input'), true);
    $chave = strtolower(trim((string) ($dados['completionKey'] ?? '')));
    if (preg_match('/^[a-f0-9]{64}$/', $chave) !== 1) {
        throw new InvalidArgumentException('Esta tela não possui autorização para concluir a troca. Cancele e solicite novamente.');
    }
    $novoEmail = Aut::user()->concluirAlteracaoEmail(hash('sha256', $chave), new DateTimeImmutable('now'));
    if ($novoEmail === null) {
        Functions::printJson(['success' => false, 'message' => 'O novo e-mail ainda não foi validado, a solicitação expirou ou esta não é a tela que iniciou a troca.']);
        exit;
    }
    unset($_SESSION['user_id'], $_SESSION['auth_version']);
    Functions::printJson([
        'success' => true,
        'email' => $novoEmail,
        'message' => 'Novo e-mail validado e alteração concluída. Entre novamente usando o novo endereço.',
    ]);
} catch (InvalidArgumentException | DomainException $e) {
    Functions::printJson(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Não foi possível concluir a alteração de e-mail.']);
}