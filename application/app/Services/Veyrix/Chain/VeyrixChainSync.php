<?php

namespace App\Services\Veyrix\Chain;

use App\Models\EarningWallet;
use App\Models\User;
use App\Models\VeyrixCommission;
use App\Models\VeyrixOneStroke;
use App\Models\VeyrixPoolPayout;
use App\Models\VeyrixPoolRun;
use App\Models\VeyrixSlotNode;
use App\Models\VeyrixSlotPurchase;
use App\Services\Veyrix\VeyrixSlotService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Reads VeyrixCore (+ its USDT transfers) events and mirrors them into the
 * existing Veyrix tables, so every member / admin page shows the chain.
 * The chain is the truth: nothing here decides or pays anything.
 *
 *   Registered      -> users (created if missing, chain_registered = 1)
 *   IdCreated       -> veyrix_slot_nodes (+ veyrix_slot_purchases), placed in the tree owner's round row
 *   Reborn          -> a new veyrix_slot_nodes row (same chain_node_id, cycle + 1, source rebirth):
 *                      the same ID's next round (its own tree fills again from place 1) AND the
 *                      place it takes in the sponsor's / upline's tree (parent_node_id + position)
 *   Payout          -> ewallet_logs + veyrix_commissions / veyrix_pool_payouts
 *   RebirthFunded   -> veyrix_commissions (type rebirth) + node rebirth_fund
 *   OneStrokeJoined -> veyrix_one_stroke
 *   PeriodClosed    -> veyrix_pool_runs
 *   USDT Transfer core -> company -> veyrix_commissions (type company)
 *
 * Every log is stored once in veyrix_chain_events (tx_hash + log_index), so
 * running the sync again never doubles anything.
 */
class VeyrixChainSync
{
    protected const KIND_TYPES = [
        1 => 'direct', 2 => 'level', 3 => 'salary', 4 => 'one_stroke', 5 => 'weekly_reward', 6 => 'lottery', 7 => 'retry',
    ];

    protected array $blockTimes = [];

    protected array $txCache = [];

    public function __construct(protected VeyrixChain $chain, protected VeyrixSlotService $slots)
    {
    }

    /**
     * Read every new block up to the latest one.
     *
     * @return array{from:int,to:int,events:int,latest:int}
     */
    public function sync(int $maxBlocks = 50000): array
    {
        if (!$this->chain->enabled()) {
            throw new RuntimeException('Chain mode is off or the contract address is missing.');
        }

        $got = DB::selectOne("SELECT GET_LOCK('veyrix_chain_sync', 15) AS l");
        if ((int) ($got->l ?? 0) !== 1) {
            throw new RuntimeException('Another sync is running. Try again in a moment.');
        }

        try {
            $this->checkDeployment();

            $rpc = $this->chain->rpc();
            $latest = $rpc->blockNumber() - max(0, (int) $this->chain->config('confirmations', 0));
            $last = (int) $this->chain->state('last_block', (string) ((int) $this->chain->config('deploy_block', 0) - 1));
            $from = $last + 1;
            $to = min($latest, $last + $maxBlocks);
            $step = max(1, (int) $this->chain->config('blocks_per_request', 2000));
            $count = 0;

            for ($a = $from; $a <= $to; $a += $step) {
                $b = min($to, $a + $step - 1);
                foreach ($this->fetchLogs($a, $b) as $log) {
                    $count += $this->processLog($log) ? 1 : 0;
                }
                $this->chain->setState('last_block', (string) $b);
            }

            $this->chain->setState('last_sync_at', now()->toDateTimeString());

            return ['from' => $from, 'to' => max($last, $to), 'events' => $count, 'latest' => $latest];
        } finally {
            DB::select("SELECT RELEASE_LOCK('veyrix_chain_sync')");
        }
    }

