-- Veyrix admin panel (docs/veyrix-admin-modules.md). Run after 2026_12_17_veyrix_income_modules.sql.
--
-- Rollback:
--   DROP TABLE IF EXISTS veyrix_settings, veyrix_admin_logs;

-- Admin-editable values that override config/veyrix.php (key = config key, value = JSON).
CREATE TABLE IF NOT EXISTS `veyrix_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(80) NOT NULL,
  `value` text NOT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `veyrix_settings_key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit trail of every admin action (credit, manual activation, pool close, settings change).
CREATE TABLE IF NOT EXISTS `veyrix_admin_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` bigint unsigned DEFAULT NULL,
  `action` varchar(40) NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `veyrix_admin_logs_action` (`action`),
  KEY `veyrix_admin_logs_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
