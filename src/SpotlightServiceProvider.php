<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight;

use Illuminate\Routing\Router;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;
use RefactorCircus\Spotlight\Console\ForgetCommand;
use RefactorCircus\Spotlight\Console\PruneCommand;
use RefactorCircus\Spotlight\Domains\Destination\Console\ReplayCommand;
use RefactorCircus\Spotlight\Domains\Destination\Policies\DestinationPolicy;
use RefactorCircus\Spotlight\Domains\DomainServiceProvider;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Policies\TrackedEventPolicy;
use RefactorCircus\Spotlight\Http\Middleware\CorrelateRequest;
use RefactorCircus\Spotlight\Mcp\SpotlightServer;
use RefactorCircus\Spotlight\Support\Correlation;
use RefactorCircus\Spotlight\Support\Reentrancy;

final class SpotlightServiceProvider extends PackageServiceProvider
{
    /**
     * The permissions Spotlight's bundled policies ask for, with what each
     * allows. No default role is granted any: stored properties may hold
     * personal data, so a host grants them on purpose.
     *
     * @var array<string, string>
     */
    private const array ABILITIES = [
        TrackedEventPolicy::VIEW => 'List and show tracked events, of any user.',
        DestinationPolicy::VIEW => 'List the destinations and how far each has been delivered.',
        TrackedEventPolicy::FORGET => 'Forget a user: delete their tracked events and ask each destination to forget them.',
    ];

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

        // One flag for the process: recording and delivery raise it.
        $this->app->singleton(Reentrancy::class);

        $this->app->register(DomainServiceProvider::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('spotlight.correlate', CorrelateRequest::class);

        $this->defineAbilities($this->app->make(Abilities::class));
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

    /**
     * Declare Spotlight's permissions in Keystone's registry, so a role
     * store can list and grant them; granted to no default role.
     */
    private function defineAbilities(Abilities $abilities): void
    {
        foreach (self::ABILITIES as $ability => $description) {
            if (! $abilities->has($ability)) {
                $abilities->define($ability, $description);
            }
        }
    }
}
