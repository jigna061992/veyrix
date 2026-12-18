<?php

namespace App\Console\Commands;

use App\Services\Veyrix\Chain\VeyrixChainSync as Sync;
use Illuminate\Console\Command;

/**
 * Chain mode: read new VeyrixCore events into the Veyrix tables.
 *   php artisan veyrix:chain-sync          (scheduled every minute)
 */
class VeyrixChainSync extends Command
{
    protected $signature = 'veyrix:chain-sync';

    protected $description = 'Veyrix chain mode: read new VeyrixCore events into the Veyrix tables';

    public function handle(Sync $sync): int
    {
        if (config('veyrix.payment_mode') !== 'chain') {
            $this->warn('VEYRIX_PAYMENT_MODE is not "chain" — nothing to sync.');

            return self::SUCCESS;
        }

        try {
            $r = $sync->sync();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Blocks '.$r['from'].'..'.$r['to'].' (latest '.$r['latest'].'): '.$r['events'].' new events.');

        return self::SUCCESS;
    }
}
