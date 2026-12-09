<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Delivery;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;
use RuntimeException;

/**
 * A host's formatter that tracks while it formats: it dispatches a
 * `Trackable` event and calls `Spotlight::track()` for the page's user, and
 * with the `throws` option set, then throws. Delivery must capture neither,
 * and must leave capture on afterwards.
 */
final class LoopingFormatter implements Destination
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
        $user = $events->first()?->user;

        if ($user instanceof Authenticatable) {
            event(new ProductViewedEvent($user, ['looped' => true]));
            Spotlight::track('Looped', [], $user);
        }

        if (($this->options['throws'] ?? false) === true) {
            throw new RuntimeException('The formatter failed after tracking.');
        }

        return OutboundMessage::json([
            'events' => $events->map(fn (TrackedEventModel $event): string => $event->uuid)->values()->all(),
        ]);
    }

    public function limits(): array
    {
        return ['event_bytes' => null, 'request_bytes' => null];
    }
}
