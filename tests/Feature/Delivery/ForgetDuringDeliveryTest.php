<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RefactorCircus\Impex\Domains\Flow\Models\FlowOverrideModel;
use RefactorCircus\Impex\Domains\Message\Actions\ReplayMessageAction;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\StepStatus;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Models\RunStepModel;
use RefactorCircus\Impex\Domains\Run\Services\Engine;
use RefactorCircus\Impex\Testing\Flows;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\PagesInFlight;
use RefactorCircus\Spotlight\Domains\Destination\Flows\ForgetAgainFlow;
use RefactorCircus\Spotlight\Domains\Destination\Flows\PageFlow;
use RefactorCircus\Spotlight\Domains\Destination\Services\InFlightPages;
use RefactorCircus\Spotlight\Domains\Destination\Transports\SegmentTransport;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgottenUser;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Delivery;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;

/*
 * Forgetting a user while pages with their events wait, are being sent or
 * have failed: no attempt begun afterwards carries their events, everybody
 * else's still go once and in order, and an attempt already on its way is
 * followed by a second request to forget.
 */

beforeEach(function (): void {
    config()->set('queue.default', 'sync');
    config()->set('spotlight.delivery.tries', 1);
    Carbon::setTestNow('2026-12-10 12:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Six events in one window: Ada's (user 7) between other people's.
 *
 * @return Collection<int, TrackedEventModel>
 */
function mixedEvents(): Collection
{
    return collect(['8', '7', '9', '7', '7', '8'])->map(fn (string $user): TrackedEventModel => Destinations::events(1, [
        'user_type' => 'user', 'user_id' => $user, 'properties' => ['who' => $user === '7' ? 'ADA-MARKER' : 'other'],
    ])->firstOrFail());
}

/**
 * @param  Collection<int, TrackedEventModel>  $events
 * @return list<string>
 */
function othersOf(Collection $events): array
{
    return array_values($events->reject(fn (TrackedEventModel $event): bool => $event->user_id === '7')->map(fn (TrackedEventModel $event): string => $event->uuid)->all());
}

/**
 * A Segment destination that can forget, whose batch requests `$batch`
 * answers.
 *
 * @param  array<string, mixed>  $extra
 */
function forgettingSegment(Closure $batch, array $extra = [], int $regulations = 200): void
{
    Destinations::configure(['segment' => [
        'driver' => 'segment', 'write_key' => 'wk', 'regulations_token' => 'sgp_token', 'workspace' => 'acme', ...$extra,
    ]]);
    Http::fake([
        Delivery::SEGMENT_URL => $batch,
        SegmentTransport::REGULATIONS_ENDPOINT => fn (): mixed => Http::response([], $regulations),
    ]);
}

/**
 * The requests to forget, each as the ids it named.
 *
 * @return list<list<string>>
 */
function regulations(): array
{
    return array_values(Http::recorded(fn (Request $request): bool => $request->url() === SegmentTransport::REGULATIONS_ENDPOINT)
        ->map(fn (array $pair): array => $pair[0]->data()['subjectIds'])->all());
}

function tickAt(string $time): void
{
    Carbon::setTestNow('2026-12-10 '.$time);
    test()->artisan('impex:tick');
}

it('leaves a forgotten user out of a page that is still queued', function (): void {
    Delivery::segment(['batch_size' => 3]);
    $events = mixedEvents();
    $alone = Destinations::events(2, ['user_type' => 'user', 'user_id' => '7']);
    Carbon::setTestNow('2026-12-10 12:01:00');
    FlowOverrideModel::query()->create(['slug' => PageFlow::SLUG, 'enabled' => false]);
    app()->forgetScopedInstances();
    $run = Delivery::run('segment');

    expect(Destinations::ledger('segment'))->toHaveCount(3)
        ->and(Destinations::rawLedger())->not->toContain('ADA-MARKER');

    Spotlight::forget('user', 7);

    foreach (Destinations::ledger('segment') as $page) {
        app(Engine::class)->driveToCompletion(RunModel::query()->findOrFail($page->started_run_id), 5);
    }

    // The last page held only the forgotten user's events: nothing is sent for it.
    Flows::assertCompleted($run->refresh());
    expect(Delivery::sent())->toBe(othersOf($events))
        ->and(Delivery::sentPages())->toHaveCount(2)
        ->and(Delivery::position('segment'))->toBe($alone->last()?->id);
});

it('leaves a forgotten user out of the retry of a page', function (): void {
    config()->set('spotlight.delivery.tries', 2);
    config()->set('impex.outbound.retry.backoff', [3600]);
    $up = false;
    Delivery::segment(up: $up);
    $events = mixedEvents();
    Carbon::setTestNow('2026-12-10 12:01:00');
    $run = Delivery::run('segment');

    expect(Delivery::sentPages())->toHaveCount(1);
    Spotlight::forget('user', 7);
    $up = true;
    tickAt('13:10:00');

    Flows::assertCompleted($run->refresh());
    expect(array_slice(Delivery::sentPages(), 1))->toBe([othersOf($events)])
        ->and(Destinations::rawLedger())->not->toContain('ADA-MARKER');
});

it('leaves a forgotten user out of the next run after a page was given up', function (): void {
    $up = false;
    Delivery::segment(up: $up);
    $events = mixedEvents();
    Carbon::setTestNow('2026-12-10 12:01:00');
    Flows::assertFailed(Delivery::run('segment'));

    Spotlight::forget('user', 7);
    $up = true;
    Flows::assertCompleted(Delivery::run('segment'));

    expect(array_slice(Delivery::sentPages(), 1))->toBe([othersOf($events)])
        ->and(Delivery::position('segment'))->toBe($events->last()?->id);
});

it('leaves a forgotten user out of a page replayed from the message page', function (bool $up): void {
    config()->set('spotlight.delivery.body_policy', 'all');
    Delivery::segment(up: $up);
    $events = mixedEvents();
    $page = Destinations::send('segment', $events);

    Spotlight::forget('user', 7);
    $up = true;
    $replay = app(ReplayMessageAction::class)->execute($page);

    expect($replay->refresh()->sent_at)->not->toBeNull()
        ->and(array_slice(Delivery::sentPages(), 1))->toBe([othersOf($events)])
        ->and(Destinations::rawLedger())->not->toContain('ADA-MARKER');
})->with(['a page that failed' => false, 'a page that arrived' => true]);

it('never sends a page Spotlight 4 kept, which holds the events themselves', function (): void {
    Delivery::segment();
    $page = MessageModel::query()->create([
        'direction' => 'outbound', 'channel' => 'spotlight.segment', 'transport' => 'segment', 'endpoint' => Delivery::SEGMENT_URL,
        'body' => '{"batch":[{"messageId":"x","userId":"7"}]}', 'body_encoding' => 'utf8', 'bytes' => 42,
        'error' => ['message' => 'Segment answered 503.'], 'occurred_at' => Carbon::now(),
    ]);

    $replay = app(ReplayMessageAction::class)->execute($page)->refresh();

    expect($replay->failed())->toBeTrue()
        ->and($replay->error['message'])->toContain('spotlight:replay');
    Http::assertNothingSent();
});

it('forgets again once a page that was being sent has landed', function (): void {
    $user = Capture::user();
    $email = $user->email;
    $during = null;
    forgettingSegment(function () use (&$during, $user): mixed {
        // The page is on the wire, Ada's event in it, when they are forgotten.
        $during ??= Spotlight::forget($user->getMorphClass(), $user->getKey());

        return Http::response(['success' => true]);
    }, ['user_key' => 'email']);
    Destinations::events(1, ['user_type' => $user->getMorphClass(), 'user_id' => (string) $user->getKey()]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    Flows::assertCompleted(Delivery::run('segment'));

    expect($during?->destinations)->toBe(['segment' => ForgottenUser::FORGOTTEN])
        ->and(regulations())->toHaveCount(1);

    // The second request still names the ids the first did.
    $user->delete();
    $again = RunModel::query()->where('flow', ForgetAgainFlow::SLUG)->sole();
    expect((string) json_encode($again->input))->not->toContain($email);

    tickAt('12:02:01');
    expect(regulations())->toHaveCount(1);
    tickAt('12:03:02');

    Flows::assertCompleted($again->refresh());
    expect(regulations())->toBe([[$email, (string) $user->getKey()], [$email, (string) $user->getKey()]]);

    tickAt('14:00:00');
    expect(regulations())->toHaveCount(2);
});

it('forgets again when a page landed only a moment before', function (int $seconds, int $requests): void {
    forgettingSegment(fn (): mixed => Http::response(['success' => true]));
    Destinations::send('segment', mixedEvents());

    Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
    Spotlight::forget('user', 7);
    tickAt('12:10:00');

    expect(regulations())->toHaveCount($requests);
})->with(['ten seconds before' => [10, 2], 'two minutes before' => [120, 1]]);

it('waits for an attempt whose worker died until its lease is over', function (): void {
    forgettingSegment(fn (): mixed => Http::response([], 503));
    $page = Destinations::send('segment', mixedEvents());
    $step = RunStepModel::query()->where('run_id', $page->started_run_id)->firstOrFail();
    $step->forceFill(['status' => StepStatus::Running, 'leased_until' => Carbon::now()->addMinutes(15)])->save();
    $attempts = [(string) $step->getKey() => $step->attempts];
    Carbon::setTestNow('2026-12-10 12:05:00');

    expect(app(PagesInFlight::class)->forgetAfterwards('segment', 'user', ['7']))->toBeTrue()
        ->and(app(InFlightPages::class)->over($attempts))->toBeFalse();

    Carbon::setTestNow('2026-12-10 12:15:01');
    expect(app(InFlightPages::class)->over($attempts))->toBeTrue();

    // A later attempt has the lease now: it was built without the user.
    $step->forceFill(['attempts' => $step->attempts + 1, 'leased_until' => Carbon::now()->addMinutes(15)])->save();
    expect(app(InFlightPages::class)->over($attempts))->toBeTrue();
});

it('retries a second request the destination refuses, and fails without naming the user', function (): void {
    forgettingSegment(fn (): mixed => Http::response([]), regulations: 500);
    Destinations::send('segment', mixedEvents());
    Spotlight::forget('user', 'someone-9917');

    foreach (['12:02:00', '12:04:00', '12:30:00', '14:00:00', '16:00:00', '18:00:00'] as $time) {
        tickAt($time);
    }

    $run = RunModel::query()->where('flow', ForgetAgainFlow::SLUG)->sole();

    Flows::assertFailed($run, 'did not forget a user');
    expect(regulations())->toHaveCount(6)
        ->and((string) json_encode([$run->input, $run->error, $run->steps()->get()]))->not->toContain('someone-9917');
});
