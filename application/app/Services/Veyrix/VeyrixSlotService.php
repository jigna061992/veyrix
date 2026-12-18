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
 *  1. Creates an ID (node) for the buyer in ONE SHARED tree per slot (client
 *     decision 2026-12-18, same rule as the VeyrixCore contract). A tree
 *     starts at a "top" ID and is filled top -> bottom, left -> right
 *     (breadth first), whoever the sponsor is: the new ID goes to the first
 *     empty spot of the tree that holds the sponsor's active ID (if the
 *     sponsor has no ID of this slot, the nearest upline's). No upline with
 *     the slot -> the ID starts a new tree.
 *     top_node_id / tree_index = the tree and the breadth-first index in it
 *     (children of i: 2i+1, 2i+2); parent_node_id = the ID directly above;
 *     position = 1 left / 2 right under the parent.
 *     Every ID's own 4 levels below it = 30 spots (2 + 4 + 8 + 16).
 *  2. Distributes the slot value (§4):
 *       40%  Direct Commission -> the buyer's sponsor (referral_id)
 *       2.5% / 5% / 10% / 20% -> the 1st / 2nd / 3rd / 4th ID above the new
 *            spot (parent, grand-parent, ...). A direct on Root's Level 2
 *            pays Root 40% + 5%; a non-direct there pays Root only 5%.
 *       rest (22.5% + any level with no upline) -> company
 *  3. Rebirth (§5): an ID's 20% from its Level-4 spots 12..16 is kept as a
 *     rebirth fund; 5 x 20% = one full slot. When all 30 spots below it are
 *     filled, a new ID of the same slot is created for its owner (unlimited).
 *     The rebirth ID starts a NEW empty tree; the owner's later directs go
 *     there, while members whose sponsor's active ID is still in the old tree
 *     keep filling the old tree (Level 5 and deeper of its top).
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
     * The (up to) 4 IDs paid Level 1..4 for a new spot whose parent is
     * $parent: the parent, its parent, ... (shared tree). Ends at a top.
     *
     * @return array<int, VeyrixSlotNode> level => node whose owner is paid
     */
    public function levelReceivers(?VeyrixSlotNode $parent): array
    {
        $depth = (int) config('veyrix.tree.depth', 4);
        $receivers = [];
        $n = $parent;
        for ($k = 1; $k <= $depth && $n !== null; $k++) {
            $receivers[$k] = $n;
            $n = $n->parent_node_id ? VeyrixSlotNode::find($n->parent_node_id) : null;
        }

        return $receivers;
    }

    /** Depth of a breadth-first index below the top: 0 -> 0, 1-2 -> 1, 3-6 -> 2 ... */
    public function depthOfIndex(int $index): int
    {
        $d = 0;
        while ($index + 1 >= 2 ** ($d + 1)) {
            $d++;
        }

        return $d;
    }

    /**
     * Where $member's next ID of this slot would go and who gets each level
     * (for the confirm popup). owner = the top of the shared tree,
     * position = breadth-first index, level = depth below the top.
     * @return array{owner: ?User, position: ?int, level: ?int, receivers: array<int, User>}
     */
    public function previewPlacement(User $member, int $slotNumber): array
    {
        [$top, $index, $parent] = $this->findPlacement($member, $slotNumber);
        $receivers = [];
        foreach ($this->levelReceivers($parent) as $k => $n) {
            $receivers[$k] = User::find($n->user_id);
        }

        return [
            'owner' => $top ? User::find($top->user_id) : null,
            'position' => $index,
            'level' => $index ? $this->depthOfIndex((int) $index) : null,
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
     * Creates the node, then processes every rebirth it triggers (and every
     * rebirth those trigger) breadth-first, so a long chain never recurses.
     */
    protected function createNodeWithRebirths(User $owner, int $slotNumber, float $amount, string $source, ?int $purchaseId, int &$rebirthCount): VeyrixSlotNode
    {
        $completedQueue = [];
        $first = $this->placeAndDistribute($owner, $slotNumber, $amount, $source, $purchaseId, $completedQueue);

        while (!empty($completedQueue)) {
            if ($rebirthCount >= self::MAX_REBIRTHS_PER_REQUEST) {
                throw new RuntimeException('Rebirth chain limit reached — contact support.');
            }

            $completedId = array_shift($completedQueue);
            $completed = VeyrixSlotNode::where('id', $completedId)->lockForUpdate()->first();
            if ($completed === null || $completed->rebirth_node_id !== null) {
                continue;
            }

            $rebirthOwner = User::find($completed->user_id);
            if ($rebirthOwner === null) {
                continue;
            }

            $rebirthNode = $this->placeAndDistribute($rebirthOwner, $slotNumber, $amount, VeyrixSlotNode::SOURCE_REBIRTH, null, $completedQueue);
            $completed->rebirth_node_id = $rebirthNode->id;
            $completed->save();
            $rebirthCount++;
        }

        return $first;
    }

    /**
     * @param int[] $completedQueue receives ids of trees completed by this
     *                              placement that have a full rebirth fund
     */
    protected function placeAndDistribute(User $owner, int $slotNumber, float $amount, string $source, ?int $purchaseId, array &$completedQueue): VeyrixSlotNode
    {
        $sponsor = ((int) $owner->referral_id > 0) ? User::find($owner->referral_id) : null;
        // Shared tree: first empty spot of the tree holding the sponsor's (or
        // nearest upline's) active ID. A rebirth ID always starts a new tree.
        [$top, $index, $parent] = $source === VeyrixSlotNode::SOURCE_REBIRTH
            ? [null, null, null]
            : $this->findPlacement($owner, $slotNumber);

        $cycle = ((int) VeyrixSlotNode::where('user_id', $owner->id)->where('slot_number', $slotNumber)->max('cycle')) + 1;

        $node = VeyrixSlotNode::create([
            'user_id' => $owner->id,
            'slot_number' => $slotNumber,
            'cycle' => $cycle,
            'source' => $source,
            'amount' => $amount,
            'sponsor_id' => $sponsor->id ?? null,
            'parent_node_id' => $parent->id ?? null,
            'tree_index' => $top ? (int) $index : 0,
            'position' => $parent ? ((int) $index % 2 === 1 ? 1 : 2) : null,
            'status' => VeyrixSlotNode::STATUS_ACTIVE,
            'purchase_id' => $purchaseId,
        ]);
        $node->top_node_id = $top->id ?? $node->id;
        $node->save();

        $label = ($source === VeyrixSlotNode::SOURCE_REBIRTH ? 'Rebirth' : 'Purchase').' Slot '.$slotNumber.' ($'.number_format($amount, 2).') by '.$this->shortWallet($owner->username);
        $distributed = 0.0;

        // 40% Direct Commission -> sponsor (original sponsor, also for rebirth IDs)
        $directPercent = (float) config('veyrix.direct_percent', 40);
        $directAmount = $this->percentOf($amount, $directPercent);
        if ($sponsor !== null && $directAmount > 0) {
            $this->creditMember($sponsor, $node, null, VeyrixCommission::TYPE_DIRECT, null, $directPercent, $directAmount,
                'Veyrix Direct Commission '.$this->pct($directPercent).' — '.$label);
            $distributed += $directAmount;
        }

        // Level commission (77.5% on every purchase while 4 uplines exist):
        // the 4 IDs above the new spot in the shared tree. Every one of them
        // counts the spot (filled_count, level4_count on its Level 4); an ID's
        // Level-4 spots 12..16 go to its rebirth fund; the 30th spot completes it.
        if ($parent !== null) {
            $depth = (int) config('veyrix.tree.depth', 4);
            $levelPercents = (array) config('veyrix.level_percents', []);
            $lastLevelCapacity = $this->lastLevelCapacity();
            $rebirthEnabled = (bool) config('veyrix.rebirth.enabled', true);
            $rebirthLevel = (int) config('veyrix.rebirth.level', 4);
            $rebirthFrom = (int) config('veyrix.rebirth.from_position', 12);

            foreach ($this->levelReceivers($parent) as $k => $receiverNode) {
                $receiverNode = VeyrixSlotNode::where('id', $receiverNode->id)->lockForUpdate()->first();
                $receiverNode->filled_count = (int) $receiverNode->filled_count + 1;
                $level4Position = null;
                if ($k === $depth) {
                    $receiverNode->level4_count = (int) $receiverNode->level4_count + 1;
                    $level4Position = (int) $receiverNode->level4_count; // 1..16
                }

                $percent = (float) ($levelPercents[$k] ?? 0);
                $levelAmount = $this->percentOf($amount, $percent);
                $receiver = User::find($receiverNode->user_id);
                if ($receiver !== null && $levelAmount > 0) {
                    // Rebirth (§5): this ID's 20% from its Level-4 spots 12..16
                    $goesToRebirth = $rebirthEnabled && $k === $rebirthLevel && $level4Position !== null && $level4Position >= $rebirthFrom;
                    if ($goesToRebirth) {
                        $receiverNode->rebirth_fund = (float) $receiverNode->rebirth_fund + $levelAmount;
                        VeyrixCommission::create([
                            'receiver_id' => $receiver->id,
                            'from_user_id' => $owner->id,
                            'from_node_id' => $node->id,
                            'receiver_node_id' => $receiverNode->id,
                            'slot_number' => $slotNumber,
                            'commission_type' => VeyrixCommission::TYPE_REBIRTH,
                            'level' => $k,
                            'percent' => $percent,
                            'amount' => $levelAmount,
                            'description' => 'Rebirth fund (Level '.$k.' position '.$level4Position.' of '.$lastLevelCapacity.') '.$this->pct($percent).' — '.$label,
                        ]);
                    } else {
                        $this->creditMember($receiver, $node, $receiverNode, VeyrixCommission::TYPE_LEVEL, $k, $percent, $levelAmount,
                            'Veyrix Level '.$k.' Commission '.$this->pct($percent).' — '.$label);
                    }
                    $distributed += $levelAmount;
                }

                if ($receiverNode->status === VeyrixSlotNode::STATUS_ACTIVE && (int) $receiverNode->filled_count >= $this->treeCapacity()) {
                    $receiverNode->status = VeyrixSlotNode::STATUS_COMPLETED;
                    $receiverNode->completed_at = now();
                    if ($rebirthEnabled && (float) $receiverNode->rebirth_fund + 0.0001 >= (float) $receiverNode->amount) {
                        $completedQueue[] = (int) $receiverNode->id;
                    }
                }
                $receiverNode->save();
            }
        }

        // Company share: everything not paid above (direct/level with no receiver included)
        $companyAmount = round($amount - $distributed, 4);
        if ($companyAmount > 0) {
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

        return $node;
    }

    /**
     * Shared tree: the tree of the sponsor's active (latest) ID of this slot;
     * if the sponsor has none, the nearest upline's. The new ID takes the
     * first empty spot of that tree (next breadth-first index). No such
     * upline -> [null, null, null] = the new ID starts its own tree.
     *
     * @return array{0: ?VeyrixSlotNode, 1: ?int, 2: ?VeyrixSlotNode} top, index, parent
     */
    protected function findPlacement(User $owner, int $slotNumber): array
    {
        $visited = [(int) $owner->id => true];
        $candidateId = (int) $owner->referral_id;

        while ($candidateId > 0 && !isset($visited[$candidateId])) {
            $visited[$candidateId] = true;

            $active = VeyrixSlotNode::where('user_id', $candidateId)
                ->where('slot_number', $slotNumber)
                ->orderBy('id', 'desc')
                ->first();

            if ($active !== null) {
                $top = VeyrixSlotNode::find($active->top_node_id ?: $active->id);
                $index = ((int) VeyrixSlotNode::where('top_node_id', $top->id)->max('tree_index')) + 1;
                $parent = VeyrixSlotNode::where('top_node_id', $top->id)->where('tree_index', intdiv($index - 1, 2))->first();

                return [$top, $index, $parent];
            }

            $candidateId = (int) User::where('id', $candidateId)->value('referral_id');
        }

        return [null, null, null];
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
     * The 4 levels below $root in the shared tree as fixed position arrays,
     * left to right: [1 => [2 nodes|null], 2 => [4], 3 => [8], 4 => [16]].
     */
    public function treeLevels(VeyrixSlotNode $root): array
    {
        $depth = (int) config('veyrix.tree.depth', 4);
        $topId = (int) ($root->top_node_id ?: $root->id);
        $index = (int) $root->tree_index;

        $ranges = [];
        $wanted = [];
        for ($d = 1; $d <= $depth; $d++) {
            $width = 2 ** $d;
            $start = ($index + 1) * $width - 1; // first index $d levels below
            $ranges[$d] = [$start, $width];
            $wanted = array_merge($wanted, range($start, $start + $width - 1));
        }

        $byIndex = VeyrixSlotNode::where('top_node_id', $topId)->whereIn('tree_index', $wanted)
            ->with(['user' => fn ($q) => $q->select('id', 'username', 'system_id', 'firstname', 'lastname', 'referral_id')])
            ->get()
            ->keyBy(fn ($n) => (int) $n->tree_index);

        $levels = [];
        foreach ($ranges as $d => [$start, $width]) {
            $row = [];
            for ($i = 0; $i < $width; $i++) {
                $row[$i] = $byIndex->get($start + $i);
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
