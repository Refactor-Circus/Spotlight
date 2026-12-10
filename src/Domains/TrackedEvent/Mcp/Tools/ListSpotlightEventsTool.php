<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ListTrackedEventsData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Requests\ListTrackedEventsMcpRequest;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;

#[Description('List tracked events, newest first: what signed-in users did, with each event\'s redacted properties and context. Filter by user key, exact event name and an occurred_at range. Cursor paginated. Needs spotlight.events.view.')]
final class ListSpotlightEventsTool extends Tool
{
    public function handle(ListTrackedEventsMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'user' => $schema->string()->description('Only events of the user with this key.'),
            'event' => $schema->string()->description('Only events of this exact name, such as Order Completed.'),
            'from' => $schema->string()->description('Only events that occurred at or after this date and time.'),
            'to' => $schema->string()->description('Only events that occurred at or before this date and time; not before from.'),
        ] + ListTrackedEventsData::pagination()->schema($schema);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return TrackedEventResource::collectionSchema($schema, ListTrackedEventsData::pagination());
    }
}
