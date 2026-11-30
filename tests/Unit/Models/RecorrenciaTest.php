<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use InvalidArgumentException;
use Models\Recorrencia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecorrenciaTest extends TestCase
{
    #[DataProvider('ocorrenciasMensais')]
    public function testCalculaDataDaOcorrenciaMensal(string $inicio, ?string $fim, string $mes, ?string $esperado): void
    {
        $recorrencia = new Recorrencia(0, 1);
        $recorrencia->dataInicio = $inicio;
        $recorrencia->dataFim = $fim;
        $recorrencia->periodicidade = 'mensal';

        self::assertSame($esperado, $recorrencia->dataNoMes($mes));
    }

    public static function ocorrenciasMensais(): array
    {
        return [
            'antes do início' => ['2026-03-15', null, '2026-02', null],
            'mês inicial' => ['2026-03-15', null, '2026-03', '2026-03-15'],
            'abril ajusta dia 31' => ['2024-01-31', null, '2024-04', '2024-04-30'],
            'fevereiro bissexto' => ['2024-01-31', null, '2024-02', '2024-02-29'],
            'fevereiro não bissexto' => ['2025-01-31', null, '2025-02', '2025-02-28'],
            'dia 31 preservado' => ['2024-01-31', null, '2024-05', '2024-05-31'],
            'na data final' => ['2026-01-10', '2026-03-10', '2026-03', '2026-03-10'],
            'após a data final' => ['2026-01-10', '2026-03-10', '2026-04', null],
            'fim antes da ocorrência do mês' => ['2026-01-20', '2026-03-10', '2026-03', null],
        ];
    }

    #[DataProvider('valoresValidos')]
    public function testNormalizaValorESinal(string $tipo, string|int|float $valor, float $esperado): void
    {
        $recorrencia = new Recorrencia(0, 1);
        $recorrencia->definirValor($tipo, $valor);

        self::assertSame($esperado, $recorrencia->valor);
    }

    public static function valoresValidos(): array
    {
        return [
            'receita' => ['receita', '10.456', 10.46],
            'despesa' => ['despesa', '99.99', -99.99],
            'mínimo' => ['receita', 0.01, 0.01],
            'máximo' => ['receita', 99999999.99, 99999999.99],
        ];
    }

    #[DataProvider('valoresInvalidos')]
    public function testRejeitaValorInvalido(string $tipo, mixed $valor): void
    {
        $recorrencia = new Recorrencia(0, 1);

        $this->expectException(InvalidArgumentException::class);
        $recorrencia->definirValor($tipo, $valor);
    }

    public static function valoresInvalidos(): array
    {
        return [
            'tipo inválido' => ['transferencia', 10],
            'não numérico' => ['receita', 'abc'],
            'zero' => ['receita', 0],
            'negativo informado' => ['despesa', -10],
            'acima do máximo após arredondar' => ['receita', '99999999.995'],
        ];
    }

    public function testNormalizaCamposTextuais(): void
    {
        $recorrencia = new Recorrencia(0, 7);
        $recorrencia->nome = '  Salário  ';
        $recorrencia->descricao = '   ';
        $recorrencia->dataInicio = '2026-01-05';

        self::assertSame('Salário', $recorrencia->nome);
        self::assertNull($recorrencia->descricao);
        self::assertSame(5, $recorrencia->diaDoMes);
        self::assertSame(7, $recorrencia->usuarioId);
    }

    #[DataProvider('datasInvalidas')]
    public function testRejeitaDatasInvalidas(string $data): void
    {
        $recorrencia = new Recorrencia(0, 1);

        $this->expectException(InvalidArgumentException::class);
        $recorrencia->dataInicio = $data;
    }

    public static function datasInvalidas(): array
    {
        return [
            'vazia' => [''],
            'formato brasileiro' => ['31/01/2026'],
            'dia inexistente' => ['2026-02-31'],
            'mês inexistente' => ['2026-13-01'],
        ];
    }

    public function testRejeitaPeriodicidadeInvalida(): void
    {
        $recorrencia = new Recorrencia(0, 1);

        $this->expectException(InvalidArgumentException::class);
        $recorrencia->periodicidade = 'semanal';
    }
}