<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Data;

use Carbon\CarbonInterface;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ReplayDestinationAction: the destination to send stored events
 * to again, and which of them.
 *
 * Every filter is optional. `since` and `until` bound `occurred_at`
 * (inclusive), `event` is a pattern as in a destination's `events` filter
 * (`*`, an exact name or `Prefix*`), and `user` is the user's key. The
 * destination's own `events` filter still applies on top.
 */
final readonly class ReplayDestinationData extends Data
{
    public function __construct(
        public string $destination,
        public ?CarbonInterface $since = null,
        public ?CarbonInterface $until = null,
        public ?string $event = null,
        public ?string $user = null,
    ) {}

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'destination' => ['required', 'string', 'max:191'],
            'since' => ['nullable', 'date'],
            'until' => ['nullable', 'date', 'after_or_equal:since'],
            'event' => ['nullable', 'string', 'max:191'],
            'user' => ['nullable', 'string', 'max:191'],
        ];
    }

    /**
     * The replay filter as the `spotlight-deliver` flow takes it: only the
     * filters given, with moments as ISO-8601 strings, so the run's stored
     * input reads back the same.
     *
     * @return array{since?: string, until?: string, event?: string, user?: string}
     */
    public function window(): array
    {
        return array_filter([
            'since' => $this->since?->toIso8601String(),
            'until' => $this->until?->toIso8601String(),
            'event' => $this->event,
            'user' => $this->user,
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }
}
