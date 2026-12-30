<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Spotlight\Domains\Destination\Transports\SegmentTransport;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ForgetUserAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgetUserData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgottenUser;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgettingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgottenActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Spotlight as SpotlightEntryPoint;
use RefactorCircus\Spotlight\Support\Tables;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use RefactorCircus\Spotlight\Tests\Fixtures\RecordingStretchClient;
use RefactorCircus\Stretch\Domains\Connection\Contracts\ClientContract;
use RefactorCircus\Stretch\Exceptions\StretchException;

/*
 * ForgetUserAction (criterion 30, D-017): it deletes every tracked event of
 * one user, in chunks, then asks each destination whose transport can forget
 * to forget them, through the destination's Impex channel so the request is
 * in the ledger. The others are listed as not supported.
 */

function forgetUser(string $userType, string $userId): ForgottenUser
{
    return app(ForgetUserAction::class)->execute(new ForgetUserData(userType: $userType, userId: $userId));
}

function forgetStretch(): RecordingStretchClient
{
    $client = app(ClientContract::class);

    assert($client instanceof RecordingStretchClient);

    return $client;
}

it('deletes every tracked event of the user and nothing else', function (): void {
    Destinations::configure([]);
    Destinations::events(3, ['user_type' => 'user', 'user_id' => '7']);
    $otherUser = Destinations::events(1, ['user_type' => 'user', 'user_id' => '8'])->firstOrFail();
    $otherType = Destinations::events(1, ['user_type' => 'admin', 'user_id' => '7'])->firstOrFail();

    $result = forgetUser('user', '7');

    expect($result->deleted)->toBe(3)
        ->and($result->userType)->toBe('user')
        ->and($result->userId)->toBe('7')
        ->and($result->destinations)->toBe([])
        ->and(TrackedEventModel::query()->orderBy('id')->pluck('uuid')->all())->toBe([$otherUser->uuid, $otherType->uuid]);
});

it('deletes in chunks', function (): void {
    $this->withoutAuditing();
    Destinations::configure([]);
    $rows = array_map(fn (int $i): array => [
        'uuid' => (string) Str::uuid7(),
        'user_type' => 'user',
        'user_id' => '7',
        'event' => 'Order Completed',
        'properties' => '{}',
        'context' => '{}',
        'occurred_at' => now()->format('Y-m-d H:i:s'),
        'created_at' => now()->format('Y-m-d H:i:s'),
    ], range(1, 2100));

    foreach (array_chunk($rows, 200) as $chunk) {
        Tables::db()->table(Tables::name('tracked_events'))->insert($chunk);
    }

    $table = Tables::name('tracked_events');
    $deletes = [];

    DB::listen(function (QueryExecuted $query) use ($table, &$deletes): void {
        if (str_starts_with(strtolower($query->sql), 'delete') && str_contains($query->sql, $table)) {
            $deletes[] = $query->sql;
        }
    });

    expect(forgetUser('user', '7')->deleted)->toBe(2100)
        ->and(TrackedEventModel::query()->count())->toBe(0)
        ->and(count($deletes))->toBeGreaterThanOrEqual(3);

    foreach ($deletes as $sql) {
        expect($sql)->toContain('limit 1000');
    }
});

it('asks Elasticsearch to delete the user\'s documents by userType and userId, recorded in the ledger', function (): void {
    Destinations::configure(['search' => ['driver' => 'elasticsearch', 'index' => 'tracked-events']]);
    Destinations::events(2, ['user_type' => 'user', 'user_id' => '7']);
    forgetStretch()->respond('deleteByQuery', ['deleted' => 2, 'failures' => []]);

    $result = forgetUser('user', '7');

    $calls = forgetStretch()->calls('deleteByQuery');
    $ledger = Destinations::ledger('search');

    expect($result->destinations)->toBe(['search' => ForgottenUser::FORGOTTEN])
        ->and($calls)->toHaveCount(1)
        ->and($calls[0][0]['index'])->toBe('tracked-events')
        ->and($calls[0][0]['body']['query'])->toBe(['bool' => ['filter' => [
            ['bool' => ['should' => [['terms' => ['userId' => ['7']]], ['terms' => ['userId.keyword' => ['7']]]], 'minimum_should_match' => 1]],
            ['bool' => ['should' => [['terms' => ['userType' => ['user']]], ['terms' => ['userType.keyword' => ['user']]]], 'minimum_should_match' => 1]],
        ]]])
        ->and($ledger)->toHaveCount(1)
        ->and($ledger[0]->transport)->toBe('elasticsearch')
        ->and($ledger[0]->endpoint)->toBe('elasticsearch://default/tracked-events/_delete_by_query')
        ->and($ledger[0]->error)->toBeNull();
});

