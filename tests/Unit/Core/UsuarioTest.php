<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use Core\Usuario;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UsuarioTest extends TestCase
{
    private const SENHA_VALIDA = 'Senha@123';

    public function testNormalizaNomeEmailEProtegeSenha(): void
    {
        $usuario = new Usuario(null, '  Ítalo Silva  ', '  TESTE@EXAMPLE.COM  ', self::SENHA_VALIDA);

        self::assertSame('Ítalo Silva', $usuario->getNome());
        self::assertSame('teste@example.com', $usuario->getEmail());
        self::assertNotSame(self::SENHA_VALIDA, $usuario->getSenha());
        self::assertTrue($usuario->verificarSenha(self::SENHA_VALIDA));
        self::assertFalse($usuario->verificarSenha('Outra@123'));
    }

    public function testPreservaSenhaJaHasheadaAoCarregarUsuario(): void
    {
        $hash = password_hash(self::SENHA_VALIDA, PASSWORD_DEFAULT);
        $usuario = new Usuario(10, 'Maria', 'maria@example.com', $hash, true);

        self::assertSame($hash, $usuario->getSenha());
        self::assertTrue($usuario->verificarSenha(self::SENHA_VALIDA));
    }

    #[DataProvider('nomesInvalidos')]
    public function testRejeitaNomeInvalido(string $nome): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Nome inválido');

        new Usuario(null, $nome, 'teste@example.com', self::SENHA_VALIDA);
    }

    public static function nomesInvalidos(): array
    {
        return [
            'vazio' => [''],
            'com número' => ['João 2'],
            'com pontuação' => ['João-Silva'],
            'mais de cem caracteres' => [str_repeat('a', 101)],
        ];
    }

    #[DataProvider('emailsInvalidos')]
    public function testRejeitaEmailInvalido(string $email): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Email inválido');

        new Usuario(null, 'João Silva', $email, self::SENHA_VALIDA);
    }

    public static function emailsInvalidos(): array
    {
        return [
            'vazio' => [''],
            'sem arroba' => ['teste.example.com'],
            'sem domínio' => ['teste@'],
            'mais de cem caracteres' => [str_repeat('a', 89) . '@example.com'],
        ];
    }

    #[DataProvider('senhasInvalidas')]
    public function testRejeitaSenhaForaDaPolitica(string $senha): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Senha inválida.');

        new Usuario(null, 'João Silva', 'teste@example.com', $senha);
    }

    public static function senhasInvalidas(): array
    {
        return [
            'curta' => ['Aa@123'],
            'sem maiúscula' => ['senha@123'],
            'sem minúscula' => ['SENHA@123'],
            'sem número' => ['Senha@abc'],
            'sem especial' => ['Senha1234'],
        ];
    }
}