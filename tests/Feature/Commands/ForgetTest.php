<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RefactorCircus\Spotlight\Domains\Destination\Transports\SegmentTransport;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use Workbench\App\Models\User;

/*
 * spotlight:forget (criterion 30): the command's wiring to ForgetUserAction,
 * whose behaviour ForgetUserActionTest covers.
 */

it('forgets the user and lists each destination, naming the unsupported ones', function (): void {
    Destinations::configure([
        'search' => ['driver' => 'elasticsearch', 'index' => 'tracked-events'],
        'logs' => ['driver' => 'log', 'channel' => 'null'],
    ]);
    Destinations::events(2, ['user_type' => 'admin', 'user_id' => '7']);
    $kept = Destinations::events(1, ['user_type' => 'admin', 'user_id' => '8'])->firstOrFail();

    $this->artisan('spotlight:forget', ['user' => '7', '--type' => 'admin'])
        ->expectsOutputToContain('Deleted 2 tracked events')
        ->expectsOutputToContain('search')
        ->expectsOutputToContain('logs')
        ->assertSuccessful()
        ->run();

    expect(TrackedEventModel::query()->pluck('uuid')->all())->toBe([$kept->uuid]);

    // Each destination's answer shares its name's line, and Laravel 13's
    // lowest release matches an output line once, so check the pairs whole.
    Artisan::call('spotlight:forget', ['user' => '7', '--type' => 'admin']);

    expect(Artisan::output())
        ->toMatch('/search\b.*\bforgotten/')
        ->toMatch('/logs\b.*\bnot supported/');
});

it('takes the user type from the default auth provider\'s model when --type is left out', function (): void {
    Destinations::configure([]);
    Destinations::events(1, ['user_type' => (new User)->getMorphClass(), 'user_id' => '7']);
    $other = Destinations::events(1, ['user_type' => 'admin', 'user_id' => '7'])->firstOrFail();

    $this->artisan('spotlight:forget', ['user' => '7'])
        ->expectsOutputToContain('Deleted 1 tracked event')
        ->assertSuccessful()
        ->run();

    expect(TrackedEventModel::query()->pluck('uuid')->all())->toBe([$other->uuid]);
});

it('warns that Segment forgets by user id alone, across user types', function (): void {
    Destinations::configure([
        'segment' => ['driver' => 'segment', 'regulations_token' => 'sgp_token', 'workspace' => 'acme'],
        'logs' => ['driver' => 'log', 'channel' => 'null'],
    ]);
    Http::fake([SegmentTransport::REGULATIONS_ENDPOINT => Http::response(['data' => []])]);

    $this->artisan('spotlight:forget', ['user' => '7', '--type' => 'admin'])
        ->expectsOutputToContain('[segment] names the user by id alone')
        ->doesntExpectOutputToContain('[logs] names the user by id alone')
        ->assertSuccessful()
        ->run();
});

it('gives no Segment warning when no Segment destination forgot the user', function (): void {
    Destinations::configure(['search' => ['driver' => 'elasticsearch', 'index' => 'tracked-events']]);

    $this->artisan('spotlight:forget', ['user' => '7', '--type' => 'admin'])
        ->doesntExpectOutputToContain('by id alone')
        ->assertSuccessful()
        ->run();
});

it('fails when a destination failed to forget', function (): void {
    Destinations::configure(['segment' => ['driver' => 'segment', 'regulations_token' => 'sgp_token', 'workspace' => 'acme']]);
    Http::fake([SegmentTransport::REGULATIONS_ENDPOINT => Http::response(['error' => 'down'], 503)]);

    $this->artisan('spotlight:forget', ['user' => '7', '--type' => 'user'])
        ->expectsOutputToContain('failed')
        ->assertFailed()
        ->run();
});

it('refuses a destination with an unknown driver and deletes nothing', function (): void {
    Destinations::configure(['bad' => ['driver' => 'carrier-pigeon']]);
    Destinations::events(1, ['user_type' => 'user', 'user_id' => '7']);

    $this->artisan('spotlight:forget', ['user' => '7', '--type' => 'user'])
        ->expectsOutputToContain('[bad]')
        ->assertFailed()
        ->run();

    expect(TrackedEventModel::query()->count())->toBe(1);
});
