<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\TrackEventData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\EventTrackedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\EventTrackingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\EventTrackingFailedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions\PropertiesTooLargeException;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Services\EventCapture;
use Throwable;

/**
 * Track an event a client sent, for the signed-in user who sent it: the
 * client path behind `POST /track` and `track-spotlight-event-tool`.
 *
 * It takes the same path as a server event (redaction, the size limit,
 * the context, recording inline or queued) and stores the event with
 * `context.source` = `client`. The server owns the user, the time, the
 * context and the id: the id is the client's `message_id` when it sent
 * one, so a retry from the same user returns the event already stored and
 * stores nothing new (D-016), while another user's message id is refused.
 *
 * Returns the stored event, or the one queued to be stored (not yet saved),
 * or, while tracking is off, the event unsaved: nothing is stored.
 */
final class TrackEventAction extends Action
{
    public function __construct(
        private readonly EventCapture $capture,
    ) {}

    /**
     * @throws ValidationException on `message_id` when another user sent it
     * @throws PropertiesTooLargeException over `spotlight.limits.max_bytes`
     */
    protected function handle(TrackEventData $data, Authenticatable $user): TrackedEventModel
    {
        EventTrackingActionEvent::dispatch($data);

        try {
            $trackedEvent = $this->perform($data, $user);
        } catch (Throwable $exception) {
            EventTrackingFailedActionEvent::dispatch($exception, $data);

            throw $exception;
        }

        EventTrackedActionEvent::dispatch($trackedEvent);

        return $trackedEvent;
    }

    private function perform(TrackEventData $data, Authenticatable $user): TrackedEventModel
    {
        $messageId = $data->messageId === null ? null : strtolower($data->messageId);

        if ($messageId !== null) {
            $existing = TrackedEventModel::query()->where('uuid', $messageId)->first();

            if ($existing !== null) {
                return $this->sentBy($existing, $user) ? $existing : throw $this->taken();
            }
        }

        // Written by the recording action in its own transaction, or queued.
        $trackedEvent = $this->capture->client($data->event, $data->properties, $user, $messageId);

        // Another user may have stored the same message id between the check
        // above and the insert, which then kept their row: never return it.
        return $this->sentBy($trackedEvent, $user) ? $trackedEvent : throw $this->taken();
    }

    private function taken(): ValidationException
    {
        return ValidationException::withMessages([
            'message_id' => 'The message id has already been taken.',
        ]);
    }

    private function sentBy(TrackedEventModel $event, Authenticatable $user): bool
    {
        $type = $user instanceof Model ? $user->getMorphClass() : $user::class;
        $key = $user->getAuthIdentifier();

        return $event->user_type === $type && is_scalar($key) && $event->user_id === (string) $key;
    }
}
