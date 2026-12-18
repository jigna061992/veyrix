-- Veyrix chain mode (VEYRIX_PAYMENT_MODE=chain)
-- The VeyrixCore contract does all money moves. Laravel only READS its events
-- (App\Services\Veyrix\Chain\VeyrixChainSync) and mirrors them into the
-- existing Veyrix tables, so every page keeps working.

-- Every contract / USDT event Laravel has read (audit + no double processing).
CREATE TABLE IF NOT EXISTS `veyrix_chain_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `block_number` bigint(20) unsigned NOT NULL,
  `block_time` datetime DEFAULT NULL,
  `tx_hash` varchar(66) NOT NULL,
  `log_index` int(10) unsigned NOT NULL,
  `source` varchar(8) NOT NULL COMMENT 'core | usdt',
  `event` varchar(32) NOT NULL,
  `data` text DEFAULT NULL COMMENT 'decoded event fields (JSON)',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vce_tx_log` (`tx_hash`,`log_index`),
  KEY `idx_vce_event` (`event`),
  KEY `idx_vce_block` (`block_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contract ID of each tree node (IdCreated.id), to map trees/places.
ALTER TABLE `veyrix_slot_nodes`
  ADD COLUMN IF NOT EXISTS `chain_node_id` int(10) unsigned DEFAULT NULL AFTER `id`,
  ADD UNIQUE KEY IF NOT EXISTS `uq_vsn_chain_node` (`chain_node_id`);

-- Sync progress (last block read, which deployment). Kept apart from
-- veyrix_settings, which the admin "reset settings" button empties.
CREATE TABLE IF NOT EXISTS `veyrix_chain_state` (
  `key` varchar(40) NOT NULL,
  `value` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
