# Upgrade Guide

Notes for releases before 5.0 are in [CHANGELOG.md](CHANGELOG.md).

## Upgrading to 5.0 from 4.x

Spotlight 5.0 runs on Impex 5.0, which sends every outbound message from the queue and retries it. If you use only the built-in destinations, steps 1, 2 and 6 are all that concern you.

1. **Let delivery runs finish.** Before deploying, wait until no `spotlight-deliver` run is unfinished, or cancel those that are: a run started by 4.x may not be continued by 5.0, whose steps differ. A cancelled run leaves its cursor, so its events are sent by the next one.
2. **Upgrade Impex with it.** `composer require refactor-circus/spotlight:^5.0` brings `refactor-circus/impex` `^5.0`. Follow Impex's upgrade guide, which has a migration to copy into your application and run. Do not publish `impex-migrations` again: that re-dates the migrations you have already run.
3. **Custom transports** implement `endpoint(ChannelConfig, OutboundMessage): string`, and `send()` returns `TransportResult::sent()` or `TransportResult::failed()` instead of a `Receipt`. Remove their calls to `MessageRecorder`: Impex records the page. Scrub secrets from the errors, responses and endpoints they report. The README's "Custom destinations" has a full example.
4. **Custom `ForgetsUsers` transports** return `ForgetResult::forgotten()` or `ForgetResult::failed()`.
5. **Channels you define yourself** under a destination's name in `impex.channels`, or store in Impex, should add `'flow' => 'spotlight-page'` and, if they need it, a `retry`.
6. **Watch the lag.** A run now lasts until its last page has arrived, and the destination's next run waits for it. With the defaults a page is given up after about 80 minutes. For a shorter wait lower `spotlight.delivery.tries` or `impex.outbound.retry.backoff`.
