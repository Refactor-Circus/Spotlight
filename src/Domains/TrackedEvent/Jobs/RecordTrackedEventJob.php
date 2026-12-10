<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\RecordTrackedEventAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\RecordTrackedEventData;
use Throwable;

/**
 * Writes a captured event off the request, on `spotlight.queue.connection`
 * and `spotlight.queue.queue`, once any open transaction has committed, so
 * work that rolls back is never tracked.
 *
 * It carries only the already-redacted RecordTrackedEventData: no model and
 * no raw event. A retry stores no second row, because the insert is
 * idempotent on the uuid; a job that runs out of tries is reported.
 */
final class RecordTrackedEventJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * Attempts before the event is given up and reported.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before each retry.
     *
     * @var list<int>
     */
    public array $backoff = [10, 60];

    public function __construct(
        public readonly RecordTrackedEventData $data,
    ) {
        $connection = config('spotlight.queue.connection');
        $queue = config('spotlight.queue.queue');

        $this->onConnection(is_string($connection) && $connection !== '' ? $connection : null);
        $this->onQueue(is_string($queue) && $queue !== '' ? $queue : null);
        $this->afterCommit();
    }

    public function handle(RecordTrackedEventAction $action): void
    {
        $action->execute($this->data);
    }

    /**
     * The event is lost: say so.
     */
    public function failed(?Throwable $exception): void
    {
        if ($exception !== null) {
            report($exception);
        }
    }
}
