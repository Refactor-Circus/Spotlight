<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\Destination\Support\PageQuery;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;
use RefactorCircus\Spotlight\Support\Reentrancy;

/**
 * Hands one page of a delivery run to Impex: the batch item's action.
 *
 * An Impex action, not a Keystone one (Impex resolves it and calls its
 * public execute() with the item's payload). It loads the page's events by
 * their id bounds and the filters that cut the page, formats them with the
 * destination's formatter and sends the message through the destination's
 * Impex channel, `spotlight.{name}`, with the run id in its links, so the
 * page is in Impex's ledger against the run.
 *
 * Impex has then accepted the page, not delivered it: the channel's flow,
 * PageFlow, sends it from a run of its own. The page's key makes a retried
 * item find the page it already handed over. Capture is off while it works:
 * a formatter that tracks cannot loop.
 */
final class SendTrackedEventPageAction
{
    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly Impex $impex,
        private readonly Reentrancy $reentrancy,
    ) {}

    /**
     * @param  array<string, mixed>  $page  the batch item's payload
     * @return array{sent: int, message_id: string|null} the events in the page, and its ledger message
     *
     * @throws UnknownDestinationException when the destination has no formatter
     */
    public function execute(array $page): array
    {
        $destination = is_string($page['destination'] ?? null) ? $page['destination'] : '';
        $runId = is_string($page['run_id'] ?? null) ? $page['run_id'] : null;
        $fromId = is_numeric($page['from_id'] ?? null) ? (int) $page['from_id'] : 0;
        $toId = is_numeric($page['to_id'] ?? null) ? (int) $page['to_id'] : 0;

        /** @var array<string, mixed>|null $window a replay's filter, as the flow passed it */
        $window = is_array($page['window'] ?? null) ? $page['window'] : null;

        return $this->reentrancy->during(fn (): array => $this->send($destination, $runId, $fromId, $toId, $window));
    }

    /**
     * @param  array<string, mixed>|null  $window
     * @return array{sent: int, message_id: string|null}
     */
    private function send(string $destination, ?string $runId, int $fromId, int $toId, ?array $window): array
    {
        $formatter = $this->destinations->resolve($destination);
        $query = new PageQuery($this->destinations->filter($destination), $window);

        $events = $query->after($fromId - 1, $toId)
            ->limit(max(1, $toId - $fromId + 1))
            ->get()
            ->filter(fn (TrackedEventModel $event): bool => $query->matches($event->event))
            ->values();

        // Pruned or forgotten since the page was cut: nothing left to send.
        if ($events->isEmpty()) {
            return ['sent' => 0, 'message_id' => null];
        }

        $message = $formatter->format($events);

        $receipt = $this->impex->send($this->destinations->channel($destination), new OutboundMessage(
            body: $message->body,
            stream: $message->stream,
            headers: $message->headers,
            endpoint: $message->endpoint,
            method: $message->method,
            id: $message->id,
            idempotencyKey: $runId === null ? $message->idempotencyKey : "{$runId}:{$fromId}-{$toId}",
            links: [...$message->links, 'run_id' => $runId],
        ));

        return ['sent' => $events->count(), 'message_id' => $receipt->messageId];
    }
}
