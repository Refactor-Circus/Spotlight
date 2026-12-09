<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Enums;

/**
 * The Segment e-commerce v2 event names, so a shop's events read the same in
 * every analytics tool. Each case is the studly form of its value.
 */
enum TrackedEventName: string
{
    case ProductsSearched = 'Products Searched';
    case ProductListViewed = 'Product List Viewed';
    case ProductListFiltered = 'Product List Filtered';
    case PromotionViewed = 'Promotion Viewed';
    case PromotionClicked = 'Promotion Clicked';
    case ProductClicked = 'Product Clicked';
    case ProductViewed = 'Product Viewed';
    case ProductAdded = 'Product Added';
    case ProductRemoved = 'Product Removed';
    case CartViewed = 'Cart Viewed';
    case CheckoutStarted = 'Checkout Started';
    case CheckoutStepViewed = 'Checkout Step Viewed';
    case CheckoutStepCompleted = 'Checkout Step Completed';
    case PaymentInfoEntered = 'Payment Info Entered';
    case OrderCompleted = 'Order Completed';
    case OrderUpdated = 'Order Updated';
    case OrderRefunded = 'Order Refunded';
    case OrderCancelled = 'Order Cancelled';
    case CouponEntered = 'Coupon Entered';
    case CouponApplied = 'Coupon Applied';
    case CouponDenied = 'Coupon Denied';
    case CouponRemoved = 'Coupon Removed';
    case ProductAddedToWishlist = 'Product Added to Wishlist';
    case ProductRemovedFromWishlist = 'Product Removed from Wishlist';
    case WishlistProductAddedToCart = 'Wishlist Product Added to Cart';
    case ProductShared = 'Product Shared';
    case CartShared = 'Cart Shared';
    case ProductReviewed = 'Product Reviewed';
}
