<?php

declare(strict_types=1);

namespace Services;

use Core\Config;
use Core\Email;
use Core\Usuario;
use DateTimeImmutable;
use DomainException;

class ValidacaoEmail
{
    public function __construct(
        private readonly Email $email = new Email(),
        private readonly ?DateTimeImmutable $agora = null
    ) {
    }

    public function enviarParaNovoCadastro(Usuario $usuario): void
    {
        $this->gerarPersistirEEnviar($usuario);
    }

    public function reenviar(string $email): bool
    {
        $usuario = Usuario::buscarPorEmail($email);

        if ($usuario === null || $usuario->emailEstaValidado()
            || !in_array($usuario->getStatus(), [Usuario::STATUS_ATIVO, Usuario::STATUS_PENDENTE], true)) {
            return false;
        }

        $this->validarIntervalo($usuario);
        $this->gerarPersistirEEnviar($usuario);

        return true;
    }

    public function validarToken(string $token): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }

        $tokenHash = hash('sha256', $token);
        $usuario = Usuario::buscarPorTokenEmail($tokenHash);

        if ($usuario === null || $usuario->emailEstaValidado()
            || !in_array($usuario->getStatus(), [Usuario::STATUS_ATIVO, Usuario::STATUS_PENDENTE], true)) {
            return false;
        }

        $expiracao = $usuario->getEmailTokenExpiracao();
        if ($expiracao === null || $expiracao <= $this->agora()) {
            return false;
        }

        return $usuario->validarEmailPorToken($tokenHash, $this->agora());
    }

    private function gerarPersistirEEnviar(Usuario $usuario): void
    {
        if ($usuario->emailEstaValidado()
            || !in_array($usuario->getStatus(), [Usuario::STATUS_ATIVO, Usuario::STATUS_PENDENTE], true)) {
            throw new DomainException('Somente usuários com e-mail não validado podem receber a validação.');
        }

        $token = bin2hex(random_bytes(32));
        $expiracao = $this->agora()->modify('+' . $this->ttlMinutos() . ' minutes');
        $usuario->definirTokenEmail(hash('sha256', $token), $expiracao);

        $link = $this->linkValidacao($token);
        $conteudo = '<p>Olá, ' . htmlspecialchars($usuario->getNome(), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '.</p>'
            . '<p>Confirme seu endereço de e-mail para acessar sua conta:</p>'
            . '<p><a href="' . htmlspecialchars($link, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '">Validar meu e-mail</a></p>'
            . '<p>Este link expira em ' . $this->ttlMinutos() . ' minutos.</p>';

        $this->email->enviar(
            $usuario->getEmail(),
            'Valide seu e-mail',
            $conteudo,
            true,
            $usuario->getNome(),
            "Valide seu e-mail acessando: {$link}"
        );
    }

    private function validarIntervalo(Usuario $usuario): void
    {
        $expiracao = $usuario->getEmailTokenExpiracao();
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

    private function linkValidacao(string $token): string
    {
        $base = rtrim((string) Config::get('APP_URL', ''), '/');
        if ($base === '') {
            throw new DomainException('APP_URL é obrigatório para enviar a validação de e-mail.');
        }

        return $base . '/app/cadastro/validar-email.php?token=' . rawurlencode($token);
    }

    private function agora(): DateTimeImmutable
    {
        return $this->agora ?? new DateTimeImmutable('now');
    }

    private function ttlMinutos(): int
    {
        return $this->configuracaoPositiva('EMAIL_VALIDATION_TTL_MINUTES', 1440);
    }

    private function intervaloReenvioSegundos(): int
    {
        return $this->configuracaoPositiva('EMAIL_VALIDATION_RESEND_INTERVAL_SECONDS', 300);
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