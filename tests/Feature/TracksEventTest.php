<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\ActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\ActorOrUserEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\CalendarEventEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\CheckoutCompletedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\Event;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\OrderShipped;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\PrivateActorEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\ProductViewedEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\PromotedActorEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Tracking\ProtectedActorEvent;

describe('trackAs()', function (): void {
    it('headlines the class basename without an ActionEvent suffix', function (): void {
        expect((new CheckoutCompletedActionEvent)->trackAs())->toBe('Checkout Completed');
    });

    it('headlines the class basename without an Event suffix', function (): void {
        expect((new ProductViewedEvent)->trackAs())->toBe('Product Viewed');
    });

    it('headlines a class basename that has no suffix', function (): void {
        expect((new OrderShipped)->trackAs())->toBe('Order Shipped');
    });

    it('removes only one trailing suffix', function (): void {
        expect((new CalendarEventEvent)->trackAs())->toBe('Calendar Event');
    });

    it('headlines the full basename when removing the suffix would leave nothing', function (): void {
        expect((new Event)->trackAs())->toBe('Event')
            ->and((new ActionEvent)->trackAs())->toBe('Action Event');
    });

    it('names an anonymous class without throwing', function (): void {
        $event = new class implements Trackable
        {
            use TracksEvent;
        };

        expect($event->trackAs())->toBeString()->not->toBe('');
    });
});

describe('trackProperties()', function (): void {
    it('is empty', function (): void {
        expect((new OrderShipped)->trackProperties())->toBe([]);
    });
});

describe('trackUser()', function (): void {
    it('takes a public actor that is Authenticatable first', function (): void {
        $actor = new GenericUser(['id' => 1]);
        $this->actingAs(new GenericUser(['id' => 3]));

        expect((new ActorOrUserEvent($actor, new GenericUser(['id' => 2])))->trackUser())->toBe($actor);
    });

    it('takes a public user that is Authenticatable when there is no actor', function (): void {
        $user = new GenericUser(['id' => 2]);
        $this->actingAs(new GenericUser(['id' => 3]));

        expect((new ActorOrUserEvent(null, $user))->trackUser())->toBe($user);
    });

    it('skips an actor that is not Authenticatable', function (): void {
        $user = new GenericUser(['id' => 2]);

        expect((new ActorOrUserEvent('someone', $user))->trackUser())->toBe($user)
            ->and((new ActorOrUserEvent(new stdClass, $user))->trackUser())->toBe($user);
    });

    it('skips a user that is not Authenticatable', function (): void {
        $signedIn = new GenericUser(['id' => 3]);
        $this->actingAs($signedIn);

        expect((new ActorOrUserEvent(null, 42))->trackUser())->toBe($signedIn);
    });

    it('falls back to the signed-in user', function (): void {
        $signedIn = new GenericUser(['id' => 3]);
        $this->actingAs($signedIn);

        expect((new ActorOrUserEvent)->trackUser())->toBe($signedIn)
            ->and((new OrderShipped)->trackUser())->toBe($signedIn);
    });

    it('is null for a guest when the event names no user', function (): void {
        expect((new ActorOrUserEvent)->trackUser())->toBeNull()
            ->and((new OrderShipped)->trackUser())->toBeNull();
    });

    it('ignores a private actor', function (): void {
        $hidden = new GenericUser(['id' => 1]);
        $user = new GenericUser(['id' => 2]);
        $event = new PrivateActorEvent($hidden, $user);

        expect($event->hiddenActor())->toBe($hidden)
            ->and($event->trackUser())->toBe($user)
            ->and((new PrivateActorEvent($hidden))->trackUser())->toBeNull();
    });

    it('ignores a protected actor', function (): void {
        $hidden = new GenericUser(['id' => 1]);
        $user = new GenericUser(['id' => 2]);
        $event = new ProtectedActorEvent($hidden, $user);

        expect($event->hiddenActor())->toBe($hidden)
            ->and($event->trackUser())->toBe($user)
            ->and((new ProtectedActorEvent($hidden))->trackUser())->toBeNull();
    });

    it('skips uninitialized typed properties without an error', function (): void {
        $event = (new ReflectionClass(PromotedActorEvent::class))->newInstanceWithoutConstructor();

        expect($event->trackUser())->toBeNull();

        $signedIn = new GenericUser(['id' => 3]);
        $this->actingAs($signedIn);

        expect($event->trackUser())->toBe($signedIn);

        $user = new GenericUser(['id' => 2]);
        $event->user = $user;

        expect($event->trackUser())->toBe($user);
    });
});
