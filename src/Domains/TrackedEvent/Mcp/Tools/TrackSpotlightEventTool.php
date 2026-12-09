<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Requests\TrackEventMcpRequest;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;

#[Description('Track an event for yourself, the signed-in user, as a client would through POST /track. Only event names on spotlight.client.events are accepted, with the same property limits and rate limit. Stored with context.source = client.')]
final class TrackSpotlightEventTool extends Tool
{
    public function handle(TrackEventMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('The event name; must be on spotlight.client.events.')->required(),
            'properties' => $schema->object()->description('The event\'s properties, as named values. Keys that name a secret are dropped.'),
            'message_id' => $schema->string()->description('A uuid made once for this event and sent again on a retry, so it is stored once. It becomes the event id.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return TrackedEventResource::structuredSchema($schema);
    }
}
