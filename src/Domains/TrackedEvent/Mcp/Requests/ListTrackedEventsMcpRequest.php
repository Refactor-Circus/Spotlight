<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ListTrackedEventsAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ListTrackedEventsData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;
use RefactorCircus\Spotlight\Mcp\Requests\Request;

/**
 * As `GET /events`: needs `spotlight.events.view`, even for the caller's
 * own events.
 */
final class ListTrackedEventsMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', TrackedEventModel::class);
    }

    protected function rules(): array
    {
        return ListTrackedEventsData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $events = app(ListTrackedEventsAction::class)->execute(ListTrackedEventsData::fromValidated($validated));

        return TrackedEventResource::collection($events)->toStructuredResponse();
    }
}
