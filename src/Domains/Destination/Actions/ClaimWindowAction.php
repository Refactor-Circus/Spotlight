<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Carbon;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;

/**
 * Claims the window a delivery run sends: the tracked events with an id in
 * `(from, to]`.
 *
 * An Impex action, recorded as the run's first step, so a replayed drive of
 * the run reads the same window back rather than computing a new one. A
 * live run starts at the destination's cursor and stops at the highest id
 * stored at least `delivery.settle_seconds` ago, at most
 * `delivery.max_per_run` past the cursor. A replay starts at the beginning,
 * leaves its filter to the pages, and is not capped.
 *
 * It resolves the destination first, so one with an unknown driver fails
 * its run here, naming it, before anything is read.
 */
final class ClaimWindowAction
{
    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly Config $config,
    ) {}

    /**
     * @param  array<string, mixed>|null  $window  the replay filter; null for a live run
     * @return array{destination: string, from: int, to: int, window: array<string, mixed>|null}
     *
     * @throws UnknownDestinationException
     */
    public function execute(string $destination, ?array $window = null): array
    {
        $this->destinations->resolve($destination);

        $from = $window === null ? $this->position($destination) : 0;
        $settled = TrackedEventModel::query()
            ->where('id', '>', $from)
            ->where('created_at', '<=', Carbon::now()->subSeconds($this->setting('settle_seconds', 30)));

        if ($window === null) {
            $settled->where('id', '<=', $from + $this->setting('max_per_run', 50000));
        }

        $upper = $settled->max('id');

        return [
            'destination' => $destination,
            'from' => $from,
            'to' => is_numeric($upper) ? max($from, (int) $upper) : $from,
            'window' => $window,
        ];
    }

    private function position(string $destination): int
    {
        return DestinationCursorModel::query()->find($destination)->position ?? 0;
    }

    private function setting(string $key, int $default): int
    {
        $value = $this->config->get('spotlight.delivery.'.$key, $default);

        return is_numeric($value) ? max(0, (int) $value) : $default;
    }
}
