<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Hard isolation guard: tests may only ever touch a database whose name ends in "_test".
        $db = config('database.connections.'.config('database.default').'.database');
        if (! app()->environment('testing') || ! is_string($db) || ! str_ends_with($db, '_test')) {
            throw new \RuntimeException("Refusing to run tests against database [{$db}].");
        }
    }
}
