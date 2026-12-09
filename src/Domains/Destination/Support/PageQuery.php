<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * Which tracked events in an id range belong in a destination's pages: the
 * destination's `events` filter and, on a replay, the replay's filter.
 *
 * The page source and the page action both read through here, so a page is
 * loaded by exactly the rules that cut it. The query narrows in SQL and
 * matches() confirms each row, because SQL's LIKE and its collation can be
 * looser than the filter's case-sensitive names.
 *
 * A replay filter has any of: `since` and `until` (moments `occurred_at`
 * falls between, inclusive), `event` (a pattern, as in a destination's
 * `events` filter) and `user` (the user's key).
 */
final class PageQuery
{
    private readonly ?EventFilter $replayEvents;

    /**
     * @param  array<string, mixed>|null  $replay
     */
    public function __construct(
        private readonly EventFilter $events,
        private readonly ?array $replay = null,
    ) {
        $event = $replay['event'] ?? null;

        $this->replayEvents = is_string($event) && $event !== '' ? EventFilter::from($event) : null;
    }

    /**
     * Whether no event can match, so there is nothing to read.
     */
    public function matchesNothing(): bool
    {
        return $this->events->matchesNothing() || $this->replayEvents?->matchesNothing() === true;
    }

    /**
     * The candidate rows after `$after` up to and including `$to`, in id
     * order. Confirm each with matches().
     *
     * @return Builder<TrackedEventModel>
     */
    public function after(int $after, int $to): Builder
    {
        $query = TrackedEventModel::query()
            ->where('id', '>', $after)
            ->where('id', '<=', $to)
            ->orderBy('id');

        $this->narrow($query, $this->events);

        if ($this->replayEvents instanceof EventFilter) {
            $this->narrow($query, $this->replayEvents);
        }

        $since = $this->moment('since');
        $until = $this->moment('until');
        $user = $this->replay['user'] ?? null;

        if ($since instanceof Carbon) {
            $query->where('occurred_at', '>=', $since);
        }

        if ($until instanceof Carbon) {
            $query->where('occurred_at', '<=', $until);
        }

        if (is_string($user) || is_int($user)) {
            $query->where('user_id', (string) $user);
        }

        return $query;
    }

    /**
     * Whether a row the query returned really matches the event filters.
     */
    public function matches(string $event): bool
    {
        return $this->events->matches($event) && $this->replayEvents?->matches($event) !== false;
    }

    /**
     * @param  Builder<TrackedEventModel>  $query
     */
    private function narrow(Builder $query, EventFilter $filter): void
    {
        if ($filter->everything) {
            return;
        }

        $query->where(function (Builder $query) use ($filter): void {
            if ($filter->names !== []) {
                $query->whereIn('event', $filter->names);
            }

            foreach ($filter->prefixes as $prefix) {
                $query->orWhere('event', 'like', $prefix.'%');
            }
        });
    }

    private function moment(string $key): ?Carbon
    {
        $value = $this->replay[$key] ?? null;

        return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
    }
}
