<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Spotlight\Domains\Destination\Http\Resources\DestinationResource;
use RefactorCircus\Spotlight\Domains\Destination\Mcp\Requests\ListDestinationsMcpRequest;

#[Description('List the destinations tracked events are delivered to (Segment, Elasticsearch, a log, custom): each one\'s driver and event filter, its cursor, how many settled events it is behind, and its last delivery run. Never shows keys or settings. Needs spotlight.destinations.view.')]
final class ListSpotlightDestinationsTool extends Tool
{
    public function handle(ListDestinationsMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return DestinationResource::collectionSchema($schema);
    }
}
