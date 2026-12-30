<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Keystone\Testing\Arch;
use RefactorCircus\Spotlight\Domains\Destination\Actions\AdvanceCursorAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\CheckPagesAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ClaimWindowAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\DeliverPageAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ForgetAgainAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ListDestinationsAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\PageArrivedAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\PagesLandedAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\SendTrackedEventPageAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ListTrackedEventsAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ShowTrackedEventAction;
use RefactorCircus\Spotlight\Http\Requests\Request;
use RefactorCircus\Spotlight\Support\Tables;

const SPOTLIGHT_DOMAINS = __DIR__.'/../src/Domains';

/*
 * The Impex actions in Domains/Destination/Actions: plain classes whose
 * public execute() Impex calls as a flow step or batch item, so they are not
 * Keystone actions, have no handle() and dispatch no event pair
 * (docs/agent/standards-feedback.md, actions/actions-events).
 */
const SPOTLIGHT_IMPEX_ACTIONS = [
    ClaimWindowAction::class,
    AdvanceCursorAction::class,
    CheckPagesAction::class,
    DeliverPageAction::class,
    PageArrivedAction::class,
    PagesLandedAction::class,
    ForgetAgainAction::class,
    SendTrackedEventPageAction::class,
];

/*
 * Read actions query and return: no transaction and no events
 * (actions/actions-events, "Signatures").
 */
const SPOTLIGHT_READ_ACTIONS = [
    ShowTrackedEventAction::class,
    ListTrackedEventsAction::class,
    ListDestinationsAction::class,
];

/**
 * The action files, less the given classes.
 *
 * @param  list<class-string>  $except
 * @return list<string>
 */
function spotlightActionFiles(array $except = []): array
{
    return array_values(array_filter(
        (array) glob(SPOTLIGHT_DOMAINS.'/*/Actions/*.php'),
        fn (string $path): bool => ! in_array(basename($path, '.php'), array_map(class_basename(...), $except), true),
    ));
}

arch()->preset()->php();

// The preset scans every `RefactorCircus\` namespace, so it reaches Stretch's
// query cache trait, which hashes a cache key with sha1 (not a secret).
arch()->preset()->security()->ignoring('RefactorCircus\Stretch\Domains\Query\Concerns\IsCacheable');

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('RefactorCircus\Spotlight')
    ->toUseStrictTypes();

// Keen is required (D-031): it audits the administrative actions and serves
// the history. Guardian is not, so Spotlight never pulls SSO in.
arch('nothing uses Guardian, which Spotlight does not require')
    ->expect('RefactorCircus\Spotlight')
    ->not->toUse('RefactorCircus\Guardian');

arch('nothing uses Scramble, which only the workbench configures')
    ->expect('RefactorCircus\Spotlight')
    ->not->toUse('Dedoc\Scramble');

arch('actions are Keystone actions, but for the Impex actions')
    ->expect(fn (): array => array_values(array_filter(
        Arch::domainClasses('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Actions'),
        fn (string $action): bool => ! in_array($action, SPOTLIGHT_IMPEX_ACTIONS, true) && ! is_subclass_of($action, Action::class),
    )))
    ->toBeEmpty();

arch('actions take their input as Data objects, not arrays')
    ->expect(fn (): array => array_values(array_filter(
        array_map(function (string $action): ?string {
            foreach ((new ReflectionMethod($action, 'handle'))->getParameters() as $parameter) {
                $type = $parameter->getType();
                $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

                foreach ($types as $named) {
                    if ($named instanceof ReflectionNamedType && $named->getName() === 'array') {
                        return $action.'::handle($'.$parameter->getName().')';
                    }
                }
            }

            return null;
        }, array_values(array_diff(Arch::domainClasses('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Actions'), SPOTLIGHT_IMPEX_ACTIONS))),
    )))
    ->toBeEmpty();

arch('action input validates itself and is final readonly')
    ->expect(fn (): array => Arch::dataWithoutRules(Arch::domainClasses('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Data')))
    ->toBeEmpty();

arch('every mutating action dispatches a starting and a finished event')
    ->expect(fn (): array => Arch::actionEventGaps(spotlightActionFiles([...SPOTLIGHT_IMPEX_ACTIONS, ...SPOTLIGHT_READ_ACTIONS])))
    ->toBeEmpty();

