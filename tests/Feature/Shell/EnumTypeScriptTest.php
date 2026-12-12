<?php

use App\Console\Commands\GenerateTypeScriptEnums;
use App\Domain\Audit\Contracts\StateMachineStatus;
use App\Support\Enums\ExportToTypeScript;
use App\Support\Enums\HasBadge;
use App\Support\Enums\HasLabel;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;

/*
| PHP enums → TypeScript (owner decision: an in-house Artisan generator). The generated file is
| committed; these tests fail when it is out of date or an exported enum is incomplete.
*/

it('has an up-to-date generated enums file', function (): void {
    $this->artisan('enums:typescript', ['--check' => true])->assertSuccessful();
});

it('fails the check when the generated file differs', function (): void {
    $path = base_path(GenerateTypeScriptEnums::OUTPUT);
    $original = File::get($path);

    try {
        File::put($path, $original."// edited by hand\n");
        $this->artisan('enums:typescript', ['--check' => true])->assertFailed();
    } finally {
        File::put($path, $original);
    }
});

it('exports the enums the front end shows', function (): void {
    $source = File::get(base_path(GenerateTypeScriptEnums::OUTPUT));

    expect($source)
        ->toContain("export const MembershipStatusLabels: Record<MembershipStatus, string> = {\n    'invited': 'Invited',")
        ->toContain("export const TenantStatusTones: Record<TenantStatus, BadgeTone> = {\n    'trialing': 'info',")
        ->toContain("export const PortalLabels: Record<Portal, string> = {\n    'app': 'Owner/Admin',")
        ->toContain('    MembershipStatus: { labels: MembershipStatusLabels, tones: MembershipStatusTones },');
});

it('gives every case of every exported enum its label and tone', function (): void {
    $enums = (new GenerateTypeScriptEnums)->enums();

    expect($enums)->toHaveKeys(['BadgeTone', 'MembershipStatus', 'Portal', 'SystemRole', 'TenantStatus']);

    foreach ($enums as $class) {
        foreach ($class::cases() as $case) {
            if ($case instanceof HasLabel) {
                expect($case->label())->toBeString()->not->toBe('');
            }

            if ($case instanceof HasBadge) {
                expect($case->tone()->value)->toBeString();
            }
        }
    }
});

it('requires every status enum in the application to be exported with a badge', function (): void {
    $missing = [];

    foreach (Finder::create()->files()->name('*.php')->in(app_path()) as $file) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

        if (enum_exists($class) && is_subclass_of($class, StateMachineStatus::class)
            && (! is_subclass_of($class, HasBadge::class) || (new ReflectionEnum($class))->getAttributes(ExportToTypeScript::class) === [])) {
            $missing[] = $class;
        }
    }

    expect($missing)->toBe([]);
});
