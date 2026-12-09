<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination;

use Illuminate\Contracts\Container\Container;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Services\TransportManager;
use RefactorCircus\Keystone\Support\ServiceProvider;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\Destination\Transports\ElasticsearchTransport;
use RefactorCircus\Spotlight\Domains\Destination\Transports\LogTransport;
use RefactorCircus\Spotlight\Domains\Destination\Transports\SegmentTransport;

/**
 * The Destination domain: each configured destination as an Impex channel,
 * the scheduled delivery runs that drain tracked events to it, and the
 * cursor that records how far each one has got.
 */
final class DestinationServiceProvider extends ServiceProvider
{
    /**
     * Spotlight's transports, by the driver name a destination uses.
     *
     * @var array<string, class-string<Transport>>
     */
    private const array TRANSPORTS = [
        'segment' => SegmentTransport::class,
        'elasticsearch' => ElasticsearchTransport::class,
        'log' => LogTransport::class,
    ];

    public function register(): void
    {
        // Config-level state: the drivers extend() registers last for the
        // process, even when the domain boots again.
        $this->app->singletonIf(DestinationRegistry::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(TransportManager::class, function (TransportManager $transports): void {
            foreach (self::TRANSPORTS as $driver => $transport) {
                $transports->extend($driver, fn (Container $app): Transport => $app->make($transport));
            }
        });

        // Reads config only: a destination with an unknown driver becomes a
        // channel all the same and fails only when it is resolved.
        $this->app->make(DestinationRegistry::class)->registerChannels();
    }
}
