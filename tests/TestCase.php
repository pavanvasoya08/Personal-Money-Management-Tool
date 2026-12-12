<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Settings are cached per process; every test starts from the database values.
        \App\Support\AppSettings::flush();

        // Tests never depend on built front-end assets.
        $this->withoutVite();
    }
}
