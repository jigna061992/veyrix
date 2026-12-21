<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Models\VeyrixCommission;
use App\Models\VeyrixMockUsdtLedger;
use App\Models\VeyrixSlotNode;
use App\Models\VeyrixSlotPurchase;
use App\Services\Blockchain\PersonalVaultService;
use App\Services\Veyrix\MockUsdtService;
use App\Services\Veyrix\VeyrixSlotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Veyrix Slot Module pages (Veyrix_Project_Report.pdf §2–§5, §12).
 * Business rules live in App\Services\Veyrix\VeyrixSlotService.
 */
class VeyrixSlotController extends Controller
{
    public function __construct(protected VeyrixSlotService $slots)
    {
    }

    /** Slot activation page (also served at /buy-robo when the module is enabled). */
    public function activate()
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $progress = $this->slots->slotProgress($member);

        $purchases = VeyrixSlotPurchase::where('user_id', $member->id)->orderBy('id', 'desc')->get();
        $mock = app(MockUsdtService::class);
        $sponsor = $member->referral_id ? $member->referral : null;
        // Where the next slot's ID would land (whose tree, which place) and who gets the levels
        $placement = null;
        if ((int) $progress['next_slot'] > 0) {
            $p = $this->slots->previewPlacement($member, (int) $progress['next_slot']);
            $label = fn ($u) => $u->system_id ? 'ID '.$u->system_id : obscureAddress($u->username);
            $placement = [
                'receivers' => (object) array_map($label, $p['receivers']),
                'slot' => (int) $progress['next_slot'],
                'owner' => $p['owner'] ? ($p['owner']->system_id ? 'ID '.$p['owner']->system_id : obscureAddress($p['owner']->username)) : null,
                // the level (if any) at which the member's own sponsor gets level income too
                'sponsorLevel' => $sponsor ? (array_search((int) $sponsor->id, array_map(fn ($u) => (int) $u->id, $p['receivers']), true) ?: null) : null,
                'level' => $p['level'],
                // false = spillover (sponsor lacks this slot): placed in an upline's tree
                'direct' => (bool) $p['direct'],
                // the 40% goes to the member's own sponsor, also on spillover (false = no sponsor)
                'sponsorPaid' => (bool) $p['sponsor_paid'],
                'position' => $p['position'],
            ];
        }

        // Chain mode: the balance is the member's Mock USDT on chain (read-only call)
        $chain = app(\App\Services\Veyrix\Chain\VeyrixChain::class);
        $chainMode = $chain->enabled();
        $chainBalance = 0.0;
        if ($chainMode) {
            try {
                $chainBalance = (float) $chain->usdtBalance($chain->normalize($member->username));
            } catch (\Throwable $e) {
                Log::warning('Veyrix chain balance: '.$e->getMessage());
            }
        }

