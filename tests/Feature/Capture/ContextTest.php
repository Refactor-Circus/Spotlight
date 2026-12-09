<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Str;
use RefactorCircus\Keystone\Support\Surface;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Support\Correlation;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * Context (criterion 8, D-014, D-029): every stored event carries the surface,
 * the correlation id, the hashed session id while there is a session, the user agent,
 * the hashed ip only when `context.hash_ip` is on, the package that owns the
 * event class, and the event class. One test per key.
 */

beforeEach(function (): void {
    Capture::hostPackages();
});

/**
 * Capture one Trackable event and return the context it was stored with.
 *
 * @return array<string, mixed>
 */
function capturedContext(): array
{
    event(new ProductViewedEvent(Capture::user()));

    return Capture::rows()[0]->context;
}

it('stores the surface the event came through', function (): void {
    expect(capturedContext()['surface'])->toBe(app(Surface::class)->current());

    app(Surface::class)->using('mcp', function (): void {
        event(new ProductViewedEvent(Capture::user()));
    });

    expect(Capture::rows()[1]->context['surface'])->toBe('mcp');
});

it('stores the correlation id', function (): void {
    $context = capturedContext();

    expect($context['correlation_id'])->toBe(app(Correlation::class)->id())
        ->and(Str::isUuid($context['correlation_id']))->toBeTrue();
});

it('stores no session id when there is no session', function (): void {
    expect(capturedContext())->not->toHaveKey('session_id');
});

it('stores the session id as an HMAC keyed by the app key, never the raw id (D-029)', function (): void {
    $session = app('session')->driver();
    request()->setLaravelSession($session);

    $sessionId = capturedContext()['session_id'];

    expect($sessionId)->toBe(hash_hmac('sha256', $session->getId(), str_repeat('a', 32)))
        ->and($sessionId)->not->toBe($session->getId())
        ->and(Capture::raw())->not->toContain($session->getId());
});

it('stores the same session hash for every event of one session', function (): void {
    request()->setLaravelSession(app('session')->driver());

    event(new ProductViewedEvent(Capture::user()));
    Spotlight::track('Report Exported', [], Capture::user());

    [$first, $second] = Capture::rows();

    expect($first->context['session_id'])->toBe($second->context['session_id']);
});

it('stores no session id without an app key to hash it with', function (): void {
    $session = app('session')->driver();
    request()->setLaravelSession($session);
    config()->set('app.key', '');

    expect(capturedContext())->not->toHaveKey('session_id')
        ->and(Capture::raw())->not->toContain($session->getId());
});

it('stores the user agent', function (): void {
    request()->headers->set('User-Agent', 'SpotlightTest/1.0');

    expect(capturedContext()['user_agent'])->toBe('SpotlightTest/1.0');
});

it('stores no ip by default', function (): void {
    request()->server->set('REMOTE_ADDR', '203.0.113.7');

    $context = capturedContext();

    expect($context)->not->toHaveKey('ip')
        ->and(Capture::raw())->not->toContain('203.0.113.7');
});

it('stores the ip as an HMAC keyed by the app key when context.hash_ip is on, never the raw ip', function (): void {
    config()->set('spotlight.context.hash_ip', true);
    request()->server->set('REMOTE_ADDR', '203.0.113.7');

    $ip = capturedContext()['ip'];

    expect($ip)->toBe(hash_hmac('sha256', '203.0.113.7', str_repeat('a', 32)))
        ->and($ip)->not->toBe('203.0.113.7')
        ->and(Capture::raw())->not->toContain('203.0.113.7');

    // A different app key gives a different hash.
    config()->set('app.key', 'base64:'.base64_encode(str_repeat('b', 32)));
    event(new ProductViewedEvent(Capture::user()));

    expect(Capture::rows()[1]->context['ip'])->not->toBe($ip);
});

it('stores the Keystone package that owns the event class', function (): void {
    expect(capturedContext()['package'])->toBe('shop');
});

it('stores no package when no package owns the event class', function (): void {
    Capture::map([Login::class => 'Signed In']);

    event(new Login('web', Capture::user(), false));

    expect(Capture::rows()[0]->context)->not->toHaveKey('package');
});

it('stores the event class', function (): void {
    expect(capturedContext()['source_event'])->toBe(ProductViewedEvent::class);
});

it('builds the same context for Spotlight::track(), which has no event class', function (): void {
    request()->headers->set('User-Agent', 'SpotlightTest/1.0');

    Spotlight::track('Product Viewed', [], Capture::user());

    expect(Capture::rows()[0]->context)->toBe([
        'surface' => app(Surface::class)->current(),
        'correlation_id' => app(Correlation::class)->id(),
        'user_agent' => 'SpotlightTest/1.0',
    ]);
});
