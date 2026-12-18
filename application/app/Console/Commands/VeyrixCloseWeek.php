<?php

namespace App\Console\Commands;

use App\Services\Veyrix\VeyrixPoolService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Pays Weekly Salary, Weekly Reward and Weekly Lottery for one week.
 *
 *   php artisan veyrix:close-week                    last finished week (scheduled Monday 00:10)
 *   php artisan veyrix:close-week --week=2026-12-14  the week containing that date
 *   php artisan veyrix:close-week --current          demo/testing: the running week now
 *
 * Every pool runs once per week; running it again skips what was already paid.
 */
class VeyrixCloseWeek extends Command
{
    protected $signature = 'veyrix:close-week {--week= : any date inside the week} {--current : close the running week (demo/testing)}';

    protected $description = 'Veyrix: pay Weekly Salary, Weekly Reward and Weekly Lottery for a week';

    public function handle(VeyrixPoolService $pools): int
    {
        if (!config('veyrix.enabled', false)) {
            $this->warn('Veyrix module is disabled (VEYRIX_SLOTS_ENABLED=false).');

            return self::SUCCESS;
        }

        $current = (bool) $this->option('current');
        $day = $this->option('week') ? Carbon::parse($this->option('week')) : ($current ? now() : now()->subWeek());

        try {
            $report = $pools->closeWeek($day, $current);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Week '.$report['week'].' — business $'.number_format($report['business'], 2));
        $this->line('Salary:        '.json_encode($report['salary']));
        $this->line('Weekly Reward: '.json_encode($report['weekly_reward']));
        $this->line('Lottery:       '.json_encode($report['lottery']));

        return self::SUCCESS;
    }
}
