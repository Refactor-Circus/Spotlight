<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\Spotlight\Console\Commands\SpotlightCommand;

class SpotlightServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/spotlight.php', 'spotlight');

        $this->app->singleton(Spotlight::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/spotlight.php');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/spotlight.php' => config_path('spotlight.php'),
        ], ['spotlight', 'spotlight-config']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['spotlight', 'spotlight-migrations']);

        $this->commands([
            SpotlightCommand::class,
        ]);
    }
}
