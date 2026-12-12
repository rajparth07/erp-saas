<?php

namespace App\Domain\Platform\Console;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Support\Actor;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Platform\Support\RecoveryCodes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * Creates a platform admin. The password is typed at a hidden prompt (never an argument, so it
 * isn't kept in shell history). The two-factor setup key and recovery codes are shown once, in
 * this terminal only; the admin must add the key to an authenticator app before signing in.
 */
final class CreatePlatformAdminCommand extends Command
{
    protected $signature = 'platform:create-admin {email} {--name=}';

    protected $description = 'Create a platform admin with mandatory two-factor authentication';

    public function handle(TwoFactorAuthenticationProvider $twoFactor, RecordAudit $audit): int
    {
        $email = strtolower((string) $this->argument('email'));
        $name = (string) ($this->option('name') ?: $this->ask('Name'));
        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'email' => ['required', 'email', 'max:255', 'unique:platform_admins,email'],
                'name' => ['required', 'string', 'max:160'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $secret = $twoFactor->generateSecretKey();
        $codes = RecoveryCodes::generate();

        $admin = PlatformAdmin::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
        ]);

        $audit->handle(AuditEvent::PlatformAdminCreated, $admin, new: ['name' => $name, 'email' => $email], metadata: ['via' => 'console'], actor: Actor::system(), platform: true);

        $this->info("Platform admin {$email} created.");
        $this->newLine();
        $this->line('Add this key to an authenticator app now. It is shown only once:');
        $this->line('  '.$secret);
        $this->line('  '.$twoFactor->qrCodeUrl((string) config('app.name').' Platform', $email, $secret));
        $this->newLine();
        $this->line('Recovery codes (each works once). Store them somewhere safe:');
        foreach ($codes as $code) {
            $this->line('  '.$code);
        }

        return self::SUCCESS;
    }
}
