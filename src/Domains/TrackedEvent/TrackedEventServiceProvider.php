<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent;

use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The TrackedEvent domain: capturing events as they are dispatched,
 * recording them, and reading, pruning and forgetting what is stored.
 */
final class TrackedEventServiceProvider extends ServiceProvider {}
