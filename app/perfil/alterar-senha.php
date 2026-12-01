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
    if (!is_array($dados)) throw new InvalidArgumentException('Requisição inválida.');

    $senhaAtual = (string) ($dados['senhaAtual'] ?? '');
    $novaSenha = (string) ($dados['novaSenha'] ?? '');
    $confirmacao = (string) ($dados['confirmacao'] ?? '');
    if ($senhaAtual === '' || $novaSenha === '' || $confirmacao === '') {
        throw new InvalidArgumentException('Preencha todos os campos da senha.');
    }
    if (!hash_equals($novaSenha, $confirmacao)) {
        throw new InvalidArgumentException('As senhas informadas não são iguais.');
    }

    $ok = Aut::user()->alterarSenha($senhaAtual, $novaSenha);
    if ($ok) {
        unset($_SESSION['user_id'], $_SESSION['auth_version']);
    }
    Functions::printJson([
        'success' => $ok,
        'message' => $ok ? 'Senha alterada. Entre novamente com a nova senha.' : 'Não foi possível alterar a senha.',
    ]);
} catch (InvalidArgumentException | DomainException $e) {
    Functions::printJson(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Não foi possível alterar a senha.']);
}