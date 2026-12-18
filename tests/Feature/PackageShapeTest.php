<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Server\Registrar;
use RefactorCircus\Keen\KeenServiceProvider;
use RefactorCircus\Keystone\Database\Tables as KeystoneTables;
use RefactorCircus\Keystone\Exceptions\PackageException;
use RefactorCircus\Keystone\Http\Requests\Request as KeystoneRequest;
use RefactorCircus\Keystone\Mcp\Requests\Request as KeystoneMcpRequest;
use RefactorCircus\Keystone\Mcp\Server as KeystoneServer;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Policies\Policy as KeystonePolicy;
use RefactorCircus\Spotlight\Domains\Destination\DestinationServiceProvider;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Policies\DestinationPolicy;
use RefactorCircus\Spotlight\Domains\DomainServiceProvider;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Policies\TrackedEventPolicy;
use RefactorCircus\Spotlight\Domains\TrackedEvent\TrackedEventServiceProvider;
use RefactorCircus\Spotlight\Exceptions\SpotlightException;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;
use RefactorCircus\Spotlight\Facades\Spotlight as SpotlightFacade;
use RefactorCircus\Spotlight\Http\Requests\Request;
use RefactorCircus\Spotlight\Mcp\Requests\Request as McpRequest;
use RefactorCircus\Spotlight\Mcp\SpotlightServer;
use RefactorCircus\Spotlight\Policies\Policy;
use RefactorCircus\Spotlight\Spotlight;
use RefactorCircus\Spotlight\SpotlightServiceProvider;
use RefactorCircus\Spotlight\Support\Tables;

/*
 * The package shape (criterion 2's wiring): the Keystone registration, the
 * domain providers, the tables, the policies and the shared bases every
 * domain builds on.
 */

it('registers with Keystone as the spotlight package', function (): void {
    $package = app(PackageRegistry::class)->get('spotlight');

    expect($package->key)->toBe('spotlight')
        ->and($package->label)->toBe('Spotlight')
        ->and($package->namespace)->toBe('RefactorCircus\\Spotlight')
        ->and($package->server)->toBe(SpotlightServer::class)
        ->and($package->owns(TrackedEventModel::class))->toBeTrue();
});

it('runs with Keen loaded and never guards against Keen being absent (D-032)', function (): void {
    $root = dirname(__DIR__, 2).'/src';
    $guards = [];

    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = (string) file_get_contents($file->getPathname());

        foreach (['NullAuditTrail', 'bound(Keen', 'bound(\\RefactorCircus\\Keen', 'class_exists(Keen', "class_exists('RefactorCircus\\\\Keen"] as $guard) {
            if (str_contains($source, $guard)) {
                $guards[] = substr($file->getPathname(), strlen($root) + 1).': '.$guard;
            }
        }
    }

    expect(app()->getProviders(KeenServiceProvider::class))->not->toBeEmpty()
        ->and($guards)->toBe([]);
});

it('registers the TrackedEvent and Destination providers through the domain provider', function (): void {
    expect(app()->getProviders(DomainServiceProvider::class))->not->toBeEmpty()
        ->and(app()->getProviders(TrackedEventServiceProvider::class))->not->toBeEmpty()
        ->and(app()->getProviders(DestinationServiceProvider::class))->not->toBeEmpty();
});

it('resolves one Spotlight through the container and the facade', function (): void {
    expect(app(Spotlight::class))->toBe(app(Spotlight::class))
        ->and(SpotlightFacade::getFacadeRoot())->toBe(app(Spotlight::class));
});

it('names its tables through Tables, on Keystone\'s Tables', function (): void {
    expect(is_subclass_of(Tables::class, KeystoneTables::class))->toBeTrue()
        ->and(Tables::DEFAULTS)->toBe([
            'tracked_events' => 'spotlight_tracked_events',
            'destination_cursors' => 'spotlight_destination_cursors',
        ]);

    config()->set('spotlight.tables.tracked_events', 'acme_tracked_events');

    expect(Tables::name('tracked_events'))->toBe('acme_tracked_events')
        ->and(Tables::name('destination_cursors'))->toBe('spotlight_destination_cursors');
});

