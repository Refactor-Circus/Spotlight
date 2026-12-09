<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ListTrackedEventsAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ListTrackedEventsData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;
use RefactorCircus\Spotlight\Http\Requests\Request;

/**
 * `GET /events`: needs `spotlight.events.view`, even when the `user`
 * filter names the caller, since stored properties may hold personal data.
 */
final class IndexTrackedEventRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', TrackedEventModel::class);
    }

    public function rules(): array
    {
        return ListTrackedEventsData::rules();
    }

    public function persist(): JsonResponse
    {
        $events = app(ListTrackedEventsAction::class)->execute(ListTrackedEventsData::fromValidated($this->validated()));

        return TrackedEventResource::collection($events)->response();
    }
}
