<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight;

use Illuminate\Routing\Router;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;
use RefactorCircus\Spotlight\Console\ForgetCommand;
use RefactorCircus\Spotlight\Console\PruneCommand;
use RefactorCircus\Spotlight\Domains\Destination\Console\ReplayCommand;
use RefactorCircus\Spotlight\Domains\DomainServiceProvider;
use RefactorCircus\Spotlight\Http\Middleware\CorrelateRequest;
use RefactorCircus\Spotlight\Mcp\SpotlightServer;
use RefactorCircus\Spotlight\Support\Correlation;

final class SpotlightServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('spotlight', __NAMESPACE__)->label('Spotlight')->server(SpotlightServer::class);
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/spotlight.php', 'spotlight');

        $this->registerPackage();

        $this->app->singleton(Spotlight::class);

        // One correlation id per request or queued job.
        $this->app->scoped(Correlation::class);

        $this->app->register(DomainServiceProvider::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('spotlight.correlate', CorrelateRequest::class);

        $this->registerPolicies();
        $this->registerNotFoundResponses();
        $this->registerMcpServer();

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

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
            ForgetCommand::class,
            PruneCommand::class,
            ReplayCommand::class,
        ]);
    }
}
