<?php

namespace App\Domain\Audit\Support;

use App\Domain\Audit\Enums\ActorType;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Who is acting, for audit and status history.
 */
final readonly class Actor
{
    public function __construct(public ActorType $type, public ?int $id = null) {}

    public static function system(): self
    {
        return new self(ActorType::System);
    }

    public static function user(User $user): self
    {
        return new self(ActorType::User, $user->id);
    }

    public static function platformAdmin(PlatformAdmin $admin): self
    {
        return new self(ActorType::PlatformAdmin, $admin->id);
    }

    /**
     * The signed-in user of the current request (web or platform guard), or the system for
     * console commands, queued jobs and unauthenticated requests.
     */
    public static function current(): self
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return self::system();
        }

        $user = Auth::guard('web')->hasUser() ? Auth::guard('web')->user() : null;

        if ($user instanceof User) {
            return self::user($user);
        }

        $admin = Auth::guard('platform')->hasUser() ? Auth::guard('platform')->user() : null;

        if ($admin instanceof PlatformAdmin) {
            return self::platformAdmin($admin);
        }

        return self::system();
    }
}
