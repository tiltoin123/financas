<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use Core\Config;
use Core\Email;
use Core\EmailException;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tests\Support\FakePHPMailer;

final class EmailTest extends TestCase
{
    /** @var string[] */
    private const CHAVES = [
        'APP_NAME',
        'MAIL_HOST',
        'MAIL_PORT',
        'MAIL_USERNAME',
        'MAIL_PASSWORD',
        'MAIL_ENCRYPTION',
        'MAIL_SMTP_AUTH',
        'MAIL_FROM_ADDRESS',
        'MAIL_FROM_NAME',
        'MAIL_TIMEOUT',
    ];

    private array $configOriginal;
    private array $envOriginal = [];
    private array $serverOriginal = [];

    protected function setUp(): void
    {
        $this->configOriginal = $this->dadosConfig();

        foreach (self::CHAVES as $chave) {
            $this->envOriginal[$chave] = $_ENV[$chave] ?? null;
            $this->serverOriginal[$chave] = $_SERVER[$chave] ?? null;
        }

        $this->definirConfig($this->configuracaoValida());
    }

    protected function tearDown(): void
    {
        $this->definirConfig($this->configOriginal);

        foreach (self::CHAVES as $chave) {
            $this->restaurarVariavel($_ENV, $chave, $this->envOriginal[$chave]);
            $this->restaurarVariavel($_SERVER, $chave, $this->serverOriginal[$chave]);

            if ($this->envOriginal[$chave] === null) {
                putenv($chave);
            } else {
                putenv("{$chave}={$this->envOriginal[$chave]}");
            }
        }
    }

    public function testCarregaConfiguracaoSmtpValidaDoArquivoEnv(): void
    {
        $arquivo = tempnam(sys_get_temp_dir(), 'financas-mail-');
        self::assertNotFalse($arquivo);

        file_put_contents($arquivo, implode(PHP_EOL, [
            'MAIL_HOST=smtp.example.test',
            'MAIL_PORT=2525',
            'MAIL_USERNAME=usuario',
            'MAIL_PASSWORD=segredo',
            'MAIL_ENCRYPTION=ssl',
            'MAIL_SMTP_AUTH=true',
            'MAIL_FROM_ADDRESS=remetente@example.test',
            'MAIL_FROM_NAME="Finanças Teste"',
            'MAIL_TIMEOUT=15',
        ]));

        try {
            $this->definirConfig([]);
            Config::loadDotEnv($arquivo);
            [$email, $mailer] = $this->emailComFake();

            $email->enviar('destino@example.test', 'Assunto', 'Mensagem');

            self::assertSame('smtp', $mailer->Mailer);
            self::assertSame('smtp.example.test', $mailer->Host);
            self::assertSame(2525, $mailer->Port);
            self::assertTrue($mailer->SMTPAuth);
            self::assertSame('usuario', $mailer->Username);
            self::assertSame('segredo', $mailer->Password);
            self::assertSame(PHPMailer::ENCRYPTION_SMTPS, $mailer->SMTPSecure);
            self::assertFalse($mailer->SMTPAutoTLS);
            self::assertSame(15, $mailer->Timeout);
            self::assertSame('remetente@example.test', $mailer->From);
            self::assertSame('Finanças Teste', $mailer->FromName);
            self::assertSame(PHPMailer::CHARSET_UTF8, $mailer->CharSet);
        } finally {
            unlink($arquivo);
        }
    }

    #[DataProvider('configuracoesInvalidas')]
    public function testRejeitaConfiguracaoAusenteOuInvalida(array $alteracoes, string $mensagem): void
    {
        $this->definirConfig(array_replace($this->configuracaoValida(), $alteracoes));
        [$email, $mailer] = $this->emailComFake();

        $this->expectException(EmailException::class);
        $this->expectExceptionMessage($mensagem);

        try {
            $email->enviar('destino@example.test', 'Assunto', 'Mensagem');
        } finally {
            self::assertSame(0, $mailer->envios);
        }
    }

