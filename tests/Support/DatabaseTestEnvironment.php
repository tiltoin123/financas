<?php

declare(strict_types=1);

namespace Tests\Support;

use Core\Config;
use Core\Db;
use PDO;
use ReflectionClass;
use RuntimeException;

final class DatabaseTestEnvironment
{
    private PDO $pdo;
    private array $configOriginal;
    private string $lockName = '';

    public function setUp(): void
    {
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

        $this->lockName = $banco . '_usuarios_integration_tests';
        $lock = $this->pdo->prepare('SELECT GET_LOCK(:lock_name, 30)');
        $lock->execute([':lock_name' => $this->lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Não foi possível obter o lock exclusivo do banco de testes.');
        }

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS usuarios (
                id INT NOT NULL AUTO_INCREMENT,
                nome VARCHAR(100) NOT NULL,
                email VARCHAR(100) NOT NULL,
                email_pendente VARCHAR(100) NULL,
                senha VARCHAR(255) NOT NULL,
                email_token_hash CHAR(64) NULL,
                email_token_expiracao DATETIME NULL,
                email_validado_em DATETIME NULL,
                email_alteracao_token_atual_hash CHAR(64) NULL,
                email_alteracao_token_novo_hash CHAR(64) NULL,
                email_alteracao_chave_conclusao_hash CHAR(64) NULL,
                email_alteracao_atual_confirmado_em DATETIME NULL,
                email_alteracao_novo_confirmado_em DATETIME NULL,
                email_alteracao_expiracao DATETIME NULL,
                senha_reset_token_hash CHAR(64) NULL,
                senha_reset_token_expiracao DATETIME NULL,
                status TINYINT UNSIGNED NOT NULL DEFAULT 1,
                auth_version INT UNSIGNED NOT NULL DEFAULT 0,
                last_login DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY email (email),
                KEY idx_usuarios_email_token_hash (email_token_hash),
                KEY idx_usuarios_email_alteracao_token_atual (email_alteracao_token_atual_hash),
                KEY idx_usuarios_email_alteracao_token_novo (email_alteracao_token_novo_hash),
                KEY idx_usuarios_senha_reset_token_hash (senha_reset_token_hash)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );

        $this->pdo->exec((string) file_get_contents(
            TEST_ROOT . '/database/migrations/20261130_validacao_email.sql'
        ));
        $this->pdo->exec((string) file_get_contents(
            TEST_ROOT . '/database/migrations/20261201_redefinicao_senha.sql'
        ));
        $this->pdo->exec((string) file_get_contents(
            TEST_ROOT . '/database/migrations/20261201_perfil_usuario.sql'
        ));
        $this->pdo->exec((string) file_get_contents(
            TEST_ROOT . '/database/migrations/20261211_login_validacao_email.sql'
        ));

        // Garante isolamento mesmo quando uma execução anterior foi interrompida antes do tearDown().
        $this->pdo->exec('DELETE FROM usuarios');

        $db = new ReflectionClass(Db::class);
        $db->getProperty('instance')->setValue(null, $this->pdo);

        $config = new ReflectionClass(Config::class);
        $propriedade = $config->getProperty('data');
        $this->configOriginal = $propriedade->getValue(null);
        $propriedade->setValue(null, [
            'APP_URL' => 'http://localhost/financas',
            'EMAIL_VALIDATION_TTL_MINUTES' => '1440',
            'EMAIL_VALIDATION_RESEND_INTERVAL_SECONDS' => '300',
            'PASSWORD_RESET_TTL_MINUTES' => '30',
            'PASSWORD_RESET_RESEND_INTERVAL_SECONDS' => '300',
            'EMAIL_CHANGE_TTL_MINUTES' => '30',
            'EMAIL_CHANGE_RESEND_INTERVAL_SECONDS' => '300',
        ]);

        $_SESSION = [];
    }

    public function tearDown(): void
    {
        try {
            $this->pdo->exec('DELETE FROM usuarios');

            $config = new ReflectionClass(Config::class);
            $config->getProperty('data')->setValue(null, $this->configOriginal);

            $db = new ReflectionClass(Db::class);
            $db->getProperty('instance')->setValue(null, null);

            $_SESSION = [];
        } finally {
            if ($this->lockName !== '') {
                $lock = $this->pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
                $lock->execute([':lock_name' => $this->lockName]);
                $this->lockName = '';
            }
        }
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function linhaUsuario(int $id): array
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