SET @schema_atual = DATABASE();

SET @sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = @schema_atual
          AND table_name = 'usuarios'
          AND column_name = 'senha_reset_token_hash'
    ),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `senha_reset_token_hash` CHAR(64) NULL AFTER `email_token_expiracao`'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = @schema_atual
          AND table_name = 'usuarios'
          AND column_name = 'senha_reset_token_expiracao'
    ),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `senha_reset_token_expiracao` DATETIME NULL AFTER `senha_reset_token_hash`'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = @schema_atual
          AND table_name = 'usuarios'
          AND column_name = 'auth_version'
    ),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `auth_version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `status`'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = @schema_atual
          AND table_name = 'usuarios'
          AND index_name = 'idx_usuarios_senha_reset_token_hash'
    ),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD INDEX `idx_usuarios_senha_reset_token_hash` (`senha_reset_token_hash`)'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;