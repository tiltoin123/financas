SET @schema_atual = DATABASE();

SET @sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = @schema_atual
          AND table_name = 'usuarios'
          AND column_name = 'email_token_hash'
    ),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_token_hash` CHAR(64) NULL AFTER `senha`'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = @schema_atual
          AND table_name = 'usuarios'
          AND column_name = 'email_token_expiracao'
    ),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_token_expiracao` DATETIME NULL AFTER `email_token_hash`'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = @schema_atual
          AND table_name = 'usuarios'
          AND column_name = 'status'
    ),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `status` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `email_token_expiracao`'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = @schema_atual
          AND table_name = 'usuarios'
          AND index_name = 'idx_usuarios_email_token_hash'
    ),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD INDEX `idx_usuarios_email_token_hash` (`email_token_hash`)'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;