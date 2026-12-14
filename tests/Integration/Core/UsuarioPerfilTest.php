<?php

declare(strict_types=1);

namespace Tests\Integration\Core;

use Core\Usuario;
use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Services\Aut;
use Tests\Support\DatabaseTestEnvironment;
use Throwable;

final class UsuarioPerfilTest extends TestCase
{
    private const SENHA_ATUAL = 'Senha@123';
    private const SENHA_NOVA = 'NovaSenha@456';

    private DatabaseTestEnvironment $database;
    private DateTimeImmutable $agora;

    protected function setUp(): void
    {
        parent::setUp();
        $this->database = new DatabaseTestEnvironment();
        $this->database->setUp();
        $this->agora = new DateTimeImmutable('2026-12-01 12:00:00');
    }

    protected function tearDown(): void
    {
        try {
            $this->database->tearDown();
        } finally {
            parent::tearDown();
        }
    }

    public function testAlteraSomenteONomeComAsValidacoesExistentes(): void
    {
        $usuario = $this->novoUsuario();
        self::assertTrue($usuario->alterarNome('  Maria da Silva  '));

        $linha = $this->database->linhaUsuario($usuario->id);
        self::assertSame('Maria da Silva', $linha['nome']);
        self::assertSame($usuario->getEmail(), $linha['email']);
        self::assertTrue(password_verify(self::SENHA_ATUAL, $linha['senha']));

        $this->expectException(InvalidArgumentException::class);
        $usuario->alterarNome('Maria 2');
    }

    public function testAlteracaoDeSenhaExigeSenhaAtualEInvalidaSessoes(): void
    {
        $usuario = $this->novoUsuario();
        self::assertTrue(Aut::login($usuario->getEmail(), self::SENHA_ATUAL));

        try {
            $usuario->alterarSenha('incorreta', self::SENHA_NOVA);
            self::fail('Era esperada a rejeição da senha atual.');
        } catch (DomainException $e) {
            self::assertSame('Senha atual incorreta.', $e->getMessage());
        }

        self::assertTrue($usuario->alterarSenha(self::SENHA_ATUAL, self::SENHA_NOVA));
        $linha = $this->database->linhaUsuario($usuario->id);
        self::assertTrue(password_verify(self::SENHA_NOVA, $linha['senha']));
        self::assertSame(1, (int) $linha['auth_version']);
        self::assertNull(Aut::user());
        self::assertFalse(Aut::login($usuario->getEmail(), self::SENHA_ATUAL));
        self::assertTrue(Aut::login($usuario->getEmail(), self::SENHA_NOVA));
    }

    public function testRejeitaNovaSenhaIgualAAtualOuForaDaPolitica(): void
    {
        $usuario = $this->novoUsuario();

        foreach ([
            [self::SENHA_ATUAL, 'A nova senha deve ser diferente da senha atual.'],
            ['fraca', 'Senha inválida. Deve ter no mínimo 8 caracteres, incluindo maiúscula, minúscula, número e caractere especial.'],
        ] as [$novaSenha, $mensagemEsperada]) {
            try {
                $usuario->alterarSenha(self::SENHA_ATUAL, $novaSenha);
                self::fail('Era esperada uma senha inválida.');
            } catch (Throwable $e) {
                self::assertInstanceOf(InvalidArgumentException::class, $e);
                self::assertSame($mensagemEsperada, $e->getMessage());
            }
        }
    }

    public function testSolicitacaoArmazenaSomenteHashesENaoTrocaEmailImediatamente(): void
    {
        $usuario = $this->novoUsuario();
        [$tokenNovo, $chaveConclusao] = $this->iniciarAlteracao($usuario);
        $linha = $this->database->linhaUsuario($usuario->id);

        self::assertSame('novo@example.test', $linha['email_pendente']);
        self::assertSame($usuario->getEmail(), $linha['email']);
        self::assertNull($linha['email_alteracao_token_atual_hash']);
        self::assertSame(hash('sha256', $tokenNovo), $linha['email_alteracao_token_novo_hash']);
        self::assertSame(hash('sha256', $chaveConclusao), $linha['email_alteracao_chave_conclusao_hash']);
        self::assertSame('2026-12-01 12:30:00', $linha['email_alteracao_expiracao']);
    }

