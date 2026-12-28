<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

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
        // Database berisi data asli perusahaan: migrate:fresh, migrate:refresh, migrate:reset, dan db:wipe diblokir
        \Illuminate\Support\Facades\DB::prohibitDestructiveCommands(! app()->runningUnitTests());
    }
}