// No exception is needed: PruneTrackedEventsAction deletes through
// pruneAll() and RecordTrackedEventAction's insertOrIgnore is in a
// transaction (both in docs/agent/standards-feedback.md), and the Impex
// actions write inside one too.
arch('actions write inside a transaction')
    ->expect(fn (): array => Arch::writesOutsideTransactions(spotlightActionFiles()))
    ->toBeEmpty();

arch('HTTP requests extend the base request and declare their own persist()')
    ->expect(fn (): array => array_values(array_filter(
        Arch::domainClasses('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Http/Requests'),
        fn (string $request): bool => ! is_subclass_of($request, Request::class)
            || (new ReflectionMethod($request, 'persist'))->getDeclaringClass()->getName() !== $request,
    )))
    ->toBeEmpty();

arch('requests validate with the Data rules and never call Data::from()')
    ->expect(fn (): array => array_values(array_filter(
        [...(array) glob(SPOTLIGHT_DOMAINS.'/*/Http/Requests/*.php'), ...(array) glob(SPOTLIGHT_DOMAINS.'/*/Mcp/Requests/*.php')],
        fn (string $path): bool => str_contains((string) file_get_contents($path), 'Data::from('),
    )))
    ->toBeEmpty();

arch('controllers make no database calls')
    ->expect(Arch::domainNamespaces('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Http/Controllers'))
    ->not->toUse([
        'Illuminate\Database',
        'Illuminate\Support\Facades\DB',
        Tables::class,
        ...Arch::domainNamespaces('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Models'),
    ]);

arch('models extend Model and are named for their entity')
    ->expect(Arch::domainNamespaces('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Models'))
    ->classes()
    ->toExtend(Model::class)
    ->toHaveSuffix('Model');

arch('every model fires an event for every lifecycle hook')
    ->expect(fn (): array => Arch::modelEventGaps(Arch::domainClasses('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Models')))
    ->toBeEmpty();

arch('every model has a policy in spotlight.policies')
    ->expect(fn (): array => Arch::modelsWithoutPolicies(
        Arch::domainClasses('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Models'),
        (require __DIR__.'/../config/spotlight.php')['policies'],
    ))
    ->toBeEmpty();

/*
 * A domain may use another's Contracts, Data and models, never its Services
 * or Support (architecture/dependencies); what several domains share lives
 * at the top level.
 */
foreach (array_map(basename(...), (array) glob(SPOTLIGHT_DOMAINS.'/*', GLOB_ONLYDIR)) as $spotlightDomain) {
    $spotlightOthers = array_values(array_diff(array_map(basename(...), (array) glob(SPOTLIGHT_DOMAINS.'/*', GLOB_ONLYDIR)), [$spotlightDomain]));

    arch("the {$spotlightDomain} domain keeps out of the other domains' Services and Support")
        ->expect('RefactorCircus\\Spotlight\\Domains\\'.$spotlightDomain)
        ->not->toUse([
            ...array_map(fn (string $other): string => 'RefactorCircus\\Spotlight\\Domains\\'.$other.'\\Services', $spotlightOthers),
            ...array_map(fn (string $other): string => 'RefactorCircus\\Spotlight\\Domains\\'.$other.'\\Support', $spotlightOthers),
        ]);
}

arch('resources beside the models serialize a model; any other payload is in Http/Resources')
    ->expect(fn (): array => array_values(array_filter(
        Arch::domainClasses('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Resources'),
        fn (string $resource): bool => preg_match('/@mixin\s+\S*Model\s/', (string) (new ReflectionClass($resource))->getDocComment()) !== 1,
    )))
    ->toBeEmpty();

arch('tables are named through Tables, never as literals')
    ->expect(fn (): array => Arch::literalTableNames(
        [...array_values(array_filter(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)))),
            fn (string $path): bool => str_ends_with($path, '.php') && ! str_ends_with(str_replace('\\', '/', $path), 'Support/Tables.php'),
        )), ...(array) glob(__DIR__.'/../database/migrations/*.php')],
        array_values(Tables::DEFAULTS),
    ))
    ->toBeEmpty();
