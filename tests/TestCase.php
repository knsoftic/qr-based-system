<?php

namespace Tests;

use App\Support\UrlGuard;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // No real DNS in tests: example hosts resolve to a public documentation
        // address, "localhost" / *.internal to private ones, anything else to nothing.
        UrlGuard::resolveUsing(fn (string $host): array => match (true) {
            $host === 'localhost', str_ends_with($host, '.localhost') => ['127.0.0.1'],
            str_ends_with($host, '.internal') => ['10.0.0.5'],
            $host === 'example.com', str_ends_with($host, '.example.com'), str_ends_with($host, '.example') => ['93.184.215.14'],
            default => [],
        });
    }

    protected function tearDown(): void
    {
        UrlGuard::resolveUsing(null);

        parent::tearDown();
    }
}
