-- Veyrix income modules: Weekly Salary, One Stroke, Weekly Reward, Weekly Lottery, Withdrawal
-- (docs/veyrix-income-modules.md). Run after 2026_12_16_veyrix_slot_module.sql.
--
-- Rollback:
--   DROP TABLE IF EXISTS veyrix_pool_payouts, veyrix_pool_runs, veyrix_one_stroke, veyrix_withdrawals;

-- One row per pool distribution: (type, period, stage) can run only once.
-- type: salary | weekly_reward | lottery | one_stroke
CREATE TABLE IF NOT EXISTS `veyrix_pool_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(20) NOT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `stage` tinyint unsigned NOT NULL DEFAULT 0,
  `business` decimal(18,4) NOT NULL DEFAULT 0,
  `pool_percent` decimal(8,3) NOT NULL DEFAULT 0,
  `pool_amount` decimal(18,4) NOT NULL DEFAULT 0,
  `eligible_count` int unsigned NOT NULL DEFAULT 0,
  `paid_amount` decimal(18,4) NOT NULL DEFAULT 0,
  `company_amount` decimal(18,4) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `veyrix_pool_runs_once` (`type`, `period_start`, `stage`),
  KEY `veyrix_pool_runs_period` (`period_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What each member received from a pool run.
CREATE TABLE IF NOT EXISTS `veyrix_pool_payouts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `run_id` bigint unsigned NOT NULL,
  `type` varchar(20) NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `stage` tinyint unsigned DEFAULT NULL,
  `rank` tinyint unsigned DEFAULT NULL,
  `amount` decimal(18,4) NOT NULL DEFAULT 0,
  `ewallet_log_id` bigint unsigned DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `veyrix_pool_payouts_once` (`run_id`, `user_id`),
  KEY `veyrix_pool_payouts_user` (`user_id`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One Stroke qualification (Slots 1–7 bought together) and the 2x cap progress.
CREATE TABLE IF NOT EXISTS `veyrix_one_stroke` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `amount` decimal(18,4) NOT NULL,
  `cap` decimal(18,4) NOT NULL,
  `earned` decimal(18,4) NOT NULL DEFAULT 0,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `qualified_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `veyrix_one_stroke_user` (`user_id`),
  KEY `veyrix_one_stroke_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Withdrawals from the income wallet (5% deduction).
CREATE TABLE IF NOT EXISTS `veyrix_withdrawals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `amount` decimal(18,4) NOT NULL,
  `fee_percent` decimal(8,3) NOT NULL,
  `fee` decimal(18,4) NOT NULL,
  `net_amount` decimal(18,4) NOT NULL,
  `payment_mode` varchar(10) NOT NULL DEFAULT 'demo',
  `status` varchar(20) NOT NULL DEFAULT 'paid',
  `to_wallet` varchar(64) DEFAULT NULL,
  `tx_hash` varchar(80) DEFAULT NULL,
  `ewallet_log_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `veyrix_withdrawals_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
