<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgottenActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Policies\TrackedEventPolicy;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use Workbench\App\Models\User;

/*
 * POST {prefix}/users/forget (criterion 32): runs ForgetUserAction, whose
 * behaviour ForgetUserActionTest covers; here only the wiring.
 */

function forgetter(): User
{
    $user = Capture::user();

    FakePermissions::install()->grant($user, TrackedEventPolicy::FORGET);

    return $user;
}

it('forgets the user and answers with what it did', function (): void {
    Destinations::configure(['audit-log' => ['driver' => 'log', 'channel' => 'stack']]);

    $forgotten = Capture::user();
    TrackedEventModel::factory()->forUser($forgotten)->count(3)->create();
    $kept = TrackedEventModel::factory()->create();

    $this->actingAs(forgetter())->postJson(route('spotlight.users.forget'), [
        'user_type' => $forgotten->getMorphClass(),
        'user_id' => (string) $forgotten->getKey(),
    ])
        ->assertOk()
        ->assertExactJson(['data' => [
            'user_type' => $forgotten->getMorphClass(),
            'user_id' => (string) $forgotten->getKey(),
            'deleted' => 3,
            'destinations' => ['audit-log' => 'not supported'],
        ]]);

    expect(TrackedEventModel::query()->pluck('uuid')->all())->toBe([$kept->uuid]);
});

it('accepts a numeric user_id as the key it is stored under', function (): void {
    $forgotten = Capture::user();
    TrackedEventModel::factory()->forUser($forgotten)->create();

    $this->actingAs(forgetter())->postJson(route('spotlight.users.forget'), [
        'user_type' => $forgotten->getMorphClass(),
        'user_id' => $forgotten->getKey(),
    ])
        ->assertOk()
        ->assertJsonPath('data.deleted', 1)
        ->assertJsonPath('data.destinations', []);

    expect(TrackedEventModel::query()->count())->toBe(0);
});

it('validates with the action data rules', function (): void {
    $this->actingAs(forgetter())->postJson(route('spotlight.users.forget'), ['user_type' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['user_type', 'user_id']);
});

it('answers an unknown destination driver with its message and deletes nothing', function (): void {
    Destinations::configure(['broken' => ['driver' => 'carrier-pigeon']]);

    $forgotten = Capture::user();
    TrackedEventModel::factory()->forUser($forgotten)->create();

    $this->actingAs(forgetter())->postJson(route('spotlight.users.forget'), [
        'user_type' => $forgotten->getMorphClass(),
        'user_id' => (string) $forgotten->getKey(),
    ])
        ->assertNotFound()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, '[broken]'));

    expect(TrackedEventModel::query()->count())->toBe(1);
});

it('runs the audited forget action', function (): void {
    Event::fake([UserForgottenActionEvent::class]);

    $this->actingAs(forgetter())->postJson(route('spotlight.users.forget'), ['user_type' => 'user', 'user_id' => '7'])->assertOk();

    Event::assertDispatched(UserForgottenActionEvent::class);
});
