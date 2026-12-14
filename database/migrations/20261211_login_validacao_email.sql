SET @schema_atual = DATABASE();

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND column_name = 'last_login'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `last_login` DATETIME NULL AFTER `auth_version`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @email_validado_existia = EXISTS(
    SELECT 1 FROM information_schema.columns
    WHERE table_schema = @schema_atual
      AND table_name = 'usuarios'
      AND column_name = 'email_validado_em'
);

SET @sql = IF(
    @email_validado_existia,
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_validado_em` DATETIME NULL AFTER `email_token_expiracao`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = @schema_atual AND table_name = 'usuarios' AND column_name = 'email_alteracao_chave_conclusao_hash'),
    'SELECT 1',
    'ALTER TABLE `usuarios` ADD COLUMN `email_alteracao_chave_conclusao_hash` CHAR(64) NULL AFTER `email_alteracao_token_novo_hash`'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Somente na primeira aplicação: contas ativas anteriores à implantação já
-- podiam acessar o sistema e são tratadas como possuidoras de endereço validado.
SET @sql = IF(
    @email_validado_existia,
    'SELECT 1',
    'UPDATE usuarios SET email_validado_em = NOW() WHERE status = 1 AND email_validado_em IS NULL'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;