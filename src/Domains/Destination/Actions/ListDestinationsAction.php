<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Spotlight\Domains\Destination\Data\DestinationProgress;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * Every configured destination's progress, in config order: its name,
 * driver and `events` patterns, its cursor, how far behind it is, and the
 * last delivery run the schedule started for it.
 *
 * `behind` counts from the highest settled id (stored at least
 * `delivery.settle_seconds` ago, the furthest a run could deliver now) and
 * is never below zero. Config values other than the driver and the filter
 * are never read into the result, so no secret can leak through it.
 *
 * A read: no transaction and no events. Three queries, however many
 * destinations: the settled id, the cursors and their runs.
 */
final class ListDestinationsAction extends Action
{
    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly Config $config,
    ) {}

    /**
     * @return Collection<int, DestinationProgress>
     */
    protected function handle(): Collection
    {
        $names = $this->destinations->names();

        if ($names === []) {
            return new Collection;
        }

        $settled = $this->settledId();
        $cursors = DestinationCursorModel::query()->whereIn('destination', $names)->get()->keyBy('destination');
        $runIds = $cursors->pluck('last_run_id')->filter()->values()->all();
        $runs = $runIds === [] ? new Collection : RunModel::query()->whereKey($runIds)->get()->keyBy(fn (RunModel $run): string => (string) $run->getKey());

        return (new Collection($names))->map(function (string $name) use ($settled, $cursors, $runs): DestinationProgress {
            $cursor = $cursors->get($name);
            $position = $cursor instanceof DestinationCursorModel ? $cursor->position : 0;
            $run = $cursor instanceof DestinationCursorModel && $cursor->last_run_id !== null ? $runs->get($cursor->last_run_id) : null;

            return new DestinationProgress(
                name: $name,
                driver: $this->destinations->driver($name),
                events: $this->events($name),
                cursor: $position,
                behind: max(0, $settled - $position),
                lastRun: $run instanceof RunModel ? $run : null,
            );
        })->values();
    }

    /**
     * The highest id a delivery run could send now.
     */
    private function settledId(): int
    {
        $seconds = $this->config->get('spotlight.delivery.settle_seconds', 30);
        $seconds = is_numeric($seconds) ? max(0, (int) $seconds) : 30;

        $max = TrackedEventModel::query()->where('created_at', '<=', Carbon::now()->subSeconds($seconds))->max('id');

        return is_numeric($max) ? (int) $max : 0;
    }

    /**
     * The destination's `events` patterns as configured; `*` when it names
     * none, as its filter reads it.
     *
     * @return list<string>
     */
    private function events(string $name): array
    {
        $destinations = $this->config->get('spotlight.destinations', []);
        $patterns = is_array($destinations) && is_array($destinations[$name] ?? null) ? ($destinations[$name]['events'] ?? null) : null;

        return match (true) {
            $patterns === null => ['*'],
            is_string($patterns) => [$patterns],
            is_array($patterns) => array_values(array_filter($patterns, fn (mixed $pattern): bool => is_string($pattern) && $pattern !== '')),
            default => [],
        };
    }
}
