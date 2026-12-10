<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Batch;

use RefactorCircus\Impex\Domains\Batch\Contracts\BatchSource;
use RefactorCircus\Impex\Domains\Batch\Data\BatchChunk;
use RefactorCircus\Impex\Domains\Batch\Data\BatchChunkItem;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\Destination\Support\PageQuery;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * Cuts a delivery run's window into pages, one Impex batch item each.
 *
 * It scans the window in id order, `batch_size` rows a query, and keeps
 * the events the destination's filter (and a replay's) matches. Each page
 * of up to `batch_size` matching events becomes one item keyed
 * `{destination}:{fromId}-{toId}`, so a re-seeded chunk adds nothing twice.
 * The item's payload holds the run id, the destination and the page's id
 * bounds (plus a replay's filter), never event data: Impex's batch tables
 * keep no copy of the events. Events that match nothing are passed over.
 *
 * The constructor's first three parameters are the batch's arguments, in
 * the order the flow passes them; Impex fills them by position.
 */
final class TrackedEventPageSource implements BatchSource
{
    /**
     * @param  array{destination?: string, from?: int, to?: int, window?: array<string, mixed>|null}  $claim
     */
    public function __construct(
        private readonly string $destination,
        private readonly string $runId,
        private readonly array $claim,
        private readonly DestinationRegistry $destinations,
    ) {}

    /**
     * Up to `$size` pages after the cursor, the last id scanned.
     */
    public function chunk(?string $cursor, int $size): BatchChunk
    {
        $to = (int) ($this->claim['to'] ?? 0);
        $after = $cursor === null ? (int) ($this->claim['from'] ?? 0) : (int) $cursor;
        $window = $this->claim['window'] ?? null;
        $query = new PageQuery($this->destinations->filter($this->destination), $window);
        $pageSize = $this->destinations->batchSize($this->destination);
        $items = [];

        if ($query->matchesNothing()) {
            return BatchChunk::last();
        }

        for ($page = 0; $page < max(1, $size); $page++) {
            if ($after >= $to) {
                return BatchChunk::last($items);
            }

            $rows = $query->after($after, $to)->limit($pageSize)->get(['id', 'event']);

            if ($rows->isEmpty()) {
                return BatchChunk::last($items);
            }

            $matching = $rows->filter(fn (TrackedEventModel $row): bool => $query->matches($row->event))->values();

            if ($matching->isNotEmpty()) {
                $items[] = $this->item($matching->first()->id, $matching->last()->id, $window);
            }

            $after = $rows->last()->id;

            if ($rows->count() < $pageSize) {
                return BatchChunk::last($items);
            }
        }

        return BatchChunk::of($items, (string) $after);
    }

    /**
     * @param  array<string, mixed>|null  $window
     */
    private function item(int $fromId, int $toId, ?array $window): BatchChunkItem
    {
        $payload = [
            'run_id' => $this->runId,
            'destination' => $this->destination,
            'from_id' => $fromId,
            'to_id' => $toId,
        ];

        if ($window !== null) {
            $payload['window'] = $window;
        }

        return new BatchChunkItem("{$this->destination}:{$fromId}-{$toId}", $payload);
    }
}
