<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use InvalidArgumentException;
use Models\Categoria;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoriaTest extends TestCase
{
    public function testNormalizaNomeETipoValidos(): void
    {
        $categoria = new Categoria(0, 10);
        $categoria->nome = '  Moradia  ';
        $categoria->tipo = 'despesa';

        self::assertSame('Moradia', $categoria->nome);
        self::assertSame('despesa', $categoria->tipo);
        self::assertSame(10, $categoria->usuarioId);
        self::assertNull($categoria->id);
    }

    #[DataProvider('nomesInvalidos')]
    public function testRejeitaNomeInvalido(string $nome): void
    {
        $categoria = new Categoria(0, 1);

        $this->expectException(InvalidArgumentException::class);
        $categoria->nome = $nome;
    }

    public static function nomesInvalidos(): array
    {
        return [
            'vazio' => [''],
            'somente espaços' => ['   '],
            'mais de cem caracteres' => [str_repeat('a', 101)],
        ];
    }

    public function testAceitaNomeComCemCaracteres(): void
    {
        $categoria = new Categoria(0, 1);
        $categoria->nome = str_repeat('a', 100);

        self::assertSame(100, mb_strlen($categoria->nome));
    }

    public function testRejeitaTipoDesconhecido(): void
    {
        $categoria = new Categoria(0, 1);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Escolha receita ou despesa.');
        $categoria->tipo = 'transferencia';
    }

    public function testCategoriasPadraoPossuemSomenteTiposValidosENomesUnicos(): void
    {
        $nomes = array_column(Categoria::PADRAO, 0);
        $tipos = array_column(Categoria::PADRAO, 1);

        self::assertCount(16, Categoria::PADRAO);
        self::assertCount(count($nomes), array_unique($nomes));
        self::assertSame([], array_values(array_diff($tipos, Categoria::TIPOS)));
    }
}