    public static function configuracoesInvalidas(): array
    {
        return [
            'host ausente' => [['MAIL_HOST' => ''], 'MAIL_HOST é obrigatório'],
            'porta não numérica' => [['MAIL_PORT' => 'abc'], 'MAIL_PORT deve ser um inteiro'],
            'porta zero' => [['MAIL_PORT' => '0'], 'MAIL_PORT deve ser um inteiro'],
            'porta acima do máximo' => [['MAIL_PORT' => '65536'], 'MAIL_PORT deve ser um inteiro'],
            'criptografia inválida' => [['MAIL_ENCRYPTION' => 'starttls'], 'MAIL_ENCRYPTION deve ser tls, ssl ou none'],
            'autenticação inválida' => [['MAIL_SMTP_AUTH' => 'talvez'], 'MAIL_SMTP_AUTH deve ser verdadeiro ou falso'],
            'usuário ausente' => [['MAIL_USERNAME' => ''], 'MAIL_USERNAME é obrigatório'],
            'senha ausente' => [['MAIL_PASSWORD' => ''], 'MAIL_PASSWORD é obrigatório'],
            'remetente ausente' => [['MAIL_FROM_ADDRESS' => ''], 'MAIL_FROM_ADDRESS deve ser um e-mail válido'],
            'remetente inválido' => [['MAIL_FROM_ADDRESS' => 'invalido'], 'MAIL_FROM_ADDRESS deve ser um e-mail válido'],
            'timeout inválido' => [['MAIL_TIMEOUT' => '0'], 'MAIL_TIMEOUT deve ser um inteiro'],
        ];
    }

    public function testEnviaMensagemEmTextoSimples(): void
    {
        [$email, $mailer] = $this->emailComFake();

        $email->enviar('destino@example.test', 'Assunto simples', 'Corpo simples', false, 'Pessoa');

        self::assertSame(1, $mailer->envios);
        self::assertSame(PHPMailer::CONTENT_TYPE_PLAINTEXT, $mailer->ContentType);
        self::assertSame('Assunto simples', $mailer->Subject);
        self::assertSame('Corpo simples', $mailer->Body);
        self::assertSame('', $mailer->AltBody);
        self::assertSame([['destino@example.test', 'Pessoa']], $mailer->getToAddresses());
    }

    public function testEnviaMensagemHtmlComTextoAlternativo(): void
    {
        [$email, $mailer] = $this->emailComFake();

        $email->enviar(
            'destino@example.test',
            'Assunto HTML',
            '<h1>Olá</h1><p>Mensagem</p>',
            true,
            null,
            'Olá - Mensagem'
        );

        self::assertSame(1, $mailer->envios);
        self::assertSame(PHPMailer::CONTENT_TYPE_TEXT_HTML, $mailer->ContentType);
        self::assertSame('<h1>Olá</h1><p>Mensagem</p>', $mailer->Body);
        self::assertSame('Olá - Mensagem', $mailer->AltBody);
    }

    public function testGeraTextoAlternativoQuandoHtmlNaoOInforma(): void
    {
        [$email, $mailer] = $this->emailComFake();

        $email->enviar(
            'destino@example.test',
            'Assunto HTML',
            '<p>Olá &amp; até logo</p>',
            true
        );

        self::assertSame('Olá & até logo', $mailer->AltBody);
    }

    public function testRejeitaDestinatarioInvalidoSemTentarEnviar(): void
    {
        [$email, $mailer] = $this->emailComFake();

        try {
            $email->enviar('endereco-invalido', 'Assunto', 'Mensagem');
            self::fail('Era esperada uma EmailException.');
        } catch (EmailException $e) {
            self::assertInstanceOf(PHPMailerException::class, $e->getPrevious());
            self::assertStringContainsString('Não foi possível enviar o e-mail', $e->getMessage());
            self::assertSame(0, $mailer->envios);
        }
    }

