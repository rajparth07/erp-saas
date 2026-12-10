<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Tenancy\Models\Widget;
use Tests\Fixtures\Tenancy\Models\WidgetPart;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');

    $this->widgetA = Tenancy::as($this->a, fn () => Widget::create(['name' => 'a-1']));
    $this->widgetB = Tenancy::as($this->b, fn () => Widget::create(['name' => 'b-1']));
});

it('accepts a child that references a parent of the same tenant', function (): void {
    $part = Tenancy::as($this->a, fn () => WidgetPart::create(['widget_id' => $this->widgetA->id, 'name' => 'p']));

    expect($part->tenant_id)->toBe($this->a->id);
});

it('lets MySQL reject a child that references another tenant\'s parent', function (): void {
    expect(fn () => Tenancy::as($this->a, fn () => WidgetPart::create(['widget_id' => $this->widgetB->id, 'name' => 'p'])))
        ->toThrow(QueryException::class, 'foreign key constraint fails');
});

it('also rejects the cross-tenant reference on the optional foreign key', function (): void {
    expect(fn () => Tenancy::as($this->a, fn () => WidgetPart::create([
        'widget_id' => $this->widgetA->id,
        'spare_for_widget_id' => $this->widgetB->id,
        'name' => 'p',
    ])))->toThrow(QueryException::class, 'foreign key constraint fails');

    $part = Tenancy::as($this->a, fn () => WidgetPart::create(['widget_id' => $this->widgetA->id, 'spare_for_widget_id' => null, 'name' => 'p']));
    expect($part->spare_for_widget_id)->toBeNull();
});

it('rejects the cross-tenant row even when application checks are bypassed', function (): void {
    expect(fn () => DB::table('fixture_widget_parts')->insert([
        'tenant_id' => $this->a->id,
        'widget_id' => $this->widgetB->id,
        'name' => 'raw',
    ]))->toThrow(QueryException::class, 'foreign key constraint fails');
});

it('restricts deleting a parent that still has children', function (): void {
    Tenancy::as($this->a, fn () => WidgetPart::create(['widget_id' => $this->widgetA->id, 'name' => 'p']));

    expect(fn () => Tenancy::as($this->a, fn () => $this->widgetA->delete()))
        ->toThrow(QueryException::class, 'foreign key constraint fails');
});
