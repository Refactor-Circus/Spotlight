# Verification: Keen 4 history and lock refresh

Date: 2026-12-18 · Result: PASS

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: `composer | pass | tests/Feature/ComposerTest.php "it requires php, laravel and passport at keen's constraints, the v3 suite and stretch", "it pins keystone and impex to their v3 releases and keen to v4 ..."; composer.local.lock: keen 4.0.0, keystone 3.0.4, laravel/framework v13.48.0 |
| Criterion 2: `config/spotlight | pass | tests/Feature/ConfigTest.php (defaults dataset, section order, banners); DocsTest and BoostSkillTest "... every top-level config key" |
| Criterion 3: With the routes flag on, `spotlight | pass | tests/Feature/HistoryTest.php "it serves Keen's spotlight.history.index under the prefix, behind spotlight.routes.middleware", "it answers a guest 401" |
| Criterion 4: With the routes flag off at boot, no history route is registered | pass | tests/HistoryOff/HistoryOffTest.php "it registers no history route while spotlight.keen.history.routes is off" |
| Criterion 5: The server offers `list-spotlight-history-tool` once while the MCP fla | pass | tests/Feature/HistoryTest.php "it offers Keen's history tool on its MCP server, once however often the context is built", "it offers no history tool unless spotlight.keen.history.mcp is the boolean true" (false, 'true', 1, null); tests/HistoryOff "it offers no history tool ..." |
| Criterion 6: History authorization is unchanged | pass | tests/Feature/HistoryTest.php 403/viewAny/view cases |
| Criterion 7: The history route stays out of `openapi | pass | tests/Feature/OpenApiTest.php "it leaves out the history route Keen serves under the prefix" |
| Criterion 8: The test base refuses stray HTTP requests | pass | tests/TestCase.php (`Http::preventStrayRequests()` after boot, pre-existing) |
| Criterion 9: README, boost skill and CHANGELOG describe the change | pass | tests/Feature/DocsTest.php, BoostSkillTest.php (green) |
| Tasks | pass | all boxes ticked |
| Full gate | pass | `composer test` exit 0 (PHPStan, Pint, type coverage 100%, 740 tests) |
| Standards drift | pass | `vendor/bin/ringside check` exit 0 |

## Notes
- Local install only: the committed manifest needs an Impex release that accepts `keen ^4`.
