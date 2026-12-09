<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Data;

use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListTrackedEventsAction: the filters and the page to show.
 *
 * `user` is the key the user's events store (their model key), `event` an
 * exact event name, and `from` and `to` bound `occurred_at`, inclusive;
 * `to` may not be before `from`. Always cursor-paginated, at most 100 a
 * page.
 */
final readonly class ListTrackedEventsData extends Data
{
    public function __construct(
        public ?string $user = null,
        public ?string $event = null,
        public ?string $from = null,
        public ?string $to = null,
        public int $perPage = 25,
        public ?string $cursor = null,
    ) {}

    /**
     * How the list pages; its tool states the same limits.
     */
    public static function pagination(): Pagination
    {
        return Pagination::cursor(default: 25, max: 100);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'user' => ['sometimes', 'nullable', 'string', 'max:191'],
            'event' => ['sometimes', 'nullable', 'string', 'max:191'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
        ] + self::pagination()->rules();
    }
}
