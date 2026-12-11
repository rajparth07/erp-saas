<?php

namespace Tests\Fixtures\Tenancy\Jobs;

use App\Domain\Tenancy\Jobs\InteractsWithTenant;
use App\Domain\Tenancy\Jobs\TenantAware;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Tests\Fixtures\Tenancy\Models\Widget;

/**
 * Records which tenant was current while it ran and which widgets it could see.
 */
class RecordTenantJob implements ShouldQueue, TenantAware
{
    use Dispatchable, InteractsWithQueue, InteractsWithTenant, Queueable, SerializesModels;

    /** @var list<array{label: string, tenant_id: int|null, widgets: list<string>}> */
    public static array $runs = [];

    public int $tries = 1;

    public function __construct(public string $label, public bool $fail = false)
    {
        $this->bindToCurrentTenant();
    }

    public function handle(TenantContext $context): void
    {
        /** @var list<string> $widgets */
        $widgets = Widget::query()->orderBy('name')->pluck('name')->values()->all();

        self::$runs[] = [
            'label' => $this->label,
            'tenant_id' => $context->idOrNull(),
            'widgets' => $widgets,
        ];

        if ($this->fail) {
            throw new RuntimeException("Job {$this->label} failed on purpose.");
        }
    }
}
