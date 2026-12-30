<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Flows;

use Illuminate\Contracts\Config\Repository as Config;
use RefactorCircus\Impex\Domains\Flow\Support\Flow;
use RefactorCircus\Spotlight\Domains\Destination\Actions\AdvanceCursorAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\CheckPagesAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ClaimWindowAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\SendTrackedEventPageAction;
use RefactorCircus\Spotlight\Domains\Destination\Batch\TrackedEventPageSource;

/**
 * `spotlight-deliver`: one delivery run for one destination.
 *
 * 1. ClaimWindowAction records the window `(from, to]`, so a replayed drive
 *    never computes another.
 * 2. A batch of TrackedEventPageSource pages, each handed to the
 *    destination's channel by SendTrackedEventPageAction. The channel sends
 *    each from a run of its own (PageFlow), up to `delivery.tries` times.
 * 3. It waits, holding no worker, until every page has arrived. The last
 *    page to arrive wakes it; it also looks for itself now and then, which
 *    is how it learns of a page that failed.
 * 4. On a live run, AdvanceCursorAction moves the destination's cursor to
 *    `to`. It is reached only when every page has arrived: a failed run
 *    leaves the cursor, and the next run sends the same window again, which
 *    is safe because destinations dedupe on the event's uuid.
 *
 * `$window` is null for a live run, started by the schedule. For a replay
 * it is the replay's filter (`since`, `until`, `event`, `user`): the run
 * reads every stored event that matches and never moves the cursor.
 */
final class DeliverFlow extends Flow
{
    public const string SLUG = 'spotlight-deliver';

    /**
     * The signal that every page of the run has arrived.
     */
    public const string PAGES_ARRIVED = 'spotlight.pages-arrived';

    /**
     * How long to wait to be woken before looking again, in seconds, the
     * last repeating.
     */
    private const array LOOK_AGAIN = [60, 120, 240, 480, 900];

    /**
     * How many pages the source cuts each time Impex asks it for work.
     */
    private const int PAGES_PER_CHUNK = 10;

    public function __construct(
        private readonly Config $config,
    ) {}

    /**
     * @param  array<string, mixed>|null  $window
     * @return array{destination: string, from: int, to: int, pages: int, replay: bool}
     */
    public function handle(string $destination, ?array $window = null): array
    {
        $claim = $this->claim($destination, $window);
        $pages = 0;

        if ($claim['to'] > $claim['from']) {
            $summary = $this->batch(TrackedEventPageSource::class, $destination, (string) $this->context()->run->getKey(), $claim)
                ->using(SendTrackedEventPageAction::class)
                ->chunk(self::PAGES_PER_CHUNK)
                ->tries($this->tries())
                ->allowFailures(0)
                ->run();

            $this->awaitPages($destination);

            $pages = is_numeric($summary['total'] ?? null) ? (int) $summary['total'] : 0;

            if ($window === null) {
                $this->action(AdvanceCursorAction::class, $destination, $claim['to'])->run();
            }
        }

        return [
            'destination' => $destination,
            'from' => $claim['from'],
            'to' => $claim['to'],
            'pages' => $pages,
            'replay' => $window !== null,
        ];
    }

    /**
     * Wait until every page handed over has arrived; a page that failed
     * fails the run.
     */
    private function awaitPages(string $destination): void
    {
        $runId = (string) $this->context()->run->getKey();
        $looks = 0;

        while ($this->action(CheckPagesAction::class, $destination, $runId)->run() !== true) {
            $this->signal(self::PAGES_ARRIVED)
                ->timeoutAfter(self::LOOK_AGAIN[min($looks++, count(self::LOOK_AGAIN) - 1)])
                ->wait();
        }
    }

    /**
     * The window the run's first step recorded.
     *
     * @param  array<string, mixed>|null  $window
     * @return array{destination: string, from: int, to: int, window: array<string, mixed>|null}
     */
    private function claim(string $destination, ?array $window): array
    {
        $claim = $this->action(ClaimWindowAction::class, $destination, $window)->run();
        $claim = is_array($claim) ? $claim : [];
        $from = is_numeric($claim['from'] ?? null) ? (int) $claim['from'] : 0;
        $to = is_numeric($claim['to'] ?? null) ? (int) $claim['to'] : $from;

        return ['destination' => $destination, 'from' => $from, 'to' => $to, 'window' => $window];
    }

    private function tries(): int
    {
        $tries = $this->config->get('spotlight.delivery.tries', 5);

        return is_numeric($tries) ? max(1, (int) $tries) : 5;
    }
}
