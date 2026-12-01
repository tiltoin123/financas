<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Core\Config;
use Core\Email;
use Services\Aut;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Functions::printJson(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}
if (!Aut::check()) {
    Functions::printJson(['success' => false, 'message' => 'Sessão expirada. Recarregue a página.']);
    exit;
}

$usuario = Aut::user();
try {
    $dados = json_decode(file_get_contents('php://input'), true);
    if (!is_array($dados)) throw new InvalidArgumentException('Requisição inválida.');

    $novoEmail = strtolower(trim((string) ($dados['novoEmail'] ?? '')));
    $confirmacao = strtolower(trim((string) ($dados['confirmacaoEmail'] ?? '')));
    $senhaAtual = (string) ($dados['senhaAtual'] ?? '');
    if ($novoEmail === '' || $confirmacao === '' || $senhaAtual === '') {
        throw new InvalidArgumentException('Preencha todos os campos do e-mail.');
    }
    if (!hash_equals($novoEmail, $confirmacao)) {
        throw new InvalidArgumentException('Os e-mails informados não são iguais.');
    }

    $tokenAtual = bin2hex(random_bytes(32));
    $tokenNovo = bin2hex(random_bytes(32));
    $agora = new DateTimeImmutable('now');
    $ttl = filter_var(Config::get('EMAIL_CHANGE_TTL_MINUTES', 30), FILTER_VALIDATE_INT);
    if ($ttl === false || $ttl < 1) throw new DomainException('Configuração de alteração de e-mail inválida.');
    $expiracao = $agora->modify("+{$ttl} minutes");
    $base = rtrim((string) Config::get('APP_URL', ''), '/');
    if ($base === '') throw new DomainException('APP_URL é obrigatório para alterar o e-mail.');

    $usuario->iniciarAlteracaoEmail(
        $novoEmail,
        $senhaAtual,
        hash('sha256', $tokenAtual),
        hash('sha256', $tokenNovo),
        $expiracao,
        $agora
    );

    $linkAtual = $base . '/app/perfil/confirmar-email.php?tipo=atual&token=' . rawurlencode($tokenAtual);
    $linkNovo = $base . '/app/perfil/confirmar-email.php?tipo=novo&token=' . rawurlencode($tokenNovo);
    $email = new Email();

    $email->enviar(
        $usuario->getEmail(),
        'Autorize a alteração do seu e-mail',
        '<p>Olá, ' . htmlspecialchars($usuario->getNome(), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '.</p>'
            . '<p>Autorize a alteração do e-mail da sua conta para ' . htmlspecialchars($novoEmail, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '.</p>'
            . '<p><a href="' . htmlspecialchars($linkAtual, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '">Autorizar alteração</a></p>',
        true,
        $usuario->getNome(),
        "Autorize a alteração acessando: {$linkAtual}"
    );
    $email->enviar(
        $novoEmail,
        'Confirme seu novo e-mail',
        '<p>Confirme este endereço como o novo e-mail da sua conta.</p>'
            . '<p><a href="' . htmlspecialchars($linkNovo, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '">Confirmar novo e-mail</a></p>',
        true,
        $usuario->getNome(),
        "Confirme o novo e-mail acessando: {$linkNovo}"
    );

    Functions::printJson(['success' => true, 'message' => 'Enviamos confirmações para o e-mail atual e para o novo e-mail.']);
} catch (InvalidArgumentException | DomainException $e) {
    Functions::printJson(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    try { $usuario->cancelarAlteracaoEmail(); } catch (Throwable) {}
    error_log($e->getMessage());
    Functions::printJson(['success' => false, 'message' => 'Não foi possível solicitar a alteração do e-mail.']);
}