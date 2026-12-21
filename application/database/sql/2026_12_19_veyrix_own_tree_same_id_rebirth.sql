-- Veyrix: back to an OWN tree per member and slot, rebirth keeps the SAME ID
-- (client decision 2026-12-19), same rule as VeyrixCore.sol deployed after this date.
--
--  - Every member has one ID per slot and an own tree under it: 30 places
--    (1-2 L1, 3-6 L2, 7-14 L3, 15-30 L4), filled left to right.
--  - A new ID goes into the sponsor's tree; if the sponsor lacks the slot, into
--    the nearest upline's tree ("spillover", no 40% for anybody -> company).
--  - Level 1..4 are paid only inside that tree (place above, ..., tree owner).
--  - At 30/30 the same ID is reborn: its tree empties and fills again from place 1.
--
-- Rows: one veyrix_slot_nodes row per ROUND of an ID's tree. All rounds of an ID
-- share chain_node_id; cycle = round (1 = the purchase, 2.. = rebirths, source
-- 'rebirth'). A purchase row is placed in the tree owner's round row:
--   parent_node_id = that round row, position = 1..30.
-- The shared-tree columns of 2026-12-18 are removed.
-- The test data is cleared with `php artisan veyrix:chain-reset --force` after
-- the new contract is deployed. Backup first.

ALTER TABLE `veyrix_slot_nodes`
  DROP INDEX `uq_vsn_top_index`,
  DROP INDEX `uq_vsn_chain_node`,
  DROP COLUMN `top_node_id`,
  DROP COLUMN `tree_index`,
  ADD UNIQUE KEY `uq_vsn_chain_node_cycle` (`chain_node_id`, `cycle`),
  MODIFY `cycle` int(10) unsigned NOT NULL DEFAULT 1 COMMENT 'round of this ID''s own tree: 1 = purchase, 2.. = rebirths (same chain_node_id)',
  MODIFY `parent_node_id` bigint(20) unsigned DEFAULT NULL COMMENT 'round row of the tree this ID was placed in (sponsor, or nearest upline with the slot = spillover)',
  MODIFY `position` tinyint(3) unsigned DEFAULT NULL COMMENT '1..30 inside that tree, left to right (1-2 L1, 3-6 L2, 7-14 L3, 15-30 L4)',
  MODIFY `filled_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT 'places filled in this round of the own tree (max 30)',
  MODIFY `level4_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT 'Level 4 places filled in this round (max 16)';