it('marks Elasticsearch failed when the delete by query fails', function (array|Throwable $answer): void {
    Destinations::configure(['search' => ['driver' => 'elasticsearch', 'index' => 'tracked-events']]);
    forgetStretch()->respond('deleteByQuery', $answer);

    $result = forgetUser('user', '7');

    expect($result->destinations)->toBe(['search' => ForgottenUser::FAILED])
        ->and($result->failed())->toBe(['search'])
        ->and(Destinations::ledger('search'))->toHaveCount(1)
        ->and(Destinations::ledger('search')[0]->error)->not->toBeNull();
})->with([
    'shard failures' => [['deleted' => 0, 'failures' => [['shard' => 0, 'reason' => ['type' => 'search_phase_execution_exception']]]]],
    'a thrown exception' => [new StretchException('Delete by query failed: No alive nodes found in your cluster')],
]);

it('asks Segment to suppress and delete the user when regulations_token and workspace are set', function (): void {
    Destinations::configure(['segment' => [
        'driver' => 'segment',
        'write_key' => 'wk_forget',
        'regulations_token' => 'sgp_Regulations_Secret',
        'workspace' => 'acme',
    ]]);
    Http::fake([SegmentTransport::REGULATIONS_ENDPOINT => Http::response(['data' => ['regulateId' => 'r-1']])]);

    $result = forgetUser('user', '7');

    expect($result->destinations)->toBe(['segment' => ForgottenUser::FORGOTTEN]);

    Http::assertSent(fn (Request $request): bool => $request->url() === SegmentTransport::REGULATIONS_ENDPOINT
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer sgp_Regulations_Secret')
        && $request->data() === ['regulationType' => 'SUPPRESS_WITH_DELETE', 'subjectType' => 'USER_ID', 'subjectIds' => ['7']]);

    $ledger = Destinations::ledger('segment');

    expect($ledger)->toHaveCount(1)
        ->and($ledger[0]->endpoint)->toBe(SegmentTransport::REGULATIONS_ENDPOINT)
        ->and($ledger[0]->status_code)->toBe(200)
        ->and(Destinations::rawLedger())->not->toContain('sgp_Regulations_Secret');
});

it('also names the user by their user_key attribute at Segment', function (): void {
    $user = Capture::user();
    Destinations::configure(['segment' => [
        'driver' => 'segment',
        'regulations_token' => 'sgp_token',
        'workspace' => 'acme',
        'user_key' => 'email',
    ]]);
    Http::fake([SegmentTransport::REGULATIONS_ENDPOINT => Http::response(['data' => []])]);

    forgetUser($user->getMorphClass(), (string) $user->getKey());

    Http::assertSent(fn (Request $request): bool => $request->data()['subjectIds'] === [$user->email, (string) $user->getKey()]);
});

it('never autoloads the user type to find a user_key at Segment, and names the stored key', function (): void {
    Destinations::configure(['segment' => [
        'driver' => 'segment',
        'regulations_token' => 'sgp_token',
        'workspace' => 'acme',
        'user_key' => 'email',
    ]]);
    Http::fake([SegmentTransport::REGULATIONS_ENDPOINT => Http::response(['data' => []])]);
    $requested = [];
    $spy = function (string $class) use (&$requested): void {
        $requested[] = $class;
    };
    spl_autoload_register($spy, prepend: true);

    try {
        forgetUser('Spotlight\Never\Loaded\UserModel', '7');
    } finally {
        spl_autoload_unregister($spy);
    }

    expect($requested)->not->toContain('Spotlight\Never\Loaded\UserModel');
    Http::assertSent(fn (Request $request): bool => $request->data()['subjectIds'] === ['7']);
});

it('marks Segment failed on a non-2xx answer and keeps the token out of the ledger', function (): void {
    Exceptions::fake();
    Destinations::configure(['segment' => ['driver' => 'segment', 'regulations_token' => 'sgp_Regulations_Secret', 'workspace' => 'acme']]);
    Http::fake([SegmentTransport::REGULATIONS_ENDPOINT => Http::response(['error' => 'bad token sgp_Regulations_Secret'], 401)]);

    $result = forgetUser('user', '7');

    expect($result->destinations)->toBe(['segment' => ForgottenUser::FAILED])
        ->and(Destinations::ledger('segment')[0]->status_code)->toBe(401)
        ->and(Destinations::rawLedger())->not->toContain('sgp_Regulations_Secret');
    Exceptions::assertNotReported(fn (Throwable $e): bool => str_contains($e->getMessage(), 'sgp_Regulations_Secret'));
});

it('lists destinations that cannot forget as not supported, and sends them nothing', function (array $destination): void {
    Destinations::configure(['target' => $destination]);
    Destinations::events(1, ['user_type' => 'user', 'user_id' => '7']);

    $result = forgetUser('user', '7');

    expect($result->deleted)->toBe(1)
        ->and($result->destinations)->toBe(['target' => ForgottenUser::NOT_SUPPORTED])
        ->and($result->unsupported())->toBe(['target'])
        ->and(Destinations::ledger('target'))->toBe([]);
    Http::assertNothingSent();
})->with([
    'log' => [['driver' => 'log', 'channel' => 'null']],
    'segment without a regulations_token' => [['driver' => 'segment', 'write_key' => 'wk', 'workspace' => 'acme']],
    'segment without a workspace' => [['driver' => 'segment', 'write_key' => 'wk', 'regulations_token' => 'sgp_token']],
]);

