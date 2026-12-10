<?php

declare(strict_types=1);

use Dedoc\Scramble\ScrambleServiceProvider;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Workbench\App\Providers\WorkbenchServiceProvider;

/**
 * Boots Scramble and the workbench provider, which holds the one Scramble
 * configuration `composer client:generate` and this test both read.
 */
trait ExportsSpotlightOpenApi
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            ScrambleServiceProvider::class,
            WorkbenchServiceProvider::class,
        ];
    }
}

uses(ExportsSpotlightOpenApi::class);

const SPOTLIGHT_OPENAPI_REGENERATE = 'openapi.json is out of date: run `composer client:generate` and commit the result.';

/**
 * The committed document at the package root, as a string.
 */
function spotlightCommittedOpenApi(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/openapi.json');
}

/**
 * Export the document as `composer client:generate` does, into a temporary
 * file, and return its contents.
 */
function spotlightExportedOpenApi(): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'spotlight-openapi-');

    try {
        expect(Artisan::call('scramble:export', ['--path' => $path]))->toBe(0);

        return (string) file_get_contents($path);
    } finally {
        @unlink($path);
    }
}

/**
 * @return array<string, mixed>
 */
function spotlightDecodedOpenApi(?string $json = null): array
{
    /** @var array<string, mixed> $document */
    $document = json_decode($json ?? spotlightCommittedOpenApi(), true, flags: JSON_THROW_ON_ERROR);

    return $document;
}

/**
 * The value at a path of keys, or null when any key is missing.
 *
 * @param  array<array-key, mixed>  $data
 */
function spotlightDig(array $data, string ...$keys): mixed
{
    $value = $data;

    foreach ($keys as $key) {
        if (! is_array($value) || ! array_key_exists($key, $value)) {
            return null;
        }

        $value = $value[$key];
    }

    return $value;
}

/**
 * Follow a local `$ref` (`#/components/...`) to the value it names.
 *
 * @param  array<string, mixed>  $document
 * @return array<string, mixed>
 */
function spotlightOpenApiRef(array $document, string $ref): array
{
    $keys = array_map(
        fn (string $segment): string => str_replace(['~1', '~0'], ['/', '~'], $segment),
        explode('/', substr($ref, 2)),
    );

    return (array) spotlightDig($document, ...$keys);
}

/**
 * The component schemas a part of the document reaches through `$ref`s,
 * followed transitively.
 *
 * @param  array<string, mixed>  $document
 * @param  array<array-key, mixed>  $node
 * @param  array<string, true>  $seen
 * @return array<string, true>
 */
function spotlightReachedSchemas(array $document, array $node, array $seen = []): array
{
    foreach ($node as $key => $value) {
        if ($key === '$ref' && is_string($value) && ! isset($seen[$value])) {
            $seen[$value] = true;
            $seen = spotlightReachedSchemas($document, spotlightOpenApiRef($document, $value), $seen);
        } elseif (is_array($value)) {
            $seen = spotlightReachedSchemas($document, $value, $seen);
        }
    }

    return $seen;
}

/**
 * An operation of the committed document.
 *
 * @return array<string, mixed>
 */
function spotlightOperation(string $method, string $path): array
{
    return (array) spotlightDig(spotlightDecodedOpenApi(), 'paths', $path, $method);
}

/**
 * The schemas the responses of an operation with the given status reach.
 *
 * @return array<int, string>
 */
function spotlightResponseSchemas(string $method, string $path, string $status): array
{
    $document = spotlightDecodedOpenApi();
    $response = (array) spotlightDig(spotlightOperation($method, $path), 'responses', $status);

    if (isset($response['$ref']) && is_string($response['$ref'])) {
        $response = spotlightOpenApiRef($document, $response['$ref']);
    }

    $schema = spotlightDig($response, 'content', 'application/json', 'schema');

    return is_array($schema)
        ? array_map(strval(...), array_keys(spotlightReachedSchemas($document, ['schema' => $schema])))
        : [];
}

/**
 * The JSON body schema an operation takes, with a `$ref` followed.
 *
 * @return array<string, mixed>
 */
function spotlightRequestBody(string $method, string $path): array
{
    $schema = (array) spotlightDig(spotlightOperation($method, $path), 'requestBody', 'content', 'application/json', 'schema');

    if (isset($schema['$ref']) && is_string($schema['$ref'])) {
        $schema = spotlightOpenApiRef(spotlightDecodedOpenApi(), $schema['$ref']);
    }

    return $schema;
}

