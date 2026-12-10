<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Mcp\SpotlightServer;
use RefactorCircus\Spotlight\Testing\SpotlightFake;

/*
 * The bundled Boost skill (criterion 39). It is written with the
 * package-generate-skill approach: from the implementation, not from the
 * docs alone. So it is current when it names the whole public surface the
 * code exposes today (facade methods, fake assertions, config sections,
 * commands, MCP tools, publish tags) and names nothing the code lacks.
 */

const SPOTLIGHT_SKILL = 'resources/boost/skills/spotlight-development/SKILL.md';

function spotlightSkill(): string
{
    $contents = file_get_contents(dirname(__DIR__, 2).'/'.SPOTLIGHT_SKILL);

    expect($contents)->toBeString();

    return (string) $contents;
}

/**
 * The facade's static methods, from its `@method` lines.
 *
 * @return list<string>
 */
function spotlightFacadeMethods(): array
{
    preg_match_all('/@method\s+static\s+\S+\s+(\w+)\(/', (string) (new ReflectionClass(Spotlight::class))->getDocComment(), $methods);

    return array_values($methods[1]);
}

/**
 * The fake's assertions.
 *
 * @return list<string>
 */
function spotlightFakeAssertions(): array
{
    return array_values(array_filter(
        array_map(fn (ReflectionMethod $method): string => $method->getName(), (new ReflectionClass(SpotlightFake::class))->getMethods(ReflectionMethod::IS_PUBLIC)),
        fn (string $name): bool => str_starts_with($name, 'assert'),
    ));
}

it('exists with its Boost front matter', function (): void {
    expect(spotlightSkill())
        ->toStartWith("---\nname: spotlight-development\n")
        ->toContain('description:')
        ->toContain('license: MIT')
        ->toContain('## Workflow')
        ->toContain('## Examples')
        ->toContain('## Anti-patterns')
        ->not->toContain('placeholder');
});

it('names every facade method', function (string $method): void {
    expect(spotlightSkill())->toContain('Spotlight::'.$method.'(');
})->with(spotlightFacadeMethods());

it('names every fake assertion', function (string $assertion): void {
    expect(spotlightSkill())->toContain($assertion.'(');
})->with(spotlightFakeAssertions());

it('names every top-level config key', function (string $key): void {
    expect(spotlightSkill())->toContain('`spotlight.'.$key);
})->with(array_keys(require dirname(__DIR__, 2).'/config/spotlight.php'));

it('names every spotlight artisan command', function (): void {
    $commands = array_filter(array_keys(Artisan::all()), fn (string $command): bool => str_starts_with($command, 'spotlight:'));

    expect($commands)->not->toBeEmpty();

    foreach ($commands as $command) {
        expect(spotlightSkill())->toContain('php artisan '.$command);
    }
});

it('names every MCP tool', function (): void {
    foreach (SpotlightServer::TOOLS as $class) {
        $tool = app($class);

        expect($tool)->toBeInstanceOf(Tool::class)
            ->and(spotlightSkill())->toContain($tool->name());
    }
});

it('names the publish tags and the contracts a host implements', function (): void {
    expect(spotlightSkill())
        ->toContain('--tag="spotlight-config"')
        ->toContain('--tag="spotlight-migrations"')
        ->toContain('RefactorCircus\Spotlight\Contracts\Trackable')
        ->toContain('RefactorCircus\Spotlight\Concerns\TracksEvent')
        ->toContain('RefactorCircus\Spotlight\Enums\TrackedEventName')
        ->toContain('RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination')
        ->toContain('impex:tick');
});

it('names no facade method, assertion or command the code lacks', function (): void {
    $skill = spotlightSkill();

    preg_match_all('/Spotlight::(\w+)\(/', $skill, $calls);
    preg_match_all('/\b(assert[A-Z]\w+)\(/', $skill, $assertions);
    preg_match_all('/\bspotlight:[a-z-]+/', $skill, $commands);

    expect(array_values(array_diff(array_unique($calls[1]), spotlightFacadeMethods())))->toBe([])
        ->and(array_values(array_diff(array_unique($assertions[1]), spotlightFakeAssertions())))->toBe([])
        ->and(array_values(array_diff(array_unique($commands[0]), array_keys(Artisan::all()))))->toBe([]);
});

it('imports only classes that exist in its PHP examples', function (): void {
    preg_match_all('/```php\n(.*?)```/s', spotlightSkill(), $blocks);
    preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+\w+)?;/m', implode("\n", $blocks[1]), $imports);

    $missing = array_filter(
        array_unique($imports[1]),
        fn (string $class): bool => ! str_starts_with($class, 'App\\') && ! str_starts_with($class, 'RefactorCircus\\Polycart\\')
            && ! class_exists($class) && ! interface_exists($class) && ! trait_exists($class) && ! enum_exists($class),
    );

    expect(array_values($missing))->toBe([]);
});
