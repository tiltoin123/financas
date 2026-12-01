SET @schema_atual = DATABASE();

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND column_name = 'email_pendente'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_pendente` VARCHAR(100) NULL AFTER `email`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND column_name = 'email_alteracao_token_atual_hash'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_alteracao_token_atual_hash` CHAR(64) NULL AFTER `email_token_expiracao`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND column_name = 'email_alteracao_token_novo_hash'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_alteracao_token_novo_hash` CHAR(64) NULL AFTER `email_alteracao_token_atual_hash`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND column_name = 'email_alteracao_atual_confirmado_em'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_alteracao_atual_confirmado_em` DATETIME NULL AFTER `email_alteracao_token_novo_hash`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND column_name = 'email_alteracao_novo_confirmado_em'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_alteracao_novo_confirmado_em` DATETIME NULL AFTER `email_alteracao_atual_confirmado_em`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND column_name = 'email_alteracao_expiracao'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_alteracao_expiracao` DATETIME NULL AFTER `email_alteracao_novo_confirmado_em`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND index_name = 'idx_usuarios_email_alteracao_token_atual'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD INDEX `idx_usuarios_email_alteracao_token_atual` (`email_alteracao_token_atual_hash`)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND index_name = 'idx_usuarios_email_alteracao_token_novo'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD INDEX `idx_usuarios_email_alteracao_token_novo` (`email_alteracao_token_novo_hash`)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;