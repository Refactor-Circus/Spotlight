<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Actions;

use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\RecordTrackedEventData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordingFailedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Support\Reentrancy;
use RefactorCircus\Spotlight\Support\Tables;
use Throwable;

/**
 * Store one captured event.
 *
 * The insert is idempotent on the unique uuid: a retried job, or a client
 * resending its `message_id`, finds the row already there and stores no
 * second one. Either way the stored row is returned.
 *
 * Nothing is captured while it runs, so a listener on its events that
 * tracks something cannot loop.
 */
final class RecordTrackedEventAction extends Action
{
    public function __construct(
        private readonly Reentrancy $reentrancy,
    ) {}

    protected function handle(RecordTrackedEventData $data): TrackedEventModel
    {
        return $this->reentrancy->during(function () use ($data): TrackedEventModel {
            TrackedEventRecordingActionEvent::dispatch($data);

            try {
                $trackedEvent = $this->perform($data);
            } catch (Throwable $exception) {
                TrackedEventRecordingFailedActionEvent::dispatch($exception, $data);

                throw $exception;
            }

            TrackedEventRecordedActionEvent::dispatch($trackedEvent);

            return $trackedEvent;
        });
    }

    private function perform(RecordTrackedEventData $data): TrackedEventModel
    {
        $model = new TrackedEventModel;

        return Tables::db()->transaction(function () use ($data, $model): TrackedEventModel {
            TrackedEventModel::query()->insertOrIgnore([
                'uuid' => $data->uuid,
                'user_type' => $data->userType,
                'user_id' => $data->userKey,
                'event' => $data->event,
                'properties' => json_encode($data->properties, JSON_THROW_ON_ERROR),
                'context' => json_encode($data->context, JSON_THROW_ON_ERROR),
                'occurred_at' => $model->fromDateTime($data->occurredAt),
                'created_at' => $model->fromDateTime(now()),
            ]);

            return TrackedEventModel::query()->where('uuid', $data->uuid)->firstOrFail();
        });
    }
}