it('keeps its tables on the configured connection', function (): void {
    expect(Tables::connection())->toBeNull();

    // A real connection, so the teardown's rollback can run on it.
    config()->set('database.connections.analytics', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    config()->set('spotlight.database.connection', 'analytics');

    expect(Tables::connection())->toBe('analytics')
        ->and(Tables::qualified('tracked_events'))->toBe('analytics.spotlight_tracked_events');
});

it('registers each model\'s policy from spotlight.policies', function (string $model, string $policy): void {
    expect(config('spotlight.policies')[$model] ?? null)->toBe($policy)
        ->and(Gate::getPolicyFor($model))->toBeInstanceOf($policy)
        ->and(is_subclass_of($policy, Policy::class))->toBeTrue();
})->with([
    [TrackedEventModel::class, TrackedEventPolicy::class],
    [DestinationCursorModel::class, DestinationPolicy::class],
]);

it('does not load its migrations: the host publishes them', function (): void {
    $migrations = realpath(dirname(__DIR__, 2).'/database/migrations');

    expect(array_map(realpath(...), app('migrator')->paths()))->not->toContain($migrations);
});

it('publishes its migrations and config', function (): void {
    $migrations = realpath(dirname(__DIR__, 2).'/database/migrations');
    $config = realpath(dirname(__DIR__, 2).'/config/spotlight.php');

    expect(array_map(realpath(...), array_keys(ServiceProvider::pathsToPublish(SpotlightServiceProvider::class, 'spotlight-migrations'))))->toBe([$migrations])
        ->and(ServiceProvider::pathsToPublish(SpotlightServiceProvider::class, 'spotlight-migrations'))->toContain(database_path('migrations'))
        ->and(glob($migrations.'/*.php'))->toHaveCount(1)
        ->and(array_map(realpath(...), array_keys(ServiceProvider::pathsToPublish(SpotlightServiceProvider::class, 'spotlight-config'))))->toBe([$config])
        ->and(array_map(realpath(...), array_keys(ServiceProvider::pathsToPublish(SpotlightServiceProvider::class, 'spotlight'))))->toBe([$config, $migrations]);
});

it('serves its MCP server over HTTP at mcp/spotlight, on Keystone\'s server', function (): void {
    expect(is_subclass_of(SpotlightServer::class, KeystoneServer::class))->toBeTrue()
        ->and(app(Registrar::class)->getWebServer('mcp/spotlight'))->not->toBeNull();
});

it('builds its requests and policies on Keystone\'s bases', function (string $base, string $keystone): void {
    $class = new ReflectionClass($base);

    expect($class->isAbstract())->toBeTrue()
        ->and($class->isSubclassOf($keystone))->toBeTrue();
})->with([
    'http request' => [Request::class, KeystoneRequest::class],
    'mcp request' => [McpRequest::class, KeystoneMcpRequest::class],
    'policy' => [Policy::class, KeystonePolicy::class],
]);

it('throws every exception from the abstract SpotlightException, on Keystone\'s PackageException', function (): void {
    expect((new ReflectionClass(SpotlightException::class))->isAbstract())->toBeTrue()
        ->and(is_subclass_of(SpotlightException::class, PackageException::class))->toBeTrue()
        ->and(is_subclass_of(UnknownDestinationException::class, SpotlightException::class))->toBeTrue()
        ->and((new ReflectionClass(UnknownDestinationException::class))->isFinal())->toBeTrue();
});

it('names the destination an UnknownDestinationException is about', function (): void {
    $missing = UnknownDestinationException::forDestination('warehouse');
    $badDriver = UnknownDestinationException::forDestination('segment', 'segmnet');

    expect($missing->destination)->toBe('warehouse')
        ->and($missing->driver)->toBeNull()
        ->and($missing->getMessage())->toContain('[warehouse]')
        ->and($badDriver->destination)->toBe('segment')
        ->and($badDriver->driver)->toBe('segmnet')
        ->and($badDriver->getMessage())->toContain('[segment]')
        ->and($badDriver->getMessage())->toContain('[segmnet]');
});

it('answers an UnknownDestinationException as JSON naming the destination', function (): void {
    $response = UnknownDestinationException::forDestination('warehouse')->render();

    expect($response->getStatusCode())->toBe(404)
        ->and(json_decode((string) $response->getContent(), true))->toBe([
            'message' => 'Spotlight has no destination [warehouse].',
        ]);
});
