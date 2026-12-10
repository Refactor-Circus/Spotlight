<?php

namespace Workbench\App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\Type;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Routing\Route;
use Illuminate\Support\ServiceProvider;
use RefactorCircus\Keystone\Http\Resources\JsonResource;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Spotlight\Domains\Destination\Http\Resources\DestinationResource;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Requests\StoreTrackedEventRequest;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Resources\ForgottenUserResource;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools\TrackSpotlightEventTool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Resources\TrackedEventResource;
use RefactorCircus\Spotlight\Http\Requests\Request;

/**
 * Configures Scramble, which exports Spotlight's JSON API as openapi.json.
 * `composer client:generate` (through testbench.yaml) and
 * tests/Feature/OpenApiTest.php both read this one configuration, so the
 * committed document and the staleness test cannot drift apart. Nothing in
 * src/ knows about Scramble.
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    /**
     * The API resources whose component schema is their own `schema()`, the
     * JSON Schema their MCP tools already declare as output.
     *
     * @var list<class-string<JsonResource>>
     */
    private const array RESOURCES = [
        DestinationResource::class,
        ForgottenUserResource::class,
        TrackedEventResource::class,
    ];

    /**
     * The request bodies whose component schema is the input schema of the
     * MCP tool that takes the same input, by form request: Scramble keys a
     * request body's component by its class name.
     *
     * @var array<class-string<Request>, class-string<Tool>>
     */
    private const array REQUESTS = [
        StoreTrackedEventRequest::class => TrackSpotlightEventTool::class,
    ];

    /**
     * Register services.
     */
    public function register(): void
    {
        // A fixed host, so the document holds nothing machine-specific.
        config(['app.url' => 'http://localhost']);

        // Read Spotlight's prefix once every provider has registered and
        // merged its config, whatever order the providers come in.
        $this->app->booting(function (): void {
            $prefix = config('spotlight.routes.prefix');

            config([
                // Paths relative to the prefix (/track, /events, ...), under
                // one server ending in it, so the document fits any host.
                'scramble.api_path' => is_string($prefix) ? trim($prefix, '/') : 'api/spotlight',
                // Always generate: a cached document could be stale.
                'scramble.cache.store' => null,
                'scramble.ui.title' => 'Spotlight',
                'scramble.info.version' => '1.0.0',
                'scramble.info.description' => 'The JSON API of Spotlight, the first-party product analytics of the Refactor Circus suite: track events from a client, read tracked events and destinations, and forget a user.',
            ]);
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        if (! class_exists(Scramble::class)) {
            return;
        }

        Scramble::configure()
            ->routes(fn (Route $route): bool => $this->isSpotlightRoute($route))
            ->withDocumentTransformers(function (OpenApi $openApi): void {
                $this->useResourceSchemas($openApi);
                $this->useRequestSchemas($openApi);
            });
    }

    /**
     * Document Spotlight's own routes under its prefix, told apart by their
     * controller's namespace: Keen serves `GET {prefix}/history`
     * (`spotlight.history.index`) under the same prefix and name, and
     * documents it itself (D-034).
     */
    private function isSpotlightRoute(Route $route): bool
    {
        $prefix = trim((string) config('spotlight.routes.prefix'), '/');
        $controller = $route->getControllerClass();

        return str_starts_with(trim($route->uri(), '/'), $prefix.'/')
            && is_string($controller)
            && str_starts_with($controller, 'RefactorCircus\\Spotlight\\');
    }

    /**
     * Scramble infers a resource's fields from its model, and the types it
     * finds depend on whether the tables exist in the database it reads.
     * Each resource declares its fields as JSON Schema already, for MCP: use
     * that, so the document is the same on every machine and matches the
     * tools' output schemas.
     */
    private function useResourceSchemas(OpenApi $openApi): void
    {
        $factory = new JsonSchemaTypeFactory;

        foreach (self::RESOURCES as $resource) {
            // Scramble names a resource's component by its class basename.
            $this->replaceSchema($openApi, class_basename($resource), $factory->object($resource::schema($factory))->toArray());
        }
    }

    /**
     * Scramble infers a request body from its rules, and the `/track` rules
     * read config: the allowlist (empty on a fresh install) comes out as an
     * enum of one empty string, and `properties` as a list of strings. Its
     * MCP tool declares the same input as JSON Schema: use that.
     */
    private function useRequestSchemas(OpenApi $openApi): void
    {
        $factory = new JsonSchemaTypeFactory;

        foreach (self::REQUESTS as $request => $tool) {
            $schema = $factory->object(app($tool)->schema($factory))->toArray();

            // Keep the form request's own docblock, which Scramble shows.
            $description = $openApi->components->hasSchema($request)
                ? $openApi->components->getSchema($request)->toArray()['description'] ?? null
                : null;

            $this->replaceSchema($openApi, $request, [
                ...(is_string($description) ? ['description' => $description] : []),
                ...$schema,
            ]);
        }
    }

    /**
     * Replace a component schema, when the document has it, with a JSON
     * Schema written out as is.
     *
     * @param  array<string, mixed>  $schema
     */
    private function replaceSchema(OpenApi $openApi, string $name, array $schema): void
    {
        if (! $openApi->components->hasSchema($name)) {
            return;
        }

        $openApi->components->addSchema($name, Schema::fromType(new class($schema) extends Type
        {
            /**
             * @param  array<string, mixed>  $schema
             */
            public function __construct(private readonly array $schema)
            {
                parent::__construct('object');
            }

            public function serializeAs31(): mixed
            {
                return $this->schema;
            }

            public function serializeAs32(): mixed
            {
                return $this->schema;
            }
        }));
    }
}
