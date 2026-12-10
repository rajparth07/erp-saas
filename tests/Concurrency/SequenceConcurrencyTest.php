<?php

use App\Domain\Tenancy\Actions\NextSequenceNumber;
use App\Domain\Tenancy\Enums\SequenceKey;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy;

uses(DatabaseTruncation::class);

/*
| Real concurrency: separate processes with their own MySQL connections draw numbers from the
| same sequence at the same time. The data is committed (DatabaseTruncation, not a wrapping
| transaction) so the child processes can see it.
*/

it('never hands out the same number to concurrent processes', function (): void {
    // Required, not optional: a skipped concurrency test would hide a broken row lock.
    expect(function_exists('pcntl_fork'))->toBeTrue('The pcntl extension is required for the concurrency test.');

    [$tenant] = Tenancy::tenantWithOwner('alpha');
    $workers = 4;
    $perWorker = 25;
    $dir = sys_get_temp_dir().'/seq-'.bin2hex(random_bytes(4));
    mkdir($dir);

    // Children must not share the parent's MySQL socket.
    DB::disconnect();

    $pids = [];
    for ($w = 0; $w < $workers; $w++) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();
            $numbers = [];
            $fresh = Tenant::query()->findOrFail($tenant->id);

            app(TenantContext::class)->runAs($fresh, function () use (&$numbers, $perWorker): void {
                for ($i = 0; $i < $perWorker; $i++) {
                    $numbers[] = app(NextSequenceNumber::class)->handle(SequenceKey::Order);
                }
            });

            file_put_contents("{$dir}/{$w}.json", json_encode($numbers));
            DB::disconnect();
            posix_kill(getmypid(), SIGKILL);
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    DB::reconnect();

    $all = collect(glob("{$dir}/*.json"))->flatMap(fn (string $file) => json_decode((string) file_get_contents($file), true));
    array_map('unlink', glob("{$dir}/*.json"));
    rmdir($dir);

    $expected = collect(range(1, $workers * $perWorker))->map(fn (int $n) => 'ORD-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT));

    expect($all)->toHaveCount($workers * $perWorker)
        ->and($all->unique())->toHaveCount($workers * $perWorker)
        ->and($all->sort()->values()->all())->toBe($expected->all());
});
