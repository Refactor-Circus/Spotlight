<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Console\Commands;

use Illuminate\Console\Command;

class SpotlightCommand extends Command
{
    /**
     * The command signature.
     */
    protected $signature = 'spotlight:placeholder';

    /**
     * The command description.
     */
    protected $description = 'Placeholder Artisan command shipped by the package spotlight.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->line('Spotlight placeholder command executed.');

        return self::SUCCESS;
    }
}
