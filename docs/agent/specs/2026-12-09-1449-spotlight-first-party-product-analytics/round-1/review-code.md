VERDICT: PASS

Code review, round 1. `composer test` passes (PHPStan, Pint, type coverage, 708 Pest tests). I read EventCapture, ClaimWindowAction, AdvanceCursorAction, DeliverySchedule, SendTrackedEventPageAction, Reentrancy and composer.json against the spec. I found nothing at minor or above. I did not read the transports, formatters, Redactor, the HTTP and MCP layers or the client in depth.