    /**
     * The data in the tables belongs to ONE deployment. A restarted local
     * node (or a new contract) needs php artisan veyrix:chain-reset first.
     */
    protected function checkDeployment(): void
    {
        $rpc = $this->chain->rpc();
        $chainId = $rpc->chainId();
        if ($chainId !== (int) $this->chain->config('chain_id')) {
            throw new RuntimeException('Wrong chain: node is '.$chainId.', expected '.$this->chain->config('chain_id').'.');
        }

        $code = $rpc->getCode($this->chain->coreAddress());
        if ($code === '0x' || $code === '') {
            throw new RuntimeException('No VeyrixCore contract at '.$this->chain->coreAddress().'. Deploy it first (local node restarted?).');
        }

        $deployBlock = (int) $this->chain->config('deploy_block', 0);
        $expectedHash = strtolower((string) $this->chain->config('deploy_block_hash', ''));
        $block = $rpc->getBlock($deployBlock);
        $realHash = strtolower((string) ($block['hash'] ?? ''));
        if ($expectedHash !== '' && $realHash !== $expectedHash) {
            throw new RuntimeException('The chain does not match the deployment file (local node restarted?). Run deploy-local.js again, then php artisan veyrix:chain-reset.');
        }

        $id = $this->chain->coreAddress().'@'.($realHash ?: $deployBlock);
        $stored = $this->chain->state('deployment');
        if ($stored === null) {
            $this->chain->setState('deployment', $id);
        } elseif ($stored !== $id) {
            throw new RuntimeException('The tables hold data of another deployment. Run php artisan veyrix:chain-reset first.');
        }
    }

    protected function fetchLogs(int $from, int $to): array
    {
        $rpc = $this->chain->rpc();
        $range = ['fromBlock' => '0x'.dechex($from), 'toBlock' => '0x'.dechex($to)];

        $core = $rpc->getLogs($range + ['address' => $this->chain->coreAddress()]);
        // USDT leaving the contract to the company (company share, sent once per tx)
        $usdt = $rpc->getLogs($range + [
            'address' => $this->chain->usdtAddress(),
            'topics' => [ChainAbi::EV_TRANSFER, '0x'.ChainAbi::encodeAddress($this->chain->coreAddress()), '0x'.ChainAbi::encodeAddress($this->chain->companyAddress())],
        ]);

        $all = array_merge($core, $usdt);
        usort($all, fn ($x, $y) => [hexdec($x['blockNumber']), hexdec($x['logIndex'])] <=> [hexdec($y['blockNumber']), hexdec($y['logIndex'])]);

        return $all;
    }

