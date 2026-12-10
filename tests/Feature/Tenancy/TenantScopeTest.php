<?php

use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Exceptions\TenantMismatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Tenancy\Models\Widget;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');

    Tenancy::as($this->a, fn () => Widget::create(['name' => 'a-1']));
    Tenancy::as($this->b, fn () => Widget::create(['name' => 'b-1']));
});

it('fills tenant_id from the context and only returns the current tenant\'s rows', function (): void {
    $names = Tenancy::as($this->a, fn () => Widget::query()->pluck('name')->all());
    $tenantIds = Tenancy::as($this->a, fn () => Widget::query()->pluck('tenant_id')->unique()->all());

    expect($names)->toBe(['a-1'])->and($tenantIds)->toBe([$this->a->id]);
});

it('throws instead of returning unscoped rows when no tenant is bound', function (): void {
    expect(fn () => Widget::query()->get())->toThrow(MissingTenantContext::class)
        ->and(fn () => Widget::query()->count())->toThrow(MissingTenantContext::class)
        ->and(fn () => Widget::find(1))->toThrow(MissingTenantContext::class);
});

it('cannot create a row without a tenant or for another tenant', function (): void {
    expect(fn () => Widget::create(['name' => 'orphan']))->toThrow(MissingTenantContext::class);

    expect(fn () => Tenancy::as($this->a, fn () => Widget::create(['name' => 'x', 'tenant_id' => $this->b->id])))
        ->toThrow(TenantMismatch::class);
});

it('cannot move a row to another tenant', function (): void {
    Tenancy::as($this->a, function (): void {
        $widget = Widget::query()->firstOrFail();
        $widget->tenant_id = $this->b->id;

        expect(fn () => $widget->save())->toThrow(TenantMismatch::class);
    });
});

it('cannot read, update or delete another tenant\'s row by id', function (): void {
    $bId = Tenancy::as($this->b, fn () => Widget::query()->value('id'));

    Tenancy::as($this->a, function () use ($bId): void {
        expect(Widget::find($bId))->toBeNull()
            ->and(Widget::query()->whereKey($bId)->update(['name' => 'hacked']))->toBe(0)
            ->and(Widget::query()->whereKey($bId)->delete())->toBe(0);
    });

    expect(Tenancy::as($this->b, fn () => Widget::query()->value('name')))->toBe('b-1');
});

it('sees every tenant only inside an explicit bypass', function (): void {
    $all = Tenancy::context()->bypass('test: platform report', fn () => Widget::query()->orderBy('name')->pluck('name')->all());

    expect($all)->toBe(['a-1', 'b-1']);
    expect(fn () => Widget::query()->get())->toThrow(MissingTenantContext::class);
});
