<?php

declare(strict_types=1);

namespace Tests\Integration\Database;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LancamentosOcorrenciasMigrationTest extends TestCase
{
    private const USUARIO_ID = 900001;
    private const CATEGORIA_ID = 900001;

    private PDO $pdo;
    private string $banco;
    private string $lockName = '';

    protected function setUp(): void
    {
        parent::setUp();

        $ambiente = parse_ini_file(TEST_ROOT . '/.env', false, INI_SCANNER_RAW);
        if (!is_array($ambiente)) {
            throw new RuntimeException('Não foi possível ler a configuração do banco de testes.');
        }

        $this->banco = $ambiente['DB_TEST_DATABASE'] ?? 'financas_test';
        if (!str_ends_with($this->banco, '_test')) {
            throw new RuntimeException('A migration só pode ser testada em uma base com sufixo _test.');
        }

        $host = $ambiente['DB_HOST'] ?? '127.0.0.1';
        $porta = $ambiente['DB_PORT'] ?? '3306';
        $usuario = $ambiente['DB_USERNAME'] ?? 'root';
        $senha = $ambiente['DB_PASSWORD'] ?? '';

        $servidor = new PDO(
            "mysql:host={$host};port={$porta};charset=utf8mb4",
            $usuario,
            $senha,
            $this->opcoesPdo()
        );
        $servidor->exec(
            'CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $this->banco) . '`
             CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci'
        );

        $this->pdo = new PDO(
            "mysql:host={$host};port={$porta};dbname={$this->banco};charset=utf8mb4",
            $usuario,
            $senha,
            $this->opcoesPdo()
        );

        self::assertSame($this->banco, $this->pdo->query('SELECT DATABASE()')->fetchColumn());

        $this->lockName = $this->banco . '_usuarios_integration_tests';
        $lock = $this->pdo->prepare('SELECT GET_LOCK(:lock_name, 30)');
        $lock->execute([':lock_name' => $this->lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Não foi possível obter o lock exclusivo do banco de testes.');
        }

        $this->prepararEsquemaLegado();
        $this->inserirFixtureLegado();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->pdo)) {
                $this->limparFixture();
            }
        } finally {
            if (isset($this->pdo) && $this->lockName !== '') {
                $lock = $this->pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
                $lock->execute([':lock_name' => $this->lockName]);
                $this->lockName = '';
            }

            parent::tearDown();
        }
    }

    public function testRenomeiaPreservaDadosEPermaneceIdempotente(): void
    {
        $antesLancamentos = $this->metricas('recorrencias', 'recorrencia_id');
        $antesOcorrencias = $this->metricas('eventos', 'recorrencia_id');
        $autoIncrementAntes = $this->autoIncrement('recorrencias');

        $this->executarMigration();

        self::assertFalse($this->tabelaExiste('recorrencias'));
        self::assertFalse($this->tabelaExiste('eventos'));
        self::assertTrue($this->tabelaExiste('lancamentos'));
        self::assertTrue($this->tabelaExiste('ocorrencias'));
        self::assertFalse($this->colunaExiste('ocorrencias', 'recorrencia_id'));
        self::assertTrue($this->colunaExiste('ocorrencias', 'lancamento_id'));

        self::assertSame($antesLancamentos, $this->metricas('lancamentos', 'lancamento_id'));
        self::assertSame($antesOcorrencias, $this->metricas('ocorrencias', 'lancamento_id'));
        self::assertSame($autoIncrementAntes, $this->autoIncrement('lancamentos'));
        self::assertSame(0, $this->quantidadeOrfaos());
        self::assertSame('RESTRICT', $this->regraExclusaoLancamento());

        foreach ([
            ['lancamentos', 'idx_lancamentos_usuario'],
            ['lancamentos', 'idx_lancamentos_periodo'],
            ['lancamentos', 'idx_lancamentos_categoria'],
            ['ocorrencias', 'idx_ocorrencias_usuario_data'],
            ['ocorrencias', 'idx_ocorrencias_categoria'],
            ['ocorrencias', 'idx_ocorrencias_lancamento'],
        ] as [$tabela, $indice]) {
            self::assertTrue($this->indiceExiste($tabela, $indice), "Índice ausente: {$tabela}.{$indice}");
        }

        $this->assertRestrictImpedeApagarLancamentoMaterializado();

        $metricasAposPrimeiraExecucao = [
            $this->metricas('lancamentos', 'lancamento_id'),
            $this->metricas('ocorrencias', 'lancamento_id'),
            $this->autoIncrement('lancamentos'),
        ];

        $this->executarMigration();

        self::assertSame($metricasAposPrimeiraExecucao, [
            $this->metricas('lancamentos', 'lancamento_id'),
            $this->metricas('ocorrencias', 'lancamento_id'),
            $this->autoIncrement('lancamentos'),
        ]);
        self::assertSame(0, $this->quantidadeOrfaos());
        self::assertSame('RESTRICT', $this->regraExclusaoLancamento());
    }

    /** @return array<int, mixed> */
    private function opcoesPdo(): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];
    }

    private function prepararEsquemaLegado(): void
    {
        $this->criarUsuariosECategorias();

        $antigas = $this->tabelaExiste('recorrencias') || $this->tabelaExiste('eventos');
        $novas = $this->tabelaExiste('lancamentos') || $this->tabelaExiste('ocorrencias');

        if ($antigas && $novas) {
            throw new RuntimeException('Banco de testes em estado ambíguo antes da preparação da migration.');
        }

        if ($novas) {
            $this->reverterEsquemaNovoParaLegado();
        }

        if (!$this->tabelaExiste('recorrencias') && !$this->tabelaExiste('eventos')) {
            $this->criarTabelasLegadas();
        }

        if (!$this->tabelaExiste('recorrencias') || !$this->tabelaExiste('eventos')) {
            throw new RuntimeException('Não foi possível preparar as duas tabelas financeiras legadas.');
        }
    }

    private function criarUsuariosECategorias(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS usuarios (
                id INT NOT NULL AUTO_INCREMENT,
                nome VARCHAR(100) NOT NULL,
                email VARCHAR(100) NOT NULL,
                senha VARCHAR(255) NOT NULL,
                status TINYINT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE KEY email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS categorias (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                usuario_id INT NOT NULL,
                nome VARCHAR(100) NOT NULL,
                tipo VARCHAR(10) NOT NULL,
                PRIMARY KEY (id),
                KEY idx_categorias_usuario (usuario_id),
                CONSTRAINT categorias_ibfk_1 FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );
    }

    private function criarTabelasLegadas(): void
    {
        $this->pdo->exec(
            'CREATE TABLE recorrencias (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                usuario_id INT NOT NULL,
                categoria_id INT UNSIGNED DEFAULT NULL,
                nome VARCHAR(150) NOT NULL,
                descricao VARCHAR(255) DEFAULT NULL,
                valor DECIMAL(10,2) NOT NULL,
                data_inicio DATE NOT NULL,
                data_fim DATE DEFAULT NULL,
                periodicidade VARCHAR(10) NOT NULL,
                dia_do_mes TINYINT UNSIGNED NOT NULL,
                criado_em TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY categoria_id (categoria_id),
                KEY idx_recorrencias_usuario (usuario_id),
                KEY idx_recorrencias_periodo (data_inicio, data_fim),
                CONSTRAINT recorrencias_ibfk_1 FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
                CONSTRAINT recorrencias_ibfk_2 FOREIGN KEY (categoria_id) REFERENCES categorias (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );
        $this->pdo->exec(
            'CREATE TABLE eventos (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                usuario_id INT NOT NULL,
                categoria_id INT UNSIGNED DEFAULT NULL,
                recorrencia_id INT UNSIGNED NOT NULL,
                nome VARCHAR(150) NOT NULL,
                descricao VARCHAR(255) DEFAULT NULL,
                valor DECIMAL(10,2) NOT NULL,
                data DATE NOT NULL,
                criado_em TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY categoria_id (categoria_id),
                KEY recorrencia_id (recorrencia_id),
                KEY idx_eventos_usuario_data (usuario_id, data),
                CONSTRAINT eventos_ibfk_1 FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
                CONSTRAINT eventos_ibfk_2 FOREIGN KEY (categoria_id) REFERENCES categorias (id) ON DELETE SET NULL,
                CONSTRAINT eventos_ibfk_3 FOREIGN KEY (recorrencia_id) REFERENCES recorrencias (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );
    }

    private function reverterEsquemaNovoParaLegado(): void
    {
        if (!$this->tabelaExiste('lancamentos') || !$this->tabelaExiste('ocorrencias')) {
            throw new RuntimeException('O esquema novo está incompleto e não pode ser revertido para o teste.');
        }

        $this->removerForeignKeys('ocorrencias');
        $this->removerForeignKeys('lancamentos');

        $this->renomearIndiceSeExistir('lancamentos', 'idx_lancamentos_usuario', 'idx_recorrencias_usuario');
        $this->renomearIndiceSeExistir('lancamentos', 'idx_lancamentos_periodo', 'idx_recorrencias_periodo');
        $this->renomearIndiceSeExistir('lancamentos', 'idx_lancamentos_categoria', 'categoria_id');
        $this->renomearIndiceSeExistir('ocorrencias', 'idx_ocorrencias_usuario_data', 'idx_eventos_usuario_data');
        $this->renomearIndiceSeExistir('ocorrencias', 'idx_ocorrencias_categoria', 'categoria_id');
        $this->renomearIndiceSeExistir('ocorrencias', 'idx_ocorrencias_lancamento', 'recorrencia_id');

        if ($this->colunaExiste('ocorrencias', 'lancamento_id')) {
            $this->pdo->exec('ALTER TABLE ocorrencias RENAME COLUMN lancamento_id TO recorrencia_id');
        }

        $this->pdo->exec('RENAME TABLE ocorrencias TO eventos, lancamentos TO recorrencias');
        $this->adicionarForeignKeysLegadas();
    }

    private function removerForeignKeys(string $tabela): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT constraint_name
             FROM information_schema.table_constraints
             WHERE constraint_schema = :schema
               AND table_name = :tabela
               AND constraint_type = :tipo'
        );
        $stmt->execute([
            ':schema' => $this->banco,
            ':tabela' => $tabela,
            ':tipo' => 'FOREIGN KEY',
        ]);

        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $constraint) {
            $this->pdo->exec(
                'ALTER TABLE `' . str_replace('`', '``', $tabela) . '` DROP FOREIGN KEY `'
                . str_replace('`', '``', (string) $constraint) . '`'
            );
        }
    }

    private function adicionarForeignKeysLegadas(): void
    {
        $this->pdo->exec(
            'ALTER TABLE recorrencias
             ADD CONSTRAINT recorrencias_ibfk_1 FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
             ADD CONSTRAINT recorrencias_ibfk_2 FOREIGN KEY (categoria_id) REFERENCES categorias (id) ON DELETE SET NULL'
        );
        $this->pdo->exec(
            'ALTER TABLE eventos
             ADD CONSTRAINT eventos_ibfk_1 FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
             ADD CONSTRAINT eventos_ibfk_2 FOREIGN KEY (categoria_id) REFERENCES categorias (id) ON DELETE SET NULL,
             ADD CONSTRAINT eventos_ibfk_3 FOREIGN KEY (recorrencia_id) REFERENCES recorrencias (id) ON DELETE RESTRICT'
        );
    }

    private function renomearIndiceSeExistir(string $tabela, string $atual, string $novo): void
    {
        if ($this->indiceExiste($tabela, $atual) && !$this->indiceExiste($tabela, $novo)) {
            $this->pdo->exec(
                'ALTER TABLE `' . str_replace('`', '``', $tabela) . '` RENAME INDEX `'
                . str_replace('`', '``', $atual) . '` TO `' . str_replace('`', '``', $novo) . '`'
            );
        }
    }

    private function inserirFixtureLegado(): void
    {
        $this->limparFixture();

        $stmt = $this->pdo->prepare(
            'INSERT INTO usuarios (id, nome, email, senha, status)
             VALUES (:id, :nome, :email, :senha, 1)'
        );
        $stmt->execute([
            ':id' => self::USUARIO_ID,
            ':nome' => 'Migration Test',
            ':email' => 'migration-test@invalid.local',
            ':senha' => 'teste',
        ]);

        $stmt = $this->pdo->prepare(
            'INSERT INTO categorias (id, usuario_id, nome, tipo)
             VALUES (:id, :usuario_id, :nome, :tipo)'
        );
        $stmt->execute([
            ':id' => self::CATEGORIA_ID,
            ':usuario_id' => self::USUARIO_ID,
            ':nome' => 'Migration Test',
            ':tipo' => 'despesa',
        ]);

        $this->pdo->exec(
            "INSERT INTO recorrencias
                (id, usuario_id, categoria_id, nome, descricao, valor, data_inicio, data_fim, periodicidade, dia_do_mes)
             VALUES
                (900001, 900001, 900001, 'Receita teste', 'preservar', 1500.25, '2026-01-05', NULL, 'mensal', 5),
                (900002, 900001, 900001, 'Despesa teste', 'preservar', -200.10, '2026-01-10', '2026-12-10', 'mensal', 10)"
        );
        $this->pdo->exec(
            "INSERT INTO eventos
                (id, usuario_id, categoria_id, recorrencia_id, nome, descricao, valor, data)
             VALUES
                (900001, 900001, 900001, 900001, 'Receita teste', 'preservar', 1500.25, '2026-01-05'),
                (900002, 900001, 900001, 900002, 'Despesa teste', 'preservar', -200.10, '2026-01-10'),
                (900003, 900001, 900001, 900001, 'Receita teste', 'preservar', 1500.25, '2026-02-05')"
        );
    }

    private function executarMigration(): void
    {
        $sql = file_get_contents(TEST_ROOT . '/database/migrations/20261201_lancamentos_ocorrencias.sql');
        if (!is_string($sql) || trim($sql) === '') {
            throw new RuntimeException('Migration financeira não encontrada ou vazia.');
        }

        $this->pdo->exec($sql);
    }

    /** @return array{quantidade: int, soma_valores: string, soma_ids: int, soma_origem: int} */
    private function metricas(string $tabela, string $colunaOrigem): array
    {
        $coluna = $tabela === 'recorrencias' || $tabela === 'lancamentos' ? 'id' : $colunaOrigem;
        $stmt = $this->pdo->query(
            'SELECT COUNT(*) AS quantidade,
                    CAST(COALESCE(SUM(valor), 0) AS CHAR) AS soma_valores,
                    COALESCE(SUM(id), 0) AS soma_ids,
                    COALESCE(SUM(`' . str_replace('`', '``', $coluna) . '`), 0) AS soma_origem
             FROM `' . str_replace('`', '``', $tabela) . '`
             WHERE usuario_id = ' . self::USUARIO_ID
        );
        $linha = $stmt->fetch();

        return [
            'quantidade' => (int) $linha['quantidade'],
            'soma_valores' => number_format((float) $linha['soma_valores'], 2, '.', ''),
            'soma_ids' => (int) $linha['soma_ids'],
            'soma_origem' => (int) $linha['soma_origem'],
        ];
    }

    private function quantidadeOrfaos(): int
    {
        return (int) $this->pdo->query(
            'SELECT COUNT(*)
             FROM ocorrencias o
             LEFT JOIN lancamentos l ON l.id = o.lancamento_id
             WHERE l.id IS NULL'
        )->fetchColumn();
    }

    private function regraExclusaoLancamento(): string
    {
        $stmt = $this->pdo->prepare(
            'SELECT delete_rule
             FROM information_schema.referential_constraints
             WHERE constraint_schema = :schema
               AND table_name = :tabela
               AND constraint_name = :constraint'
        );
        $stmt->execute([
            ':schema' => $this->banco,
            ':tabela' => 'ocorrencias',
            ':constraint' => 'fk_ocorrencias_lancamento',
        ]);

        return (string) $stmt->fetchColumn();
    }

    private function assertRestrictImpedeApagarLancamentoMaterializado(): void
    {
        try {
            $this->pdo->exec('DELETE FROM lancamentos WHERE id = 900001');
            self::fail('A FK RESTRICT deveria impedir a exclusão do lançamento materializado.');
        } catch (PDOException $e) {
            self::assertSame('23000', $e->getCode());
            self::assertSame(1451, (int) ($e->errorInfo[1] ?? 0));
        }
    }

    private function autoIncrement(string $tabela): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT auto_increment
             FROM information_schema.tables
             WHERE table_schema = :schema AND table_name = :tabela'
        );
        $stmt->execute([':schema' => $this->banco, ':tabela' => $tabela]);
        return (int) $stmt->fetchColumn();
    }

    private function tabelaExiste(string $tabela): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = :schema AND table_name = :tabela'
        );
        $stmt->execute([':schema' => $this->banco, ':tabela' => $tabela]);
        return (int) $stmt->fetchColumn() === 1;
    }

    private function colunaExiste(string $tabela, string $coluna): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = :schema AND table_name = :tabela AND column_name = :coluna'
        );
        $stmt->execute([':schema' => $this->banco, ':tabela' => $tabela, ':coluna' => $coluna]);
        return (int) $stmt->fetchColumn() === 1;
    }

    private function indiceExiste(string $tabela, string $indice): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = :schema AND table_name = :tabela AND index_name = :indice'
        );
        $stmt->execute([':schema' => $this->banco, ':tabela' => $tabela, ':indice' => $indice]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function limparFixture(): void
    {
        if ($this->tabelaExiste('ocorrencias')) {
            $this->pdo->exec('DELETE FROM ocorrencias WHERE usuario_id = ' . self::USUARIO_ID);
        }
        if ($this->tabelaExiste('eventos')) {
            $this->pdo->exec('DELETE FROM eventos WHERE usuario_id = ' . self::USUARIO_ID);
        }
        if ($this->tabelaExiste('lancamentos')) {
            $this->pdo->exec('DELETE FROM lancamentos WHERE usuario_id = ' . self::USUARIO_ID);
        }
        if ($this->tabelaExiste('recorrencias')) {
            $this->pdo->exec('DELETE FROM recorrencias WHERE usuario_id = ' . self::USUARIO_ID);
        }
        if ($this->tabelaExiste('categorias')) {
            $this->pdo->exec('DELETE FROM categorias WHERE usuario_id = ' . self::USUARIO_ID);
        }
        if ($this->tabelaExiste('usuarios')) {
            $this->pdo->exec('DELETE FROM usuarios WHERE id = ' . self::USUARIO_ID);
        }
    }
}