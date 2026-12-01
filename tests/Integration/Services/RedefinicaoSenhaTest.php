<?php

declare(strict_types=1);

namespace Tests\Integration\Services;

use Core\EmailException;
use DateTimeImmutable;
use InvalidArgumentException;
use Models\Usuario;
use PHPUnit\Framework\TestCase;
use Services\Aut;
use Services\LimiteReenvioEmailException;
use Services\RedefinicaoSenha;
use Tests\Support\DatabaseTestEnvironment;
use Tests\Support\FakeEmail;

final class RedefinicaoSenhaTest extends TestCase
{
    private const SENHA_ANTIGA = 'Senha@123';
    private const SENHA_NOVA = 'NovaSenha@456';

    private DateTimeImmutable $agora;
    private DatabaseTestEnvironment $database;

    protected function setUp(): void
    {
        parent::setUp();
        $this->database = new DatabaseTestEnvironment();
        $this->database->setUp();
        $this->agora = new DateTimeImmutable('2026-11-30 12:00:00');
    }

    protected function tearDown(): void
    {
        try {
            $this->database->tearDown();
        } finally {
            parent::tearDown();
        }
    }

    public function testSolicitacaoGeraTokenHasheadoComExpiracaoEEnviaLink(): void
    {
        $usuario = $this->novoUsuarioAtivo();
        $email = new FakeEmail();

        self::assertTrue((new RedefinicaoSenha($email, $this->agora))->solicitar($usuario->getEmail()));

        $token = $this->tokenEnviado($email);
        $linha = $this->database->linhaUsuario($usuario->id);

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        self::assertSame(hash('sha256', $token), $linha['senha_reset_token_hash']);
        self::assertNotSame($token, $linha['senha_reset_token_hash']);
        self::assertSame('2026-11-30 12:30:00', $linha['senha_reset_token_expiracao']);
        self::assertCount(1, $email->mensagens);
    }

    public function testTokenValidoTrocaSenhaLimpaTokenEImpedeReutilizacao(): void
    {
        [$usuario, $email, $servico] = $this->usuarioComToken();
        $token = $this->tokenEnviado($email);

        self::assertTrue($servico->redefinir($token, self::SENHA_NOVA));

        $linha = $this->database->linhaUsuario($usuario->id);
        self::assertTrue(password_verify(self::SENHA_NOVA, $linha['senha']));
        self::assertFalse(password_verify(self::SENHA_ANTIGA, $linha['senha']));
        self::assertNull($linha['senha_reset_token_hash']);
        self::assertNull($linha['senha_reset_token_expiracao']);
        self::assertSame(1, (int) $linha['auth_version']);
        self::assertFalse($servico->redefinir($token, 'OutraSenha@789'));
    }

    public function testLoginAceitaSomenteNovaSenhaDepoisDaRedefinicao(): void
    {
        [$usuario, $email, $servico] = $this->usuarioComToken();
        $token = $this->tokenEnviado($email);

        self::assertTrue($servico->redefinir($token, self::SENHA_NOVA));
        self::assertFalse(Aut::login($usuario->getEmail(), self::SENHA_ANTIGA));
        self::assertTrue(Aut::login($usuario->getEmail(), self::SENHA_NOVA));
    }

    public function testRedefinicaoInvalidaSessaoAnterior(): void
    {
        [$usuario, $email, $servico] = $this->usuarioComToken();
        $token = $this->tokenEnviado($email);

        self::assertTrue(Aut::login($usuario->getEmail(), self::SENHA_ANTIGA));
        self::assertSame(0, (int) $_SESSION['auth_version']);

        self::assertTrue($servico->redefinir($token, self::SENHA_NOVA));
        self::assertNull(Aut::user());
        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertArrayNotHasKey('auth_version', $_SESSION);
    }

    public function testRejeitaTokenInvalidoExpiradoENoInstanteDaExpiracao(): void
    {
        self::assertFalse(
            (new RedefinicaoSenha(new FakeEmail(), $this->agora))->redefinir(str_repeat('a', 64), self::SENHA_NOVA)
        );

        foreach (['2026-11-30 11:59:59', '2026-11-30 12:00:00'] as $expiracao) {
            [$usuario, $email] = $this->usuarioComToken();
            $token = $this->tokenEnviado($email);
            $this->database->pdo()->prepare(
                'UPDATE usuarios SET senha_reset_token_expiracao = :expiracao WHERE id = :id'
            )->execute([':expiracao' => $expiracao, ':id' => $usuario->id]);

            self::assertFalse(
                (new RedefinicaoSenha(new FakeEmail(), $this->agora))->redefinir($token, self::SENHA_NOVA),
                "Token deveria ser rejeitado com expiração {$expiracao}"
            );
        }
    }

