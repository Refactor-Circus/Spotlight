# Keen 4 history and lock refresh

## Goal
Spotlight runs on Keen 4.0 and serves its history on its own API and MCP server behind per-surface flags, with a refreshed local lock.

## Acceptance criteria
1. `composer.json` requires `refactor-circus/keen` `^4.0`; the refreshed lock installs Keen 4 and `laravel/framework` satisfying `^13.46`.
2. `config/spotlight.php` has a `keen` section with `history.routes` / `history.mcp`, default `true`, coerced from env, documented in a banner, the README and the boost skill.
3. With the routes flag on, `spotlight.history.index` is served at `/api/spotlight/history` behind `api`, `auth:api`; a guest gets 401.
4. With the routes flag off at boot, no history route is registered.
5. The server offers `list-spotlight-history-tool` once while the MCP flag is the boolean `true`; never otherwise.
6. History authorization is unchanged.
7. The history route stays out of `openapi.json`.
8. The test base refuses stray HTTP requests.
9. README, boost skill and CHANGELOG describe the change.

## Design
- Config: new `keen` section with banner.
- `SpotlightServiceProvider::boot()`: `loadApiRoutesFrom(fn () => Keen::historyRoutes('spotlight'))`.
- `SpotlightServer::createContext()`: `$this->tools = [...self::TOOLS, ...Keen::historyTools('spotlight')]`.
- Tests: HistoryTest MCP cases, `spotlightHistoryTools()` helper in tests/Pest.php, HistoryOff suite.

## Out of scope
- Release numbering.
- Pushing or publishing.

## Risks and open questions
- Impex 3.0.2 requires `keen ^3.0`; the committed manifest resolves from VCS only once Impex releases a Keen-4-compatible version.