it('reports every destination in config order', function (): void {
    Destinations::configure([
        'search' => ['driver' => 'elasticsearch', 'index' => 'tracked-events'],
        'logs' => ['driver' => 'log', 'channel' => 'null'],
    ]);

    expect(forgetUser('user', '7')->destinations)->toBe([
        'search' => ForgottenUser::FORGOTTEN,
        'logs' => ForgottenUser::NOT_SUPPORTED,
    ]);
});

it('refuses a destination with an unknown driver before deleting anything', function (): void {
    Destinations::configure(['bad' => ['driver' => 'carrier-pigeon']]);
    Destinations::events(2, ['user_type' => 'user', 'user_id' => '7']);

    expect(fn (): ForgottenUser => forgetUser('user', '7'))->toThrow(UnknownDestinationException::class, '[bad]');

    expect(TrackedEventModel::query()->count())->toBe(2);
});

it('dispatches the forgetting and forgotten action events', function (): void {
    Destinations::configure([]);
    Destinations::events(2, ['user_type' => 'user', 'user_id' => '7']);
    Event::fake([UserForgettingActionEvent::class, UserForgottenActionEvent::class]);

    forgetUser('user', '7');

    Event::assertDispatched(UserForgettingActionEvent::class, fn (UserForgettingActionEvent $event): bool => $event->data->userType === 'user' && $event->data->userId === '7');
    Event::assertDispatched(UserForgottenActionEvent::class, fn (UserForgottenActionEvent $event): bool => $event->result->deleted === 2);
});

it('forgets a user through Spotlight::forget() by their stored morph pair (D-026)', function (int|string $userId): void {
    Destinations::configure(['logs' => ['driver' => 'log', 'channel' => 'null']]);
    Destinations::events(2, ['user_type' => 'user', 'user_id' => '7']);
    $kept = Destinations::events(1, ['user_type' => 'user', 'user_id' => '8'])->firstOrFail();

    $result = Spotlight::forget('user', $userId);

    expect($result)->toBeInstanceOf(ForgottenUser::class)
        ->and($result->deleted)->toBe(2)
        ->and($result->userType)->toBe('user')
        ->and($result->userId)->toBe('7')
        ->and($result->destinations)->toBe(['logs' => ForgottenUser::NOT_SUPPORTED])
        ->and(TrackedEventModel::query()->pluck('uuid')->all())->toBe([$kept->uuid]);
})->with([
    'an int key' => [7],
    'a string key' => ['7'],
]);

it('runs ForgetUserAction from Spotlight::forget(), dispatching its action events', function (): void {
    Destinations::configure([]);
    Event::fake([UserForgettingActionEvent::class, UserForgottenActionEvent::class]);

    app(SpotlightEntryPoint::class)->forget('admin', 'abc');

    Event::assertDispatched(UserForgettingActionEvent::class, fn (UserForgettingActionEvent $event): bool => $event->data->userType === 'admin' && $event->data->userId === 'abc');
    Event::assertDispatched(UserForgottenActionEvent::class);
});

it('validates the user named to Spotlight::forget()', function (): void {
    Destinations::configure([]);

    expect(fn (): ForgottenUser => Spotlight::forget('', 7))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('user_type'));
});

it('refuses an unknown destination from Spotlight::forget() before deleting anything', function (): void {
    Destinations::configure(['bad' => ['driver' => 'carrier-pigeon']]);
    Destinations::events(1, ['user_type' => 'user', 'user_id' => '7']);

    expect(fn (): ForgottenUser => Spotlight::forget('user', 7))->toThrow(UnknownDestinationException::class, '[bad]')
        ->and(TrackedEventModel::query()->count())->toBe(1);
});

it('documents forget() on the facade with the entry point\'s signature', function (): void {
    $docblock = (string) (new ReflectionClass(Spotlight::class))->getDocComment();

    expect($docblock)->toContain('@method static \RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgottenUser forget(string $userType, int|string $userId)');

    $method = new ReflectionMethod(SpotlightEntryPoint::class, 'forget');
    $parameters = $method->getParameters();

    expect($method->getNumberOfParameters())->toBe(2)
        ->and($parameters[0]->getName())->toBe('userType')
        ->and((string) $parameters[0]->getType())->toBe('string')
        ->and($parameters[1]->getName())->toBe('userId')
        ->and((string) $parameters[1]->getType())->toBe('string|int')
        ->and((string) $method->getReturnType())->toBe(ForgottenUser::class);
});

it('validates its input', function (array $input, string $field): void {
    expect(fn (): ForgetUserData => ForgetUserData::from(['user_type' => 'user', 'user_id' => '7', ...$input]))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey($field));
})->with([
    'no user type' => [['user_type' => ''], 'user_type'],
    'no user id' => [['user_id' => ''], 'user_id'],
]);
