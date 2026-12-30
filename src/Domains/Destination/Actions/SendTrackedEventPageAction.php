<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use RefactorCircus\Impex\Impex;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\Destination\Services\PageBuilder;
use RefactorCircus\Spotlight\Domains\Destination\Support\PageQuery;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * Hands one page of a delivery run to Impex: the batch item's action.
 *
 * An Impex action, not a Keystone one (Impex resolves it and calls its
 * public execute() with the item's payload). It finds the page's events by
 * their id bounds and the filters that cut the page, and sends their ids
 * through the destination's Impex channel, `spotlight.{name}`, with the run
 * id in its links, so the page is in Impex's ledger against the run.
 *
 * Impex has then accepted the page, not delivered it: the channel's flow,
 * PageFlow, sends it from a run of its own, and PageBuilder formats the
 * events only then, so what waits in Impex holds no event data. The page's
 * key makes a retried item find the page it already handed over.
 */
final class SendTrackedEventPageAction
{
    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly Impex $impex,
    ) {}

    /**
     * @param  array<string, mixed>  $page  the batch item's payload
     * @return array{sent: int, message_id: string|null} the events in the page, and its ledger message
     */
    public function execute(array $page): array
    {
        $destination = is_string($page['destination'] ?? null) ? $page['destination'] : '';
        $runId = is_string($page['run_id'] ?? null) ? $page['run_id'] : null;
        $fromId = is_numeric($page['from_id'] ?? null) ? (int) $page['from_id'] : 0;
        $toId = is_numeric($page['to_id'] ?? null) ? (int) $page['to_id'] : 0;

        /** @var array<string, mixed>|null $window a replay's filter, as the flow passed it */
        $window = is_array($page['window'] ?? null) ? $page['window'] : null;

        $query = new PageQuery($this->destinations->filter($destination), $window);

        $ids = array_values($query->after($fromId - 1, $toId)
            ->limit(max(1, $toId - $fromId + 1))
            ->get(['id', 'event'])
            ->filter(fn (TrackedEventModel $event): bool => $query->matches($event->event))
            ->map(fn (TrackedEventModel $event): int => $event->id)
            ->all());

        // Pruned or forgotten since the page was cut: nothing left to send.
        if ($ids === []) {
            return ['sent' => 0, 'message_id' => null];
        }

        $receipt = $this->impex->send(
            $this->destinations->channel($destination),
            PageBuilder::reference($ids, $runId, $runId === null ? null : "{$runId}:{$fromId}-{$toId}"),
        );

        return ['sent' => count($ids), 'message_id' => $receipt->messageId];
    }
}
