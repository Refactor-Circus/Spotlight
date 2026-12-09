<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination;

use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The Destination domain: each configured destination as an Impex channel,
 * the scheduled delivery runs that drain tracked events to it, and the
 * cursor that records how far each one has got.
 */
final class DestinationServiceProvider extends ServiceProvider {}