    public function testNovaSolicitacaoInvalidaTokenAnterior(): void
    {
        [$usuario, $email] = $this->usuarioComToken();
        $tokenAnterior = $this->tokenEnviado($email);
        $this->permitirReenvio($usuario->id);

        $novoEmail = new FakeEmail();
        $servico = new RedefinicaoSenha($novoEmail, $this->agora);
        self::assertTrue($servico->solicitar($usuario->getEmail()));
        $novoToken = $this->tokenEnviado($novoEmail);

        self::assertNotSame($tokenAnterior, $novoToken);
        self::assertFalse($servico->redefinir($tokenAnterior, self::SENHA_NOVA));
        self::assertTrue($servico->redefinir($novoToken, self::SENHA_NOVA));
    }

    public function testLimitaSolicitacoesExcessivas(): void
    {
        [$usuario] = $this->usuarioComToken();

        $this->expectException(LimiteReenvioEmailException::class);
        $this->expectExceptionMessage('Aguarde');

        (new RedefinicaoSenha(new FakeEmail(), $this->agora))->solicitar($usuario->getEmail());
    }

    public function testContaInexistenteOuNaoAtivaNaoRecebeEmail(): void
    {
        $email = new FakeEmail();
        $servico = new RedefinicaoSenha($email, $this->agora);

        self::assertFalse($servico->solicitar('inexistente@example.test'));

        foreach ([Usuario::STATUS_PENDENTE, Usuario::STATUS_BLOQUEADO, Usuario::STATUS_INATIVO] as $status) {
            $usuario = new Usuario(
                null,
                'Usuário Teste',
                "status-{$status}@example.test",
                self::SENHA_ANTIGA,
                false,
                $status
            );
            $usuario->salvar();
            self::assertFalse($servico->solicitar($usuario->getEmail()));
        }

        self::assertCount(0, $email->mensagens);
    }

    public function testRejeitaNovaSenhaForaDaPoliticaSemConsumirToken(): void
    {
        [$usuario, $email, $servico] = $this->usuarioComToken();
        $token = $this->tokenEnviado($email);

        try {
            $servico->redefinir($token, 'fraca');
            self::fail('Era esperada uma InvalidArgumentException.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Senha inválida', $e->getMessage());
        }

        self::assertNotNull($this->database->linhaUsuario($usuario->id)['senha_reset_token_hash']);
        self::assertTrue($servico->redefinir($token, self::SENHA_NOVA));
    }

    public function testFalhaNoEnvioMantemTokenParaNovaTentativa(): void
    {
        $usuario = $this->novoUsuarioAtivo();
        $email = new FakeEmail();
        $email->falha = new EmailException('SMTP indisponível.');

        try {
            (new RedefinicaoSenha($email, $this->agora))->solicitar($usuario->getEmail());
            self::fail('Era esperada uma falha de envio.');
        } catch (EmailException $e) {
            self::assertSame('SMTP indisponível.', $e->getMessage());
        }

        $linha = $this->database->linhaUsuario($usuario->id);
        self::assertNotNull($linha['senha_reset_token_hash']);
        self::assertNotNull($linha['senha_reset_token_expiracao']);

        $this->permitirReenvio($usuario->id);
        $novoEmail = new FakeEmail();
        self::assertTrue(
            (new RedefinicaoSenha($novoEmail, $this->agora))->solicitar($usuario->getEmail())
        );
        self::assertCount(1, $novoEmail->mensagens);
    }

    private function novoUsuarioAtivo(): Usuario
    {
        $usuario = new Usuario(
            null,
            'Usuário Teste',
            'ativo-' . bin2hex(random_bytes(4)) . '@example.test',
            self::SENHA_ANTIGA
        );
        $usuario->salvar();

        return $usuario;
    }

    /** @return array{Usuario, FakeEmail, RedefinicaoSenha} */
    private function usuarioComToken(): array
    {
        $usuario = $this->novoUsuarioAtivo();
        $email = new FakeEmail();
        $servico = new RedefinicaoSenha($email, $this->agora);
        $servico->solicitar($usuario->getEmail());

        return [$usuario, $email, $servico];
    }

    private function tokenEnviado(FakeEmail $email): string
    {
        self::assertNotEmpty($email->mensagens);
        $texto = (string) $email->mensagens[array_key_last($email->mensagens)]['textoAlternativo'];
        self::assertSame(1, preg_match('/token=([a-f0-9]{64})/', $texto, $matches));

        return $matches[1];
    }

    private function permitirReenvio(int $usuarioId): void
    {
        $this->database->pdo()->prepare(
            'UPDATE usuarios SET senha_reset_token_expiracao = :expiracao WHERE id = :id'
        )->execute([
            ':expiracao' => '2026-11-30 12:25:00',
            ':id' => $usuarioId,
        ]);
    }
}