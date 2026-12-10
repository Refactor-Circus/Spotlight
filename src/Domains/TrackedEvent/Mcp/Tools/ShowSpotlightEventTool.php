<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Requests\ShowTrackedEventMcpRequest;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;

#[Description('Show one tracked event by its id (a uuid), with its redacted properties and context. Needs spotlight.events.view.')]
final class ShowSpotlightEventTool extends Tool
{
    public function handle(ShowTrackedEventMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The event id, a uuid.')->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return TrackedEventResource::structuredSchema($schema);
    }
}
