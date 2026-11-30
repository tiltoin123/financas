<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use Core\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testGeraTokenHexadecimalComSessentaEQuatroCaracteres(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', Csrf::token());
    }

    public function testReutilizaTokenExistenteNaMesmaSessao(): void
    {
        self::assertSame(Csrf::token(), Csrf::token());
    }

    public function testAceitaTokenCorreto(): void
    {
        $token = Csrf::token();

        self::assertTrue(Csrf::validar($token));
    }

    public function testRejeitaTokenAusenteOuIncorreto(): void
    {
        $token = Csrf::token();

        self::assertFalse(Csrf::validar(null));
        self::assertFalse(Csrf::validar(''));
        self::assertFalse(Csrf::validar(str_repeat('0', 64)));
        self::assertTrue(Csrf::validar($token));
    }

    public function testRejeitaTokenQuandoSessaoNaoPossuiToken(): void
    {
        self::assertFalse(Csrf::validar(str_repeat('a', 64)));
    }
}