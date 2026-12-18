<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Veyrix: admin "Commission Settings" overrides on top of config/veyrix.php
        app(\App\Services\Veyrix\VeyrixSettingsService::class)->apply();

        // $this->app['request']->server->set('HTTPS', true);
        
        /* if (config('app.env') === 'production') {
            URL::forceScheme('https');
        } */ 
    }
}
