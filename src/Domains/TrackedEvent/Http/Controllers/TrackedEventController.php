<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\ResourceResponse;
use Illuminate\Pagination\CursorPaginator;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Requests\IndexTrackedEventRequest;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Requests\ShowTrackedEventRequest;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Requests\StoreTrackedEventRequest;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;

/**
 * The `@response` types name the payload each request's `persist()` builds,
 * for the OpenAPI document (openapi.json): the first docblock line is the
 * operation's summary.
 */
final class TrackedEventController
{
    /**
     * List tracked events, newest first, a cursor page at a time.
     *
     * @response AnonymousResourceCollection<CursorPaginator<TrackedEventResource>>
     */
    public function index(IndexTrackedEventRequest $request): JsonResponse
    {
        return $request->persist();
    }

    /**
     * Show one tracked event by its id (uuid).
     *
     * @response TrackedEventResource
     */
    public function show(ShowTrackedEventRequest $request): JsonResponse
    {
        return $request->persist();
    }

    /**
     * Track an event for the signed-in user, from a client.
     *
     * The event must be on `spotlight.client.events`. Send a `message_id`
     * uuid, made once per event, so a retry stores nothing new.
     *
     * @response JsonResponse<ResourceResponse<TrackedEventResource>, 202>
     */
    public function store(StoreTrackedEventRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
