<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Services\Veyrix\Chain\VeyrixChain;
use App\Services\Veyrix\Chain\VeyrixChainSync;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/** Chain mode: the page calls this right after a wallet transaction so the panel updates at once. */
class VeyrixChainController extends Controller
{
    public function sync(VeyrixChain $chain, VeyrixChainSync $sync)
    {
        if (!$chain->enabled()) {
            return response()->json(['success' => false, 'error' => 'Chain mode is off.']);
        }

        try {
            $r = $sync->sync();

            return response()->json(['success' => true, 'events' => $r['events'], 'block' => $r['to']]);
        } catch (\Throwable $e) {
            Log::warning('Veyrix chain sync: '.$e->getMessage());

            return response()->json(['success' => false, 'error' => 'Could not read the blockchain right now: '.$e->getMessage()]);
        }
    }

    /** Chain mode: the member's live Mock USDT balance (dashboard wallet card). Read-only. */
    public function walletBalance(VeyrixChain $chain)
    {
        if (!$chain->enabled()) {
            return response()->json(['success' => false, 'error' => 'Chain mode is off.']);
        }

        $wallet = explode('-', (string) Auth::user()->username)[0];
        if (!preg_match('/^0x[0-9a-fA-F]{40}$/', $wallet)) {
            return response()->json(['success' => false, 'error' => 'No wallet address on this account.']);
        }

        try {
            return response()->json([
                'success' => true,
                'balance' => (float) $chain->usdtBalance($wallet),
                'unpaid' => (float) $chain->unpaid($wallet),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Veyrix wallet balance: '.$e->getMessage());

            return response()->json(['success' => false, 'error' => 'Could not read the blockchain right now.']);
        }
    }
}
