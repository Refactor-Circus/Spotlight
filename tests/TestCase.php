<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Passport\PassportServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\Impex\ImpexServiceProvider;
use RefactorCircus\Keen\KeenServiceProvider;
use RefactorCircus\Spotlight\SpotlightServiceProvider;
use RefactorCircus\Spotlight\Tests\Fixtures\RecordingStretchClient;
use RefactorCircus\Stretch\Domains\Connection\Contracts\ClientContract;
use ReflectionClass;
use RuntimeException;
use Workbench\App\Models\User;

abstract class TestCase extends Orchestra
{
    /**
     * The RSA key pair Passport signs and checks access tokens with, made
     * once per process (`passport:keys` writes one to storage/).
     *
     * @var array{private: string, public: string}|null
     */
    private static ?array $passportKeys = null;

    /**
     * Spotlight with Passport, whose `auth:api` guards its JSON API and
     * `POST /track` by default, laravel/mcp, Impex, which delivers, and
     * Keen, which audits the administrative actions and serves the history
     * (D-032).
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            PassportServiceProvider::class,
            McpServiceProvider::class,
            ImpexServiceProvider::class,
            KeenServiceProvider::class,
            SpotlightServiceProvider::class,
        ];
    }

    /**
     * Keep Keen from recording Spotlight's and Impex's actions, for a test
     * that counts queries: its audit entries are queries of their own. Keen
     * reads each package's `audit.enabled` on every action.
     */
    public function withoutAuditing(): static
    {
        $this->app?->make('config')->set([
            'spotlight.audit.enabled' => false,
            'impex.audit.enabled' => false,
        ]);

        return $this;
    }

    /**
     * Sign the user in as a host's browser is: to the session and, through
     * the Passport cookie, to the API's `api` guard (`auth:api`). A named
     * guard signs in to that guard alone.
     *
     * @param  string|null  $guard
     */
    public function be(Authenticatable $user, $guard = null): static
    {
        parent::be($user, $guard);

        if ($guard === null) {
            $this->app?->make(AuthFactory::class)->guard('api')->setUser($user);
        }

        return $this;
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('impex.cache.store', 'array');
        $app['config']->set('auth.providers.users.model', User::class);

        // Passport's install: the API's `auth:api` guard on the `passport`
        // driver, and the keys `passport:keys` would write.
        $keys = self::passportKeys();

        $app['config']->set('auth.guards.api', ['driver' => 'passport', 'provider' => 'users']);
        $app['config']->set('passport.private_key', $keys['private']);
        $app['config']->set('passport.public_key', $keys['public']);

        // Once every provider has registered and merged its config, so none
        // of them replaces these.
        $app->booted(function (Application $app): void {
            // Record inline; the queueing criteria turn this off themselves.
            $app['config']->set('spotlight.queue.sync', true);

            // No test reaches Segment or any other host: every request is
            // recorded for `Http::assertSent()`, none is stubbed, and one a
            // test has not stubbed with `Http::fake([...])` fails.
            Http::fake([]);
            Http::preventStrayRequests();

            // Nor Elasticsearch: Stretch's client records its calls instead.
            $app->instance(ClientContract::class, new RecordingStretchClient);
        });
    }

    protected function defineDatabaseMigrations(): void
    {
        // Laravel's own migrations give tracked events a real user to belong to.
        $this->loadLaravelMigrations();

        // Impex's runs, batches, channels and ledger, which delivery writes to.
        $impex = (string) (new ReflectionClass(ImpexServiceProvider::class))->getFileName();

        $this->loadMigrationsFrom(dirname($impex, 2).'/database/migrations');

        // Keen's audit tables, which the administrative actions write to.
        $keen = (string) (new ReflectionClass(KeenServiceProvider::class))->getFileName();

        $this->loadMigrationsFrom(dirname($keen, 2).'/database/migrations');
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
    }

    /**
     * @return array{private: string, public: string}
     */
    private static function passportKeys(): array
    {
        if (self::$passportKeys !== null) {
            return self::$passportKeys;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($key === false || $details === false || ! openssl_pkey_export($key, $private) || ! is_string($private) || ! is_string($details['key'] ?? null)) {
            throw new RuntimeException('Could not make an RSA key pair for Passport: '.openssl_error_string());
        }

        return self::$passportKeys = ['private' => $private, 'public' => $details['key']];
    }
}
