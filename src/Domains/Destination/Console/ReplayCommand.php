<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Console;

use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Impex\Domains\Flow\Exceptions\DisabledFlowException;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ReplayDestinationAction;
use RefactorCircus\Spotlight\Domains\Destination\Data\ReplayDestinationData;
use RefactorCircus\Spotlight\Exceptions\SpotlightException;

/**
 * `spotlight:replay`: send stored events to a destination again, through
 * ReplayDestinationAction, and print the Impex run id to follow it by.
 */
final class ReplayCommand extends Command
{
    protected $signature = 'spotlight:replay
        {destination : The destination, as named in spotlight.destinations}
        {--since= : Only events that occurred at or after this moment}
        {--until= : Only events that occurred at or before this moment}
        {--event= : Only events with this name, or a Prefix*}
        {--user= : Only events of the user with this key}';

    protected $description = 'Send stored tracked events to a destination again, without moving its cursor';

    public function handle(ReplayDestinationAction $action): int
    {
        try {
            $data = ReplayDestinationData::from([
                'destination' => $this->argument('destination'),
                'since' => $this->option('since'),
                'until' => $this->option('until'),
                'event' => $this->option('event'),
                'user' => $this->option('user'),
            ]);

            $run = $action->execute($data, RunTrigger::Command);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->components->error(sprintf('%s: %s', $field, implode(' ', $messages)));
            }

            return self::FAILURE;
        } catch (SpotlightException|DisabledFlowException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Started replay run [%s] for destination [%s].', $run->getKey(), $data->destination));

        return self::SUCCESS;
    }
}
