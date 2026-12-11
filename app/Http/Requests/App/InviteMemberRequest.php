<?php

namespace App\Http\Requests\App;

use App\Domain\Tenancy\Enums\Portal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InviteMemberRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', 'string', 'max:100'],
            'portal_access' => ['required', 'array', 'min:1', 'max:3'],
            'portal_access.*' => ['required', 'distinct', Rule::enum(Portal::class)],
        ];
    }

    /**
     * @return list<Portal>
     */
    public function portals(): array
    {
        /** @var list<string> $values */
        $values = $this->validated('portal_access');

        return array_map(fn (string $value) => Portal::from($value), $values);
    }
}
