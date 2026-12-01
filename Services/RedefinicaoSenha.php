<?php

declare(strict_types=1);

namespace Services;

use Core\Config;
use Core\Email;
use DateTimeImmutable;
use DomainException;
use Models\Usuario;

class RedefinicaoSenha
{
    public function __construct(
        private readonly Email $email = new Email(),
        private readonly ?DateTimeImmutable $agora = null
    ) {
    }

    public function solicitar(string $email): bool
    {
        $usuario = Usuario::buscarPorEmail($email);

        if ($usuario === null || $usuario->getStatus() !== Usuario::STATUS_ATIVO) {
            return false;
        }

        $this->validarIntervalo($usuario);

        $token = bin2hex(random_bytes(32));
        $expiracao = $this->agora()->modify('+' . $this->ttlMinutos() . ' minutes');
        $usuario->definirTokenRedefinicaoSenha(hash('sha256', $token), $expiracao);

        $link = $this->linkRedefinicao($token);
        $conteudo = '<p>Olá, ' . htmlspecialchars($usuario->getNome(), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '.</p>'
            . '<p>Recebemos uma solicitação para redefinir a senha da sua conta.</p>'
            . '<p><a href="' . htmlspecialchars($link, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '">Redefinir minha senha</a></p>'
            . '<p>Este link expira em ' . $this->ttlMinutos() . ' minutos.</p>'
            . '<p>Se você não fez esta solicitação, ignore este e-mail.</p>';

        $this->email->enviar(
            $usuario->getEmail(),
            'Redefinição de senha',
            $conteudo,
            true,
            $usuario->getNome(),
            "Redefina sua senha acessando: {$link}"
        );

        return true;
    }

    public function redefinir(string $token, string $senha): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }

        $tokenHash = hash('sha256', $token);
        $usuario = Usuario::buscarPorTokenRedefinicaoSenha($tokenHash);

        if ($usuario === null || $usuario->getStatus() !== Usuario::STATUS_ATIVO) {
            return false;
        }

        $expiracao = $usuario->getSenhaResetTokenExpiracao();
        if ($expiracao === null || $expiracao <= $this->agora()) {
            return false;
        }

        return $usuario->redefinirSenhaPorToken($tokenHash, $senha, $this->agora());
    }

    private function validarIntervalo(Usuario $usuario): void
    {
        $expiracao = $usuario->getSenhaResetTokenExpiracao();
        if ($expiracao === null) {
            return;
        }

        $geradoEm = $expiracao->modify('-' . $this->ttlMinutos() . ' minutes');
        $permitidoEm = $geradoEm->modify('+' . $this->intervaloReenvioSegundos() . ' seconds');
        $restante = $permitidoEm->getTimestamp() - $this->agora()->getTimestamp();

        if ($restante > 0) {
            throw new LimiteReenvioEmailException($restante);
        }
    }

    private function linkRedefinicao(string $token): string
    {
        $base = rtrim((string) Config::get('APP_URL', ''), '/');
        if ($base === '') {
            throw new DomainException('APP_URL é obrigatório para enviar a redefinição de senha.');
        }

        return $base . '/app/login/redefinir-senha.php?token=' . rawurlencode($token);
    }

    private function agora(): DateTimeImmutable
    {
        return $this->agora ?? new DateTimeImmutable('now');
    }

    private function ttlMinutos(): int
    {
        return $this->configuracaoPositiva('PASSWORD_RESET_TTL_MINUTES', 30);
    }

    private function intervaloReenvioSegundos(): int
    {
        return $this->configuracaoPositiva('PASSWORD_RESET_RESEND_INTERVAL_SECONDS', 300);
    }

    private function configuracaoPositiva(string $chave, int $padrao): int
    {
        $valor = filter_var(Config::get($chave, $padrao), FILTER_VALIDATE_INT);
        if ($valor === false || $valor < 1) {
            throw new DomainException("{$chave} deve ser um inteiro positivo.");
        }

        return $valor;
    }
}