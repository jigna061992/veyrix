<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Veyrix\Chain\VeyrixChain;
use App\Services\Veyrix\Chain\VeyrixChainSync;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Chain mode admin page. Read-only: the contract has no admin. The only
 * buttons are "Sync now" (Laravel reads events) and, from the admin's own
 * MetaMask, run() / payUnpaid() which anyone may call.
 */
class VeyrixChainAdminController extends Controller
{
    public function index(VeyrixChain $chain)
    {
        $stats = null;
        $error = null;
        $unpaid = [];
        if ($chain->enabled()) {
            try {
                $stats = $chain->stats();
                $failed = DB::table('veyrix_chain_events')->where('event', 'TransferFailed')->pluck('data')
                    ->map(fn ($d) => json_decode((string) $d, true)['to'] ?? null)->filter()->unique();
                foreach ($failed as $w) {
                    $amount = (float) $chain->unpaid($w);
                    if ($amount > 0) {
                        $unpaid[] = (object) ['wallet' => $w, 'amount' => $amount, 'user' => $chain->userByWallet($w)];
                    }
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $chainJs = $chain->jsConfig();
        $chainJs['syncUrl'] = url('/admin/veyrix-chain/sync');

        return view('admin.veyrix.chain', [
            'title' => 'Blockchain',
            'enabled' => $chain->enabled(),
            'mode' => (string) config('veyrix.payment_mode'),
            'cfg' => config('veyrix.chain'),
            'stats' => $stats,
            'error' => $error,
            'unpaid' => $unpaid,
            'lastBlock' => $chain->state('last_block'),
            'lastSyncAt' => $chain->state('last_sync_at'),
            'eventCounts' => DB::table('veyrix_chain_events')->selectRaw('event, COUNT(*) c')->groupBy('event')->pluck('c', 'event'),
            'recent' => DB::table('veyrix_chain_events')->orderBy('id', 'desc')->limit(25)->get(),
            'chainJs' => $chainJs,
        ]);
    }

    public function sync(VeyrixChain $chain, VeyrixChainSync $sync)
    {
        if (!$chain->enabled()) {
            return response()->json(['success' => false, 'error' => 'Chain mode is off.']);
        }
        try {
            $r = $sync->sync();

            return response()->json(['success' => true, 'events' => $r['events'], 'block' => $r['to']]);
        } catch (\Throwable $e) {
            Log::warning('Veyrix chain sync (admin): '.$e->getMessage());

            return response()->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }
}
