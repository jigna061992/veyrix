<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Veyrix pool closings. The old ROI / auto-upgrade jobs were removed on
     * 2026-12-16. Cron on the server: * * * * * php artisan schedule:run
     */
    protected function schedule(Schedule $schedule)
    {
        if (config('veyrix.payment_mode') === 'chain') {
            // the contract closes days/weeks itself; Laravel only reads its events
            $schedule->command('veyrix:chain-sync')->everyMinute()->withoutOverlapping();
        } else {
            $schedule->command('veyrix:close-day')->dailyAt('00:15')->withoutOverlapping();
            $schedule->command('veyrix:close-week')->weeklyOn(1, '00:10')->withoutOverlapping();
        }
    }

    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
