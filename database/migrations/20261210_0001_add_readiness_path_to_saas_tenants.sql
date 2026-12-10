-- Migration: 20261210_0001_add_readiness_path_to_saas_tenants.sql
-- Description: Adiciona campo readiness_path em saas_tenants e saas_default_readiness_path em Servicos para configurar o path do readinessProbe no K3s

SET FOREIGN_KEY_CHECKS = 0;

SET @dbname = DATABASE();

-- 1. Coluna readiness_path na tabela saas_tenants
SET @tablename = "saas_tenants";
SET @columnname = "readiness_path";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)) > 0,
  "SELECT 1",
  "ALTER TABLE saas_tenants ADD COLUMN readiness_path VARCHAR(255) NOT NULL DEFAULT '/dinovatech/login.php' COMMENT 'Path HTTP do readinessProbe do container no K3s' AFTER versao_imagem;"
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Coluna saas_default_readiness_path na tabela Servicos
SET @tablename = "Servicos";
SET @columnname = "saas_default_readiness_path";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)) > 0,
  "SELECT 1",
  "ALTER TABLE Servicos ADD COLUMN saas_default_readiness_path VARCHAR(255) NOT NULL DEFAULT '/dinovatech/login.php' COMMENT 'Path HTTP padrão do readinessProbe para novos tenants' AFTER saas_default_image;"
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET FOREIGN_KEY_CHECKS = 1;
