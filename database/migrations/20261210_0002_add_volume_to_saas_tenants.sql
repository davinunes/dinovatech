-- Migration: 20261210_0002_add_volume_to_saas_tenants.sql
-- Description: Adiciona colunas volume_mount_path e volume_host_path em saas_tenants para persistência de dados no K3s (PVC local-path ou hostPath)

SET FOREIGN_KEY_CHECKS = 0;

SET @dbname = DATABASE();
SET @tablename = "saas_tenants";

-- 1. volume_mount_path
SET @columnname = "volume_mount_path";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)) > 0,
  "SELECT 1",
  "ALTER TABLE saas_tenants ADD COLUMN volume_mount_path VARCHAR(255) NULL DEFAULT NULL COMMENT 'Mount path dentro do container (ex: /data). Se vazio, pod é stateless.' AFTER readiness_path;"
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. volume_host_path
SET @columnname = "volume_host_path";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE (table_name = @tablename) AND (table_schema = @dbname) AND (column_name = @columnname)) > 0,
  "SELECT 1",
  "ALTER TABLE saas_tenants ADD COLUMN volume_host_path VARCHAR(255) NULL DEFAULT NULL COMMENT 'Caminho hostPath opcional no nó K3s. Se vazio com mount_path definido, cria PVC local-path.' AFTER volume_mount_path;"
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET FOREIGN_KEY_CHECKS = 1;