    protected function processLog(array $log): bool
    {
        if (!empty($log['removed'])) {
            return false;
        }

        $tx = strtolower($log['transactionHash']);
        $logIndex = (int) hexdec($log['logIndex']);
        $block = (int) hexdec($log['blockNumber']);
        $topics = array_map('strtolower', $log['topics'] ?? []);
        $topic0 = $topics[0] ?? '';
        $isCore = strtolower($log['address']) === $this->chain->coreAddress();
        $time = $this->blockTime($block);

        $decoded = $this->decode($topic0, $topics, (string) ($log['data'] ?? '0x'), $isCore);
        if ($decoded === null) {
            return false;
        }

        return DB::transaction(function () use ($tx, $logIndex, $block, $time, $isCore, $decoded) {
            $inserted = DB::table('veyrix_chain_events')->insertOrIgnore([
                'block_number' => $block,
                'block_time' => $time,
                'tx_hash' => $tx,
                'log_index' => $logIndex,
                'source' => $isCore ? 'core' : 'usdt',
                'event' => $decoded['event'],
                'data' => json_encode($decoded),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($inserted === 0) {
                return false; // already processed
            }

            $ctx = ['tx' => $tx, 'time' => $time, 'block' => $block];
            match ($decoded['event']) {
                'Registered' => $this->onRegistered($decoded, $ctx),
                'IdCreated' => $this->onIdCreated($decoded, $ctx),
                'Reborn' => $this->onReborn($decoded, $ctx),
                'Payout' => $this->onPayout($decoded, $ctx),
                'RebirthFunded' => $this->onRebirthFunded($decoded, $ctx),
                'OneStrokeJoined' => $this->onOneStrokeJoined($decoded, $ctx),
                'PeriodClosed' => $this->onPeriodClosed($decoded, $ctx),
                'CompanyReceived' => $this->onCompanyReceived($decoded, $ctx),
                default => null, // TransferFailed: kept in veyrix_chain_events only
            };

            return true;
        });
    }

    protected function decode(string $topic0, array $t, string $data, bool $isCore): ?array
    {
        $w = ChainAbi::words($data);
        $amt = fn (string $word) => ChainAbi::toAmount(ChainAbi::uint($word), $this->chain->decimals());

        if (!$isCore) {
            return $topic0 === ChainAbi::EV_TRANSFER
                ? ['event' => 'CompanyReceived', 'to' => ChainAbi::addressWord($t[2]), 'amount' => $amt($w[0])]
                : null;
        }

        return match ($topic0) {
            ChainAbi::EV_REGISTERED => ['event' => 'Registered', 'member' => ChainAbi::addressWord($t[1]), 'sponsor' => ChainAbi::addressWord($t[2]), 'id' => (int) ChainAbi::uint($w[0])],
            ChainAbi::EV_ID_CREATED => ['event' => 'IdCreated', 'id' => (int) ChainAbi::uint($t[1]), 'owner' => ChainAbi::addressWord($t[2]),
                'slot' => (int) ChainAbi::uint($w[0]), 'tree' => (int) ChainAbi::uint($w[1]), 'tree_cycle' => (int) ChainAbi::uint($w[2]),
                'place' => (int) ChainAbi::uint($w[3]), 'direct' => ChainAbi::uint($w[4]) === '1', 'value' => $amt($w[5])],
            ChainAbi::EV_REBORN => ['event' => 'Reborn', 'id' => (int) ChainAbi::uint($t[1]), 'owner' => ChainAbi::addressWord($t[2]),
                'slot' => (int) ChainAbi::uint($w[0]), 'cycle' => (int) ChainAbi::uint($w[1]), 'value' => $amt($w[2]),
                'tree' => (int) ChainAbi::uint($w[3]), 'tree_cycle' => (int) ChainAbi::uint($w[4]),
                'place' => (int) ChainAbi::uint($w[5]), 'direct' => ChainAbi::uint($w[6]) === '1'],
            ChainAbi::EV_PAYOUT => ['event' => 'Payout', 'to' => ChainAbi::addressWord($t[1]), 'kind' => (int) ChainAbi::uint($t[2]),
                'level' => (int) ChainAbi::uint($w[0]), 'ref' => (int) ChainAbi::uint($w[1]), 'gross' => $amt($w[2]), 'net' => $amt($w[3])],
            ChainAbi::EV_REBIRTH_FUNDED => ['event' => 'RebirthFunded', 'node' => (int) ChainAbi::uint($t[1]), 'from_id' => (int) ChainAbi::uint($t[2]), 'amount' => $amt($w[0])],
            ChainAbi::EV_ONE_STROKE_JOINED => ['event' => 'OneStrokeJoined', 'member' => ChainAbi::addressWord($t[1])],
            ChainAbi::EV_PERIOD_CLOSED => ['event' => 'PeriodClosed', 'week' => ChainAbi::uint($t[1]) === '1', 'period' => (int) ChainAbi::uint($t[2]), 'business' => $amt($w[0])],
            ChainAbi::EV_TRANSFER_FAILED => ['event' => 'TransferFailed', 'to' => ChainAbi::addressWord($t[1]), 'amount' => $amt($w[0])],
            default => null,
        };
    }

    // ------------------------------------------------------------------ handlers

    protected function onRegistered(array $e, array $ctx): void
    {
        $sponsor = $e['sponsor'] === '0x'.str_repeat('0', 40) ? null : $this->chain->userByWallet($e['sponsor']);
        $user = $this->chain->userByWallet($e['member']);
        $signup = app(\App\Http\Controllers\Users\SignupController::class);

        if ($user === null) {
            $isCompany = $this->chain->isCompany($e['member']);
            $uplines = $sponsor ? $signup->getReferralUplines($sponsor->id) : null;
            $user = User::create([
                'username' => $e['member'],
                'system_id' => $this->systemId(),
                'leg' => 'L',
                'referral_id' => $sponsor->id ?? null,
                'referral_uplines' => $uplines,
            ]);
            $user->wallet_addr = $e['member'];
            $user->registration_fee = 0;
            if ($isCompany) {
                $user->firstname = 'Company';
            } elseif ($this->isRootUser($e['member'])) {
                $user->firstname = 'Root User';
            }
            $user->created_at = $ctx['time'];
            $user->chain_registered = 1;
            $user->save();
            if ($uplines !== null) {
                $signup->processReferralUplines($user->id, $uplines);
            }

            return;
        }

        // An existing Laravel member joined on chain. The chain's sponsor is the truth.
        $user->chain_registered = 1;
        if ($this->isRootUser($e['member'])) {
            $user->firstname = 'Root User';
        }
        $chainSponsorId = $sponsor->id ?? null;
        if ((int) $user->referral_id !== (int) $chainSponsorId) {
            $hadSponsor = (int) $user->referral_id > 0;
            if ($hadSponsor) {
                Log::warning('Veyrix chain: sponsor of user '.$user->id.' differs from the chain; chain sponsor used.');
            }
            $user->referral_id = $chainSponsorId;
            $user->referral_uplines = $sponsor ? $signup->getReferralUplines($sponsor->id) : null;
            $user->save();
            if (!$hadSponsor && $user->referral_uplines !== null) {
                $signup->processReferralUplines($user->id, $user->referral_uplines);
            }

            return;
        }
        $user->save();
    }

    /**
     * The "Root User": an ordinary member under the Company, with its own wallet
     * (config veyrix.chain.root_user_address). Only its display name is set here;
     * on chain it is a normal member (5% of its payouts go to the company).
     */
    protected function isRootUser(string $wallet): bool
    {
        $root = strtolower(trim((string) config('veyrix.chain.root_user_address', '')));

        return $root !== '' && strtolower($wallet) === $root;
    }

    /**
     * A purchase. Every round of an ID's own tree is one veyrix_slot_nodes row
     * (same chain_node_id, cycle 1, 2, ...); the new ID is placed in the row of
     * the round its tree owner was on (tree + tree_cycle).
     */
    protected function onIdCreated(array $e, array $ctx): void
    {
        $owner = $this->requireUser($e['owner']);
        $tree = $e['tree'] > 0 ? $this->roundRow($e['tree'], $e['tree_cycle'], true) : null;
        $value = (float) $e['value'];

        $oneStroke = $this->txInput($ctx['tx']) === '0x46f402a7'; // buyOneStroke()
        $purchase = new VeyrixSlotPurchase([
            'user_id' => $owner->id,
            'slot_number' => $e['slot'],
            'amount' => $value,
            'tx_hash' => $oneStroke ? $ctx['tx'].'#'.$e['slot'] : $ctx['tx'],
            'payment_mode' => 'chain',
            'from_wallet' => $this->chain->normalize($owner->username),
            'to_wallet' => $this->chain->coreAddress(),
        ]);
        $purchase->created_at = $ctx['time'];
        $purchase->save();

        $node = new VeyrixSlotNode([
            'user_id' => $owner->id,
            'slot_number' => $e['slot'],
            'cycle' => 1,
            'source' => VeyrixSlotNode::SOURCE_PURCHASE,
            'amount' => $value,
            'sponsor_id' => $owner->referral_id ?: null,
            'parent_node_id' => $tree->id ?? null,
            'position' => $tree ? $e['place'] : null,
            'status' => VeyrixSlotNode::STATUS_ACTIVE,
            'purchase_id' => $purchase->id,
        ]);
        $node->chain_node_id = $e['id'];
        $node->created_at = $ctx['time'];
        $node->save();

        $purchase->node_id = $node->id;
        $purchase->save();

        $this->markPlaced($tree, (int) $e['place'], $ctx);

        $this->slots->updateMemberAfterPurchase(User::find($owner->id), $value);
    }

    /**
     * A place of $tree (a round row) was taken: a purchase ID (IdCreated) or a reborn ID (Reborn).
     * A full round (place 30) is completed; the host's own Reborn follows in the same tx.
     */
    protected function markPlaced(?VeyrixSlotNode $tree, int $place, array $ctx): void
    {
        if ($tree === null) {
            return;
        }
        $tree->filled_count = $place;
        $tree->level4_count = max(0, $place - 14);
        if ($place >= 30 && $tree->status !== VeyrixSlotNode::STATUS_COMPLETED) {
            $tree->status = VeyrixSlotNode::STATUS_COMPLETED; // round full; Reborn follows in the same tx
            $tree->completed_at = $ctx['time'];
        }
        $tree->save();
    }

    /**
     * The same ID starts round $e['cycle']: a new row; the full round row keeps its tree as history.
     * The reborn ID is also placed like a purchase: in the round row of its sponsor's (or an
     * upline's) tree, at $e['place'] (tree 0 = it sits in no tree). The 40% / level payouts follow
     * as Payout events (40% always to the original sponsor, the level % only to the tree owner).
     */
    protected function onReborn(array $e, array $ctx): void
    {
        $owner = $this->requireUser($e['owner']);
        $value = (float) $e['value'];
        $prev = $this->roundRow($e['id'], $e['cycle'] - 1, true);
        $host = $e['tree'] > 0 ? $this->roundRow($e['tree'], $e['tree_cycle'], true) : null;

        $node = new VeyrixSlotNode([
            'user_id' => $owner->id,
            'slot_number' => $e['slot'],
            'cycle' => $e['cycle'],
            'source' => VeyrixSlotNode::SOURCE_REBIRTH,
            'amount' => $value,
            'sponsor_id' => $owner->referral_id ?: null,
            'parent_node_id' => $host->id ?? null, // round row of the tree the rebirth was placed in
            'position' => $host ? $e['place'] : null,
            'status' => VeyrixSlotNode::STATUS_ACTIVE,
        ]);
        $node->chain_node_id = $e['id'];
        $node->created_at = $ctx['time'];
        $node->save();

        if ($prev) {
            $prev->rebirth_fund = max(0, round((float) $prev->rebirth_fund - $value, 4));
            $prev->rebirth_node_id = $node->id;
            if ($prev->status !== VeyrixSlotNode::STATUS_COMPLETED) {
                $prev->status = VeyrixSlotNode::STATUS_COMPLETED;
                $prev->completed_at = $ctx['time'];
            }
            $prev->save();
        }

        $this->markPlaced($host, (int) $e['place'], $ctx);
    }

    /** Row of chain ID $chainId for round $cycle (null = its latest round). */
    protected function roundRow(int $chainId, ?int $cycle = null, bool $lock = false): ?VeyrixSlotNode
    {
        $q = VeyrixSlotNode::where('chain_node_id', $chainId);
        $cycle === null ? $q->orderByDesc('cycle') : $q->where('cycle', $cycle);
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->first();
    }

    protected function onPayout(array $e, array $ctx): void
    {
        $type = self::KIND_TYPES[$e['kind']] ?? null;
        if ($type === null || $type === 'retry') {
            return; // retry of a failed transfer: the income was recorded with the first Payout
        }

        $user = $this->requireUser($e['to']);
        $gross = (float) $e['gross'];
        $net = (float) $e['net'];
        $fee = round($gross - $net, 4);
        $feeText = $fee > 0 ? ' · 5% fee $'.number_format($fee, 4).', received $'.number_format($net, 4) : '';

        if ($type === 'direct' || $type === 'level') {
            // latest round row: for a rebirth's 40% (level 1 on a direct payout) the Reborn row
            $from = $this->roundRow($e['ref']);
            // The company's OWN purchase has no sponsor: the contract keeps that
            // 40% for the company. It is company share, not a direct commission,
            // so it stays in the company receipt row (onCompanyReceived).
            if ($this->isCompanyOwnDirect($e, $from)) {
                return;
            }
            $fromUser = $from ? User::find($from->user_id) : null;
            $percent = $type === 'direct'
                ? (float) config('veyrix.direct_percent', 40)
                : (float) (config('veyrix.level_percents')[$e['level']] ?? 0);
            $label = ($from && $from->source === VeyrixSlotNode::SOURCE_REBIRTH ? 'Rebirth' : 'Purchase')
                .' Slot '.($from->slot_number ?? '?').' ($'.number_format((float) ($from->amount ?? 0), 2).') by '.$this->short($fromUser->username ?? '');
            $desc = ($type === 'direct'
                    ? 'Veyrix Direct Commission '.$this->pct($percent)
                    : 'Veyrix Level '.$e['level'].' Commission '.$this->pct($percent)).' — '.$label.$feeText;

            $log = $this->ewallet($user, $type, $desc, $gross, $fee, $net, $ctx['time']);
            $c = new VeyrixCommission([
                'receiver_id' => $user->id,
                'from_user_id' => $from->user_id ?? 0,
                'from_node_id' => $from->id ?? 0,
                'receiver_node_id' => $type === 'level' && $from ? $this->receiverNode($user->id, (int) $from->slot_number) : null,
                'slot_number' => $from->slot_number ?? 0,
                'commission_type' => $type,
                'level' => $type === 'level' ? $e['level'] : null,
                'percent' => $percent,
                'amount' => $gross,
                'ewallet_log_id' => $log->id,
                'description' => mb_substr($desc, 0, 255),
            ]);
            $c->created_at = $ctx['time'];
            $c->save();

            return;
        }

        // pool payouts: level = stage (salary) / rank (reward), ref = week or day index
        $run = $this->poolRun($type, $e['ref'], $type === 'salary' ? $e['level'] : 0);
        $names = ['salary' => 'Weekly Salary Stage '.$e['level'], 'one_stroke' => 'One Stroke Reward (daily)',
            'weekly_reward' => 'Weekly Reward — '.$this->ordinal($e['level']).' place', 'lottery' => 'Weekly Lottery winner'];
        $period = '';
        if ($run) {
            $ps = $run->period_start->toDateString();
            $pe = $run->period_end->toDateString();
            $period = ' ('.$ps.($pe !== $ps ? ' to '.$pe : '').')';
        }
        $desc = $names[$type].$period.$feeText;
        $log = $this->ewallet($user, $type, $desc, $gross, $fee, $net, $ctx['time']);

        if ($run) {
            $p = new VeyrixPoolPayout([
                'run_id' => $run->id,
                'type' => $type,
                'user_id' => $user->id,
                'stage' => $type === 'salary' ? $e['level'] : null,
                'rank' => $type === 'weekly_reward' ? $e['level'] : null,
                'amount' => $gross,
                'ewallet_log_id' => $log->id,
                'description' => mb_substr($desc, 0, 255),
            ]);
            $p->created_at = $ctx['time'];
            $p->save();
            $run->paid_amount = round((float) $run->paid_amount + $gross, 4);
            $run->company_amount = max(0, round((float) $run->pool_amount - (float) $run->paid_amount, 4));
            $run->eligible_count = (int) $run->eligible_count + 1;
            $run->save();
        }

        if ($type === 'one_stroke') {
            $os = VeyrixOneStroke::where('user_id', $user->id)->lockForUpdate()->first();
            if ($os) {
                $os->earned = round((float) $os->earned + $gross, 4);
                if ((float) $os->earned + 0.0001 >= (float) $os->cap) {
                    $os->status = VeyrixOneStroke::STATUS_COMPLETED;
                    $os->completed_at = $ctx['time'];
                }
                $os->save();
            }
        }
    }

    protected function onRebirthFunded(array $e, array $ctx): void
    {
        $tree = $this->roundRow($e['node'], null, true); // the round being filled (Reborn comes later)
        // latest round row of the paying ID: for a purchase its only row, for a rebirth the Reborn row
        // (the Reborn event is handled before the RebirthFunded of its own placement)
        $from = $this->roundRow($e['from_id']);
        if ($tree === null) {
            return;
        }
        $amount = (float) $e['amount'];
        $tree->rebirth_fund = round((float) $tree->rebirth_fund + $amount, 4);
        $tree->save();

        $level4Position = (int) ($from->position ?? 0) - 14; // places 26..30 = Level-4 places 12..16
        $c = new VeyrixCommission([
            'receiver_id' => $tree->user_id,
            'from_user_id' => $from->user_id ?? 0,
            'from_node_id' => $from->id ?? 0,
            'receiver_node_id' => $tree->id,
            'slot_number' => $tree->slot_number,
            'commission_type' => VeyrixCommission::TYPE_REBIRTH,
            'level' => 4,
            'percent' => (float) (config('veyrix.level_percents')[4] ?? 20),
            'amount' => $amount,
            'description' => 'Rebirth fund (Level 4 position '.$level4Position.' of 16) 20% — Slot '.$tree->slot_number,
        ]);
        $c->created_at = $ctx['time'];
        $c->save();
    }

    protected function onOneStrokeJoined(array $e, array $ctx): void
    {
        $user = $this->requireUser($e['member']);
        $total = 0.0;
        foreach ((array) config('veyrix.one_stroke.slots', [1, 2, 3, 4, 5, 6, 7]) as $s) {
            $total += (float) $this->slots->slotAmount((int) $s);
        }
        VeyrixOneStroke::firstOrCreate(['user_id' => $user->id], [
            'amount' => $total,
            'cap' => $total * (float) config('veyrix.one_stroke.cap_multiplier', 2),
            'earned' => 0,
            'status' => VeyrixOneStroke::STATUS_ACTIVE,
            'qualified_at' => $ctx['time'],
        ]);
    }

    protected function onPeriodClosed(array $e, array $ctx): void
    {
        $b = (float) $e['business'];
        if ($e['week']) {
            for ($s = 1; $s <= 4; $s++) {
                $this->createRun(VeyrixPoolRun::TYPE_SALARY, $e['period'], true, $s, $b, (float) config('veyrix.salary.pool_percent', 1));
            }
            $this->createRun(VeyrixPoolRun::TYPE_WEEKLY_REWARD, $e['period'], true, 0, $b, 2.0);
            $this->createRun(VeyrixPoolRun::TYPE_LOTTERY, $e['period'], true, 0, $b, (float) config('veyrix.lottery.pool_percent', 1));
        } else {
            $this->createRun(VeyrixPoolRun::TYPE_ONE_STROKE, $e['period'], false, 0, $b, (float) config('veyrix.one_stroke.pool_percent', 2.5));
        }
    }

    /** Company money sent by the contract (22.5% share, empty pools, 5% fees ...), minus its member income already shown. */
    protected function onCompanyReceived(array $e, array $ctx): void
    {
        // the company's own direct/level income of this tx is in the same transfer
        $own = 0.0;
        foreach (DB::table('veyrix_chain_events')->where('tx_hash', $ctx['tx'])->where('event', 'Payout')->pluck('data') as $json) {
            $p = json_decode((string) $json, true);
            if ($this->chain->isCompany($p['to'] ?? '') && in_array((int) ($p['kind'] ?? 0), [1, 2], true)) {
                $from = $this->roundRow((int) ($p['ref'] ?? 0));
                if (!$this->isCompanyOwnDirect($p, $from)) {
                    $own += (float) $p['gross']; // shown as the company's direct/level income
                }
            }
        }
        $amount = round((float) $e['amount'] - $own, 4);
        if ($amount <= 0) {
            return;
        }
        $fromUser = $this->chain->userByWallet($this->txFrom($ctx['tx']));
        $c = new VeyrixCommission([
            'receiver_id' => null,
            'from_user_id' => $fromUser->id ?? 0, // 0 = not a member (e.g. someone calling run())
            'from_node_id' => 0,
            'slot_number' => 0,
            'commission_type' => VeyrixCommission::TYPE_COMPANY,
            'percent' => 0,
            'amount' => $amount,
            'description' => 'Company share received on chain (company %, empty pools, 5% payout fees) — tx '.substr($ctx['tx'], 0, 12).'…',
        ]);
        $c->created_at = $ctx['time'];
        $c->save();
    }

    // ------------------------------------------------------------------ helpers

    /** 40% "direct" of an ID the company itself bought (no sponsor above the company). */
    protected function isCompanyOwnDirect(array $payout, ?VeyrixSlotNode $from): bool
    {
        if ((int) ($payout['kind'] ?? 0) !== 1 || !$this->chain->isCompany($payout['to'] ?? '') || $from === null) {
            return false;
        }
        $owner = User::find($from->user_id);

        return $owner !== null && $this->chain->isCompany($owner->username);
    }

    protected function createRun(string $type, int $period, bool $week, int $stage, float $business, float $percent): VeyrixPoolRun
    {
        $start = $week ? $this->chain->weekStart($period) : $this->chain->dayStart($period);
        $end = $week ? $start->copy()->addDays(6) : $start->copy();
        $pool = round($business * $percent / 100, 4);

        return VeyrixPoolRun::firstOrCreate(
            ['type' => $type, 'period_start' => $start->toDateString(), 'stage' => $stage],
            ['period_end' => $end->toDateString(), 'business' => $business, 'pool_percent' => $percent,
                'pool_amount' => $pool, 'eligible_count' => 0, 'paid_amount' => 0, 'company_amount' => $pool]
        );
    }

    protected function poolRun(string $type, int $period, int $stage): ?VeyrixPoolRun
    {
        $start = $type === 'one_stroke' ? $this->chain->dayStart($period) : $this->chain->weekStart($period);

        return VeyrixPoolRun::where('type', $type)->where('period_start', $start->toDateString())
            ->where('stage', $stage)->lockForUpdate()->first();
    }

    /** The receiver's node on the path above $from (its tree, or the tree above that, ...). */
    /** The receiver's current round row in this slot (a level is paid inside the tree of that round). */
    protected function receiverNode(int $userId, int $slot): ?int
    {
        return VeyrixSlotNode::where('user_id', $userId)->where('slot_number', $slot)->orderByDesc('cycle')->value('id');
    }

    protected function ewallet(User $user, string $type, string $desc, float $gross, float $fee, float $net, string $time): EarningWallet
    {
        $log = new EarningWallet;
        $log->member_id = $user->id;
        $log->txn_type = 1;
        $log->earning_type = (int) config('veyrix.earning_types.'.$type, 14);
        $log->description = mb_substr($desc, 0, 200);
        $log->gross_amount = round($gross, 4);
        $log->admin_charge = round($fee, 4);
        $log->system_charge = 0;
        $log->amount = round($net, 4);
        $log->coin_rate = 0;
        $log->coin_amount = 0;
        $log->created_at = $time;
        $log->save();

        User::where('id', $user->id)->update(['total_earning' => DB::raw('total_earning + '.round($net, 4))]);

        return $log;
    }

    protected function requireUser(string $wallet): User
    {
        $u = $this->chain->userByWallet($wallet);
        if ($u === null) {
            throw new RuntimeException('Chain sync: unknown member '.$wallet.' (Registered event missing?).');
        }

        return $u;
    }

    protected function blockTime(int $block): string
    {
        if (!isset($this->blockTimes[$block])) {
            $b = $this->chain->rpc()->getBlock($block);
            $ts = isset($b['timestamp']) ? (int) hexdec($b['timestamp']) : time();
            // app timezone, like every other created_at in the panel
            $this->blockTimes[$block] = \Carbon\Carbon::createFromTimestamp($ts)->toDateTimeString();
        }

        return $this->blockTimes[$block];
    }

    protected function tx(string $hash): array
    {
        return $this->txCache[$hash] ??= (array) $this->chain->rpc()->call('eth_getTransactionByHash', [$hash]);
    }

    protected function txInput(string $hash): string
    {
        return strtolower(substr((string) ($this->tx($hash)['input'] ?? ''), 0, 10));
    }

    protected function txFrom(string $hash): string
    {
        return strtolower((string) ($this->tx($hash)['from'] ?? ''));
    }

    protected function systemId(): string
    {
        do {
            $id = (string) random_int(100000, 999999);
        } while (User::where('system_id', $id)->exists());

        return $id;
    }

    protected function short(?string $w): string
    {
        $w = $this->chain->normalize($w);

        return strlen($w) > 12 ? substr($w, 0, 6).'…'.substr($w, -4) : $w;
    }

    protected function pct(float $p): string
    {
        return rtrim(rtrim(number_format($p, 2), '0'), '.').'%';
    }

    protected function ordinal(int $n): string
    {
        return $n.([1 => 'st', 2 => 'nd', 3 => 'rd'][$n] ?? 'th');
    }
}
