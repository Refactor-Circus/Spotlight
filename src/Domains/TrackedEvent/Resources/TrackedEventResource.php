<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Keystone\Http\Resources\JsonResource;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * One tracked event, as the JSON API and the MCP tools show it.
 *
 * Its `id` is the uuid: Segment's `messageId` and the Elasticsearch
 * document `_id`. The bigint `id` is internal (the delivery cursor) and is
 * never shown.
 *
 * @mixin TrackedEventModel
 */
final class TrackedEventResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The event\'s uuid: the client\'s message_id when it sent one.')->required(),
            'event' => $schema->string()->description('The event name, such as Order Completed.')->required(),
            'properties' => $schema->object()->description('The event\'s properties, redacted.')->required(),
            'user' => $schema->object([
                'type' => $schema->string()->description('The user\'s morph type.')->required(),
                'id' => $schema->string()->description('The user\'s key.')->required(),
            ])->required(),
            'context' => $schema->object()->description('Where it came from: surface, correlation_id, session_id, user_agent, ip (hashed), package, source_event, and source = client for client events.')->required(),
            'occurred_at' => $schema->string()->description('When it happened, ISO-8601.')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TrackedEventModel $trackedEvent */
        $trackedEvent = $this->resource;

        return [
            'id' => $trackedEvent->uuid,
            'event' => $trackedEvent->event,
            'properties' => self::object($trackedEvent->properties),
            'user' => [
                'type' => $trackedEvent->user_type,
                'id' => $trackedEvent->user_id,
            ],
            'context' => self::object($trackedEvent->context),
            'occurred_at' => $trackedEvent->occurred_at->toIso8601String(),
        ];
    }

    /**
     * An empty map as `{}`, never `[]`.
     *
     * @param  array<array-key, mixed>|null  $values
     * @return array<array-key, mixed>|object
     */
    private static function object(?array $values): array|object
    {
        return $values === null || $values === [] ? (object) [] : $values;
    }
}
