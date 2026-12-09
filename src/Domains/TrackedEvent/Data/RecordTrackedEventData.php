<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Data;

use Carbon\CarbonInterface;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for RecordTrackedEventAction: one event as it was captured, ready
 * to store.
 *
 * Everything here is settled at capture, on the request: the uuid, the
 * name, the already-redacted properties, the user's morph type and key, the
 * context and when it happened. It is all the queued job carries, so no
 * model and no raw event is ever serialised.
 */
final readonly class RecordTrackedEventData extends Data
{
    /**
     * @param  array<array-key, mixed>  $properties  Already redacted.
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $uuid,
        public string $event,
        public array $properties,
        public string $userType,
        public string $userKey,
        public array $context,
        public CarbonInterface $occurredAt,
    ) {}

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'uuid' => ['required', 'uuid'],
            'event' => ['required', 'string', 'max:191'],
            'properties' => ['present', 'array'],
            'user_type' => ['required', 'string', 'max:255'],
            'user_key' => ['required', 'string', 'max:191'],
            'context' => ['present', 'array'],
            'occurred_at' => ['required', 'date'],
        ];
    }
}
