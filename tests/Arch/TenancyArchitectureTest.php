<?php

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\Finder\Finder;

/*
| Tenancy guard rails (system architecture §5.2). Global models (no tenant_id) must be listed
| explicitly; everything else in a Domain Models folder must use BelongsToTenant.
*/

const GLOBAL_DOMAIN_MODELS = [Tenant::class];

/**
 * @return list<class-string<Model>>
 */
function domainModels(): array
{
    $models = [];

    foreach (Finder::create()->files()->name('*.php')->in(app_path('Domain'))->path('/\/Models\//') as $file) {
        $class = 'App\\Domain\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

        if (class_exists($class) && is_subclass_of($class, Model::class)) {
            $models[] = $class;
        }
    }

    return $models;
}

it('requires BelongsToTenant on every business-owned domain model', function (): void {
    $models = domainModels();

    expect($models)->not->toBeEmpty();

    $missing = collect($models)
        ->reject(fn (string $model) => in_array($model, GLOBAL_DOMAIN_MODELS, true))
        ->reject(fn (string $model) => in_array(BelongsToTenant::class, class_uses_recursive($model), true))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('keeps global domain models free of tenant_id', function (): void {
    foreach (GLOBAL_DOMAIN_MODELS as $model) {
        expect(in_array(BelongsToTenant::class, class_uses_recursive($model), true))->toBeFalse();
    }
});

it('allows removing global scopes only inside the tenancy module', function (): void {
    $offenders = collect(Finder::create()->files()->name('*.php')->in(app_path())->notPath('Domain/Tenancy'))
        ->filter(fn ($file) => preg_match('/withoutGlobalScopes?\s*\(/', $file->getContents()) === 1)
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

arch('domain code does not depend on the HTTP layer')
    ->expect('App\Domain')
    ->not->toUse('App\Http');

arch('the tenancy module is only reached through its public API')
    ->expect('App\Domain\Tenancy\Support\TenantScope')
    ->toOnlyBeUsedIn('App\Domain\Tenancy');
