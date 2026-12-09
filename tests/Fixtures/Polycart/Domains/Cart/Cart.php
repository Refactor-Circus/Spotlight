<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart;

/**
 * Stands in for Polycart's `CartModel`, which Spotlight does not require.
 */
final readonly class Cart
{
    public function __construct(
        public string $id,
        public string $type = 'default',
        public ?string $label = null,
        public ?string $couponCode = null,
    ) {}
}
