-- Veyrix: ONE SHARED tree per slot (client decision 2026-12-18), same rule as
-- the new VeyrixCore contract (blockchain/veyrix-chain/contracts/VeyrixCore.sol).
--
--  - A tree starts at a "top" ID and is filled top -> bottom, left -> right
--    (breadth first), whoever the sponsor is. A new ID goes to the first empty
--    spot of the tree that holds the sponsor's active ID (nearest upline with
--    the slot if the sponsor has none). No such upline -> the ID is a new top.
--  - Level 1..4 commission -> the 4 IDs directly above in the tree.
--  - Rebirth: when the 30 spots in the 4 levels below an ID are filled, the
--    owner gets a new ID that starts a NEW empty tree.
--
-- Column meaning from now on:
--   top_node_id    = the top ID of the tree this ID sits in (itself for a top)
--   tree_index     = breadth-first index in that tree (0 = top; children of i: 2i+1, 2i+2)
--   parent_node_id = the ID directly above (NULL for a top)
--   position       = 1 = left, 2 = right child of the parent (NULL for a top)
--   filled_count   = spots filled in the 4 levels below this ID (max 30)
--   level4_count   = spots filled on the 4th level below this ID (max 16)
--
-- The test data is cleared with `php artisan veyrix:chain-reset --force` after
-- the new contract is deployed, so no row conversion is needed.
-- Backup taken before running: C:\Users\vision\veyrix-db-backups\ginance_admin_before_shared_tree_2026-12-18.sql

ALTER TABLE `veyrix_slot_nodes`
  ADD COLUMN `top_node_id` bigint(20) unsigned DEFAULT NULL COMMENT 'top ID of the shared tree this ID sits in (itself for a top)' AFTER `parent_node_id`,
  ADD COLUMN `tree_index` int(10) unsigned DEFAULT NULL COMMENT 'breadth-first index in that tree (0 = top; children of i: 2i+1, 2i+2)' AFTER `top_node_id`,
  MODIFY `parent_node_id` bigint(20) unsigned DEFAULT NULL COMMENT 'ID directly above in the shared tree (NULL = top)',
  MODIFY `position` tinyint(3) unsigned DEFAULT NULL COMMENT '1 = left, 2 = right child of the parent (NULL = top)',
  MODIFY `filled_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT 'spots filled in the 4 levels below this ID (max 30)',
  MODIFY `level4_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT 'spots filled on the 4th level below this ID (max 16)',
  ADD UNIQUE KEY `uq_vsn_top_index` (`top_node_id`, `tree_index`);
