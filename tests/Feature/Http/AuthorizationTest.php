<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Keystone\Testing\FakeRoles;
use RefactorCircus\Spotlight\Domains\Destination\Policies\DestinationPolicy;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Policies\TrackedEventPolicy;
use RefactorCircus\Spotlight\SpotlightServiceProvider;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use Workbench\App\Models\User;

/*
 * Criterion 32: every read and the forget route is authorized by its
 * policy through Keystone authorization. A guest gets 401, a signed-in user
 * without the permission 403, one with it the answer. No permission is
 * granted to any role by default, since stored properties may hold PII.
 */

/**
 * Each guarded route: its name, method, the request it needs, the
 * permission it asks for and the status it answers with.
 *
 * @return array<string, array{0: string, 1: string, 2: Closure(): array<string, mixed>, 3: string, 4: int}>
 */
function guardedRoutes(): array
{
    return [
        'list events' => ['spotlight.events.index', 'GET', fn (): array => [], TrackedEventPolicy::VIEW, 200],
        'show event' => ['spotlight.events.show', 'GET', fn (): array => ['event' => TrackedEventModel::factory()->create()->uuid], TrackedEventPolicy::VIEW, 200],
        'list destinations' => ['spotlight.destinations.index', 'GET', fn (): array => [], DestinationPolicy::VIEW, 200],
        'forget a user' => ['spotlight.users.forget', 'POST', fn (): array => ['body' => ['user_type' => 'user', 'user_id' => '7']], TrackedEventPolicy::FORGET, 200],
    ];
}

/**
 * @param  array<string, mixed>  $input
 */
function callGuarded(mixed $test, string $route, string $method, array $input): TestResponse
{
    $body = (array) ($input['body'] ?? []);
    unset($input['body']);

    return $test->json($method, route($route, $input), $body);
}

it('answers a guest 401', function (string $route, string $method, Closure $input): void {
    callGuarded($this, $route, $method, $input())->assertUnauthorized();
})->with(guardedRoutes());

it('answers a signed-in user without the permission 403', function (string $route, string $method, Closure $input): void {
    $this->actingAs(Capture::user());

    callGuarded($this, $route, $method, $input())->assertForbidden();
})->with(guardedRoutes());

it('answers a user who holds only another Spotlight permission 403', function (string $route, string $method, Closure $input, string $permission): void {
    $user = Capture::user();
    $fake = FakePermissions::install();

    foreach ([TrackedEventPolicy::VIEW, DestinationPolicy::VIEW, TrackedEventPolicy::FORGET, SpotlightServiceProvider::AUDIT_VIEW] as $other) {
        if ($other !== $permission) {
            $fake->grant($user, $other);
        }
    }

    $this->actingAs($user);

    callGuarded($this, $route, $method, $input())->assertForbidden();
})->with(guardedRoutes());

it('answers a user with the permission', function (string $route, string $method, Closure $input, string $permission, int $status): void {
    $user = Capture::user();
    FakePermissions::install()->grant($user, $permission);

    $this->actingAs($user);

    callGuarded($this, $route, $method, $input())->assertStatus($status);
})->with(guardedRoutes());

it('refuses the user filter to a user without the permission, even for their own events', function (): void {
    $user = Capture::user();
    TrackedEventModel::factory()->forUser($user)->create();

    $this->actingAs($user)
        ->getJson(route('spotlight.events.index', ['user' => (string) $user->getKey()]))
        ->assertForbidden();

    $own = TrackedEventModel::factory()->forUser($user)->create();

    $this->actingAs($user)
        ->getJson(route('spotlight.events.show', ['event' => $own->uuid]))
        ->assertForbidden();
});

it('defines its permissions for role stores and grants none to any role by default', function (): void {
    $defined = array_filter(
        app(Abilities::class)->all(),
        fn (string $ability): bool => str_starts_with($ability, 'spotlight.'),
        ARRAY_FILTER_USE_KEY,
    );

    expect(array_keys($defined))->toEqualCanonicalizing([
        SpotlightServiceProvider::AUDIT_VIEW,
        DestinationPolicy::VIEW,
        TrackedEventPolicy::VIEW,
        TrackedEventPolicy::FORGET,
    ]);

    foreach ($defined as $ability) {
        expect($ability['grantTo'])->toBe([])
            ->and($ability['description'])->not->toBe('');
    }
});

it('leaves an admin role a role store seeds without any Spotlight permission', function (): void {
    $user = Capture::user();

    // A role store seeds each default role with the abilities granted to it.
    $roles = FakeRoles::install();
    FakePermissions::install();

    foreach (['admin', 'member'] as $role) {
        $seeded = array_keys(array_filter(app(Abilities::class)->all(), fn (array $ability): bool => in_array($role, $ability['grantTo'], true)));
        $roles->define($role, array_values($seeded));
        $roles->assign($user, $role);
    }

    $this->actingAs($user);

    foreach (['spotlight.events.index', 'spotlight.destinations.index'] as $route) {
        $this->getJson(route($route))->assertForbidden();
    }
});

it('keeps the forget permission apart from the read one', function (): void {
    $user = Capture::user();
    FakePermissions::install()->grant($user, TrackedEventPolicy::VIEW);

    expect(Gate::forUser($user)->allows('forget', TrackedEventModel::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('viewAny', TrackedEventModel::class))->toBeTrue();
});

/**
 * A user for whom the Gate itself grants everything, as some hosts do.
 */
function gateAdmin(): User
{
    $user = Capture::user();

    Gate::before(fn (User $who): ?bool => $who->is($user) ? true : null);

    return $user;
}

it('asks the Gate when no role store is installed', function (): void {
    $this->actingAs(gateAdmin())->getJson(route('spotlight.events.index'))->assertOk();
});