        return view('users.veyrix.slots', [
            'chainMode' => $chainMode,
            'page_titel' => 'Activate Slot',
            'progress' => $progress,
            'purchases' => $purchases,
            'investedTotal' => (float) $purchases->sum('amount'),
            'activeSlots' => $purchases->pluck('slot_number')->unique()->count(),
            'income' => $this->slots->incomeTotals((int) $member->id),
            'sponsorLabel' => $sponsor ? obscureAddress($sponsor->username) : 'Company',
            'demoMode' => $mock->isDemoMode(),
            'mockBalance' => $chainMode ? $chainBalance : $mock->balance((int) $member->id),
            'mockLedger' => $chainMode ? collect() : VeyrixMockUsdtLedger::where('user_id', $member->id)->orderBy('id', 'desc')->limit(10)->get(),
            'faucetMax' => $chainMode ? (float) config('veyrix.chain.faucet_max', 10000) : (float) config('veyrix.mock_usdt.faucet_max_per_request', 10000),
            'faucetDefault' => (float) config('veyrix.mock_usdt.faucet_default_amount', 1000),
            'receiveWallet' => $this->slots->receiveWallet(),
            'usdtAddress' => (string) config('blockchain.usdt_address'),
            'usdtDecimals' => (int) config('blockchain.usdt_decimals', 18),
            'chainId' => (int) config('blockchain.chain_id', 97),
            'explorerTxUrl' => $chainMode ? (string) config('veyrix.chain.explorer_tx_url', '') : (string) config('blockchain.explorer_tx_url', 'https://bscscan.com/tx/'),
            'memberWallet' => $this->slots->normalizeWallet($member->username),
            'directPercent' => (float) config('veyrix.direct_percent', 40),
            'levelPercents' => (array) config('veyrix.level_percents', []),
            'placement' => $placement,
        ]);
    }

    /** Chain mode: sync, then confirm the slot purchase of this tx belongs to the member. */
    protected function chainPurchaseResult($member, string $hash, int $slotNumber)
    {
        if (!preg_match('/^0x[0-9a-f]{64}$/', $hash)) {
            return response()->json(['success' => false, 'error' => 'Invalid transaction hash.']);
        }
        try {
            app(\App\Services\Veyrix\Chain\VeyrixChainSync::class)->sync();
        } catch (\Throwable $e) {
            Log::warning('Veyrix chain sync after purchase: '.$e->getMessage());
        }

        $purchase = VeyrixSlotPurchase::where('user_id', $member->id)
            ->where(fn ($q) => $q->where('tx_hash', $hash)->orWhere('tx_hash', 'like', $hash.'#%'))
            ->orderBy('slot_number', 'desc')->first();
        if ($purchase === null) {
            return response()->json(['success' => false, 'pending' => true,
                'error' => 'Paid on chain; the panel has not read it yet. Reload in a minute (tx '.$hash.').']);
        }


        return response()->json([
            'success' => true,
            'activated' => true,
            'message' => $this->activatedMessage((int) $purchase->slot_number, 0).' (paid on chain)',
            'error' => '',
        ]);
    }

    /** Verify the buyer's USDT transfer on-chain, then activate the slot. */
    public function submit(Request $request)
    {
        try {
            if (!$this->slots->enabled()) {
                return response()->json(['success' => false, 'error' => 'Slot module is not enabled.']);
            }

            $member = Auth::user();
            if ($member === null) {
                return response()->json(['success' => false, 'error' => 'Session is expired.']);
            }

            // Chain mode: the member already paid VeyrixCore from MetaMask; read it in.
            $chain = app(\App\Services\Veyrix\Chain\VeyrixChain::class);
            if ($chain->enabled()) {
                return $this->chainPurchaseResult($member, strtolower(trim((string) $request->input('hash'))), (int) $request->input('slot'));
            }

            // Demo mode: pay from the Mock USDT wallet — no blockchain.
            if (app(MockUsdtService::class)->isDemoMode()) {
                $slotNumber = (int) $request->input('slot');
                $result = $this->slots->purchaseWithMockUsdt($member, $slotNumber);

                return response()->json([
                    'success' => true,
                    'activated' => true,
                    'message' => $this->activatedMessage($slotNumber, $result['rebirths']).' (Demo — paid with Mock USDT)',
                    'balance' => app(MockUsdtService::class)->balance((int) $member->id),
                    'error' => '',
                ]);
            }

            $hash = strtolower(trim((string) $request->input('hash')));
            $slotNumber = (int) $request->input('slot');
            if (!preg_match('/^0x[0-9a-f]{64}$/', $hash) || $slotNumber <= 0) {
                return response()->json(['success' => false, 'error' => 'Invalid request data.', 'reason_code' => 'invalid']);
            }

            $existing = VeyrixSlotPurchase::where('tx_hash', $hash)->first();
            if ($existing !== null) {
                $mine = (int) $existing->user_id === (int) $member->id;

                return response()->json([
                    'success' => $mine,
                    'activated' => $mine,
                    'message' => 'Slot '.$existing->slot_number.' is already activated with this transaction.',
                    'error' => $mine ? '' : 'This transaction hash was already used.',
                    'reason_code' => $mine ? null : 'used',
                ]);
            }

            $amount = $this->slots->slotAmount($slotNumber);
            $progress = $this->slots->slotProgress($member);
            if ($amount === null || (int) $progress['next_slot'] !== $slotNumber) {
                return response()->json([
                    'success' => false,
                    'error' => 'Please activate slots in sequence. Only the next slot can be purchased.',
                    'reason_code' => 'sequence',
                ]);
            }

            $memberWallet = $this->slots->normalizeWallet($member->username);
            $receiveWallet = $this->slots->receiveWallet();
            if ($memberWallet === '' || $receiveWallet === '') {
                return response()->json(['success' => false, 'error' => 'Wallet configuration missing. Contact support.', 'reason_code' => 'config']);
            }

            $meta = app(PersonalVaultService::class)->verifyDirectTransfer($hash, $memberWallet, $receiveWallet, (float) $amount);
            if (empty($meta['verified'])) {
                return response()->json([
                    'success' => false,
                    'error' => $this->verificationMessage($meta, $hash),
                    'reason_code' => $meta['reason_code'] ?? 'pending',
                ]);
            }

            $result = $this->slots->processPaidPurchase($member, $slotNumber, $hash, $memberWallet, $receiveWallet);

            return response()->json(['success' => true, 'activated' => true, 'message' => $this->activatedMessage($slotNumber, $result['rebirths']), 'error' => '']);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage(), 'reason_code' => 'rule']);
        } catch (\Throwable $e) {
            Log::error('VeyrixSlotController@submit: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'error' => 'An error occurred while activating. If your payment was sent, do not pay again — contact support with tx '.$request->input('hash')]);
        }
    }

    /** One slot's tree for the logged-in member (any of their IDs / cycles). */
    public function tree(Request $request)
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $progress = $this->slots->slotProgress($member);

        $slotNumber = (int) $request->query('slot', max(1, (int) $progress['current_slot']));
        $nodes = VeyrixSlotNode::where('user_id', $member->id)
            ->where('slot_number', $slotNumber)
            ->orderBy('cycle')
            ->get();

        $nodeId = (int) $request->query('id', 0);
        $root = $nodeId > 0 ? $nodes->firstWhere('id', $nodeId) : null;
        if ($root === null) {
            $root = $nodes->firstWhere('status', VeyrixSlotNode::STATUS_ACTIVE) ?? $nodes->last();
        }

        // Level network: every ID (in your own tree, directs + spillover)
        // trees) whose purchase paid you Level 1-4 income in this slot. Taken from the
        // commissions actually paid, so it follows the contract's level rule exactly.
        $network = VeyrixCommission::with([
            'fromUser:id,system_id,username,referral_id',
            'fromUser.referral:id,system_id,username',
            'ewalletLog:id,amount,admin_charge',
        ])
            ->where('receiver_id', $member->id)
            ->whereIn('commission_type', [VeyrixCommission::TYPE_LEVEL, VeyrixCommission::TYPE_REBIRTH])
            ->where('slot_number', $slotNumber)
            ->whereBetween('level', [1, 4])
            ->orderBy('level')->orderBy('id')
            ->get()
            ->groupBy('level');

        return view('users.veyrix.slot-tree', [
            'page_titel' => 'Slot Tree',
            'network' => $network,
            'progress' => $progress,
            'slotNumber' => $slotNumber,
            'slotAmount' => $this->slots->slotAmount($slotNumber),
            'nodes' => $nodes,
            'root' => $root,
            'levels' => $root ? $this->slots->treeLevels($root) : [],
            'capacity' => $this->slots->treeCapacity(),
            'lastLevelCapacity' => $this->slots->lastLevelCapacity(),
            'rebirthFrom' => (int) config('veyrix.rebirth.from_position', 12),
            'levelPercents' => (array) config('veyrix.level_percents', []),
            'member' => $member,
        ]);
    }

    /** Direct + level commission history and rebirth fund. */
    public function income(Request $request)
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $type = (string) $request->query('type', '');
        $allowed = [VeyrixCommission::TYPE_DIRECT, VeyrixCommission::TYPE_LEVEL, VeyrixCommission::TYPE_REBIRTH];
        if (!in_array($type, $allowed, true)) {
            $type = '';
        }

        $rows = VeyrixCommission::where('receiver_id', $member->id)
            ->when($type !== '', fn ($q) => $q->where('commission_type', $type))
            ->with([
                'fromUser' => fn ($q) => $q->select('id', 'username', 'system_id'),
                'ewalletLog' => fn ($q) => $q->select('id', 'gross_amount', 'admin_charge', 'amount'),
            ])
            ->orderBy('id', 'desc')
            ->paginate(50)
            ->withQueryString();

        $titles = [
            '' => ['Slot Income', 'Direct Commission (40%) and Level Commission (2.5% / 5% / 10% / 20%) from slot purchases and rebirths.'],
            VeyrixCommission::TYPE_DIRECT => ['Direct Commission', '40% of every slot (and rebirth) bought by the members you referred.'],
            VeyrixCommission::TYPE_LEVEL => ['Level Commission', 'From IDs placed under you in your slot trees: Level 1 2.5%, Level 2 5%, Level 3 10%, Level 4 20%.'],
            VeyrixCommission::TYPE_REBIRTH => ['Rebirth Fund', 'Level 4 last 5 IDs × 20% — kept to create your rebirth ID.'],
        ];

        return view('users.veyrix.slot-income', [
            'page_titel' => $titles[$type][0],
            'pageTitle' => $titles[$type][0],
            'pageSub' => $titles[$type][1],
            'type' => $type,
            'rows' => $rows,
            'totals' => $this->slots->incomeTotals((int) $member->id),
        ]);
    }

    /** Demo mode: add Mock USDT to the member's demo wallet. */
    public function faucet(Request $request)
    {
        try {
            $mock = app(MockUsdtService::class);
            if (!$this->slots->enabled() || !$mock->isDemoMode()) {
                return response()->json(['success' => false, 'error' => 'Demo faucet is only available in demo mode.']);
            }

            $member = Auth::user();
            if ($member === null) {
                return response()->json(['success' => false, 'error' => 'Session is expired.']);
            }

            $amount = (float) $request->input('amount', config('veyrix.mock_usdt.faucet_default_amount', 1000));
            $mock->faucet($member, $amount);

            return response()->json([
                'success' => true,
                'message' => number_format($amount, 2).' Mock USDT added to your demo wallet.',
                'balance' => $mock->balance((int) $member->id),
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('VeyrixSlotController@faucet: '.$e->getMessage());

            return response()->json(['success' => false, 'error' => 'Could not add demo USDT.']);
        }
    }

    protected function activatedMessage(int $slotNumber, int $rebirths): string
    {
        $message = 'Slot '.$slotNumber.' ($'.number_format((float) $this->slots->slotAmount($slotNumber), 2).') activated successfully!';
        if ($rebirths > 0) {
            $message .= ' This purchase also completed '.$rebirths.' tree(s) and created rebirth ID(s).';
        }

        return $message;
    }

    protected function verificationMessage(array $meta, string $hash): string
    {
        switch ($meta['reason_code'] ?? null) {
            case 'not_found':
                return 'Transaction not found on the blockchain yet. If your wallet shows it as pending, wait for it to confirm. Tx: '.$hash;
            case 'reverted':
                return 'This transaction failed on the blockchain and no USDT was transferred. Please try again. Tx: '.$hash;
            case 'amount_mismatch':
                return 'The USDT amount sent does not match the slot price. Contact support with tx '.$hash.'.';
            default:
                return 'Still confirming your payment on the blockchain. Do NOT send it again — wait a moment and reload, or contact support with tx '.$hash.'.';
        }
    }
}
