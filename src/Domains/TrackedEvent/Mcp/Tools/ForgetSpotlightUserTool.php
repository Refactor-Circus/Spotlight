<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Resources\ForgottenUserResource;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Requests\ForgetUserMcpRequest;

#[Description('Forget a user: delete every event they were tracked doing and ask each destination that can (Elasticsearch, Segment with a regulations token) to forget them too. Cannot be undone. Needs spotlight.users.forget.')]
final class ForgetSpotlightUserTool extends Tool
{
    public function handle(ForgetUserMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'user_type' => $schema->string()->description('The user\'s morph type, as their events store it (user.type of an event).')->required(),
            'user_id' => $schema->string()->description('The user\'s key, as their events store it (user.id of an event).')->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ForgottenUserResource::structuredSchema($schema);
    }
}
