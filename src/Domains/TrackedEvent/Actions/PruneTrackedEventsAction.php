<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Actions;

use Illuminate\Contracts\Config\Repository as Config;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventsPrunedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventsPruningActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventsPruningFailedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use Throwable;

/**
 * Delete tracked events older than `spotlight.retention_days`, delivered or
 * not: retention wins over delivery.
 *
 * It takes the same path as `model:prune`, MassPrunable's pruneAll(): the
 * model's prunable() query on the indexed `occurred_at`, deleted 1000 rows
 * a statement until none are left. Each statement commits on its own, so a
 * large prune never holds one long transaction. With `retention_days` null
 * nothing is deleted and no query is made.
 *
 * Returns how many events were deleted.
 */
final class PruneTrackedEventsAction extends Action
{
    public function __construct(
        private readonly Config $config,
    ) {}

    protected function handle(): int
    {
        $retentionDays = $this->retentionDays();

        TrackedEventsPruningActionEvent::dispatch($retentionDays);

        try {
            $deleted = $this->perform($retentionDays);
        } catch (Throwable $exception) {
            TrackedEventsPruningFailedActionEvent::dispatch($exception, $retentionDays);

            throw $exception;
        }

        TrackedEventsPrunedActionEvent::dispatch($deleted, $retentionDays);

        return $deleted;
    }

    private function perform(?int $retentionDays): int
    {
        if ($retentionDays === null) {
            return 0;
        }

        return (new TrackedEventModel)->pruneAll();
    }

    /**
     * The retention in days, or null when events are kept forever. Read as
     * the model's prunable() reads it.
     */
    private function retentionDays(): ?int
    {
        $days = $this->config->get('spotlight.retention_days', 365);

        return is_numeric($days) ? (int) $days : null;
    }
}
