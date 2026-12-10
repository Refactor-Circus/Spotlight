<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use RefactorCircus\Spotlight\Enums\TrackedEventName;

it('is backed by strings', function (): void {
    expect((string) (new ReflectionEnum(TrackedEventName::class))->getBackingType())->toBe('string');
});

it('holds exactly the Segment e-commerce v2 event names, in order', function (): void {
    expect(array_map(fn (TrackedEventName $name): string => $name->value, TrackedEventName::cases()))->toBe([
        'Products Searched',
        'Product List Viewed',
        'Product List Filtered',
        'Promotion Viewed',
        'Promotion Clicked',
        'Product Clicked',
        'Product Viewed',
        'Product Added',
        'Product Removed',
        'Cart Viewed',
        'Checkout Started',
        'Checkout Step Viewed',
        'Checkout Step Completed',
        'Payment Info Entered',
        'Order Completed',
        'Order Updated',
        'Order Refunded',
        'Order Cancelled',
        'Coupon Entered',
        'Coupon Applied',
        'Coupon Denied',
        'Coupon Removed',
        'Product Added to Wishlist',
        'Product Removed from Wishlist',
        'Wishlist Product Added to Cart',
        'Product Shared',
        'Cart Shared',
        'Product Reviewed',
    ]);
});

it('has unique values', function (): void {
    $values = array_map(fn (TrackedEventName $name): string => $name->value, TrackedEventName::cases());

    expect($values)->toHaveCount(28)
        ->and(array_unique($values))->toHaveCount(28);
});

it('names every case for the studly form of its value', function (): void {
    foreach (TrackedEventName::cases() as $name) {
        expect($name->name)->toBe(Str::studly($name->value));
    }

    expect(TrackedEventName::OrderCompleted->value)->toBe('Order Completed')
        ->and(TrackedEventName::ProductAddedToWishlist->value)->toBe('Product Added to Wishlist');
});
