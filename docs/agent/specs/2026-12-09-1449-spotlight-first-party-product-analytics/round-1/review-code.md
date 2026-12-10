VERDICT: PASS

Code review, round 1. `composer test` passes: PHPStan clean, Pint clean, Pest 727 tests with 2122 assertions, 100% type coverage.

I read EventCapture, ClaimWindowAction and composer.json against the spec. I did not read every file in the diff. I found no correctness bugs and no unmet criteria in what I read. The Keystone, Keen and Impex requires are ^3.0 as the addendum asks. The after-commit write, the re-entrancy guard, the redaction paths and the settle window match the spec.

No findings at minor or above.
