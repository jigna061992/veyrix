<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Chain mode, LOCAL testing: after the Hardhat node restarts (its chain is
 * gone) or a new contract is deployed, the Veyrix tables still hold the old
 * chain's data. This empties them so the next sync starts from the new
 * deployment. Members (users) are kept; they show "Join on chain" again.
 *
 *   php artisan veyrix:chain-reset
 */
class VeyrixChainReset extends Command
{
    protected $signature = 'veyrix:chain-reset {--force : do not ask}';

    protected $description = 'Veyrix chain mode: clear synced chain data (slots, incomes, pools) for a new deployment';

    public function handle(): int
    {
        if (config('veyrix.payment_mode') !== 'chain') {
            $this->error('Only in chain mode (VEYRIX_PAYMENT_MODE=chain).');

            return self::FAILURE;
        }
        if (!$this->option('force') && !$this->confirm('Clear all Veyrix slot / income / pool data (members are kept)? Take a DB backup first.')) {
            return self::SUCCESS;
        }

        foreach (['veyrix_slot_nodes', 'veyrix_slot_purchases', 'veyrix_commissions', 'veyrix_pool_runs', 'veyrix_pool_payouts',
            'veyrix_one_stroke', 'veyrix_chain_events', 'veyrix_chain_state'] as $t) {
            DB::table($t)->truncate();
        }
        DB::table('ewallet_logs')->whereIn('earning_type', array_values((array) config('veyrix.earning_types')))->delete();
        DB::table('users')->update([
            'chain_registered' => 0, 'kit_id' => 0, 'activation_status' => 'registered', 'activation_date' => null,
            'self_investment' => 0, 'direct_business' => 0, 'team_investment' => 0, 'total_earning' => 0,
            'current_slot' => 0, 'next_slot' => 1,
        ]);

        $this->info('Done. Members must "Join on chain" again (sponsor first). Then run php artisan veyrix:chain-sync.');

        return self::SUCCESS;
    }
}
