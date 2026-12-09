<?php

declare(strict_types=1);

use RefactorCircus\Spotlight\Spotlight;

it('resolves the singleton', function () {
    expect(app(Spotlight::class))->toBeInstanceOf(Spotlight::class);
});

it('returns the same instance from the container', function () {
    expect(app(Spotlight::class))->toBe(app(Spotlight::class));
});

it('merges the package config', function () {
    expect(config('spotlight.placeholder'))->toBe('default');
});

it('registers the artisan command', function () {
    $this->artisan('spotlight:placeholder')
        ->expectsOutputToContain('Spotlight placeholder command executed.')
        ->assertSuccessful();
});
