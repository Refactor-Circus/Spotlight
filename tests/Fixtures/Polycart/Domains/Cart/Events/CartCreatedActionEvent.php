<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events;

use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Cart;

/**
 * Shaped like Polycart's `CartCreatedActionEvent`: it carries the cart and
 * no user, and does not implement `Trackable`. Spotlight tracks it only when
 * `spotlight.events` maps it.
 */
final class CartCreatedActionEvent
{
    public function __construct(
        public Cart $cart,
    ) {}
}
