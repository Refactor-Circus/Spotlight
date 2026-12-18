# Tasks: Keen 4 history and lock refresh

## Group 1: Keen 4 adoption
depends on: none
files: composer.json, config/spotlight.php, src/SpotlightServiceProvider.php, src/Mcp/SpotlightServer.php, phpunit.xml.dist, tests/Pest.php, tests/HistoryOffTestCase.php, tests/HistoryOff/HistoryOffTest.php, tests/Feature/HistoryTest.php, tests/Feature/ComposerTest.php, tests/Feature/ConfigTest.php
criteria: 1, 3, 4, 5, 6, 7, 8

- [x] 1.1 Write tests for the flags, the history-off suite, the config section and the Keen requirement
- [x] 1.2 Require Keen ^4.0, refresh the local lock, add the config section, register the route and tool
- [x] 1.3 Run composer test:unit; all green

## Group 2: Docs
depends on: 1
files: README.md, CHANGELOG.md, resources/boost/skills/spotlight-development/SKILL.md
criteria: 2, 9

- [x] 2.1 Check DocsTest and BoostSkillTest config-key assertions
- [x] 2.2 Update README, the boost skill and CHANGELOG
- [x] 2.3 Run composer test:unit; all green
