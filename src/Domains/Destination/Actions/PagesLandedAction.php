<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use RefactorCircus\Spotlight\Domains\Destination\Services\InFlightPages;

/**
 * Whether the page attempts that were being made when a user was forgotten
 * are over. An Impex action, so a replayed drive reads the same answer back.
 */
final class PagesLandedAction
{
    public function __construct(private readonly InFlightPages $pages) {}

    /**
     * @param  array<string, int>  $attempts  attempt numbers by step id
     */
    public function execute(array $attempts): bool
    {
        return $this->pages->over($attempts);
    }
}
