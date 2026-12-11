<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Domain\Tenancy\Actions\CreateTenant;
use App\Domain\Tenancy\Actions\SuggestSlug;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Self-service sign-up (owner decision, milestone 2.3, option A): the new user and their business
 * are created together, the user becoming its Business Owner. People who join an existing
 * business use their invitation link instead.
 */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private readonly CreateTenant $createTenant, private readonly SuggestSlug $suggestSlug) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'business_name' => ['required', 'string', 'min:2', 'max:160'],
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $this->createTenant->handle($input['business_name'], $this->suggestSlug->handle($input['business_name']), $user);

            return $user;
        });
    }
}