    public function testLinkApenasConfirmaETelaOriginalConcluiAAlteracao(): void
    {
        $usuario = $this->novoUsuario();
        self::assertTrue(Aut::login($usuario->getEmail(), self::SENHA_ATUAL));
        [$tokenNovo, $chaveConclusao] = $this->iniciarAlteracao($usuario);

        self::assertTrue(Usuario::confirmarNovoEmail(hash('sha256', $tokenNovo), $this->agora));
        $linha = $this->database->linhaUsuario($usuario->id);
        self::assertSame($usuario->getEmail(), $linha['email']);
        self::assertNotNull($linha['email_alteracao_novo_confirmado_em']);
        self::assertSame('confirmada', $usuario->estadoAlteracaoEmail($this->agora));

        self::assertNull($usuario->concluirAlteracaoEmail(hash('sha256', str_repeat('c', 64)), $this->agora));
        self::assertSame(
            'novo@example.test',
            $usuario->concluirAlteracaoEmail(hash('sha256', $chaveConclusao), $this->agora)
        );
        $linha = $this->database->linhaUsuario($usuario->id);
        self::assertSame('novo@example.test', $linha['email']);
        self::assertNotNull($linha['email_validado_em']);
        self::assertNull($linha['email_pendente']);
        self::assertNull($linha['email_alteracao_expiracao']);
        self::assertSame(1, (int) $linha['auth_version']);
        self::assertNull(Aut::user());
        self::assertFalse(Aut::login($usuario->getEmail(), self::SENHA_ATUAL));
        self::assertTrue(Aut::login('novo@example.test', self::SENHA_ATUAL));
    }

    public function testTokensInvalidosExpiradosEReutilizadosSaoRejeitados(): void
    {
        $usuario = $this->novoUsuario();
        [$tokenNovo] = $this->iniciarAlteracao($usuario);
        $hash = hash('sha256', $tokenNovo);

        self::assertFalse(Usuario::confirmarNovoEmail(str_repeat('x', 64), $this->agora));
        self::assertFalse(Usuario::confirmarNovoEmail($hash, new DateTimeImmutable('2026-12-01 12:30:00')));
        self::assertTrue(Usuario::confirmarNovoEmail($hash, $this->agora));
        self::assertFalse(Usuario::confirmarNovoEmail($hash, $this->agora));
    }

    public function testRejeitaSenhaIncorretaEmailAtualEDuplicado(): void
    {
        $usuario = $this->novoUsuario();
        $outro = $this->novoUsuario('outro@example.test');

        foreach ([
            [$usuario->getEmail(), self::SENHA_ATUAL, InvalidArgumentException::class, 'Informe um e-mail diferente do atual.'],
            [$outro->getEmail(), self::SENHA_ATUAL, DomainException::class, 'Não foi possível utilizar o e-mail informado.'],
            ['livre@example.test', 'incorreta', DomainException::class, 'Senha atual incorreta.'],
        ] as [$email, $senha, $classeEsperada, $mensagemEsperada]) {
            try {
                $usuario->iniciarAlteracaoEmail(
                    $email,
                    $senha,
                    str_repeat('a', 64),
                    str_repeat('b', 64),
                    $this->agora->modify('+30 minutes'),
                    $this->agora
                );
                self::fail('Era esperada a rejeição da solicitação.');
            } catch (Throwable $e) {
                self::assertInstanceOf($classeEsperada, $e);
                self::assertSame($mensagemEsperada, $e->getMessage());
            }
        }
    }

    public function testCancelarLimpaTodaSolicitacao(): void
    {
        $usuario = $this->novoUsuario();
        $this->iniciarAlteracao($usuario);
        self::assertTrue($usuario->cancelarAlteracaoEmail());

        $linha = $this->database->linhaUsuario($usuario->id);
        foreach ([
            'email_pendente',
            'email_alteracao_token_atual_hash',
            'email_alteracao_token_novo_hash',
            'email_alteracao_chave_conclusao_hash',
            'email_alteracao_atual_confirmado_em',
            'email_alteracao_novo_confirmado_em',
            'email_alteracao_expiracao',
        ] as $campo) {
            self::assertNull($linha[$campo]);
        }
    }

    private function novoUsuario(string $email = 'atual@example.test'): Usuario
    {
        $usuario = new Usuario(null, 'Usuário Teste', $email, self::SENHA_ATUAL);
        $usuario->salvar();
        return $usuario;
    }

    /** @return array{string, string} */
    private function iniciarAlteracao(Usuario $usuario): array
    {
        $tokenNovo = bin2hex(random_bytes(32));
        $chaveConclusao = bin2hex(random_bytes(32));
        $usuario->iniciarAlteracaoEmail(
            'novo@example.test',
            self::SENHA_ATUAL,
            hash('sha256', $tokenNovo),
            hash('sha256', $chaveConclusao),
            $this->agora->modify('+30 minutes'),
            $this->agora
        );
        return [$tokenNovo, $chaveConclusao];
    }
}