<?php

declare(strict_types=1);

namespace Tests\Support;

use Core\Config;
use Core\Db;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

abstract class DatabaseTestCase extends TestCase
{
    protected PDO $pdo;
    private array $configOriginal;

    protected function setUp(): void
    {
        parent::setUp();

        $ambiente = parse_ini_file(TEST_ROOT . '/.env', false, INI_SCANNER_RAW);
        if (!is_array($ambiente)) {
            throw new RuntimeException('Não foi possível ler a configuração local para criar a conexão de teste.');
        }

        $banco = $ambiente['DB_TEST_DATABASE'] ?? 'financas_test';
        if (!str_ends_with($banco, '_test')) {
            throw new RuntimeException('Os testes de banco só podem usar uma base com sufixo _test.');
        }

        $host = $ambiente['DB_HOST'] ?? '127.0.0.1';
        $porta = $ambiente['DB_PORT'] ?? '3306';
        $usuario = $ambiente['DB_USERNAME'] ?? 'root';
        $senha = $ambiente['DB_PASSWORD'] ?? '';

        $servidor = new PDO(
            "mysql:host={$host};port={$porta};charset=utf8mb4",
            $usuario,
            $senha,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
        $servidor->exec(
            'CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $banco) . '`
             CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci'
        );

        $this->pdo = new PDO(
            "mysql:host={$host};port={$porta};dbname={$banco};charset=utf8mb4",
            $usuario,
            $senha,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );

        $nomeBanco = (string) $this->pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($nomeBanco !== $banco || !str_ends_with($nomeBanco, '_test')) {
            throw new RuntimeException('Conexão recusada: banco de testes inesperado.');
        }

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS usuarios (
                id INT NOT NULL AUTO_INCREMENT,
                nome VARCHAR(100) NOT NULL,
                email VARCHAR(100) NOT NULL,
                senha VARCHAR(255) NOT NULL,
                email_token_hash CHAR(64) NULL,
                email_token_expiracao DATETIME NULL,
                status TINYINT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE KEY email (email),
                KEY idx_usuarios_email_token_hash (email_token_hash)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );

        $db = new ReflectionClass(Db::class);
        $db->getProperty('instance')->setValue(null, $this->pdo);

        $config = new ReflectionClass(Config::class);
        $propriedade = $config->getProperty('data');
        $this->configOriginal = $propriedade->getValue();
        $propriedade->setValue(null, [
            'APP_URL' => 'http://localhost/financas',
            'EMAIL_VALIDATION_TTL_MINUTES' => '1440',
            'EMAIL_VALIDATION_RESEND_INTERVAL_SECONDS' => '300',
        ]);

        $this->pdo->exec('DELETE FROM usuarios');
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $this->pdo->exec('DELETE FROM usuarios');

        $config = new ReflectionClass(Config::class);
        $config->getProperty('data')->setValue(null, $this->configOriginal);

        $db = new ReflectionClass(Db::class);
        $db->getProperty('instance')->setValue(null, null);

        $_SESSION = [];
        parent::tearDown();
    }

    protected function linhaUsuario(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM usuarios WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $linha = $stmt->fetch();

        if (!$linha) {
            throw new RuntimeException('Usuário de teste não encontrado.');
        }

        return $linha;
    }
}