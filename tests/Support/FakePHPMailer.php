<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

class FakePHPMailer extends PHPMailer
{
    public int $envios = 0;
    public ?Throwable $falha = null;
    public bool $resultado = true;

    public function __construct()
    {
        parent::__construct(true);
    }

    public function send()
    {
        $this->envios++;

        if ($this->falha !== null) {
            throw $this->falha;
        }

        return $this->resultado;
    }
}