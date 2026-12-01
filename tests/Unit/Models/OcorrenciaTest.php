<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use InvalidArgumentException;
use Models\Ocorrencia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OcorrenciaTest extends TestCase
{
    #[DataProvider('limitesMensais')]
    public function testCalculaLimitesDoMes(string $mes, array $esperado): void
    {
        self::assertSame($esperado, Ocorrencia::limitesDoMes($mes));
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

        Ocorrencia::limitesDoMes($mes);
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
        $ocorrencia = new Ocorrencia(0, 1);
        $ocorrencia->definirValor($tipo, $valor);

        self::assertSame($esperado, $ocorrencia->valor);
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
        $ocorrencia = new Ocorrencia(0, 3);
        $ocorrencia->nome = '  Aluguel  ';
        $ocorrencia->descricao = '   ';
        $ocorrencia->data = '2026-11-30';

        self::assertSame('Aluguel', $ocorrencia->nome);
        self::assertNull($ocorrencia->descricao);
        self::assertSame('2026-11-30', $ocorrencia->data);
        self::assertSame(3, $ocorrencia->usuarioId);
    }

    public function testRejeitaDataInexistente(): void
    {
        $ocorrencia = new Ocorrencia(0, 1);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Data inválida.');
        $ocorrencia->data = '2026-02-31';
    }

    public function testRejeitaDescricaoAcimaDoLimite(): void
    {
        $ocorrencia = new Ocorrencia(0, 1);

        $this->expectException(InvalidArgumentException::class);
        $ocorrencia->descricao = str_repeat('a', 256);
    }
}