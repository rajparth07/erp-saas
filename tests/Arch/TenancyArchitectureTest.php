<?php

use App\Domain\Audit\Contracts\HasStateMachine;
use App\Domain\Audit\Contracts\StateMachineModel;
use App\Domain\Audit\Contracts\StateMachineStatus;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\Role;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BelongsToTenant;
use App\Domain\Tenancy\Support\GuardsTenantWrites;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\Finder\Finder;
use Tests\Fixtures\Audit\Models\Parcel;

/*
| Tenancy guard rails (system architecture §5.2). Global models (no tenant_id) must be listed
| explicitly; everything else in a Domain Models folder must use BelongsToTenant.
*/

const GLOBAL_DOMAIN_MODELS = [Tenant::class, PlatformAdmin::class];

/**
 * Business-owned models whose reads are tenant-filtered by other means, with the reason. They must
 * still use GuardsTenantWrites. Owner approval, milestone 2.3 (2026-12-11).
 */
const TENANT_MODELS_WITHOUT_SCOPE = [
    Role::class => 'The permission package filters roles by tenant_id (team key) and caches every business\'s roles together; a global scope would corrupt that cache. Queried only through App\\Domain\\Identity\\Support\\Roles.',
];

/**
 * Models whose rows may have no business (tenant_id NULL for platform events), with the reason.
 * Read only through their module's reader, which filters by business. Owner approval, milestone
 * 2.4 (2026-12-12).
 */
const PLATFORM_EVENT_MODELS = [
    AuditLog::class => 'Platform events (sign-in attempts, platform admin actions) belong to no business. Written only by RecordAudit; read only through App\\Domain\\Audit\\Support\\AuditLogs.',
];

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
        ->reject(fn (string $model) => array_key_exists($model, TENANT_MODELS_WITHOUT_SCOPE))
        ->reject(fn (string $model) => array_key_exists($model, PLATFORM_EVENT_MODELS))
        ->reject(fn (string $model) => in_array(BelongsToTenant::class, class_uses_recursive($model), true))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('still guards writes on tenant models that are filtered by other means', function (): void {
    foreach (array_keys(TENANT_MODELS_WITHOUT_SCOPE) as $model) {
        expect(in_array(GuardsTenantWrites::class, class_uses_recursive($model), true))->toBeTrue("{$model} must use GuardsTenantWrites");
    }
});

