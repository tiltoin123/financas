<?php

declare(strict_types=1);

namespace Services;

use DomainException;

class LimiteReenvioEmailException extends DomainException
{
    public function __construct(private readonly int $segundosRestantes)
    {
        parent::__construct('Aguarde antes de solicitar um novo e-mail de validação.');
    }

    public function getSegundosRestantes(): int
    {
        return $this->segundosRestantes;
    }
}