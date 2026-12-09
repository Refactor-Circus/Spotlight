<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Polycart;

use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartCreatedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartSharedActionEvent;

/**
 * A host's properties resolver for mapped Polycart events, usable as an
 * invokable class or as a [class, method] pair. Its `coupon_code` must be
 * redacted before it is stored.
 */
final class CartProperties
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(CartCreatedActionEvent $event): array
    {
        return [
            'cart_id' => $event->cart->id,
            'type' => $event->cart->type,
            'label' => $event->cart->label,
            'coupon_code' => $event->cart->couponCode,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function shared(CartSharedActionEvent $event): array
    {
        return ['cart_id' => $event->cart->id, 'share_token' => 'tok_'.$event->cart->id];
    }
}
