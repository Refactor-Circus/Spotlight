<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight;

/**
 * Spotlight's public API and the `Spotlight` facade's target, bound as a
 * singleton.
 *
 * It stays thin: each method reads config and hands the work to the domain
 * that owns it (recording to the TrackedEvent domain, destinations and
 * delivery to the Destination domain). Every public method has a matching
 * `@method` line on the facade.
 */
final class Spotlight {}