it('queries roles only through the Identity module', function (): void {
    $offenders = collect(Finder::create()->files()->name('*.php')->in([app_path(), base_path('routes')])->notPath('Domain/Identity'))
        ->filter(fn ($file) => preg_match('/\bRole::(query|where|find|all|create|findByName|findOrCreate|findById)\b|->(assignRole|syncRoles|removeRole|givePermissionTo|syncPermissions|revokePermissionTo)\s*\(/', $file->getContents()) === 1)
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

it('uses the audit log and status history only through the Audit module', function (): void {
    $offenders = collect(Finder::create()->files()->name('*.php')->in([app_path(), base_path('routes')])->notPath('Domain/Audit'))
        ->filter(fn ($file) => preg_match('/\b(AuditLog|StatusTransition)::(query|create|forceCreate|insert|where|find|all|withoutGlobalScopes?)\b|new\s+(AuditLog|StatusTransition)\s*\(/', $file->getContents()) === 1)
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

it('never drops to the base query builder on audit queries outside the Audit module', function (): void {
    $offenders = collect(Finder::create()->files()->name('*.php')->in([app_path(), base_path('routes')])->notPath('Domain/Audit'))
        ->filter(fn ($file) => preg_match('/\b(AuditLog|AuditLogs|StatusTransition)\b/', $file->getContents()) === 1
            && preg_match('/->(toBase|getQuery)\s*\(/', $file->getContents()) === 1)
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

it('guards every status column with HasStateMachine', function (): void {
    $models = [...domainModels(), Parcel::class];
    $missing = [];

    foreach ($models as $model) {
        $instance = new $model;

        foreach ($instance->getCasts() as $field => $cast) {
            if (! is_string($cast) || ! enum_exists($cast) || ! is_subclass_of($cast, StateMachineStatus::class)) {
                continue;
            }

            $guarded = $instance instanceof StateMachineModel
                && in_array(HasStateMachine::class, class_uses_recursive($model), true)
                && in_array($field, $instance->stateMachineFields(), true);

            if (! $guarded) {
                $missing[] = "{$model}::{$field}";
            }
        }
    }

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

/*
| Raw database access bypasses the tenant filter, so it is not allowed in app/ or routes/ outside
| reviewed places. Eloquent models (with BelongsToTenant) are the way to read and write business
| data. DB::transaction() and the other methods below don't query data and are always allowed.
| To approve a file, add it to RAW_DB_ALLOWED_FILES with the reason, in the same pull request
| that a reviewer checks.
*/

const RAW_DB_SAFE_FACADE_METHODS = [
    'transaction', 'beginTransaction', 'commit', 'rollBack', 'transactionLevel', 'afterCommit',
    'prohibitDestructiveCommands', 'listen', 'whenQueryingForLongerThan',
];

/** @var array<string, string> path relative to the project root => reason */
const RAW_DB_ALLOWED_FILES = [];

/**
 * @return list<string> one entry per raw database access found in the code
 */
function rawDatabaseAccess(string $code): array
{
    $found = [];

    if (preg_match_all('/\bDB::(\w+)\s*\(/', $code, $matches)) {
        foreach ($matches[1] as $method) {
            if (! in_array($method, RAW_DB_SAFE_FACADE_METHODS, true)) {
                $found[] = "DB::{$method}()";
            }
        }
    }

    $patterns = [
        '/->(whereRaw|orWhereRaw|havingRaw|orHavingRaw|selectRaw|orderByRaw|groupByRaw|fromRaw|joinRaw)\s*\(/' => '%s()',
        '/\b(?:app|resolve)\(\s*[\'"](db|db\.connection)[\'"]\s*\)/' => "container '%s'",
        '/->(getPdo|getReadPdo|unprepared)\s*\(/' => '%s()',
        '/\bnew\s+\\\\?(?:Illuminate\\\\Database\\\\Query\\\\)?(Expression)\s*\(/' => 'new %s()',
        '/\buse\s+(Illuminate\\\\Database\\\\(?:ConnectionInterface|DatabaseManager|Connection|Query\\\\Builder))\s*;/' => 'use %s',
    ];

    foreach ($patterns as $pattern => $label) {
        if (preg_match_all($pattern, $code, $matches)) {
            foreach ($matches[1] as $name) {
                $found[] = sprintf($label, $name);
            }
        }
    }

    return $found;
}

it('detects raw database access in code samples', function (string $code, bool $flagged): void {
    expect(rawDatabaseAccess($code) !== [])->toBe($flagged);
})->with([
    'DB::table' => ["DB::table('orders')->get();", true],
    'DB::select' => ["DB::select('select * from orders');", true],
    'DB::statement' => ["DB::statement('truncate orders');", true],
    'DB::raw' => ["Order::query()->where('x', DB::raw('1'));", true],
    'DB::connection' => ["DB::connection('mysql')->table('orders');", true],
    'whereRaw' => ["Order::query()->whereRaw('tenant_id = 1');", true],
    'selectRaw' => ["\$q->selectRaw('count(*)');", true],
    'db container' => ["app('db')->table('orders');", true],
    'PDO' => ['$connection->getPdo();', true],
    'expression' => ["new Expression('1');", true],
    'connection injection' => ['use Illuminate\Database\ConnectionInterface;', true],
    'query builder injection' => ['use Illuminate\Database\Query\Builder;', true],
    'transaction' => ['DB::transaction(fn () => null);', false],
    'eloquent' => ["Order::query()->where('status', 'open')->get();", false],
    'eloquent builder' => ['use Illuminate\Database\Eloquent\Builder;', false],
    'destructive guard' => ['DB::prohibitDestructiveCommands(true);', false],
]);

it('allows raw database access only in reviewed files', function (): void {
    $offenders = collect(Finder::create()->files()->name('*.php')->in([app_path(), base_path('routes')]))
        ->mapWithKeys(fn ($file) => [
            str_replace('\\', '/', substr($file->getRealPath(), strlen(base_path()) + 1)) => rawDatabaseAccess($file->getContents()),
        ])
        ->filter(fn (array $found, string $path) => $found !== [] && ! array_key_exists($path, RAW_DB_ALLOWED_FILES))
        ->map(fn (array $found) => implode(', ', array_unique($found)))
        ->all();

    expect($offenders)->toBe([]);
});

it('keeps the raw database allowlist free of stale entries', function (): void {
    expect(RAW_DB_ALLOWED_FILES)->toBeArray();

    foreach (array_keys(RAW_DB_ALLOWED_FILES) as $path) {
        expect(base_path($path))->toBeFile();
        expect(rawDatabaseAccess((string) file_get_contents(base_path($path))))->not->toBe([], "{$path} no longer needs to be allowlisted");
    }
});

arch('domain code does not depend on the HTTP layer')
    ->expect('App\Domain')
    ->not->toUse('App\Http');

arch('the tenancy module is only reached through its public API')
    ->expect('App\Domain\Tenancy\Support\TenantScope')
    ->toOnlyBeUsedIn('App\Domain\Tenancy');
