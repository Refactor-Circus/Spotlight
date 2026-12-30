# Upgrade Guide

Notes for releases before 5.0 are in [CHANGELOG.md](CHANGELOG.md).

## Upgrading to 5.0 from 4.x

Spotlight 5.0 runs on Impex 5.0, which sends every outbound message from the queue and retries it. If you use only the built-in destinations, steps 1, 2, 7 and 8 are all that concern you.

1. **Let delivery runs finish.** Before deploying, wait until no `spotlight-deliver` run is unfinished, or cancel those that are: a run started by 4.x may not be continued by 5.0, whose steps differ. A cancelled run leaves its cursor, so its events are sent by the next one.
2. **Upgrade Impex with it.** `composer require refactor-circus/spotlight:^5.0` brings `refactor-circus/impex` `^5.0`. Follow Impex's upgrade guide, which has a migration to copy into your application and run. Do not publish `impex-migrations` again: that re-dates the migrations you have already run.
3. **Custom transports** implement `endpoint(ChannelConfig, OutboundMessage): string`, and `send()` returns `TransportResult::sent()` or `TransportResult::failed()` instead of a `Receipt`. Remove their calls to `MessageRecorder`: Impex records the page. Scrub secrets from the errors, responses and endpoints they report. The README's "Custom destinations" has a full example.
4. **Custom `ForgetsUsers` transports** add `userIds(ChannelConfig, string $userType, string $userKey): array`, the ids the destination knows the user by (`[$userKey]` when that is all you send). `forget()` takes that list in place of the key, and returns `ForgetResult::forgotten()` or `ForgetResult::failed()`. It may be called twice for one user.
5. **Custom formatters** run each time a page is sent, on the events still stored. Keep event data out of the exceptions they throw: Impex records the text.
6. **Channels you define yourself** under a destination's name in `impex.channels`, or store in Impex, should add `'flow' => 'spotlight-page'` and, if they need it, a `retry`. The flow is also what refuses the pages of step 7.
7. **Pages kept by 4.x.** Under the `failures` and `all` body policies Impex's ledger still holds the bodies of pages 4.x sent, with whole events in them, forgotten users' included. They can't be sent again, and go with Impex's retention (`impex.retention.messages_days`). Shorten it and run `impex:prune` to be rid of them sooner; it applies to every message in the ledger.
8. **Watch the lag.** A run now lasts until its last page has arrived, and the destination's next run waits for it. With the defaults a page is given up after about 80 minutes. For a shorter wait lower `spotlight.delivery.tries` or `impex.outbound.retry.backoff`.
