<?php

use Illuminate\Support\Facades\DB;

/*
| The database design (§1, §6) relies on these settings: READ COMMITTED with explicit
| FOR UPDATE locks, UTC timestamps, strict SQL mode and utf8mb4_0900_ai_ci. They are set
| per session by config/database.php, so they hold on any MySQL 8.4 server.
*/

it('runs on MySQL 8.4 or later', function (): void {
    expect(DB::connection()->getDriverName())->toBe('mysql');

    $version = (string) DB::scalar('SELECT VERSION()');

    expect(version_compare($version, '8.4.0', '>='))->toBeTrue("MySQL {$version} is older than 8.4");
});

it('uses READ COMMITTED isolation for the application session', function (): void {
    expect(DB::scalar('SELECT @@SESSION.transaction_isolation'))->toBe('READ-COMMITTED');
});

it('uses UTC for the application session', function (): void {
    expect(DB::scalar('SELECT @@SESSION.time_zone'))->toBe('+00:00');
});

it('uses strict SQL mode', function (): void {
    $modes = explode(',', (string) DB::scalar('SELECT @@SESSION.sql_mode'));

    expect($modes)->toContain('STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY', 'NO_ZERO_DATE', 'ERROR_FOR_DIVISION_BY_ZERO');
});

it('uses utf8mb4 with the utf8mb4_0900_ai_ci collation', function (): void {
    expect(DB::scalar('SELECT @@SESSION.character_set_connection'))->toBe('utf8mb4')
        ->and(DB::scalar('SELECT @@SESSION.collation_connection'))->toBe('utf8mb4_0900_ai_ci');
});