/**
 * Every operation of the committed document, as `METHOD /path`.
 *
 * @return array<int, string>
 */
function spotlightOperations(): array
{
    $operations = [];

    foreach ((array) spotlightDecodedOpenApi()['paths'] as $path => $item) {
        foreach (array_keys((array) $item) as $method) {
            if (in_array($method, ['get', 'put', 'post', 'patch', 'delete', 'head', 'options', 'trace'], true)) {
                $operations[] = strtoupper((string) $method).' '.$path;
            }
        }
    }

    sort($operations);

    return $operations;
}

/**
 * The document with each line of its strings left-trimmed: Scramble's lowest
 * supported release keeps the indent of a wrapped docblock line, which the
 * committed document (exported with the newest) does not.
 *
 * @param  array<array-key, mixed>  $document
 * @return array<array-key, mixed>
 */
function spotlightWithoutLineIndents(array $document): array
{
    array_walk_recursive($document, function (mixed &$value): void {
        if (is_string($value)) {
            $value = (string) preg_replace('/^[ \t]+/m', '', $value);
        }
    });

    return $document;
}

it('matches the committed openapi.json when exported again', function (): void {
    expect(spotlightWithoutLineIndents(spotlightDecodedOpenApi(spotlightExportedOpenApi())))
        ->toBe(spotlightWithoutLineIndents(spotlightDecodedOpenApi()), SPOTLIGHT_OPENAPI_REGENERATE);
});

it('exports byte-identical documents twice in a row', function (): void {
    expect(spotlightExportedOpenApi())->toBe(spotlightExportedOpenApi());
});

it('describes Spotlight 3.0.0 as an OpenAPI 3.1 document', function (): void {
    $document = spotlightDecodedOpenApi();
    $info = (array) $document['info'];

    expect((string) $document['openapi'])->toStartWith('3.1')
        ->and($info['version'])->toBe('3.0.0')
        ->and((string) $info['title'])->toContain('Spotlight');
});

it('serves every operation under the spotlight route prefix', function (): void {
    $servers = array_column((array) spotlightDecodedOpenApi()['servers'], 'url');

    expect($servers)->not->toBeEmpty();

    foreach ($servers as $url) {
        expect((string) $url)->toEndWith('/api/spotlight');
    }
});

it('has exactly the operations of criteria 31 and 32', function (): void {
    expect(spotlightOperations())->toBe([
        'GET /destinations',
        'GET /events',
        'GET /events/{event}',
        'POST /track',
        'POST /users/forget',
    ]);
});

/**
 * Whether a route is Spotlight's own, by its controller's namespace: never
 * by its `spotlight.` name or its path, since Keen serves
 * `spotlight.history.index` under the same prefix (D-034).
 */
function isSpotlightRoute(LaravelRoute $route): bool
{
    $controller = $route->getControllerClass();

    return is_string($controller) && str_starts_with($controller, 'RefactorCircus\\Spotlight\\');
}

it('has an operation for every Spotlight route', function (): void {
    $prefix = trim((string) config('spotlight.routes.prefix'), '/');
    $routes = [];

    /** @var LaravelRoute $route */
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = trim($route->uri(), '/');

        if (! isSpotlightRoute($route)) {
            continue;
        }

        expect($uri)->toStartWith($prefix.'/');

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $routes[] = $method.' '.substr($uri, strlen($prefix));
        }
    }

    sort($routes);

    expect($routes)->toBe(spotlightOperations());
});

it('leaves out the history route Keen serves under the prefix', function (): void {
    $history = Route::getRoutes()->getByName('spotlight.history.index');

    expect($history)->not->toBeNull()
        ->and(isSpotlightRoute($history))->toBeFalse()
        ->and(spotlightOperations())->not->toContain('GET /history');
});

it('answers each operation with its resource', function (string $method, string $path, string $status, string $schema): void {
    expect(spotlightResponseSchemas($method, $path, $status))->toContain('#/components/schemas/'.$schema);
})->with([
    'track' => ['post', '/track', '202', 'TrackedEventResource'],
    'events index' => ['get', '/events', '200', 'TrackedEventResource'],
    'events show' => ['get', '/events/{event}', '200', 'TrackedEventResource'],
    'destinations' => ['get', '/destinations', '200', 'DestinationResource'],
    'forget' => ['post', '/users/forget', '200', 'ForgottenUserResource'],
]);

