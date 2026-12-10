<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Flows;

use Illuminate\Contracts\Config\Repository as Config;
use RefactorCircus\Impex\Domains\Flow\Support\Flow;
use RefactorCircus\Spotlight\Domains\Destination\Actions\AdvanceCursorAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ClaimWindowAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\SendTrackedEventPageAction;
use RefactorCircus\Spotlight\Domains\Destination\Batch\TrackedEventPageSource;

/**
 * `spotlight-deliver`: one delivery run for one destination.
 *
 * 1. ClaimWindowAction records the window `(from, to]`, so a replayed drive
 *    never computes another.
 * 2. A batch of TrackedEventPageSource pages, each sent by
 *    SendTrackedEventPageAction, retried up to `delivery.tries`, with no
 *    page allowed to fail.
 * 3. On a live run, AdvanceCursorAction moves the destination's cursor to
 *    `to`. It is reached only when every page was sent: a failed run leaves
 *    the cursor, and the next run sends the same window again, which is
 *    safe because destinations dedupe on the event's uuid.
 *
 * `$window` is null for a live run, started by the schedule. For a replay
 * it is the replay's filter (`since`, `until`, `event`, `user`): the run
 * reads every stored event that matches and never moves the cursor.
 */
final class DeliverFlow extends Flow
{
    public const string SLUG = 'spotlight-deliver';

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
