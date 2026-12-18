# Keen 4 history and lock refresh — Shaping Notes

## Scope

Adopt Keen 4.0 in Spotlight and refresh the local lock. Keen 4 stops adding a history route and MCP tool to other packages, so Spotlight serves its own (`Keen::historyRoutes('spotlight')` in its route group, `Keen::historyTools('spotlight')` in `SpotlightServer::createContext()`), behind strict `spotlight.keen.history.routes` / `.mcp` flags in a new `keen` config section. Fix tests that expected the injected history; the test base already refuses stray HTTP requests. The refreshed lock locks Keen 4.0 and `laravel/framework` 13.48.

## Decisions

Decided during build, pending owner review:

- **No backwards compatibility** (owner instruction): require `refactor-circus/keen` `^4.0` only; the D-031 pin test now expects Keen `^4.` and Keystone/Impex `^3.`.
- **New `keen` config section** (Spotlight had no `audit` section to hang the flags on), placed after `mcp` and before the shared `authorization`/`policies` sections, with its own banner.
- **Both flags default on**: the route group and the web MCP server are behind `auth:api`; `POST /track` is unaffected.
- **Route registered from `SpotlightServiceProvider::boot()`** through `loadApiRoutesFrom(closure)`.
- **HTTP guard already present**: `tests/TestCase.php` calls `Http::fake([])` and `Http::preventStrayRequests()` after boot; nothing to add.
- **Boot-time flag tests in a new `tests/HistoryOff` suite** (`HistoryOffTestCase`), registered in phpunit.xml.dist.
- **No `AuditHooks::redact()` to replace**: Spotlight's `Redactor` is its own event-property redaction, unrelated to Keen. No McpHooks use.
- **Local linking mirrors the Keen 4 and Keystone worktrees**; Keen 4 is inline-aliased `as 3.1.99` in the gitignored `composer.local.json` so Impex 3.0.2 (`keen ^3.0`) resolves.

## Context

- Keen 4 README / UPGRADE.md "Upgrading to 4.0" (worktree `Keen--2026-12-18-1750-history-is-opt-in-per-package`).
- Sibling adoption in Polycart (`Polycart--2026-12-18-1805-keen-4-history-and-lock-refresh`) for the same pattern.

- No UI surface; no visuals.

## Standards

- architecture/configuration — New `keen.history.*` config keys
- architecture/dependencies — `refactor-circus/keen` `^4.0`
- http/routes — History route in the package API group
- testing/test-layers — Feature, mode and Cortex tests
