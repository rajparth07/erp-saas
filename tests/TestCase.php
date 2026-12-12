<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // HTTP tests must not depend on compiled frontend assets (public/build), which don't
        // exist in a fresh checkout or in the CI backend job.
        $this->withoutVite();
    }

    /**
     * Test-only fixture tables (tests/Fixtures/{Tenancy,Audit}/migrations) are
     * migrated with the application's own, in the test database only. Registered before the
     * database traits run migrate:fresh.
     */
    protected function setUpTraits()
    {
        $this->app?->make('migrator')->path(base_path('tests/Fixtures/Tenancy/migrations'));
        $this->app?->make('migrator')->path(base_path('tests/Fixtures/Audit/migrations'));

        return parent::setUpTraits();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
