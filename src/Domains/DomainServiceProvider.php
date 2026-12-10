<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\Spotlight\Domains\Destination\DestinationServiceProvider;
use RefactorCircus\Spotlight\Domains\TrackedEvent\TrackedEventServiceProvider;

/**
 * Registers every domain module's service provider.
 */
final class DomainServiceProvider extends ServiceProvider
{
    /**
     * @var list<class-string<ServiceProvider>>
     */
    private array $providers = [
        TrackedEventServiceProvider::class,
        DestinationServiceProvider::class,
    ];

    public function register(): void
    {
        foreach ($this->providers as $provider) {
            $this->app->register($provider);
        }
    }
}
