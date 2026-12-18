-- Personal Vault automation — Auto Slot Upgrade + Slot Retopup + Sponsor Income
-- Run in phpMyAdmin on the LIVE database (same one buy-robo/etc. use)
-- Safe for MySQL 5.7 / MariaDB (no ADD COLUMN IF NOT EXISTS) — every change
-- below only runs if it isn't already there, so this is safe to run even if
-- part of it was already applied.

SET @db := DATABASE();

-- users: Personal Vault address + deploy timestamp
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'users' AND COLUMN_NAME = 'vault_address'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE `users` ADD COLUMN `vault_address` VARCHAR(42) NULL DEFAULT NULL AFTER `chain_registered`, ADD INDEX `users_vault_address_index` (`vault_address`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'users' AND COLUMN_NAME = 'vault_deployed_at'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE `users` ADD COLUMN `vault_deployed_at` DATETIME NULL DEFAULT NULL AFTER `vault_address`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- users: Auto Slot Upgrade earmark balance (Personal Vault system — separate
-- from the legacy auto_upgrade_balance/auto_upgrade_used columns, do not confuse)
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'users' AND COLUMN_NAME = 'vault_auto_upgrade_balance'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE `users` ADD COLUMN `vault_auto_upgrade_balance` DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER `vault_deployed_at`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'users' AND COLUMN_NAME = 'vault_auto_upgrade_used'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE `users` ADD COLUMN `vault_auto_upgrade_used` DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER `vault_auto_upgrade_balance`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- vault_slot_retopup_counters: per-(user, slot) earmark + retopup position counters
CREATE TABLE IF NOT EXISTS `vault_slot_retopup_counters` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `slot_number` TINYINT UNSIGNED NOT NULL,
  `purchase_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `vault_retopup_user_slot_unique` (`user_id`, `slot_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vault_slot_retopup_counters' AND COLUMN_NAME = 'retopup_count'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE `vault_slot_retopup_counters` ADD COLUMN `retopup_count` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `purchase_count`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- vault_automation_logs: audit trail for every Auto Upgrade / Retopup / Sponsor Income event
CREATE TABLE IF NOT EXISTS `vault_automation_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `event_type` VARCHAR(32) NOT NULL,
  `slot_number` TINYINT UNSIGNED NULL DEFAULT NULL,
  `amount` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `balance_after` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `counterparty_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `stake_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `onchain_tx_hash` VARCHAR(100) NULL DEFAULT NULL,
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `vault_automation_logs_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
