<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Requests;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\TrackEventAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\TrackEventData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Support\ClientLimits;
use RefactorCircus\Spotlight\Http\Requests\Request;

/**
 * `POST /track`: a signed-in user of one of `spotlight.client.guards`
 * tracks an event on `spotlight.client.events`. No permission is asked:
 * the allowlist is the gate, and the event is always the caller's own.
 *
 * Before validation, a body over `client.max_bytes` gets a 413 and a user
 * over `client.rate_limit` a 429 with `Retry-After`. Answers 202 with the
 * event, whose `id` is the client's `message_id` when it sent one.
 */
final class StoreTrackedEventRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->user() instanceof Authenticatable;
    }

    public function rules(): array
    {
        return TrackEventData::rules();
    }

    public function persist(): JsonResponse
    {
        $trackedEvent = app(TrackEventAction::class)->execute(TrackEventData::fromValidated($this->validated()), $this->client());

        return (new TrackedEventResource($trackedEvent))->response()->setStatusCode(202);
    }

    protected function prepareForValidation(): void
    {
        $limits = app(ClientLimits::class);

        $limits->ensureFits(strlen($this->getContent()));

        $user = $this->user();

        if ($user instanceof Authenticatable) {
            $limits->hit($user);
        }
    }

    private function client(): Authenticatable
    {
        $user = $this->user();

        return $user instanceof Authenticatable ? $user : throw new AuthenticationException;
    }
}
