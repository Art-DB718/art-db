<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Per-request caches that would otherwise leak between tests.
        \App\Support\OwnerAccess::flush();
        \App\Support\SupportAccessLogger::flush();
    }
}
