<?php

namespace App\Console\Commands;

use App\Services\Veyrix\VeyrixPoolService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Pays the daily One Stroke pool (2.5% of the day's turnover, up to 2x).
 *
 *   php artisan veyrix:close-day                     yesterday (scheduled daily 00:15)
 *   php artisan veyrix:close-day --date=2026-12-16   that day
 *   php artisan veyrix:close-day --today             demo/testing: today so far
 */
class VeyrixCloseDay extends Command
{
    protected $signature = 'veyrix:close-day {--date= : the day to pay} {--today : pay today so far (demo/testing)}';

    protected $description = 'Veyrix: pay the daily One Stroke pool';

    public function handle(VeyrixPoolService $pools): int
    {
        if (!config('veyrix.enabled', false)) {
            $this->warn('Veyrix module is disabled (VEYRIX_SLOTS_ENABLED=false).');

            return self::SUCCESS;
        }

        $today = (bool) $this->option('today');
        $day = $this->option('date') ? Carbon::parse($this->option('date')) : ($today ? now() : now()->subDay());

        try {
            $report = $pools->closeDay($day, $today);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('One Stroke '.json_encode($report));

        return self::SUCCESS;
    }
}
