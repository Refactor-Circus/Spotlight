<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Http\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Keystone\Http\Resources\JsonResource;
use RefactorCircus\Spotlight\Domains\Destination\Data\DestinationProgress;

/**
 * One destination's progress (criterion 27): its name, driver and `events`
 * filter, its cursor, how many settled events it is behind, and its last
 * delivery run. Never a config value such as a key, index or workspace.
 *
 * @mixin DestinationProgress
 */
final class DestinationResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The destination\'s name in spotlight.destinations.')->required(),
            'driver' => $schema->string()->nullable()->description('segment, elasticsearch, log, or a custom driver.')->required(),
            'events' => $schema->array()->items($schema->string())->description('Which events it receives: *, exact names or Prefix*.')->required(),
            'cursor' => $schema->integer()->description('The position delivered up to.')->required(),
            'behind' => $schema->integer()->description('How many settled events are past the cursor.')->required(),
            'last_run' => $schema->object([
                'id' => $schema->string()->required(),
                'status' => $schema->string()->description('The Impex run status: pending, running, waiting, completed, failed, ...')->required(),
                'finished_at' => $schema->string()->nullable()->required(),
            ])->nullable()->description('The last scheduled delivery run; null before the first.')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DestinationProgress $destination */
        $destination = $this->resource;
        $run = $destination->lastRun;

        return [
            'name' => $destination->name,
            'driver' => $destination->driver,
            'events' => $destination->events,
            'cursor' => $destination->cursor,
            'behind' => $destination->behind,
            'last_run' => $run === null ? null : [
                'id' => (string) $run->getKey(),
                'status' => $run->status->value,
                'finished_at' => $run->finished_at?->toIso8601String(),
            ],
        ];
    }
}