    public function testPropagaFalhaDeConexaoSmtp(): void
    {
        $original = new PHPMailerException('SMTP Error: Could not connect to SMTP host.');
        [$email, $mailer] = $this->emailComFake();
        $mailer->falha = $original;

        try {
            $email->enviar('destino@example.test', 'Assunto', 'Mensagem');
            self::fail('Era esperada uma EmailException.');
        } catch (EmailException $e) {
            self::assertSame($original, $e->getPrevious());
            self::assertStringContainsString('Could not connect to SMTP host', $e->getMessage());
        }
    }

    public function testPropagaFalhaDeAutenticacaoSmtp(): void
    {
        $original = new PHPMailerException('SMTP Error: Could not authenticate.');
        [$email, $mailer] = $this->emailComFake();
        $mailer->falha = $original;

        try {
            $email->enviar('destino@example.test', 'Assunto', 'Mensagem');
            self::fail('Era esperada uma EmailException.');
        } catch (EmailException $e) {
            self::assertSame($original, $e->getPrevious());
            self::assertStringContainsString('Could not authenticate', $e->getMessage());
        }
    }

    public function testConverteRetornoFalsoEmExcecao(): void
    {
        [$email, $mailer] = $this->emailComFake();
        $mailer->resultado = false;
        $mailer->ErrorInfo = 'Falha informada pelo transporte.';

        try {
            $email->enviar('destino@example.test', 'Assunto', 'Mensagem');
            self::fail('Era esperada uma EmailException.');
        } catch (EmailException $e) {
            self::assertInstanceOf(PHPMailerException::class, $e->getPrevious());
            self::assertStringContainsString('Falha informada pelo transporte', $e->getMessage());
        }
    }

    public function testPermiteSmtpSemAutenticacaoESemCriptografia(): void
    {
        $this->definirConfig(array_replace($this->configuracaoValida(), [
            'MAIL_SMTP_AUTH' => 'false',
            'MAIL_USERNAME' => '',
            'MAIL_PASSWORD' => '',
            'MAIL_ENCRYPTION' => 'none',
        ]));
        [$email, $mailer] = $this->emailComFake();

        $email->enviar('destino@example.test', 'Assunto', 'Mensagem');

        self::assertFalse($mailer->SMTPAuth);
        self::assertSame('', $mailer->SMTPSecure);
        self::assertFalse($mailer->SMTPAutoTLS);
    }

    /** @return array{Email, FakePHPMailer} */
    private function emailComFake(): array
    {
        $mailer = new FakePHPMailer();
        $email = new class ($mailer) extends Email {
            public function __construct(private readonly FakePHPMailer $mailer)
            {
            }

            protected function criarCliente(): PHPMailer
            {
                return $this->mailer;
            }
        };

        return [$email, $mailer];
    }

    private function configuracaoValida(): array
    {
        return [
            'APP_NAME' => 'Finanças',
            'MAIL_HOST' => 'smtp.example.test',
            'MAIL_PORT' => '587',
            'MAIL_USERNAME' => 'usuario',
            'MAIL_PASSWORD' => 'segredo',
            'MAIL_ENCRYPTION' => 'tls',
            'MAIL_SMTP_AUTH' => 'true',
            'MAIL_FROM_ADDRESS' => 'remetente@example.test',
            'MAIL_FROM_NAME' => 'Finanças',
            'MAIL_TIMEOUT' => '10',
        ];
    }

    private function dadosConfig(): array
    {
        $reflexao = new ReflectionClass(Config::class);
        $propriedade = $reflexao->getProperty('data');

        return $propriedade->getValue();
    }

    private function definirConfig(array $dados): void
    {
        $reflexao = new ReflectionClass(Config::class);
        $propriedade = $reflexao->getProperty('data');
        $propriedade->setValue(null, $dados);
    }

    private function restaurarVariavel(array &$destino, string $chave, mixed $valor): void
    {
        if ($valor === null) {
            unset($destino[$chave]);
            return;
        }

        $destino[$chave] = $valor;
    }
}