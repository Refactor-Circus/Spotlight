<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Formatters;

use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use stdClass;

/**
 * A tracked event as the bundled formatters send it: the uuid as its id
 * (never the internal bigint), the user's morph type and key, and an
 * ISO-8601 UTC timestamp. Empty properties and context are JSON objects, as
 * destinations expect, never empty arrays.
 */
final class EventDocument
{
    /**
     * @return array{id: string, event: string, userType: string, userId: string, properties: array<string, mixed>|stdClass, context: array<string, mixed>|stdClass, timestamp: string}
     */
    public static function make(TrackedEventModel $event): array
    {
        return [
            'id' => $event->uuid,
            'event' => $event->event,
            'userType' => $event->user_type,
            'userId' => $event->user_id,
            'properties' => self::object($event->properties),
            'context' => self::object($event->context),
            'timestamp' => self::timestamp($event),
        ];
    }

    public static function timestamp(TrackedEventModel $event): string
    {
        return $event->occurred_at->copy()->utc()->toIso8601ZuluString();
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|stdClass
     */
    public static function object(?array $values): array|stdClass
    {
        return $values === null || $values === [] ? new stdClass : $values;
    }
}
