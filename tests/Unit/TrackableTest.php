<?php

declare(strict_types=1);

use RefactorCircus\Spotlight\Contracts\Trackable;

it('is an interface that extends nothing', function (): void {
    $contract = new ReflectionClass(Trackable::class);

    expect($contract->isInterface())->toBeTrue()
        ->and($contract->getInterfaceNames())->toBe([]);
});

it('declares exactly trackAs, trackProperties and trackUser, without parameters', function (): void {
    $methods = [];

    foreach ((new ReflectionClass(Trackable::class))->getMethods() as $method) {
        $methods[$method->getName()] = [
            'parameters' => $method->getNumberOfParameters(),
            'returns' => (string) $method->getReturnType(),
            'public' => $method->isPublic(),
            'static' => $method->isStatic(),
        ];
    }

    expect($methods)->toBe([
        'trackAs' => ['parameters' => 0, 'returns' => 'string', 'public' => true, 'static' => false],
        'trackProperties' => ['parameters' => 0, 'returns' => 'array', 'public' => true, 'static' => false],
        'trackUser' => ['parameters' => 0, 'returns' => '?Illuminate\Contracts\Auth\Authenticatable', 'public' => true, 'static' => false],
    ]);
});

it('documents the properties as a string-keyed array', function (): void {
    $doc = (string) (new ReflectionMethod(Trackable::class, 'trackProperties'))->getDocComment();

    expect($doc)->toContain('@return array<string, mixed>');
});
