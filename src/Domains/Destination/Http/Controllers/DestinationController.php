<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use RefactorCircus\Spotlight\Domains\Destination\Http\Requests\IndexDestinationRequest;
use RefactorCircus\Spotlight\Domains\Destination\Http\Resources\DestinationResource;

/**
 * The `@response` type names the payload the request's `persist()` builds,
 * for the OpenAPI document (openapi.json): the first docblock line is the
 * operation's summary.
 */
final class DestinationController
{
    /**
     * List the destinations and how far each has been delivered.
     *
     * In config order. Never shows a destination's keys or other settings.
     *
     * @response AnonymousResourceCollection<DestinationResource>
     */
    public function index(IndexDestinationRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
