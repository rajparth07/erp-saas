<?php

use App\Domain\Audit\Actions\TransitionStatus;
use App\Domain\Audit\Enums\TransitionSource;
use App\Domain\Audit\Exceptions\IllegalStatusTransition;
use App\Domain\Audit\Models\StatusTransition;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Audit\Enums\ParcelStatus;
use Tests\Fixtures\Audit\Models\Parcel;
use Tests\Support\Tenancy;

uses(DatabaseTruncation::class);

/*
| Real concurrency: separate processes with their own MySQL connections try the same status
| change at the same moment. The row lock must let exactly one through; the others see the new
| status and are refused, so the history has exactly one row.
*/

it('lets exactly one of several concurrent identical status changes through', function (): void {
    expect(function_exists('pcntl_fork'))->toBeTrue('The pcntl extension is required for the concurrency test.');

    [$tenant] = Tenancy::tenantWithOwner('alpha');
    $parcel = Tenancy::as($tenant, fn () => Parcel::query()->create(['reference' => 'P-1', 'status' => ParcelStatus::Draft]));
    $workers = 4;
    $dir = sys_get_temp_dir().'/st-'.bin2hex(random_bytes(4));
    mkdir($dir);
    $start = microtime(true) + 1.0;

    DB::disconnect();

    $pids = [];
    for ($w = 0; $w < $workers; $w++) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();
            $fresh = Tenant::query()->findOrFail($tenant->id);
            $result = 'unknown';

            app(TenantContext::class)->runAs($fresh, function () use ($parcel, $start, &$result): void {
                $copy = Parcel::query()->findOrFail($parcel->id);
                usleep(max(0, (int) (($start - microtime(true)) * 1_000_000)));

                try {
                    app(TransitionStatus::class)->handle($copy, 'status', ParcelStatus::Packed, TransitionSource::Job);
                    $result = 'moved';
                } catch (IllegalStatusTransition) {
                    $result = 'refused';
                }
            });

            file_put_contents("{$dir}/{$w}.txt", $result);
            DB::disconnect();
            posix_kill(getmypid(), SIGKILL);
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    DB::reconnect();

    $results = collect(glob("{$dir}/*.txt"))->map(fn (string $file) => (string) file_get_contents($file));
    array_map('unlink', glob("{$dir}/*.txt"));
    rmdir($dir);

    expect($results->sort()->values()->all())->toBe(['moved', 'refused', 'refused', 'refused'])
        ->and(Tenancy::as($tenant, fn () => StatusTransition::query()->count()))->toBe(1)
        ->and(Tenancy::as($tenant, fn () => Parcel::query()->findOrFail($parcel->id)->status))->toBe(ParcelStatus::Packed);
});
