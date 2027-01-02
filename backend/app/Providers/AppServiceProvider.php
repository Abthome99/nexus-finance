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
        // Enregistrement explicite des commandes de modules (hors app/Console/Commands).
        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Modules\Automation\Console\RunAutomations::class,
            ]);
        }
    }
}
