<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Requests;

use Illuminate\Support\Str;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ShowTrackedEventAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;
use RefactorCircus\Spotlight\Mcp\Requests\Request;

/**
 * As `GET /events/{event}`, by the event's `id` (its uuid): needs
 * `spotlight.events.view`.
 */
final class ShowTrackedEventMcpRequest extends Request
{
    private ?TrackedEventModel $resolved = null;

    /**
     * An id that is no uuid names no event: the policy is asked about
     * events in general, and validation refuses the id.
     */
    protected function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        return Str::isUuid($this->get('id'))
            ? $this->allows('view', $this->trackedEvent())
            : $this->allows('viewAny', TrackedEventModel::class);
    }

    protected function rules(): array
    {
        return ['id' => ['required', 'uuid']];
    }

    protected function handle(array $validated): ResponseFactory
    {
        return (new TrackedEventResource(app(ShowTrackedEventAction::class)->execute($this->trackedEvent())))->toStructuredResponse();
    }

    private function trackedEvent(): TrackedEventModel
    {
        $id = $this->get('id');

        return $this->resolved ??= TrackedEventModel::query()->where('uuid', is_string($id) ? $id : '')->firstOrFail();
    }
}
