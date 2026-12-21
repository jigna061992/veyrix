<?php

namespace App\Services\Veyrix;

use App\Models\User;
use App\Models\VeyrixCommission;
use App\Models\VeyrixSlotNode;
use App\Models\VeyrixSlotPurchase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Veyrix Slot Module — Veyrix_Project_Report.pdf §2–§5.
 *
 * Purchase (PDF §12 payment flow): the buyer pays the full slot price in
 * USDT to config('veyrix.receive_wallet'); VeyrixSlotController verifies the
 * on-chain Transfer, then calls processPaidPurchase(), which:
 *
 *  1. Creates the buyer's ID for that slot (client decision 2026-12-19, same
 *     rule as the VeyrixCore contract). Every member has ONE ID per slot with
 *     an OWN tree under it: 30 places (1-2 L1, 3-6 L2, 7-14 L3, 15-30 L4),
 *     filled left to right. The new ID goes into the sponsor's tree (next free
 *     place); if the sponsor lacks the slot, into the nearest upline's tree
 *     ("spillover"). Each round of a tree is one row (cycle 1, 2, ...);
 *     parent_node_id = the tree owner's round row, position = 1..30.
 *  2. Distributes the slot value (§4):
 *       40%  Direct -> ALWAYS the buyer's original sponsor, also when the ID
 *            spilled into an upline's tree (company only if there is no sponsor).
 *       2.5% / 5% / 10% / 20% -> ONLY the tree owner, the % of the level of
 *            the place (L1 2.5, L2 5, L3 10, L4 20), direct or spillover.
 *            Members on the places above get nothing; nothing from the trees
 *            of one's directs (company).
 *       rest -> company
 *  3. Rebirth (§5): the owner's 20% from places 26..30 (Level-4 places 12..16)
 *     is the rebirth fund (= 1 slot). At 30/30 the SAME ID starts its next
 *     round (new row, cycle + 1, source rebirth) and its own tree fills again
 *     from place 1. The rebirth is also placed like a purchase: in the sponsor's
 *     tree (else the nearest upline's) at the next free place. The fund pays it:
 *     40% to the original sponsor, the level % of that place only to the owner
 *     of the tree it sits in (places 26..30: that owner's rebirth fund), rest
 *     company. A host tree that a rebirth fills to 30/30 is reborn too. Unlimited.
 *
 * All tree changes run under one MySQL named lock + DB transaction, so two
 * purchases can never take the same position.
 */
class VeyrixSlotService
{
    protected const LOCK_NAME = 'veyrix_slot_tree';
    protected const LOCK_TIMEOUT_SECONDS = 60;
    protected const MAX_REBIRTHS_PER_REQUEST = 500;

    // ------------------------------------------------------------------
    // Config helpers
    // ------------------------------------------------------------------

    public function enabled(): bool
    {
        return (bool) config('veyrix.enabled', false);
    }

    /** @return array<int, float> slot number => price */
    public function slots(): array
    {
        $slots = [];
        foreach ((array) config('veyrix.slots', []) as $number => $amount) {
            $slots[(int) $number] = (float) $amount;
        }
        ksort($slots);

        return $slots;
    }

    public function slotAmount(int $slotNumber): ?float
    {
        return $this->slots()[$slotNumber] ?? null;
    }

    public function receiveWallet(): string
    {
        return strtolower(trim((string) config('veyrix.receive_wallet', '')));
    }

    public function normalizeWallet(?string $username): string
    {
        $wallet = strtolower(trim(explode('-', (string) $username)[0]));

        return preg_match('/^0x[0-9a-f]{40}$/', $wallet) ? $wallet : '';
    }

    public function treeCapacity(): int
    {
        $width = (int) config('veyrix.tree.width', 2);
        $depth = (int) config('veyrix.tree.depth', 4);
        $total = 0;
        for ($d = 1; $d <= $depth; $d++) {
            $total += $width ** $d;
        }

        return $total; // 30
    }

    public function lastLevelCapacity(): int
    {
        return ((int) config('veyrix.tree.width', 2)) ** ((int) config('veyrix.tree.depth', 4)); // 16
    }

    /** Tree level (1..4) of a position 1..30: 1-2 -> L1, 3-6 -> L2, 7-14 -> L3, 15-30 -> L4. */
    public function levelOfPosition(int $position): int
    {
        $width = max(2, (int) config('veyrix.tree.width', 2));
        $level = 1;
        $first = 1;
        while ($position >= $first + $width ** $level) {
            $first += $width ** $level;
            $level++;
        }

        return $level;
    }

    /** First tree position of a level: L1 -> 1, L2 -> 3, L3 -> 7, L4 -> 15. */
    public function firstPositionOfLevel(int $level): int
    {
        $width = max(2, (int) config('veyrix.tree.width', 2));
        $first = 1;
        for ($d = 1; $d < $level; $d++) {
            $first += $width ** $d;
        }

        return $first;
    }

    /**
     * Who earns the level % of a place in $tree (one round row): ONLY the tree
     * owner, the % of the level the place is on (client rule 2026-12-19).
     * Members on the places above it earn nothing.
     *
     * @return array<int, VeyrixSlotNode> level => node whose owner is paid
     */
    public function levelReceivers(VeyrixSlotNode $tree, int $position): array
    {
        return $position > 0 ? [$this->levelOfPosition($position) => $tree] : [];
    }

    /**
     * Where $member's next ID of this slot would go and who gets each level
     * (for the confirm popup). owner = the tree owner; direct = the tree is the
     * member's own sponsor's, else spillover. sponsor_paid = the 40% goes to the
     * member's sponsor (always, also on spillover; false only without a sponsor).
     * @return array{owner: ?User, position: ?int, level: ?int, direct: bool, sponsor_paid: bool, receivers: array<int, User>}
     */
    public function previewPlacement(User $member, int $slotNumber): array
    {
        [$tree, $position] = $this->findPlacement($member, $slotNumber);
        $receivers = [];
        if ($tree !== null) {
            foreach ($this->levelReceivers($tree, (int) $position) as $k => $n) {
                $receivers[$k] = User::find($n->user_id);
            }
        }

        return [
            'owner' => $tree ? User::find($tree->user_id) : null,
            'position' => $position,
            'level' => $position ? $this->levelOfPosition($position) : null,
            'direct' => $tree !== null && (int) $tree->user_id === (int) $member->referral_id,
            'sponsor_paid' => (int) $member->referral_id > 0 && User::whereKey((int) $member->referral_id)->exists(),
            'receivers' => array_filter($receivers),
        ];
    }

    // ------------------------------------------------------------------
    // Slot progress (sequential: Slot N can be bought only after Slot N-1)
    // ------------------------------------------------------------------

    /** @return int[] slot numbers this member has paid for */
    public function ownedSlotNumbers(int $userId): array
    {
        return VeyrixSlotPurchase::where('user_id', $userId)
            ->pluck('slot_number')
            ->map(fn ($n) => (int) $n)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    public function slotProgress(User $user): array
    {
        $slots = $this->slots();
        $owned = $this->ownedSlotNumbers((int) $user->id);

        $current = 0;
        foreach (array_keys($slots) as $number) {
            if (in_array($number, $owned, true)) {
                $current = $number;
            } else {
                break;
            }
        }
        $next = isset($slots[$current + 1]) ? $current + 1 : 0;

        $nodeStats = VeyrixSlotNode::where('user_id', $user->id)
            ->selectRaw('slot_number, COUNT(*) AS ids, SUM(source = ?) AS rebirths', [VeyrixSlotNode::SOURCE_REBIRTH])
            ->groupBy('slot_number')
            ->get()
            ->keyBy('slot_number');

        $activeNodes = VeyrixSlotNode::where('user_id', $user->id)
            ->where('status', VeyrixSlotNode::STATUS_ACTIVE)
            ->orderBy('id', 'desc')
            ->get()
            ->unique('slot_number')
            ->keyBy('slot_number');

        $cards = [];
        foreach ($slots as $number => $amount) {
            $state = in_array($number, $owned, true) ? 'purchased' : ($number === $next ? 'ready' : 'locked');
            $active = $activeNodes->get($number);
            $cards[] = (object) [
                'slot_number' => $number,
                'amount' => $amount,
                'state' => $state,
                'ids' => (int) ($nodeStats->get($number)->ids ?? 0),
                'rebirths' => (int) ($nodeStats->get($number)->rebirths ?? 0),
                'filled' => (int) ($active->filled_count ?? 0),
                'level4' => (int) ($active->level4_count ?? 0),
                'cycle' => (int) ($active->cycle ?? 0),
            ];
        }

        return [
            'slots' => $cards,
            'current_slot' => $current,
            'next_slot' => $next,
            'next_slot_amount' => $next > 0 ? $slots[$next] : 0,
            'open_end_slot' => (int) config('veyrix.open_end_slot', 16),
        ];
    }

    // ------------------------------------------------------------------
    // Purchase
    // ------------------------------------------------------------------

    /**
     * Called only after the on-chain USDT transfer of the full slot price to
     * receiveWallet() has been verified. Idempotent on $txHash.
     *
     * @return array{purchase: VeyrixSlotPurchase, node: ?VeyrixSlotNode, duplicate: bool, rebirths: int}
     */
    public function processPaidPurchase(User $buyer, int $slotNumber, string $txHash, string $fromWallet, string $toWallet): array
    {
        $amount = $this->slotAmount($slotNumber);
        if ($amount === null) {
            throw new RuntimeException('Invalid slot.');
        }

        return $this->withTreeLock(function () use ($buyer, $slotNumber, $amount, $txHash, $fromWallet, $toWallet) {
            return DB::transaction(function () use ($buyer, $slotNumber, $amount, $txHash, $fromWallet, $toWallet) {
                return $this->recordPurchaseLocked($buyer, $slotNumber, $amount, $txHash, 'onchain', $fromWallet, $toWallet);
            });
        });
    }

    /**
     * Demo mode: pay the slot price from the member's Mock USDT wallet and
     * activate the slot — one DB transaction, so a failed activation never
     * keeps the Mock USDT and a failed payment never activates a slot.
     *
     * @return array{purchase: VeyrixSlotPurchase, node: ?VeyrixSlotNode, duplicate: bool, rebirths: int}
     */
    public function purchaseWithMockUsdt(User $buyer, int $slotNumber): array
    {
        $amount = $this->slotAmount($slotNumber);
        if ($amount === null) {
            throw new RuntimeException('Invalid slot.');
        }

        $mock = app(MockUsdtService::class);

        return $this->withTreeLock(function () use ($buyer, $slotNumber, $amount, $mock) {
            return DB::transaction(function () use ($buyer, $slotNumber, $amount, $mock) {
                $progress = $this->slotProgress($buyer);
                if ((int) $progress['next_slot'] !== $slotNumber) {
                    throw new RuntimeException('Please activate slots in sequence. Only Slot '.$progress['next_slot'].' can be purchased now.');
                }

                $hash = $mock->demoTxHash();
                $mock->debit((int) $buyer->id, $amount, 'slot_purchase', $hash, 'Slot '.$slotNumber.' purchase');

                return $this->recordPurchaseLocked($buyer, $slotNumber, $amount, $hash, 'demo', $this->normalizeWallet($buyer->username), 'mock-usdt-company');
            });
        });
    }

    /** Slot numbers and total price of the One Stroke bundle (PDF §6: Slots 1–7). */
    public function oneStrokeBundle(): array
    {
        $slots = array_values(array_map('intval', (array) config('veyrix.one_stroke.slots', [1, 2, 3, 4, 5, 6, 7])));
        $total = 0.0;
        foreach ($slots as $s) {
            $total += (float) $this->slotAmount($s);
        }

        return ['slots' => $slots, 'total' => $total];
    }

    /**
     * Demo mode One Stroke: Slots 1–7 activated together with ONE Mock USDT
     * payment. Only for a member who has no slot yet (the 7 slots must be
     * bought together). Each slot is a normal purchase (tree + commissions);
     * the member then qualifies for the daily One Stroke pool up to 2x.
     *
     * @return array{purchases: int, rebirths: int, total: float}
     */
    public function purchaseOneStrokeWithMockUsdt(User $buyer): array
    {
        $bundle = $this->oneStrokeBundle();
        $mock = app(MockUsdtService::class);

        return $this->withTreeLock(function () use ($buyer, $bundle, $mock) {
            return DB::transaction(function () use ($buyer, $bundle, $mock) {
                $locked = User::where('id', $buyer->id)->lockForUpdate()->firstOrFail();
                $progress = $this->slotProgress($locked);
                if ((int) $progress['current_slot'] !== 0 || (int) ($bundle['slots'][0] ?? 1) !== 1) {
                    throw new RuntimeException('One Stroke is only for members with no active slot: Slots 1–7 must be activated together.');
                }
                if (\App\Models\VeyrixOneStroke::where('user_id', $locked->id)->exists()) {
                    throw new RuntimeException('You already activated One Stroke.');
                }

                $mock->debit((int) $locked->id, $bundle['total'], 'one_stroke', null,
                    'One Stroke — Slots '.implode(', ', $bundle['slots']).' together');

                $rebirths = 0;
                foreach ($bundle['slots'] as $slotNumber) {
                    $result = $this->recordPurchaseLocked($locked, $slotNumber, (float) $this->slotAmount($slotNumber),
                        $mock->demoTxHash(), 'demo', $this->normalizeWallet($locked->username), 'mock-usdt-company');
                    $rebirths += (int) $result['rebirths'];
                    $locked = User::find($locked->id);
                }

                \App\Models\VeyrixOneStroke::create([
                    'user_id' => $locked->id,
                    'amount' => $bundle['total'],
                    'cap' => $bundle['total'] * (float) config('veyrix.one_stroke.cap_multiplier', 2),
                    'earned' => 0,
                    'status' => \App\Models\VeyrixOneStroke::STATUS_ACTIVE,
                    'qualified_at' => now(),
                ]);

                return ['purchases' => count($bundle['slots']), 'rebirths' => $rebirths, 'total' => $bundle['total']];
            });
        });
    }

    /** Must run inside withTreeLock() + DB::transaction(). */
    protected function recordPurchaseLocked(User $buyer, int $slotNumber, float $amount, string $txHash, string $paymentMode, string $fromWallet, string $toWallet): array
    {
        $existing = VeyrixSlotPurchase::where('tx_hash', $txHash)->first();
        if ($existing !== null) {
            return ['purchase' => $existing, 'node' => $existing->node, 'duplicate' => true, 'rebirths' => 0];
        }

        $buyer = User::where('id', $buyer->id)->lockForUpdate()->firstOrFail();
        $progress = $this->slotProgress($buyer);
        if ((int) $progress['next_slot'] !== $slotNumber) {
            throw new RuntimeException('Please activate slots in sequence. Only Slot '.$progress['next_slot'].' can be purchased now.');
        }

        $purchase = VeyrixSlotPurchase::create([
            'user_id' => $buyer->id,
            'slot_number' => $slotNumber,
            'amount' => $amount,
            'tx_hash' => $txHash,
            'payment_mode' => $paymentMode,
            'from_wallet' => strtolower($fromWallet),
            'to_wallet' => strtolower($toWallet),
        ]);

        $rebirths = 0;
        $node = $this->createNodeWithRebirths($buyer, $slotNumber, $amount, VeyrixSlotNode::SOURCE_PURCHASE, $purchase->id, $rebirths);

        $purchase->node_id = $node->id;
        $purchase->save();

        $this->updateMemberAfterPurchase($buyer, $amount);

        return ['purchase' => $purchase, 'node' => $node, 'duplicate' => false, 'rebirths' => $rebirths];
    }

    /**
     * Creates the purchase ID; every tree it (or a rebirth after it) fills to
     * 30/30 is reborn: the SAME ID starts its next round and is placed in its
     * sponsor's / upline's tree, which can fill that tree too (always an upline,
     * so the chain ends).
     */
    protected function createNodeWithRebirths(User $owner, int $slotNumber, float $amount, string $source, ?int $purchaseId, int &$rebirthCount): VeyrixSlotNode
    {
        $completedQueue = [];
        $first = $this->placeAndDistribute($owner, $slotNumber, $amount, $source, $purchaseId, $completedQueue);

        $done = 0;
        while ($completedQueue !== [] && $done < self::MAX_REBIRTHS_PER_REQUEST) {
            $completedId = array_shift($completedQueue);
            $completed = VeyrixSlotNode::where('id', $completedId)->lockForUpdate()->first();
            if ($completed === null || $completed->rebirth_node_id !== null) {
                continue;
            }
            $rebirthNode = $this->rebirth($completed, $completedQueue);
            if ($rebirthNode !== null) {
                $completed->rebirth_node_id = $rebirthNode->id;
                $completed->save();
                $rebirthCount++;
                $done++;
            }
        }

        return $first;
    }

    /**
     * A purchase ID in the sponsor's (or spillover upline's) tree.
     *
     * @param int[] $completedQueue receives the round rows this placement filled (30/30, fund ready)
     */
    protected function placeAndDistribute(User $owner, int $slotNumber, float $amount, string $source, ?int $purchaseId, array &$completedQueue): VeyrixSlotNode
    {
        $sponsor = ((int) $owner->referral_id > 0) ? User::find($owner->referral_id) : null;
        [$tree, $position] = $this->findPlacement($owner, $slotNumber);

        $node = VeyrixSlotNode::create([
            'user_id' => $owner->id,
            'slot_number' => $slotNumber,
            'cycle' => 1,
            'source' => VeyrixSlotNode::SOURCE_PURCHASE,
            'amount' => $amount,
            'sponsor_id' => $sponsor->id ?? null,
            'parent_node_id' => $tree->id ?? null,
            'position' => $position,
            'status' => VeyrixSlotNode::STATUS_ACTIVE,
            'purchase_id' => $purchaseId,
        ]);

        $label = 'Purchase Slot '.$slotNumber.' ($'.number_format($amount, 2).') by '.$this->shortWallet($owner->username);

        $distributed = $this->payDirect($sponsor, $node, $amount, $label);
        $distributed += $this->placeInTree($owner, $node, $tree, (int) $position, $amount, $label, $completedQueue);

        $this->companyShare($owner, $node, $slotNumber, $amount, $distributed, $label);

        return $node;
    }

    /**
     * 40% Direct -> ALWAYS the original sponsor, also on spillover (VeyrixCore
     * rule). No sponsor: nothing is paid here, the 40% stays in the company share.
     * Returns the amount paid.
     */
    protected function payDirect(?User $sponsor, VeyrixSlotNode $node, float $amount, string $label): float
    {
        $directPercent = (float) config('veyrix.direct_percent', 40);
        $directAmount = $this->percentOf($amount, $directPercent);
        if ($sponsor === null || $directAmount <= 0) {
            return 0.0;
        }
        $this->creditMember($sponsor, $node, $this->currentRow((int) $sponsor->id, (int) $node->slot_number), VeyrixCommission::TYPE_DIRECT, null, $directPercent, $directAmount,
            'Veyrix Direct Commission '.$this->pct($directPercent).' — '.$label);

        return $directAmount;
    }

    /**
     * $node took $position of $tree (a round row; null = it sits in no tree):
     * the level % of that place goes ONLY to the tree owner; places 26..30
     * (Level-4 places 12..16) go to the owner's rebirth fund instead. A tree
     * that is now 30/30 with its fund ready is added to $completedQueue.
     * Returns the amount used (paid + funded).
     */
    protected function placeInTree(User $from, VeyrixSlotNode $node, ?VeyrixSlotNode $tree, int $position, float $amount, string $label, array &$completedQueue): float
    {
        if ($tree === null || $position < 1) {
            return 0.0;
        }
        $tree = VeyrixSlotNode::where('id', $tree->id)->lockForUpdate()->first();
        $level = $this->levelOfPosition($position);
        $levelPercents = (array) config('veyrix.level_percents', []);
        $rebirthEnabled = (bool) config('veyrix.rebirth.enabled', true);
        $rebirthFrom = (int) config('veyrix.rebirth.from_position', 12);
        $level4Position = $level === (int) config('veyrix.tree.depth', 4)
            ? $position - $this->firstPositionOfLevel($level) + 1 : null; // 1..16

        $tree->filled_count = (int) $tree->filled_count + 1;
        if ($level4Position !== null) {
            $tree->level4_count = (int) $tree->level4_count + 1;
        }

        $used = 0.0;
        foreach ($this->levelReceivers($tree, $position) as $k => $receiverNode) {
            $percent = (float) ($levelPercents[$k] ?? 0);
            $levelAmount = $this->percentOf($amount, $percent);
            $receiver = User::find($receiverNode->user_id);
            if ($receiver === null || $levelAmount <= 0) {
                continue;
            }
            if ($rebirthEnabled && $level4Position !== null && $level4Position >= $rebirthFrom) {
                // Rebirth (§5): the owner's 20% from Level-4 places 12..16
                $tree->rebirth_fund = (float) $tree->rebirth_fund + $levelAmount;
                VeyrixCommission::create([
                    'receiver_id' => $receiver->id,
                    'from_user_id' => $from->id,
                    'from_node_id' => $node->id,
                    'receiver_node_id' => $tree->id,
                    'slot_number' => $node->slot_number,
                    'commission_type' => VeyrixCommission::TYPE_REBIRTH,
                    'level' => $k,
                    'percent' => $percent,
                    'amount' => $levelAmount,
                    'description' => 'Rebirth fund (Level '.$k.' position '.$level4Position.' of '.$this->lastLevelCapacity().') '.$this->pct($percent).' — '.$label,
                ]);
            } else {
                $this->creditMember($receiver, $node, $tree, VeyrixCommission::TYPE_LEVEL, $k, $percent, $levelAmount,
                    'Veyrix Level '.$k.' Commission '.$this->pct($percent).' — '.$label);
            }
            $used += $levelAmount;
        }

        if ((int) $tree->filled_count >= $this->treeCapacity()) {
            $tree->status = VeyrixSlotNode::STATUS_COMPLETED;
            $tree->completed_at = now();
            if ($rebirthEnabled && (float) $tree->rebirth_fund + 0.0001 >= (float) $tree->amount) {
                $completedQueue[] = (int) $tree->id;
            }
        }
        $tree->save();

        return $used;
    }

    /**
     * 30/30: the SAME ID starts its next round (a new row, cycle + 1; its own
     * tree fills again from place 1) AND it is placed like a purchase: into the
     * sponsor's tree (else the nearest upline's) at the next free place. The
     * fund (1 slot) pays it:
     *   40%      -> the original sponsor (always, also on spillover)
     *   level %  -> ONLY the owner of the tree it is placed in (places 26..30:
     *               that owner's rebirth fund)
     *   rest     -> company
     * A host tree this fills to 30/30 goes into $completedQueue (reborn next).
     *
     * @param int[] $completedQueue
     */
    protected function rebirth(VeyrixSlotNode $completed, array &$completedQueue = []): ?VeyrixSlotNode
    {
        $owner = User::find($completed->user_id);
        if ($owner === null) {
            return null;
        }
        $slotNumber = (int) $completed->slot_number;
        $amount = (float) ($this->slotAmount($slotNumber) ?? $completed->amount);
        $sponsor = ((int) $owner->referral_id > 0) ? User::find($owner->referral_id) : null;
        [$host, $position] = $this->findPlacement($owner, $slotNumber);

        $node = VeyrixSlotNode::create([
            'user_id' => $owner->id,
            'slot_number' => $slotNumber,
            'cycle' => (int) $completed->cycle + 1,
            'source' => VeyrixSlotNode::SOURCE_REBIRTH,
            'amount' => $amount,
            'sponsor_id' => $sponsor->id ?? null,
            'parent_node_id' => $host->id ?? null, // round row of the tree the rebirth sits in
            'position' => $position,
            'status' => VeyrixSlotNode::STATUS_ACTIVE,
        ]);
        $completed->rebirth_fund = max(0, round((float) $completed->rebirth_fund - $amount, 4));

        $label = 'Rebirth Slot '.$slotNumber.' ($'.number_format($amount, 2).') by '.$this->shortWallet($owner->username);

        $distributed = $this->payDirect($sponsor, $node, $amount, $label);
        $distributed += $this->placeInTree($owner, $node, $host, (int) $position, $amount, $label, $completedQueue);

        $this->companyShare($owner, $node, $slotNumber, $amount, $distributed, $label);

        return $node;
    }

    protected function companyShare(User $owner, VeyrixSlotNode $node, int $slotNumber, float $amount, float $distributed, string $label): void
    {
        $companyAmount = round($amount - $distributed, 4);
        if ($companyAmount <= 0) {
            return;
        }
        VeyrixCommission::create([
            'receiver_id' => null,
            'from_user_id' => $owner->id,
            'from_node_id' => $node->id,
            'slot_number' => $slotNumber,
            'commission_type' => VeyrixCommission::TYPE_COMPANY,
            'percent' => round($companyAmount / $amount * 100, 3),
            'amount' => $companyAmount,
            'description' => 'Company share — '.$label,
        ]);
    }

    /** A member's current round row of a slot. */
    protected function currentRow(int $userId, int $slotNumber): ?VeyrixSlotNode
    {
        return VeyrixSlotNode::where('user_id', $userId)->where('slot_number', $slotNumber)->orderByDesc('cycle')->orderByDesc('id')->first();
    }

    /**
     * The tree a new ID goes into: the sponsor's current round row of this
     * slot; if the sponsor lacks the slot, the nearest upline's (spillover).
     * No such upline -> [null, null]. Position = next free place 1..30 (a full
     * tree is reborn at once, so there is always a free place).
     *
     * @return array{0: ?VeyrixSlotNode, 1: ?int}
     */
    protected function findPlacement(User $owner, int $slotNumber): array
    {
        $visited = [(int) $owner->id => true];
        $candidateId = (int) $owner->referral_id;

        while ($candidateId > 0 && !isset($visited[$candidateId])) {
            $visited[$candidateId] = true;
            $row = $this->currentRow($candidateId, $slotNumber);
            if ($row !== null) {
                $used = (int) VeyrixSlotNode::where('parent_node_id', $row->id)->max('position');

                return [$row, max($used, (int) $row->filled_count) + 1];
            }
            $candidateId = (int) User::where('id', $candidateId)->value('referral_id');
        }

        return [null, null];
    }

    protected function creditMember(User $receiver, VeyrixSlotNode $fromNode, ?VeyrixSlotNode $receiverNode, string $type, ?int $level, float $percent, float $amount, string $description): void
    {
        $earningType = (int) config('veyrix.earning_types.'.$type, $type === VeyrixCommission::TYPE_DIRECT ? 13 : 14);

        $log = app('App\Http\Controllers\Users\EarningWalletController')->addearningwalletlog(
            $receiver->id, 1, $earningType, $description, $amount, 0, 0, date('Y-m-d H:i:s')
        );

        VeyrixCommission::create([
            'receiver_id' => $receiver->id,
            'from_user_id' => $fromNode->user_id,
            'from_node_id' => $fromNode->id,
            'receiver_node_id' => $receiverNode->id ?? null,
            'slot_number' => $fromNode->slot_number,
            'commission_type' => $type,
            'level' => $level,
            'percent' => $percent,
            'amount' => $amount,
            'ewallet_log_id' => $log->id ?? null,
            'description' => $description,
        ]);
    }

    /**
     * Same business counters the old activation updated
     * (StakeController::setStakeActivation), plus slot progress columns.
     */
    public function updateMemberAfterPurchase(User $buyer, float $amount): void
    {
        $progress = $this->slotProgress($buyer);

        $buyer->self_investment = (float) $buyer->self_investment + $amount;
        if ($buyer->activation_date === null) {
            $buyer->activation_date = date('Y-m-d H:i:s');
        }
        $buyer->activation_status = 'active';
        // The rest of the panel (referral / team reports, dashboards, admin member
        // list, profile) treats a member as Active only when kit_id > 0, so the
        // highest active Veyrix slot is mirrored there.
        $buyer->kit_id = max((int) $buyer->kit_id, (int) $progress['current_slot']);
        $buyer->current_slot = $progress['current_slot'];
        $buyer->next_slot = $progress['next_slot'];
        $buyer->save();

        if ((int) $buyer->referral_id > 0) {
            User::where('id', $buyer->referral_id)->update(['direct_business' => DB::raw('direct_business + '.(float) $amount)]);
        }

        $uplines = trim((string) $buyer->referral_uplines);
        if ($uplines !== '') {
            User::whereRaw('FIND_IN_SET(id, ?)', [$uplines])
                ->update(['team_investment' => DB::raw('team_investment + '.(float) $amount)]);
        }
    }

    // ------------------------------------------------------------------
    // Read helpers for pages
    // ------------------------------------------------------------------

    /**
     * One round of $root's own tree as fixed position arrays:
     * [1 => [2 nodes|null], 2 => [4], 3 => [8], 4 => [16]].
     */
    public function treeLevels(VeyrixSlotNode $root): array
    {
        $width = (int) config('veyrix.tree.width', 2);
        $depth = (int) config('veyrix.tree.depth', 4);

        $byPosition = VeyrixSlotNode::where('parent_node_id', $root->id)
            ->with(['user' => fn ($q) => $q->select('id', 'username', 'system_id', 'firstname', 'lastname', 'referral_id')])
            ->get()
            ->keyBy(fn ($n) => (int) $n->position);

        $levels = [];
        for ($d = 1; $d <= $depth; $d++) {
            $first = $this->firstPositionOfLevel($d);
            $row = [];
            for ($i = 0; $i < $width ** $d; $i++) {
                $row[$i] = $byPosition->get($first + $i);
            }
            $levels[$d] = $row;
        }

        return $levels;
    }

    /** Sum of every ID value (paid + rebirth) created between two dates — PDF §10 weekly business. */
    public function businessBetween(string $from, string $to): float
    {
        return (float) VeyrixSlotNode::whereBetween('created_at', [$from, $to])->sum('amount');
    }

    public function incomeTotals(int $userId): array
    {
        $rows = VeyrixCommission::where('receiver_id', $userId)
            ->selectRaw('commission_type, SUM(amount) AS total')
            ->groupBy('commission_type')
            ->pluck('total', 'commission_type');

        $direct = (float) ($rows[VeyrixCommission::TYPE_DIRECT] ?? 0);
        $level = (float) ($rows[VeyrixCommission::TYPE_LEVEL] ?? 0);

        // 5% payout fee kept by the company (chain mode; 0 in demo mode)
        $fee = (float) DB::table('veyrix_commissions as c')
            ->join('ewallet_logs as e', 'e.id', '=', 'c.ewallet_log_id')
            ->where('c.receiver_id', $userId)
            ->whereIn('c.commission_type', [VeyrixCommission::TYPE_DIRECT, VeyrixCommission::TYPE_LEVEL])
            ->sum('e.admin_charge');

        return [
            'direct' => $direct,
            'level' => $level,
            'rebirth_fund' => (float) ($rows[VeyrixCommission::TYPE_REBIRTH] ?? 0),
            'total_cash' => $direct + $level,
            'fee' => $fee,
            'received' => $direct + $level - $fee,
        ];
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    protected function withTreeLock(callable $callback)
    {
        $got = DB::selectOne('SELECT GET_LOCK(?, ?) AS l', [self::LOCK_NAME, self::LOCK_TIMEOUT_SECONDS]);
        if ((int) ($got->l ?? 0) !== 1) {
            throw new RuntimeException('Slot system is busy, please try again in a few seconds.');
        }

        try {
            return $callback();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS r', [self::LOCK_NAME]);
        }
    }

    protected function percentOf(float $amount, float $percent): float
    {
        return round($amount * $percent / 100, 4);
    }

    protected function pct(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.').'%';
    }

    protected function shortWallet(?string $username): string
    {
        $wallet = explode('-', (string) $username)[0];

        return function_exists('obscureAddress') ? obscureAddress($wallet) : $wallet;
    }
}
