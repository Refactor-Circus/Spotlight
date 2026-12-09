<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Destinations;

use Illuminate\Support\Collection;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * A host's own formatter, registered with Spotlight::extend('webhook', ...)
 * and paired with a transport of the same name registered with Impex.
 */
final class WebhookFormatter implements Destination
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public readonly string $destination = '',
        public readonly array $options = [],
    ) {}

    /**
     * @param  Collection<int, TrackedEventModel>  $events
     */
    public function format(Collection $events): OutboundMessage
    {
        return OutboundMessage::json([
            'destination' => $this->destination,
            'events' => $events->map(fn (TrackedEventModel $event): string => $event->event)->values()->all(),
        ]);
    }

    public function limits(): array
    {
        return ['event_bytes' => null, 'request_bytes' => null];
    }
}
