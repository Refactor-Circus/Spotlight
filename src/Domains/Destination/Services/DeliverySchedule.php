<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Services;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Domains\Flow\Exceptions\DisabledFlowException;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Spotlight\Domains\Destination\Flows\DeliverFlow;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Support\Tables;

/**
 * Starts each destination's delivery runs on its own schedule.
 *
 * Impex's `impex.schedule` runs a flow by slug with no arguments, so it
 * cannot run `spotlight-deliver` once per destination. Instead each
 * destination gets its own entry on the console schedule, on its
 * `schedule` cron, named `spotlight:deliver:{name}`.
 *
 * Each start is keyed by the minute slot, `spotlight.{name}:{Y-m-d\TH:i}`,
 * which only collapses a schedule fired twice in one minute (several
 * servers): a key built from the cursor would hand back a failed or empty
 * run forever. Runs never overlap because a start does nothing while the
 * destination's last run is unfinished; a stuck run is ended by Impex's run
 * deadline. A flow paused in Impex is skipped quietly.
 */
final class DeliverySchedule
{
    /**
     * The prefix of each schedule entry's name.
     */
    public const string ENTRY_PREFIX = 'spotlight:deliver:';

    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly Impex $impex,
    ) {}

    /**
     * Add an entry per configured destination, once each however often the
     * domain boots.
     */
    public function register(Schedule $schedule): void
    {
        $existing = array_map(fn (Event $event): ?string => $event->description, $schedule->events());

        foreach ($this->destinations->names() as $destination) {
            $name = self::ENTRY_PREFIX.$destination;

            if (in_array($name, $existing, true)) {
                continue;
            }

            $schedule->call(fn (): ?RunModel => $this->start($destination))
                ->cron($this->destinations->schedule($destination))
                ->name($name);
        }
    }

    /**
     * Start a live delivery run for the destination, unless its last run
     * is unfinished or the flow is paused.
     *
     * @return RunModel|null the run started, or the one already started in
     *                       this minute; null when none is started
     */
    public function start(string $destination): ?RunModel
    {
        if ($this->running($destination)) {
            return null;
        }

        try {
            $run = $this->impex->run(
                DeliverFlow::SLUG,
                [$destination],
                RunTrigger::Schedule,
                idempotencyKey: $this->key($destination),
            );
        } catch (DisabledFlowException) {
            return null;
        }

        Tables::db()->transaction(fn (): DestinationCursorModel => DestinationCursorModel::query()->updateOrCreate(
            ['destination' => $destination],
            ['last_run_id' => $run->getKey()],
        ));

        return $run;
    }

    /**
     * The idempotency key for a start in the current minute.
     */
    public function key(string $destination): string
    {
        return 'spotlight.'.$destination.':'.Carbon::now()->format('Y-m-d\TH:i');
    }

    /**
     * Whether the destination's last run has not finished.
     */
    private function running(string $destination): bool
    {
        $lastRunId = DestinationCursorModel::query()->find($destination)?->last_run_id;

        if ($lastRunId === null) {
            return false;
        }

        $run = RunModel::query()->find($lastRunId);

        return $run instanceof RunModel && ! $run->status->isFinished();
    }
}
