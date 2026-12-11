<?php

namespace App\Domain\Platform\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A SaaS operator account [G] (system architecture §5.3). Separate table, guard (`platform`),
 * session cookie and URL prefix; never a member of any business. Two-factor authentication is
 * mandatory: the secret is created with the account.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $two_factor_secret
 * @property list<string> $two_factor_recovery_codes
 * @property CarbonInterface|null $two_factor_confirmed_at
 * @property string $status
 * @property CarbonInterface|null $last_login_at
 */
#[Table('platform_admins')]
#[DateFormat('Y-m-d H:i:s.v')]
#[Fillable(['name', 'email', 'password', 'two_factor_secret', 'two_factor_recovery_codes'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class PlatformAdmin extends Authenticatable
{
    /**
     * Match the column default, so a new model is complete before it is reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }
}
