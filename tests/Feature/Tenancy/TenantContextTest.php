<?php

use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

it('starts empty and fails closed', function (): void {
    $context = Tenancy::context();

    expect($context->has())->toBeFalse()
        ->and($context->idOrNull())->toBeNull()
        ->and(fn () => $context->id())->toThrow(MissingTenantContext::class)
        ->and(fn () => $context->tenant())->toThrow(MissingTenantContext::class);
});

it('runs a callback as a tenant and restores the previous tenant, even after an exception', function (): void {
    [$a] = Tenancy::tenantWithOwner('alpha');
    [$b] = Tenancy::tenantWithOwner('bravo');
    $context = Tenancy::context();

    $seen = $context->runAs($a, function () use ($context, $b): array {
        $inner = $context->runAs($b, fn () => $context->id());

        return [$context->id(), $inner];
    });

    expect($seen)->toBe([$a->id, $b->id])->and($context->has())->toBeFalse();

    expect(fn () => $context->runAs($a, fn () => throw new RuntimeException('boom')))->toThrow(RuntimeException::class);
    expect($context->has())->toBeFalse();
});

it('limits bypass to its callback, and runAs inside a bypass is filtered again', function (): void {
    [$a] = Tenancy::tenantWithOwner('alpha');
    $context = Tenancy::context();

    $context->bypass('test', function () use ($context, $a): void {
        expect($context->isBypassed())->toBeTrue();

        $context->runAs($a, fn () => expect($context->isBypassed())->toBeFalse());

        expect($context->isBypassed())->toBeTrue();
    });

    expect($context->isBypassed())->toBeFalse();
});

it('refuses an unsaved tenant', function (): void {
    expect(fn () => Tenancy::context()->set(new Tenant))->toThrow(MissingTenantContext::class);
});

it('is a fresh instance per request scope', function (): void {
    [$a] = Tenancy::tenantWithOwner('alpha');
    Tenancy::context()->set($a);

    app()->forgetScopedInstances();

    expect(Tenancy::context()->has())->toBeFalse();
});
