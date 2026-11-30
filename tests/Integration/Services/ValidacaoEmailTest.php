<?php

declare(strict_types=1);

namespace Tests\Integration\Services;

use Core\EmailException;
use DateTimeImmutable;
use Models\Usuario;
use Services\Aut;
use Services\LimiteReenvioEmailException;
use Services\ValidacaoEmail;
use Tests\Support\DatabaseTestCase;
use Tests\Support\FakeEmail;

final class ValidacaoEmailTest extends DatabaseTestCase
{
    private const SENHA = 'Senha@123';
    private DateTimeImmutable $agora;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agora = new DateTimeImmutable('2026-11-30 12:00:00');
    }

    public function testCadastroFicaPendenteEGeraTokenHasheado(): void
    {
        $usuario = $this->novoUsuarioPendente();
        $email = new FakeEmail();

        (new ValidacaoEmail($email, $this->agora))->enviarParaNovoCadastro($usuario);

        $linha = $this->linhaUsuario($usuario->id);
        $token = $this->tokenEnviado($email);

        self::assertSame(Usuario::STATUS_PENDENTE, (int) $linha['status']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        self::assertSame(hash('sha256', $token), $linha['email_token_hash']);
        self::assertNotSame($token, $linha['email_token_hash']);
        self::assertSame('2026-12-01 12:00:00', $linha['email_token_expiracao']);
        self::assertCount(1, $email->mensagens);
        self::assertStringContainsString($token, $email->mensagens[0]['textoAlternativo']);
    }

    public function testTokenValidoAtivaPerfilELimpaDadosDoToken(): void
    {
        [$usuario, $email, $servico] = $this->usuarioComToken();
        $token = $this->tokenEnviado($email);

        self::assertTrue($servico->validarToken($token));

        $linha = $this->linhaUsuario($usuario->id);
        self::assertSame(Usuario::STATUS_ATIVO, (int) $linha['status']);
        self::assertNull($linha['email_token_hash']);
        self::assertNull($linha['email_token_expiracao']);
    }

    public function testRejeitaTokenInvalido(): void
    {
        $this->usuarioComToken();

        self::assertFalse(
            (new ValidacaoEmail(new FakeEmail(), $this->agora))->validarToken(str_repeat('a', 64))
        );
    }

    public function testRejeitaTokenExpirado(): void
    {
        [$usuario, $email] = $this->usuarioComToken();
        $token = $this->tokenEnviado($email);
        $this->pdo->prepare(
            'UPDATE usuarios SET email_token_expiracao = :expiracao WHERE id = :id'
        )->execute([
            ':expiracao' => '2026-11-30 11:59:59',
            ':id' => $usuario->id,
        ]);

        self::assertFalse((new ValidacaoEmail(new FakeEmail(), $this->agora))->validarToken($token));
        self::assertSame(Usuario::STATUS_PENDENTE, (int) $this->linhaUsuario($usuario->id)['status']);
    }

    public function testRejeitaTokenNoInstanteExatoDaExpiracao(): void
    {
        [$usuario, $email] = $this->usuarioComToken();
        $token = $this->tokenEnviado($email);
        $this->pdo->prepare(
            'UPDATE usuarios SET email_token_expiracao = :expiracao WHERE id = :id'
        )->execute([
            ':expiracao' => '2026-11-30 12:00:00',
            ':id' => $usuario->id,
        ]);

        self::assertFalse((new ValidacaoEmail(new FakeEmail(), $this->agora))->validarToken($token));
    }

    public function testRejeitaTokenJaUtilizado(): void
    {
        [, $email, $servico] = $this->usuarioComToken();
        $token = $this->tokenEnviado($email);

        self::assertTrue($servico->validarToken($token));
        self::assertFalse($servico->validarToken($token));
    }

    public function testAutenticacaoAceitaSomenteStatusAtivo(): void
    {
        foreach ([
            Usuario::STATUS_PENDENTE => false,
            Usuario::STATUS_ATIVO => true,
            Usuario::STATUS_BLOQUEADO => false,
            Usuario::STATUS_INATIVO => false,
        ] as $status => $esperado) {
            $_SESSION = [];
            $email = "status-{$status}@example.test";
            $usuario = new Usuario(null, 'Usuário Teste', $email, self::SENHA, false, $status);
            $usuario->salvar();

            self::assertSame($esperado, Aut::login($email, self::SENHA), "Falha no status {$status}");
            self::assertSame($esperado, isset($_SESSION['user_id']), "Sessão incorreta no status {$status}");
        }
    }

    public function testSessaoDeixaDeSerValidaQuandoPerfilEInativado(): void
    {
        $usuario = new Usuario(null, 'Usuário Ativo', 'sessao@example.test', self::SENHA);
        $usuario->salvar();
        self::assertTrue(Aut::login($usuario->getEmail(), self::SENHA));

        $this->pdo->prepare('UPDATE usuarios SET status = :status WHERE id = :id')->execute([
            ':status' => Usuario::STATUS_INATIVO,
            ':id' => $usuario->id,
        ]);

        self::assertNull(Aut::user());
        self::assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function testReenvioInvalidaTokenAnteriorEGeraOutro(): void
    {
        [$usuario, $email] = $this->usuarioComToken();
        $tokenAnterior = $this->tokenEnviado($email);
        $this->permitirReenvio($usuario->id);

        $novoEmail = new FakeEmail();
        $servico = new ValidacaoEmail($novoEmail, $this->agora);

        self::assertTrue($servico->reenviar($usuario->getEmail()));
        $novoToken = $this->tokenEnviado($novoEmail);

        self::assertNotSame($tokenAnterior, $novoToken);
        self::assertSame(hash('sha256', $novoToken), $this->linhaUsuario($usuario->id)['email_token_hash']);
        self::assertFalse($servico->validarToken($tokenAnterior));
        self::assertTrue($servico->validarToken($novoToken));
    }

    public function testLimitaReenvioExcessivo(): void
    {
        [$usuario] = $this->usuarioComToken();

        $this->expectException(LimiteReenvioEmailException::class);
        $this->expectExceptionMessage('Aguarde');

        (new ValidacaoEmail(new FakeEmail(), $this->agora))->reenviar($usuario->getEmail());
    }

    public function testReenvioDeContaInexistenteOuNaoPendenteTemRespostaNeutra(): void
    {
        $servico = new ValidacaoEmail(new FakeEmail(), $this->agora);
        self::assertFalse($servico->reenviar('inexistente@example.test'));

        $ativo = new Usuario(null, 'Usuário Ativo', 'ativo@example.test', self::SENHA);
        $ativo->salvar();
        self::assertFalse($servico->reenviar($ativo->getEmail()));
    }

    public function testFalhaNoEnvioMantemUsuarioPendenteComTokenParaNovaTentativa(): void
    {
        $usuario = $this->novoUsuarioPendente();
        $email = new FakeEmail();
        $email->falha = new EmailException('SMTP indisponível.');

        try {
            (new ValidacaoEmail($email, $this->agora))->enviarParaNovoCadastro($usuario);
            self::fail('Era esperada uma falha de envio.');
        } catch (EmailException $e) {
            self::assertSame('SMTP indisponível.', $e->getMessage());
        }

        $linha = $this->linhaUsuario($usuario->id);
        self::assertSame(Usuario::STATUS_PENDENTE, (int) $linha['status']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $linha['email_token_hash']);
        self::assertNotNull($linha['email_token_expiracao']);

        $this->permitirReenvio($usuario->id);
        $novoEmail = new FakeEmail();
        self::assertTrue(
            (new ValidacaoEmail($novoEmail, $this->agora))->reenviar($usuario->getEmail())
        );
        self::assertCount(1, $novoEmail->mensagens);
    }

    private function novoUsuarioPendente(): Usuario
    {
        $usuario = new Usuario(
            null,
            'Usuário Teste',
            'pendente-' . bin2hex(random_bytes(4)) . '@example.test',
            self::SENHA,
            false,
            Usuario::STATUS_PENDENTE
        );
        $usuario->salvar();

        return $usuario;
    }

    /** @return array{Usuario, FakeEmail, ValidacaoEmail} */
    private function usuarioComToken(): array
    {
        $usuario = $this->novoUsuarioPendente();
        $email = new FakeEmail();
        $servico = new ValidacaoEmail($email, $this->agora);
        $servico->enviarParaNovoCadastro($usuario);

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
        $this->pdo->prepare(
            'UPDATE usuarios SET email_token_expiracao = :expiracao WHERE id = :id'
        )->execute([
            ':expiracao' => '2026-12-01 11:55:00',
            ':id' => $usuarioId,
        ]);
    }
}