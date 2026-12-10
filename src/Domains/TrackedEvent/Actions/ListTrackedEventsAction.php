<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Actions;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Carbon;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ListTrackedEventsData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * Tracked events, newest first, a cursor page at a time, filtered by
 * ListTrackedEventsData: the user's key, the exact event name, and
 * `occurred_at` between `from` and `to`, inclusive.
 *
 * A read: no transaction and no events. Who may read is the policy's
 * question, asked before this runs; the user filter narrows the list and
 * never stands in for that check.
 */
final class ListTrackedEventsAction extends Action
{
    /**
     * @return CursorPaginator<int, TrackedEventModel>
     */
    protected function handle(ListTrackedEventsData $data = new ListTrackedEventsData): CursorPaginator
    {
        $query = TrackedEventModel::query();

        if (self::filled($data->user)) {
            $query->where('user_id', $data->user);
        }

        if (self::filled($data->event)) {
            $query->where('event', $data->event);
        }

        if (self::filled($data->from)) {
            $query->where('occurred_at', '>=', Carbon::parse($data->from));
        }

        if (self::filled($data->to)) {
            $query->where('occurred_at', '<=', Carbon::parse($data->to));
        }

        return $query->orderByDesc('id')->cursorPaginate($data->perPage, ['*'], 'cursor', self::filled($data->cursor) ? $data->cursor : null);
    }

    /**
     * @phpstan-assert-if-true non-empty-string $value
     */
    private static function filled(?string $value): bool
    {
        return $value !== null && $value !== '';
    }
}
