<?php

declare(strict_types=1);

namespace Core;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

class Email
{
    /**
     * Envia uma mensagem por SMTP. Em caso de falha, lança EmailException.
     */
    public function enviar(
        string $destinatario,
        string $assunto,
        string $conteudo,
        bool $html = false,
        ?string $nomeDestinatario = null,
        ?string $textoAlternativo = null
    ): void {
        $config = $this->configuracao();
        $mailer = $this->criarCliente();

        try {
            $mailer->isSMTP();
            $mailer->CharSet = PHPMailer::CHARSET_UTF8;
            $mailer->Host = $config['host'];
            $mailer->Port = $config['port'];
            $mailer->SMTPAuth = $config['smtpAuth'];
            $mailer->Username = $config['username'];
            $mailer->Password = $config['password'];
            $mailer->Timeout = $config['timeout'];
            $mailer->SMTPSecure = $config['encryption'];
            $mailer->SMTPAutoTLS = $config['encryption'] === PHPMailer::ENCRYPTION_STARTTLS;

            $mailer->setFrom($config['fromAddress'], $config['fromName']);
            $mailer->addAddress($destinatario, $nomeDestinatario ?? '');
            $mailer->Subject = $assunto;
            $mailer->Body = $conteudo;
            $mailer->isHTML($html);
            $mailer->AltBody = $html
                ? ($textoAlternativo ?? $this->textoDoHtml($conteudo))
                : '';

            if (!$mailer->send()) {
                throw new PHPMailerException(
                    $mailer->ErrorInfo !== '' ? $mailer->ErrorInfo : 'Falha desconhecida no envio.'
                );
            }
        } catch (EmailException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new EmailException(
                'Não foi possível enviar o e-mail: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /** Ponto mínimo de substituição para testes, sem expor o PHPMailer na API pública. */
    protected function criarCliente(): PHPMailer
    {
        return new PHPMailer(true);
    }

    /**
     * @return array{
     *     host: string,
     *     port: int,
     *     smtpAuth: bool,
     *     username: string,
     *     password: string,
     *     encryption: string,
     *     fromAddress: string,
     *     fromName: string,
     *     timeout: int
     * }
     */
    private function configuracao(): array
    {
        $host = trim((string) Config::get('MAIL_HOST', ''));
        $port = $this->inteiro('MAIL_PORT', 587, 1, 65535);
        $smtpAuth = $this->booleano('MAIL_SMTP_AUTH', true);
        $username = trim((string) Config::get('MAIL_USERNAME', ''));
        $password = (string) Config::get('MAIL_PASSWORD', '');
        $fromAddress = trim((string) Config::get('MAIL_FROM_ADDRESS', ''));
        $fromName = trim((string) Config::get('MAIL_FROM_NAME', Config::get('APP_NAME', '')));
        $timeout = $this->inteiro('MAIL_TIMEOUT', 10, 1, 300);

        if ($host === '') {
            throw new EmailException('Configuração SMTP inválida: MAIL_HOST é obrigatório.');
        }
        if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            throw new EmailException('Configuração SMTP inválida: MAIL_FROM_ADDRESS deve ser um e-mail válido.');
        }
        if ($smtpAuth && $username === '') {
            throw new EmailException('Configuração SMTP inválida: MAIL_USERNAME é obrigatório quando a autenticação está habilitada.');
        }
        if ($smtpAuth && $password === '') {
            throw new EmailException('Configuração SMTP inválida: MAIL_PASSWORD é obrigatório quando a autenticação está habilitada.');
        }

        $encryption = strtolower(trim((string) Config::get('MAIL_ENCRYPTION', 'tls')));
        $encryption = match ($encryption) {
            'tls' => PHPMailer::ENCRYPTION_STARTTLS,
            'ssl' => PHPMailer::ENCRYPTION_SMTPS,
            'none', '' => '',
            default => throw new EmailException(
                'Configuração SMTP inválida: MAIL_ENCRYPTION deve ser tls, ssl ou none.'
            ),
        };

        return [
            'host' => $host,
            'port' => $port,
            'smtpAuth' => $smtpAuth,
            'username' => $username,
            'password' => $password,
            'encryption' => $encryption,
            'fromAddress' => $fromAddress,
            'fromName' => $fromName,
            'timeout' => $timeout,
        ];
    }

    private function inteiro(string $chave, int $padrao, int $minimo, int $maximo): int
    {
        $valor = Config::get($chave, $padrao);
        $inteiro = filter_var($valor, FILTER_VALIDATE_INT);

        if ($inteiro === false || $inteiro < $minimo || $inteiro > $maximo) {
            throw new EmailException(
                "Configuração SMTP inválida: {$chave} deve ser um inteiro entre {$minimo} e {$maximo}."
            );
        }

        return $inteiro;
    }

    private function booleano(string $chave, bool $padrao): bool
    {
        $valor = Config::get($chave, $padrao);

        if (is_bool($valor)) {
            return $valor;
        }

        $normalizado = strtolower(trim((string) $valor));

        return match ($normalizado) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => throw new EmailException(
                "Configuração SMTP inválida: {$chave} deve ser verdadeiro ou falso."
            ),
        };
    }

    private function textoDoHtml(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}