<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Cart;

/**
 * A mapped event that names its own `user`, who is tracked in place of the
 * signed-in user.
 */
final class CartSharedActionEvent
{
    public function __construct(
        public Cart $cart,
        public Authenticatable $user,
    ) {}
}
