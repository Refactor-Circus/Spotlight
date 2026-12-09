<?php

declare(strict_types=1);

use RefactorCircus\Spotlight\Tests\TestCase;
use RefactorCircus\Standards\Pest\ArchPreset;

// Unit stays framework-free (testing/test-layers).
uses(TestCase::class)->in('Feature');

ArchPreset::register();
