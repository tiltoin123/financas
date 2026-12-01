-- Renomeia o domínio financeiro sem recriar tabelas ou perder dados.
-- MySQL executa DDL com commit implícito: aplique em manutenção e com backup verificado.

SET @schema_atual = DATABASE();

-- Estados ambíguos devem falhar em vez de escolher uma tabela silenciosamente.
SET @antiga = EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'recorrencias');
SET @nova = EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'lancamentos');
SET @sql = IF(@antiga = 1 AND @nova = 1, 'SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''Existem recorrencias e lancamentos; resolva o estado ambiguo antes da migration''', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @antiga = EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'eventos');
SET @nova = EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'ocorrencias');
SET @sql = IF(@antiga = 1 AND @nova = 1, 'SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''Existem eventos e ocorrencias; resolva o estado ambiguo antes da migration''', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Preserva IDs, valores, AUTO_INCREMENT e relacionamentos.
SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'recorrencias')
    AND NOT EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'lancamentos'),
    'RENAME TABLE `recorrencias` TO `lancamentos`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'eventos')
    AND NOT EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'ocorrencias'),
    'RENAME TABLE `eventos` TO `ocorrencias`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- A FK precisa sair antes da coluna recorrencia_id ser renomeada.
SET @fk_origem = (
    SELECT k.constraint_name
    FROM information_schema.key_column_usage k
    WHERE k.table_schema = @schema_atual
      AND k.table_name = 'ocorrencias'
      AND k.column_name = 'recorrencia_id'
      AND k.referenced_table_name IS NOT NULL
    LIMIT 1
);
SET @sql = IF(@fk_origem IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `ocorrencias` DROP FOREIGN KEY `', REPLACE(@fk_origem, '`', '``'), '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND column_name = 'recorrencia_id')
    AND NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND column_name = 'lancamento_id'),
    'ALTER TABLE `ocorrencias` RENAME COLUMN `recorrencia_id` TO `lancamento_id`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Índices: apenas os nomes mudam; as estruturas e os dados são preservados.
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'lancamentos' AND index_name = 'idx_recorrencias_usuario') AND NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'lancamentos' AND index_name = 'idx_lancamentos_usuario'), 'ALTER TABLE `lancamentos` RENAME INDEX `idx_recorrencias_usuario` TO `idx_lancamentos_usuario`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'lancamentos' AND index_name = 'idx_recorrencias_periodo') AND NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'lancamentos' AND index_name = 'idx_lancamentos_periodo'), 'ALTER TABLE `lancamentos` RENAME INDEX `idx_recorrencias_periodo` TO `idx_lancamentos_periodo`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'lancamentos' AND index_name = 'categoria_id') AND NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'lancamentos' AND index_name = 'idx_lancamentos_categoria'), 'ALTER TABLE `lancamentos` RENAME INDEX `categoria_id` TO `idx_lancamentos_categoria`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND index_name = 'idx_eventos_usuario_data') AND NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND index_name = 'idx_ocorrencias_usuario_data'), 'ALTER TABLE `ocorrencias` RENAME INDEX `idx_eventos_usuario_data` TO `idx_ocorrencias_usuario_data`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND index_name = 'categoria_id') AND NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND index_name = 'idx_ocorrencias_categoria'), 'ALTER TABLE `ocorrencias` RENAME INDEX `categoria_id` TO `idx_ocorrencias_categoria`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND index_name = 'recorrencia_id') AND NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND index_name = 'idx_ocorrencias_lancamento'), 'ALTER TABLE `ocorrencias` RENAME INDEX `recorrencia_id` TO `idx_ocorrencias_lancamento`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Se a coluna já havia sido renomeada por uma execução interrompida, normaliza o índice antigo.
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND index_name = 'lancamento_id') AND NOT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND index_name = 'idx_ocorrencias_lancamento'), 'ALTER TABLE `ocorrencias` RENAME INDEX `lancamento_id` TO `idx_ocorrencias_lancamento`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Normaliza foreign keys. Cada relação conserva sua regra ON DELETE original.
SET @fk = (SELECT constraint_name FROM information_schema.key_column_usage WHERE table_schema = @schema_atual AND table_name = 'lancamentos' AND column_name = 'usuario_id' AND referenced_table_name = 'usuarios' LIMIT 1);
SET @sql = IF(@fk IS NULL OR @fk = 'fk_lancamentos_usuario', 'SELECT 1', CONCAT('ALTER TABLE `lancamentos` DROP FOREIGN KEY `', REPLACE(@fk, '`', '``'), '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema = @schema_atual AND table_name = 'lancamentos' AND constraint_name = 'fk_lancamentos_usuario'), 'SELECT 1', 'ALTER TABLE `lancamentos` ADD CONSTRAINT `fk_lancamentos_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk = (SELECT constraint_name FROM information_schema.key_column_usage WHERE table_schema = @schema_atual AND table_name = 'lancamentos' AND column_name = 'categoria_id' AND referenced_table_name = 'categorias' LIMIT 1);
SET @sql = IF(@fk IS NULL OR @fk = 'fk_lancamentos_categoria', 'SELECT 1', CONCAT('ALTER TABLE `lancamentos` DROP FOREIGN KEY `', REPLACE(@fk, '`', '``'), '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema = @schema_atual AND table_name = 'lancamentos' AND constraint_name = 'fk_lancamentos_categoria'), 'SELECT 1', 'ALTER TABLE `lancamentos` ADD CONSTRAINT `fk_lancamentos_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categorias` (`id`) ON DELETE SET NULL');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk = (SELECT constraint_name FROM information_schema.key_column_usage WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND column_name = 'usuario_id' AND referenced_table_name = 'usuarios' LIMIT 1);
SET @sql = IF(@fk IS NULL OR @fk = 'fk_ocorrencias_usuario', 'SELECT 1', CONCAT('ALTER TABLE `ocorrencias` DROP FOREIGN KEY `', REPLACE(@fk, '`', '``'), '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema = @schema_atual AND table_name = 'ocorrencias' AND constraint_name = 'fk_ocorrencias_usuario'), 'SELECT 1', 'ALTER TABLE `ocorrencias` ADD CONSTRAINT `fk_ocorrencias_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk = (SELECT constraint_name FROM information_schema.key_column_usage WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND column_name = 'categoria_id' AND referenced_table_name = 'categorias' LIMIT 1);
SET @sql = IF(@fk IS NULL OR @fk = 'fk_ocorrencias_categoria', 'SELECT 1', CONCAT('ALTER TABLE `ocorrencias` DROP FOREIGN KEY `', REPLACE(@fk, '`', '``'), '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema = @schema_atual AND table_name = 'ocorrencias' AND constraint_name = 'fk_ocorrencias_categoria'), 'SELECT 1', 'ALTER TABLE `ocorrencias` ADD CONSTRAINT `fk_ocorrencias_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categorias` (`id`) ON DELETE SET NULL');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk = (SELECT constraint_name FROM information_schema.key_column_usage WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND column_name = 'lancamento_id' AND referenced_table_name = 'lancamentos' LIMIT 1);
SET @sql = IF(@fk IS NULL OR @fk = 'fk_ocorrencias_lancamento', 'SELECT 1', CONCAT('ALTER TABLE `ocorrencias` DROP FOREIGN KEY `', REPLACE(@fk, '`', '``'), '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = IF(EXISTS(SELECT 1 FROM information_schema.table_constraints WHERE constraint_schema = @schema_atual AND table_name = 'ocorrencias' AND constraint_name = 'fk_ocorrencias_lancamento'), 'SELECT 1', 'ALTER TABLE `ocorrencias` ADD CONSTRAINT `fk_ocorrencias_lancamento` FOREIGN KEY (`lancamento_id`) REFERENCES `lancamentos` (`id`) ON DELETE RESTRICT');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Pós-condições: a migration só termina se o domínio novo estiver íntegro.
SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'lancamentos')
    AND EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = @schema_atual AND table_name = 'ocorrencias')
    AND EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'ocorrencias' AND column_name = 'lancamento_id'),
    'SELECT 1',
    'SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''Migration incompleta: dominio financeiro novo nao foi encontrado'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.referential_constraints
        WHERE BINARY constraint_schema = BINARY @schema_atual
          AND table_name = 'ocorrencias'
          AND constraint_name = 'fk_ocorrencias_lancamento'
          AND referenced_table_name = 'lancamentos'
          AND delete_rule = 'RESTRICT'
    ),
    'SELECT 1',
    'SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''FK ocorrencias.lancamento_id sem ON DELETE RESTRICT'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;