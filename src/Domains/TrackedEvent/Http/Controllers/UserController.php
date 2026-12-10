<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Requests\ForgetUserRequest;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Resources\ForgottenUserResource;

/**
 * The `@response` type names the payload the request's `persist()` builds,
 * for the OpenAPI document (openapi.json): the first docblock line is the
 * operation's summary.
 */
final class UserController
{
    /**
     * Forget a user: delete their tracked events and ask each destination to forget them.
     *
     * The user is named by the morph type and key their events store, so it
     * works after the user is gone.
     *
     * @response ForgottenUserResource
     */
    public function forget(ForgetUserRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
