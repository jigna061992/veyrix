-- =============================================================================
-- Veyrix Slot Module (Veyrix_Project_Report.pdf §2–§5)
-- New tables only. No existing table or row is changed.
-- Run once in phpMyAdmin, then set VEYRIX_SLOTS_ENABLED=true in .env and
-- run: php artisan config:clear
--
-- Rollback (removes this module's data only):
--   DROP TABLE IF EXISTS veyrix_commissions, veyrix_slot_nodes, veyrix_slot_purchases, veyrix_mock_usdt_ledger;
-- =============================================================================

-- Demo mode: each member's Mock USDT wallet (no blockchain).
-- Balance = SUM(credit) - SUM(debit). balance_after is kept on every row.
CREATE TABLE IF NOT EXISTS `veyrix_mock_usdt_ledger` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT NOT NULL,
  `direction` VARCHAR(6) NOT NULL COMMENT 'credit / debit',
  `reason` VARCHAR(32) NOT NULL COMMENT 'faucet / slot_purchase / withdrawal / admin',
  `amount` DECIMAL(18,4) NOT NULL,
  `balance_after` DECIMAL(18,4) NOT NULL,
  `reference` VARCHAR(100) NULL COMMENT 'demo tx hash',
  `description` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `veyrix_mock_usdt_ledger_user_index` (`user_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per verified on-chain slot payment.
CREATE TABLE IF NOT EXISTS `veyrix_slot_purchases` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT NOT NULL,
  `slot_number` TINYINT UNSIGNED NOT NULL,
  `amount` DECIMAL(18,4) NOT NULL,
  `tx_hash` VARCHAR(100) NOT NULL,
  `payment_mode` VARCHAR(10) NOT NULL DEFAULT 'demo' COMMENT 'demo = Mock USDT, onchain = BEP20',
  `from_wallet` VARCHAR(64) NULL,
  `to_wallet` VARCHAR(64) NULL,
  `node_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `veyrix_slot_purchases_tx_hash_unique` (`tx_hash`),
  KEY `veyrix_slot_purchases_user_slot_index` (`user_id`, `slot_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per tree ID: a paid slot purchase (source = purchase) or an
-- automatic rebirth (source = rebirth). Each slot has its own tree.
-- A node's own tree = its descendants up to 4 levels (2 + 4 + 8 + 16 = 30).
CREATE TABLE IF NOT EXISTS `veyrix_slot_nodes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT NOT NULL,
  `slot_number` TINYINT UNSIGNED NOT NULL,
  `cycle` INT UNSIGNED NOT NULL DEFAULT 1,
  `source` VARCHAR(16) NOT NULL DEFAULT 'purchase',
  `amount` DECIMAL(18,4) NOT NULL,
  `sponsor_id` BIGINT NULL,
  `parent_node_id` BIGINT UNSIGNED NULL,
  `position` TINYINT UNSIGNED NULL COMMENT '1 = left, 2 = right under parent',
  `filled_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'positions filled in own 4-level tree (max 30)',
  `level4_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Level 4 positions filled (max 16)',
  `rebirth_fund` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `rebirth_node_id` BIGINT UNSIGNED NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'active' COMMENT 'active / completed',
  `completed_at` DATETIME NULL,
  `purchase_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `veyrix_slot_nodes_user_slot_index` (`user_id`, `slot_number`, `status`),
  KEY `veyrix_slot_nodes_parent_index` (`parent_node_id`),
  KEY `veyrix_slot_nodes_slot_created_index` (`slot_number`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every rupee of every node's value: who got what and why.
-- receiver_id NULL = company share (22.5% + any commission with no receiver).
CREATE TABLE IF NOT EXISTS `veyrix_commissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `receiver_id` BIGINT NULL,
  `from_user_id` BIGINT NOT NULL,
  `from_node_id` BIGINT UNSIGNED NOT NULL,
  `receiver_node_id` BIGINT UNSIGNED NULL,
  `slot_number` TINYINT UNSIGNED NOT NULL,
  `commission_type` VARCHAR(16) NOT NULL COMMENT 'direct / level / rebirth / company',
  `level` TINYINT UNSIGNED NULL,
  `percent` DECIMAL(6,3) NOT NULL DEFAULT 0,
  `amount` DECIMAL(18,4) NOT NULL,
  `ewallet_log_id` BIGINT NULL,
  `description` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `veyrix_commissions_receiver_index` (`receiver_id`, `commission_type`),
  KEY `veyrix_commissions_from_node_index` (`from_node_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
