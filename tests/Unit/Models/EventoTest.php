<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use InvalidArgumentException;
use Models\Evento;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EventoTest extends TestCase
{
    #[DataProvider('limitesMensais')]
    public function testCalculaLimitesDoMes(string $mes, array $esperado): void
    {
        self::assertSame($esperado, Evento::limitesDoMes($mes));
    }

    public static function limitesMensais(): array
    {
        return [
            'janeiro' => ['2026-01', ['2026-01-01', '2026-01-31']],
            'fevereiro bissexto' => ['2024-02', ['2024-02-01', '2024-02-29']],
            'fevereiro comum' => ['2025-02', ['2025-02-01', '2025-02-28']],
            'abril' => ['2026-04', ['2026-04-01', '2026-04-30']],
        ];
    }

    #[DataProvider('mesesInvalidos')]
    public function testRejeitaMesInvalido(string $mes): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Mês inválido.');

        Evento::limitesDoMes($mes);
    }

    public static function mesesInvalidos(): array
    {
        return [
            'vazio' => [''],
            'mês zero' => ['2026-00'],
            'mês treze' => ['2026-13'],
            'com dia' => ['2026-01-01'],
        ];
    }

    #[DataProvider('valoresValidos')]
    public function testNormalizaValorESinal(string $tipo, string|int|float $valor, float $esperado): void
    {
        $evento = new Evento(0, 1);
        $evento->definirValor($tipo, $valor);

        self::assertSame($esperado, $evento->valor);
    }

    public static function valoresValidos(): array
    {
        return [
            'receita arredondada' => ['receita', '25.555', 25.56],
            'despesa negativa' => ['despesa', 25, -25.0],
        ];
    }

    public function testNormalizaNomeEDescricao(): void
    {
        $evento = new Evento(0, 3);
        $evento->nome = '  Aluguel  ';
        $evento->descricao = '   ';
        $evento->data = '2026-11-30';

        self::assertSame('Aluguel', $evento->nome);
        self::assertNull($evento->descricao);
        self::assertSame('2026-11-30', $evento->data);
        self::assertSame(3, $evento->usuarioId);
    }

    public function testRejeitaDataInexistente(): void
    {
        $evento = new Evento(0, 1);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Data inválida.');
        $evento->data = '2026-02-31';
    }

    public function testRejeitaDescricaoAcimaDoLimite(): void
    {
        $evento = new Evento(0, 1);

        $this->expectException(InvalidArgumentException::class);
        $evento->descricao = str_repeat('a', 256);
    }
}