<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use App\Domain\Tenancy\Actions\ListUserBusinessNames;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => $this->currentPasswordRules(),
        ];
    }

    /**
     * An account that belongs to a business can't be deleted: its memberships, roles and the
     * records it touched are business history (and the database keeps them). Leaving a business
     * and transferring ownership come with team offboarding in a later milestone.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();

                if (! $user instanceof User || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $businesses = app(ListUserBusinessNames::class)->handle($user);

                if ($businesses !== []) {
                    $validator->errors()->add('password', 'Your account belongs to '.implode(', ', $businesses).'. It can\'t be deleted while you are a member of a business.');
                }
            },
        ];
    }
}