it('documents 401 and 403 on every read and the forget route', function (string $method, string $path): void {
    $responses = (array) spotlightDig(spotlightOperation($method, $path), 'responses');

    expect($responses)->toHaveKeys(['401', '403']);
})->with([
    ['get', '/events'],
    ['get', '/events/{event}'],
    ['get', '/destinations'],
    ['post', '/users/forget'],
]);

it('shows the uuid as the tracked event id, never the bigint', function (): void {
    $schema = spotlightOpenApiRef(spotlightDecodedOpenApi(), '#/components/schemas/TrackedEventResource');

    expect(array_keys((array) $schema['properties']))->toEqualCanonicalizing(['id', 'event', 'properties', 'user', 'context', 'occurred_at'])
        ->and(spotlightDig($schema, 'properties', 'id', 'type'))->toBe('string');
});

it('shows a destination without any config value', function (): void {
    $schema = spotlightOpenApiRef(spotlightDecodedOpenApi(), '#/components/schemas/DestinationResource');

    expect(array_keys((array) $schema['properties']))->toEqualCanonicalizing(['name', 'driver', 'events', 'cursor', 'behind', 'last_run']);
});

it('lists the events filters as query parameters', function (): void {
    $names = [];

    foreach ((array) (spotlightOperation('get', '/events')['parameters'] ?? []) as $parameter) {
        $parameter = (array) $parameter;

        if (($parameter['in'] ?? null) === 'query') {
            $names[] = (string) $parameter['name'];
        }
    }

    expect($names)->toContain('user', 'event', 'from', 'to', 'cursor', 'per_page')
        ->and(spotlightDig(spotlightOperation('get', '/events'), 'responses', '200', 'content', 'application/json', 'schema', 'properties', 'meta', 'properties'))
        ->toHaveKey('next_cursor');
});

it('caps per_page at 100', function (): void {
    $perPage = array_values(array_filter(
        (array) (spotlightOperation('get', '/events')['parameters'] ?? []),
        fn (mixed $parameter): bool => is_array($parameter) && ($parameter['name'] ?? null) === 'per_page',
    ));

    expect(spotlightDig((array) $perPage[0], 'schema', 'maximum'))->toBe(100);
});

it('takes an event, properties and a message_id when tracking', function (): void {
    $schema = spotlightRequestBody('post', '/track');

    expect(array_keys((array) $schema['properties']))->toEqualCanonicalizing(['event', 'properties', 'message_id'])
        ->and((array) $schema['required'])->toBe(['event'])
        ->and(spotlightDig($schema, 'properties', 'event', 'type'))->toBe('string')
        ->and(spotlightDig($schema, 'properties', 'event'))->not->toHaveKey('enum')
        ->and(spotlightDig($schema, 'properties', 'properties', 'type'))->toBe('object')
        ->and(spotlightDig($schema, 'properties', 'message_id', 'type'))->toBe('string');
});

it('takes the stored morph pair when forgetting a user', function (): void {
    $schema = spotlightRequestBody('post', '/users/forget');

    expect((array) $schema['required'])->toEqualCanonicalizing(['user_type', 'user_id']);
});

it('installs Scramble for development only', function (): void {
    /** @var array{require: array<string, string>, 'require-dev': array<string, string>} $composer */
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($composer['require-dev'])->toHaveKey('dedoc/scramble')
        ->and($composer['require'])->not->toHaveKey('dedoc/scramble');
});

it('exports the document with the client:generate script', function (): void {
    /** @var array{scripts: array<string, array<int, string>>} $composer */
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($composer['scripts'])->toHaveKey('client:generate')
        ->and($composer['scripts']['client:generate'])->toBe([
            '@php vendor/bin/testbench scramble:export --path=openapi.json',
            'npm --prefix client ci',
            'npm --prefix client run generate',
        ]);
});

it('holds no machine-specific value', function (): void {
    $json = spotlightCommittedOpenApi();
    $root = dirname(__DIR__, 2);

    expect($json)->not->toContain($root)
        ->not->toContain('base64:')
        ->not->toContain('file://')
        ->not->toMatch('#/(Users|home|private|tmp|var/folders)/#');
});
