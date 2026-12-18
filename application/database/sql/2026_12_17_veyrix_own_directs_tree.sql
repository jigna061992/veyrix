-- Veyrix: every member's tree holds ONLY their own direct referrals
-- (client decision 2026-12-17). Run once, after the code change in
-- app/Services/Veyrix/VeyrixSlotService.php.
--
-- New meaning of two columns of veyrix_slot_nodes:
--   parent_node_id = the ID (tree) this ID was placed in: the sponsor's ID,
--                    or the nearest upline's ID if the sponsor lacks the slot
--   position       = 1..30 inside that tree (1-2 L1, 3-6 L2, 7-14 L3, 15-30 L4)
-- Level commission now goes only to the owner of that tree.
--
-- Backup taken before running: C:\Users\vision\veyrix-db-backups\ginance_admin_before_own_tree_2026-12-17.sql

ALTER TABLE `veyrix_slot_nodes`
  MODIFY `parent_node_id` bigint(20) unsigned DEFAULT NULL COMMENT 'ID (tree) this ID was placed in: sponsor''s ID, or nearest upline''s if sponsor lacks the slot',
  MODIFY `position` tinyint(3) unsigned DEFAULT NULL COMMENT '1..30 inside that tree, left to right (1-2 L1, 3-6 L2, 7-14 L3, 15-30 L4)',
  MODIFY `filled_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT 'own directs placed in this tree (max 30)',
  MODIFY `level4_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT 'Level 4 positions filled (max 16)';

-- Data on 2026-12-17: user 2 (node 1) has 5 directs, users 3..7 (nodes 2..6),
-- all Slot 1. Under the old shared tree nodes 4,5 sat under node 2 and node 6
-- under node 3. In the new layout all five are in user 2's own tree, in order.
UPDATE `veyrix_slot_nodes` SET `parent_node_id` = 1, `position` = 1 WHERE `id` = 2;
UPDATE `veyrix_slot_nodes` SET `parent_node_id` = 1, `position` = 2 WHERE `id` = 3;
UPDATE `veyrix_slot_nodes` SET `parent_node_id` = 1, `position` = 3 WHERE `id` = 4;
UPDATE `veyrix_slot_nodes` SET `parent_node_id` = 1, `position` = 4 WHERE `id` = 5;
UPDATE `veyrix_slot_nodes` SET `parent_node_id` = 1, `position` = 5 WHERE `id` = 6;
UPDATE `veyrix_slot_nodes` SET `filled_count` = 5, `level4_count` = 0 WHERE `id` = 1;
UPDATE `veyrix_slot_nodes` SET `filled_count` = 0, `level4_count` = 0 WHERE `id` IN (2, 3, 4, 5, 6);

-- Old rule paid Level 1 2.5% to users 3 and 4 for users 5, 6, 7 (they are
-- not their directs). New rule: that 2.5% belongs to nobody -> company.
-- User 2's Level 1 / Level 2 commissions are the same under both rules.
DELETE l FROM `ewallet_logs` l
  JOIN `veyrix_commissions` c ON c.ewallet_log_id = l.id
 WHERE c.commission_type = 'level' AND c.receiver_id IN (3, 4) AND c.from_user_id IN (5, 6, 7);
UPDATE `veyrix_commissions`
   SET `receiver_id` = NULL, `receiver_node_id` = NULL, `commission_type` = 'company', `level` = NULL, `ewallet_log_id` = NULL,
       `description` = CONCAT('Company share (Level 1 2.5% of old shared-tree rule, moved 2026-12-17) — ', `description`)
 WHERE `commission_type` = 'level' AND `receiver_id` IN (3, 4) AND `from_user_id` IN (5, 6, 7);

-- ---------------------------------------------------------------------------
-- Same day, second client decision: every purchase pays 77.5% again. Levels
-- 1..4 go to the 4 uplines of the place (place above, ..., tree owner, then
-- on through the owner's own place). Under this rule users 3 and 4 DO get
-- Level 1 2.5% for users 5, 6, 7 (places 3, 4 sit under place 1, place 5
-- under place 2), so the 3 rows moved to company above were restored from
-- the backup (veyrix_commissions ids 10, 14, 18; ewallet_logs ids 7, 10, 13):
--   INSERT INTO ewallet_logs SELECT * FROM <backup>.ewallet_logs WHERE id IN (7, 10, 13);
--   UPDATE veyrix_commissions c JOIN <backup>.veyrix_commissions b ON b.id = c.id
--      SET c.receiver_id = b.receiver_id, c.receiver_node_id = b.receiver_node_id,
--          c.commission_type = b.commission_type, c.level = b.level,
--          c.ewallet_log_id = b.ewallet_log_id, c.description = b.description
--    WHERE c.id IN (10, 14, 18);
