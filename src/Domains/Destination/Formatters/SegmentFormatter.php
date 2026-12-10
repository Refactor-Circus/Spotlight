<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Formatters;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination;
use RefactorCircus\Spotlight\Domains\Destination\Exceptions\EventTooLargeException;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * The `segment` driver's formatter: a page as the body of Segment's
 * `/v1/batch`, one `track` call per event.
 *
 * Each call carries the uuid as `messageId` (Segment drops a repeat), the
 * `userId`, the event name, its properties and context, and an ISO-8601
 * timestamp. The userId is the user's `user_key` attribute when the
 * destination sets one, else the stored user key. An event over Segment's
 * 32 KB is skipped and reported; the transport splits the rest so each
 * request stays under 500 KB.
 */
final class SegmentFormatter implements Destination
{
    /**
     * Segment accepts calls up to 32 KB; kept just under.
     */
    public const int EVENT_BYTES = 32_000;

    /**
     * Segment accepts batch requests up to 500 KB; kept just under.
     */
    public const int REQUEST_BYTES = 500_000;

    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        private readonly string $destination = 'segment',
        private readonly array $options = [],
    ) {}

    /**
     * @param  Collection<int, TrackedEventModel>  $events
     */
    public function format(Collection $events): OutboundMessage
    {
        $userKey = $this->userKey();

        if ($userKey !== null) {
            (new EloquentCollection($events->all()))->loadMissing('user');
        }

        $batch = [];

        foreach ($events as $event) {
            $call = [
                'type' => 'track',
                'messageId' => $event->uuid,
                'userId' => $this->userId($event, $userKey),
                'event' => $event->event,
                'properties' => EventDocument::object($event->properties),
                'context' => EventDocument::object($event->context),
                'timestamp' => EventDocument::timestamp($event),
            ];

            $bytes = strlen((string) json_encode($call, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            if ($bytes > self::EVENT_BYTES) {
                report(EventTooLargeException::forEvent($this->destination, $event->uuid, $bytes, self::EVENT_BYTES));

                continue;
            }

            $batch[] = $call;
        }

        return OutboundMessage::json(['batch' => $batch]);
    }

    public function limits(): array
    {
        return ['event_bytes' => self::EVENT_BYTES, 'request_bytes' => self::REQUEST_BYTES];
    }

    private function userKey(): ?string
    {
        $key = $this->options['user_key'] ?? null;

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * The user's `user_key` attribute, or the stored key when none is set,
     * the user is gone or the attribute is empty.
     */
    private function userId(TrackedEventModel $event, ?string $userKey): string
    {
        if ($userKey === null) {
            return $event->user_id;
        }

        $user = $event->getRelationValue('user');
        $value = $user instanceof Model ? $user->getAttribute($userKey) : null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : $event->user_id;
    }
}
