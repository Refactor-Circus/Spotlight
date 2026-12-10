<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Data;

use Closure;
use Illuminate\Validation\Rule;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for TrackEventAction: an event a client tracks, through
 * `POST /track` or `track-spotlight-event-tool`.
 *
 * The name must be on `spotlight.client.events`, and the properties within
 * `client.max_properties` (top-level keys) and `client.max_depth` (nesting,
 * the top level being 1). `message_id`, a uuid the client makes once per
 * event and resends on a retry, becomes the event's id, so a retry stores
 * nothing new (D-016).
 *
 * Only these fields are read: an `occurred_at`, `user_id`, `context` or
 * `id` a client sends is ignored, since the server owns them.
 */
final readonly class TrackEventData extends Data
{
    /**
     * @param  array<array-key, mixed>  $properties
     */
    public function __construct(
        public string $event,
        public array $properties = [],
        public ?string $messageId = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $allowed = array_values(array_filter((array) config('spotlight.client.events', []), is_string(...)));
        $maxProperties = self::setting('max_properties', 50);
        $maxDepth = self::setting('max_depth', 5);

        return [
            'event' => ['required', 'string', 'max:191', Rule::in($allowed)],
            'properties' => [
                'sometimes',
                'nullable',
                'array',
                'max:'.$maxProperties,
                function (string $attribute, mixed $value, Closure $fail) use ($maxDepth): void {
                    if (! is_array($value)) {
                        return;
                    }

                    if ($value !== [] && array_is_list($value)) {
                        $fail('The :attribute field must be an object of named properties.');
                    } elseif (self::depth($value) > $maxDepth) {
                        $fail("The :attribute field must not nest more than {$maxDepth} levels deep.");
                    }
                },
            ],
            'message_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    /**
     * How deeply the properties nest: 1 for a flat object.
     *
     * @param  array<array-key, mixed>  $value
     */
    private static function depth(array $value): int
    {
        $deepest = 0;

        foreach ($value as $item) {
            if (is_array($item)) {
                $deepest = max($deepest, self::depth($item));
            }
        }

        return $deepest + 1;
    }

    private static function setting(string $key, int $default): int
    {
        $value = config('spotlight.client.'.$key);

        return is_numeric($value) ? max(1, (int) $value) : $default;
    }
}
