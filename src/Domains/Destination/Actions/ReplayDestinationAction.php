<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use RefactorCircus\Impex\Domains\Flow\Exceptions\DisabledFlowException;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Spotlight\Domains\Destination\Data\ReplayDestinationData;
use RefactorCircus\Spotlight\Domains\Destination\Events\DestinationReplayedActionEvent;
use RefactorCircus\Spotlight\Domains\Destination\Events\DestinationReplayingActionEvent;
use RefactorCircus\Spotlight\Domains\Destination\Events\DestinationReplayingFailedActionEvent;
use RefactorCircus\Spotlight\Domains\Destination\Flows\DeliverFlow;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;
use Throwable;

/**
 * Send stored events to a destination again: start a `spotlight-deliver`
 * run in replay mode over the filtered window.
 *
 * The run reads every stored event that matches, from the first, in the
 * same bounded pages as a live run, and never moves the destination's
 * cursor, so live delivery carries on where it was. Destinations dedupe on
 * the event's uuid, so a replayed event they already hold is not doubled.
 *
 * The destination is resolved first: an unknown one, or one whose driver
 * is not registered, is refused before any run starts.
 */
final class ReplayDestinationAction extends Action
{
    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly Impex $impex,
    ) {}

    /**
     * @throws UnknownDestinationException before any run starts
     * @throws DisabledFlowException when `spotlight-deliver` is paused in Impex
     */
    protected function handle(ReplayDestinationData $data, RunTrigger $trigger = RunTrigger::Code): RunModel
    {
        DestinationReplayingActionEvent::dispatch($data);

        try {
            $run = $this->perform($data, $trigger);
        } catch (Throwable $exception) {
            DestinationReplayingFailedActionEvent::dispatch($exception, $data);

            throw $exception;
        }

        DestinationReplayedActionEvent::dispatch($data, $run);

        return $run;
    }

    /**
     * Impex writes the run itself; Spotlight writes nothing here.
     */
    private function perform(ReplayDestinationData $data, RunTrigger $trigger): RunModel
    {
        $this->destinations->resolve($data->destination);

        return $this->impex->run(DeliverFlow::SLUG, [$data->destination, $data->window()], $trigger);
    }
}
