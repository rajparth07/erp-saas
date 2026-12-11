<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Pest closures in these directories run on the application's TestCase.
| Class-based PHPUnit tests in the same directories keep working unchanged.
| Database tests run against MySQL (see phpunit.xml), never SQLite.
|
*/

pest()->extend(TestCase::class)
    ->in('Feature', 'Arch', 'TenantIsolation', 'Concurrency');
