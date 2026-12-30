<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Services;

use Illuminate\Support\Str;
use RefactorCircus\Impex\Domains\Channel\Contracts\MessageBuilder;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Support\Reentrancy;

/**
 * Builds a page of events at the moment it is sent, from the stored events.
 *
 * Impex's ledger holds a page as the ids of its events and nothing else. An
 * event deleted since, because its user was forgotten or it was pruned, is
 * then in no later attempt, whether a retry, a page still queued or a replay
 * from Impex's message page, and the rest of the page goes in id order.
 */
final class PageBuilder implements MessageBuilder
{
    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly Reentrancy $reentrancy,
    ) {}

    /**
     * The message that stands for a page: its events' ids.
     *
     * @param  list<int>  $eventIds
     */
    public static function reference(array $eventIds, ?string $runId = null, ?string $idempotencyKey = null): OutboundMessage
    {
        return new OutboundMessage(
            body: (string) json_encode(['events' => $eventIds]),
            idempotencyKey: $idempotencyKey,
            links: ['run_id' => $runId],
            builder: self::class,
        );
    }

    /**
     * Null when none of the page's events is left.
     */
    public function build(ChannelConfig $channel, OutboundMessage $reference): ?OutboundMessage
    {
        // Off here too, for a channel whose own flow sends the page.
        return $this->reentrancy->during(function () use ($channel, $reference): ?OutboundMessage {
            $formatter = $this->destinations->resolve(Str::after($channel->name, DestinationRegistry::CHANNEL_PREFIX));
            $page = json_decode($reference->body ?? '', true);
            $ids = is_array($page) && is_array($page['events'] ?? null) ? array_values(array_filter($page['events'], is_int(...))) : [];
            // Not from a replica, which may still have an event deleted here.
            $events = TrackedEventModel::query()->useWritePdo()->whereKey($ids)->orderBy('id')->limit(count($ids))->get()->toBase();

            return $events->isEmpty() ? null : $formatter->format($events);
        });
    }
}
