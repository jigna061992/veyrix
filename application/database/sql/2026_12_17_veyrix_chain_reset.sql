-- ONE-TIME demo reset before chain mode (asked 2026-12-17):
--   * all Veyrix demo data + income logs cleared
--   * demo users 2..7 removed, user 1 (0x944b...5a89) kept, back to "not on chain"
-- Backup taken first: C:\Users\vision\veyrix-db-backups\ginance_admin_before_chain_mode_2026-12-17.sql
TRUNCATE TABLE `veyrix_slot_nodes`;
TRUNCATE TABLE `veyrix_slot_purchases`;
TRUNCATE TABLE `veyrix_commissions`;
TRUNCATE TABLE `veyrix_pool_runs`;
TRUNCATE TABLE `veyrix_pool_payouts`;
TRUNCATE TABLE `veyrix_one_stroke`;
TRUNCATE TABLE `veyrix_withdrawals`;
TRUNCATE TABLE `veyrix_mock_usdt_ledger`;
TRUNCATE TABLE `veyrix_chain_events`;
TRUNCATE TABLE `ewallet_logs`;
DELETE FROM `level_referrals` WHERE `member_id` IN (1,2,3,4,5,6,7);
DELETE FROM `users` WHERE `id` BETWEEN 2 AND 7;
ALTER TABLE `users` AUTO_INCREMENT = 2;
UPDATE `users` SET `kit_id` = 0, `activation_status` = 'registered', `activation_date` = NULL,
  `self_investment` = 0, `direct_business` = 0, `team_investment` = 0, `all_investment` = 0,
  `total_earning` = 0, `total_return` = 0, `current_slot` = 0, `next_slot` = 1, `chain_registered` = 0
  WHERE `id` = 1;
DELETE FROM `veyrix_chain_state`;
