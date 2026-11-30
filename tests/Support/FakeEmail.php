<?php

declare(strict_types=1);

namespace Tests\Support;

use Core\Email;
use Throwable;

class FakeEmail extends Email
{
    public array $mensagens = [];
    public ?Throwable $falha = null;

    public function enviar(
        string $destinatario,
        string $assunto,
        string $conteudo,
        bool $html = false,
        ?string $nomeDestinatario = null,
        ?string $textoAlternativo = null
    ): void {
        if ($this->falha !== null) {
            throw $this->falha;
        }

        $this->mensagens[] = compact(
            'destinatario',
            'assunto',
            'conteudo',
            'html',
            'nomeDestinatario',
            'textoAlternativo'
        );
    }
}