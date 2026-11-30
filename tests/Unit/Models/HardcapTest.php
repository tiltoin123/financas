<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use DateTimeImmutable;
use InvalidArgumentException;
use Models\Hardcap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HardcapTest extends TestCase
{
    private DateTimeImmutable $hoje;

    protected function setUp(): void
    {
        $this->hoje = new DateTimeImmutable('2026-11-30');
    }

    public function testCalculaLimitesDaJanelaPeloAnoInformado(): void
    {
        self::assertSame('2025-01', Hardcap::inicioJanela($this->hoje));
        self::assertSame('2027-12', Hardcap::fimJanela($this->hoje));
    }

    #[DataProvider('mesesEditaveis')]
    public function testIdentificaMesesEditaveis(string $mes, bool $esperado): void
    {
        self::assertSame($esperado, Hardcap::podeEditar($mes, $this->hoje));
    }

    public static function mesesEditaveis(): array
    {
        return [
            'antes da janela' => ['2024-12', false],
            'primeiro mês' => ['2025-01', true],
            'mês atual' => ['2026-11', true],
            'último mês' => ['2027-12', true],
            'depois da janela' => ['2028-01', false],
        ];
    }

    #[DataProvider('mesesVisiveis')]
    public function testPermiteVisualizarTodoOPassadoEApenasOFuturoDentroDaJanela(string $mes, bool $esperado): void
    {
        self::assertSame($esperado, Hardcap::podeVer($mes, $this->hoje));
    }

    public static function mesesVisiveis(): array
    {
        return [
            'passado remoto' => ['2000-01', true],
            'fim da janela' => ['2027-12', true],
            'futuro fora da janela' => ['2028-01', false],
        ];
    }

    #[DataProvider('mesesInvalidos')]
    public function testRejeitaFormatoDeMesInvalido(string $mes): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Mês inválido. Use o formato YYYY-MM.');

        Hardcap::podeEditar($mes, $this->hoje);
    }

    public static function mesesInvalidos(): array
    {
        return [
            'vazio' => [''],
            'sem zero' => ['2026-1'],
            'mês zero' => ['2026-00'],
            'mês treze' => ['2026-13'],
            'com dia' => ['2026-01-01'],
        ];
    }
}