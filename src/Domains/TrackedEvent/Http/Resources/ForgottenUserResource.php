<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Keystone\Http\Resources\JsonResource;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgottenUser;

/**
 * What forgetting a user did: how many of their tracked events were
 * deleted, and each destination's answer (`forgotten`, `failed` or
 * `not supported`), by name.
 *
 * @mixin ForgottenUser
 */
final class ForgottenUserResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'user_type' => $schema->string()->required(),
            'user_id' => $schema->string()->required(),
            'deleted' => $schema->integer()->description('How many tracked events were deleted.')->required(),
            'destinations' => $schema->object()->description('Each destination\'s answer, by name: forgotten, failed or not supported.')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ForgottenUser $forgotten */
        $forgotten = $this->resource;

        return [
            'user_type' => $forgotten->userType,
            'user_id' => $forgotten->userId,
            'deleted' => $forgotten->deleted,
            'destinations' => $forgotten->destinations === [] ? (object) [] : $forgotten->destinations,
        ];
    }
}
