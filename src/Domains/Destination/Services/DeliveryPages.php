<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Services;

use Illuminate\Database\Eloquent\Builder;
use RefactorCircus\Impex\Domains\Batch\Models\BatchModel;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;

/**
 * Where the pages a delivery run handed to Impex have got to, read from
 * Impex's ledger: each page is the message the run caused on the
 * destination's channel. A page has arrived once its message was sent, is on
 * its way while the run sending it is unfinished, and has failed otherwise.
 */
final class DeliveryPages
{
    /**
     * Whether any page is still on its way.
     */
    public function underway(string $runId, string $channel): bool
    {
        return $this->notArrived($runId, $channel)
            ->whereHas('startedRun', fn (Builder $run): Builder => $run->whereNotIn('status', $this->finished()))
            ->exists();
    }

    /**
     * The first page that did not arrive and is no longer being sent.
     */
    public function failed(string $runId, string $channel): ?MessageModel
    {
        return $this->notArrived($runId, $channel)
            ->whereDoesntHave('startedRun', fn (Builder $run): Builder => $run->whereNotIn('status', $this->finished()))
            ->orderBy('id')
            ->first();
    }

    /**
     * Whether the run has handed over every page of its window.
     */
    public function allHandedOver(string $runId): bool
    {
        return BatchModel::query()->where('run_id', $runId)->whereNotNull('finalized_at')->exists();
    }

    /**
     * @return Builder<MessageModel>
     */
    private function notArrived(string $runId, string $channel): Builder
    {
        return MessageModel::query()
            ->where('run_id', $runId)
            ->where('channel', $channel)
            ->whereNull('sent_at');
    }

    /**
     * @return list<RunStatus>
     */
    private function finished(): array
    {
        return array_values(array_filter(RunStatus::cases(), fn (RunStatus $status): bool => $status->isFinished()));
    }
}
