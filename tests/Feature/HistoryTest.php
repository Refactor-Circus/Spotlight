<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Spotlight\Domains\Destination\Policies\DestinationPolicy;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Policies\TrackedEventPolicy;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Mcp\SpotlightServer;
use RefactorCircus\Spotlight\SpotlightServiceProvider;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use Workbench\App\Models\User;

/*
 * Spotlight's history (criterion 41, D-033). Spotlight serves Keen's
 * `GET {prefix}/history` (`spotlight.history.index`) in its route group and
 * Keen's `list-spotlight-history-tool` on its MCP server, each while its
 * `spotlight.keen.history.*` flag is on, and decides who may read it, with the rule its provider
 * hands to `Keen::authorizeHistory()`: a guest never, the whole history
 * with `spotlight.audit.view`, one record's history with `view` on the
 * record, or `viewAny` on its class once the record is gone.
 */

/**
 * A signed-in user holding the given permissions, and nothing else.
 */
function historyReader(string ...$permissions): User
{
    $user = Capture::user();
    $fake = FakePermissions::install();

    foreach ($permissions as $permission) {
        $fake->grant($user, $permission);
    }

    return $user;
}

/**
 * Record each Gate ability asked from here on, as `ability:subject`, where
 * the subject is `model` for an instance and the class for a class string.
 *
 * @return ArrayObject<int, string>
 */
function historyAbilitiesAsked(): ArrayObject
{
    /** @var ArrayObject<int, string> $asked */
    $asked = new ArrayObject;

    Gate::before(function (mixed $user, string $ability, array $arguments) use ($asked): ?bool {
        $subject = $arguments[0] ?? null;
        $asked[] = $ability.':'.(is_object($subject) ? 'model' : (is_string($subject) ? $subject : ''));

        return null;
    });

    return $asked;
}

/**
 * The history route for one record, by its stored morph type and key.
 */
function recordHistoryUrl(string $id): string
{
    return route('spotlight.history.index', [
        'subject_type' => (new TrackedEventModel)->getMorphClass(),
        'subject_id' => $id,
    ]);
}

// ------------------------------------------------------------- the rule

it('registers its rule with Keen from the provider\'s boot', function (): void {
    $source = (string) file_get_contents((string) (new ReflectionClass(SpotlightServiceProvider::class))->getFileName());

    expect(Keen::decidesHistory('spotlight'))->toBeTrue()
        ->and($source)->toContain("Keen::authorizeHistory('spotlight'");
});

it('defines spotlight.audit.view as it defines its other permissions, granted to no role', function (): void {
    $ability = app(Abilities::class)->all()[SpotlightServiceProvider::AUDIT_VIEW] ?? null;

    expect(SpotlightServiceProvider::AUDIT_VIEW)->toBe('spotlight.audit.view')
        ->and($ability)->not->toBeNull()
        ->and($ability['grantTo'] ?? null)->toBe([])
        ->and($ability['description'] ?? '')->not->toBe('');
});

it('refuses a guest even while Spotlight\'s authorization is off', function (): void {
    config()->set('spotlight.authorization.enabled', false);

    expect(Keen::allowsHistory('spotlight', null, null))->toBeFalse()
        ->and(Keen::allowsHistory('spotlight', null, TrackedEventModel::class))->toBeFalse()
        ->and(Keen::allowsHistory('spotlight', Capture::user(), null))->toBeTrue();
});

// ------------------------------------------------------------ the route

it('serves Keen\'s spotlight.history.index under the prefix, behind spotlight.routes.middleware', function (): void {
    $route = Route::getRoutes()->getByName('spotlight.history.index');

    expect($route)->not->toBeNull()
        ->and(route('spotlight.history.index', absolute: false))->toBe('/api/spotlight/history')
        ->and((string) $route?->getControllerClass())->not->toStartWith('RefactorCircus\\Spotlight\\')
        ->and($route?->gatherMiddleware())->toContain('api', 'auth:api');
});

it('offers Keen\'s history tool on its MCP server, once however often the context is built', function (): void {
    $server = new SpotlightServer(new FakeTransporter);
    $server->createContext();

    expect(spotlightHistoryTools($server))->toBe(['list-spotlight-history-tool']);
});

it('offers no history tool unless spotlight.keen.history.mcp is the boolean true', function (mixed $flag): void {
    config()->set('spotlight.keen.history.mcp', $flag);

    expect(spotlightHistoryTools(new SpotlightServer(new FakeTransporter)))->toBe([]);
})->with([false, 'true', 1, null]);

it('answers a guest 401', function (): void {
    $this->getJson(route('spotlight.history.index'))->assertUnauthorized();
    $this->getJson(recordHistoryUrl((string) TrackedEventModel::factory()->create()->getKey()))->assertUnauthorized();
});

it('answers a user without spotlight.audit.view 403, whatever other Spotlight permission they hold', function (): void {
    $this->actingAs(historyReader(TrackedEventPolicy::VIEW, DestinationPolicy::VIEW, TrackedEventPolicy::FORGET));

    $this->getJson(route('spotlight.history.index'))->assertForbidden();
});

it('answers a user with spotlight.audit.view the administrative entries, never recording or tracking', function (): void {
    $user = historyReader(SpotlightServiceProvider::AUDIT_VIEW);

    Spotlight::track('Report Exported', ['format' => 'csv'], $user);
    Spotlight::forget('user', '7');

    /** @var list<array{source: string, action: string}> $entries */
    $entries = $this->actingAs($user)
        ->getJson(route('spotlight.history.index'))
        ->assertOk()
        ->json('data');

    $actions = array_column($entries, 'action');

    expect(array_unique(array_column($entries, 'source')))->toBe(['spotlight'])
        ->and($actions)->toContain('user.forgotten')
        ->and(array_filter($actions, fn (string $action): bool => str_starts_with($action, 'tracked_event.') || str_starts_with($action, 'event.')))->toBe([]);
});

it('records nothing and serves no history while a query-counting test turns auditing off', function (): void {
    $user = historyReader(SpotlightServiceProvider::AUDIT_VIEW);

    $this->withoutAuditing();
    Spotlight::forget('user', '7');

    expect(Keen::audits('spotlight'))->toBeFalse();

    $this->actingAs($user)
        ->getJson(route('spotlight.history.index'))
        ->assertNotFound()
        ->assertJsonPath('message', 'Auditing is turned off for this package.');
});

// ----------------------------------------------------- one record's history

it('reads one record\'s history with view on the record', function (): void {
    $event = TrackedEventModel::factory()->create();
    $url = recordHistoryUrl((string) $event->getKey());

    $this->actingAs(historyReader())->getJson($url)->assertForbidden();

    $asked = historyAbilitiesAsked();

    $this->actingAs(historyReader(TrackedEventPolicy::VIEW))->getJson($url)->assertOk();

    expect($asked->getArrayCopy())->toContain('view:model');
});

it('reads a deleted record\'s history with viewAny on its class', function (): void {
    $url = recordHistoryUrl('999999');

    $this->actingAs(historyReader())->getJson($url)->assertForbidden();

    $asked = historyAbilitiesAsked();

    $this->actingAs(historyReader(TrackedEventPolicy::VIEW))->getJson($url)->assertOk();

    expect($asked->getArrayCopy())->toContain('viewAny:'.TrackedEventModel::class);
});

it('lets spotlight.audit.view read one record\'s history too', function (): void {
    $this->actingAs(historyReader(SpotlightServiceProvider::AUDIT_VIEW))
        ->getJson(recordHistoryUrl((string) TrackedEventModel::factory()->create()->getKey()))
        ->assertOk();
});
