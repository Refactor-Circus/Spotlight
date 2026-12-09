<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Requests;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\TrackEventAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\TrackEventData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Support\ClientLimits;
use RefactorCircus\Spotlight\Mcp\Requests\Request;

/**
 * As `POST /track`, with its allowlist and limits: the call's size against
 * `client.max_bytes` and the user's rate limit come before validation, and
 * the event is the signed-in user's own.
 */
final class TrackEventMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->user() instanceof Authenticatable;
    }

    protected function rules(): array
    {
        return TrackEventData::rules();
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(): array
    {
        $limits = app(ClientLimits::class);

        $limits->ensureFits(strlen((string) json_encode($this->all())));
        $limits->hit($this->client());

        return parent::validated();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $trackedEvent = app(TrackEventAction::class)->execute(TrackEventData::fromValidated($validated), $this->client());

        return (new TrackedEventResource($trackedEvent))->toStructuredResponse();
    }

    private function client(): Authenticatable
    {
        return $this->user() ?? throw new AuthenticationException;
    }
}
