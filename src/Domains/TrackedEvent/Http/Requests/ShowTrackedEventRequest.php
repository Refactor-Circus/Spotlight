<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ShowTrackedEventAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;
use RefactorCircus\Spotlight\Http\Requests\Request;

/**
 * `GET /events/{event}`, by the event's uuid: needs
 * `spotlight.events.view`.
 */
final class ShowTrackedEventRequest extends Request
{
    private ?TrackedEventModel $resolved = null;

    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('view', $this->trackedEvent());
    }

    public function persist(): JsonResponse
    {
        return (new TrackedEventResource(app(ShowTrackedEventAction::class)->execute($this->trackedEvent())))->response();
    }

    protected function trackedEvent(): TrackedEventModel
    {
        return $this->resolved ??= TrackedEventModel::query()->where('uuid', (string) $this->route('event'))->firstOrFail();
    }
}
