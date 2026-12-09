<?php

declare(strict_types=1);

use RefactorCircus\Spotlight\Domains\TrackedEvent\Support\Redactor;
use RefactorCircus\Spotlight\Enums\TrackedEventName;

/*
 * Redaction (criterion 10): keys naming a secret are dropped at any depth,
 * matched case-insensitively on the key's words, with the short words
 * matched whole and the longer ones as substrings; values that are neither
 * scalars nor arrays become their type; levels beyond max_depth are dropped.
 */

it('drops a key that names a secret', function (string $key): void {
    expect((new Redactor)->redact([$key => 'hunter2', 'kept' => 1]))->toBe(['kept' => 1]);
})->with([
    'password',
    'Password',
    'user_password',
    'passwordConfirmation',
    'access_token',
    'accessToken',
    'X-Auth-Token',
    'refresh-token',
    'tokens',
    'client_secret',
    'SECRET',
    'discountCode',
    'coupon_code',
    'code',
    'CVV',
    'card_cvc',
    'card_number',
    'cardNumber',
    'CardNumber',
    'cardnumber',
    'pan',
    'card-pan',
    'PAN',
    'iban',
    'credentials',
    'Authorization',
    'api_key',
    'apiKey',
    'X-API-Key',
    'private_key',
    'privateKey',
    'ssn',
    'customerSSN',
]);

it('keeps a key that only looks like a short secret word', function (string $key): void {
    expect((new Redactor)->redact([$key => 'value']))->toBe([$key => 'value']);
})->with([
    'company',
    'expand',
    'postcode',
    'zipcode',
    'barcode',
    'panel',
    'span',
    'codex',
    'cvvs',
    'ssns',
    'email',
    'product_id',
]);

it('drops secrets at any depth, in maps and lists', function (): void {
    $properties = [
        'order' => [
            'id' => 'ord_1',
            'payment' => ['card_number' => '4111111111111111', 'brand' => 'visa'],
            'items' => [
                ['sku' => 'A-1', 'apiKey' => 'k'],
                ['sku' => 'B-2'],
            ],
        ],
        'tags' => ['new', 'sale'],
    ];

    expect((new Redactor)->redact($properties))->toBe([
        'order' => [
            'id' => 'ord_1',
            'payment' => ['brand' => 'visa'],
            'items' => [
                ['sku' => 'A-1'],
                ['sku' => 'B-2'],
            ],
        ],
        'tags' => ['new', 'sale'],
    ]);
});

it('drops a whole secret key even when its value is a map', function (): void {
    expect((new Redactor)->redact(['credentials' => ['user' => 'a', 'pass' => 'b'], 'kept' => true]))
        ->toBe(['kept' => true]);
});

it('drops the configured keys too, on whole words', function (): void {
    $redactor = new Redactor(keys: ['email', 'Phone_Number']);

    expect($redactor->redact([
        'email' => 'a@example.com',
        'customerEmail' => 'b@example.com',
        'billing-email' => 'c@example.com',
        'phoneNumber' => '555',
        'emails_sent' => 3,
        'phone' => 'kept: only part of the configured key',
    ]))->toBe([
        'emails_sent' => 3,
        'phone' => 'kept: only part of the configured key',
    ]);
});

it('stores the type of a value that is neither a scalar nor an array', function (): void {
    $redactor = new Redactor;

    expect($redactor->redact([
        'at' => new DateTimeImmutable('2026-12-09'),
        'callback' => fn (): int => 1,
        'name' => TrackedEventName::OrderCompleted,
        'object' => new stdClass,
        'nested' => ['when' => new DateTimeImmutable('2026-12-09')],
        'count' => 3,
        'price' => 9.99,
        'paid' => false,
        'note' => null,
    ]))->toBe([
        'at' => DateTimeImmutable::class,
        'callback' => Closure::class,
        'name' => TrackedEventName::class,
        'object' => stdClass::class,
        'nested' => ['when' => DateTimeImmutable::class],
        'count' => 3,
        'price' => 9.99,
        'paid' => false,
        'note' => null,
    ]);
});

it('drops the levels deeper than max_depth instead of storing them', function (): void {
    $properties = [
        'level1' => [
            'level2' => [
                'level3' => ['level4' => 'too deep'],
                'kept' => 'at depth 3',
            ],
        ],
        'top' => 'at depth 1',
    ];

    expect((new Redactor(maxDepth: 3))->redact($properties))->toBe([
        'level1' => [
            'level2' => [
                'level3' => [],
                'kept' => 'at depth 3',
            ],
        ],
        'top' => 'at depth 1',
    ])->and((new Redactor(maxDepth: 1))->redact($properties))->toBe([
        'level1' => [],
        'top' => 'at depth 1',
    ]);
});

it('splits a key into its snake, kebab and camel case words', function (string $key, array $words): void {
    expect(Redactor::words($key))->toBe($words);
})->with([
    ['access_token', ['access', 'token']],
    ['X-Auth-Token', ['x', 'auth', 'token']],
    ['discountCode', ['discount', 'code']],
    ['APIKey', ['api', 'key']],
    ['customerSSN', ['customer', 'ssn']],
    ['line2Address', ['line2', 'address']],
    ['company', ['company']],
]);
