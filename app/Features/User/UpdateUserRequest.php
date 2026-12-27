<?php

namespace App\Features\User;

use App\Common\StrictFormRequest;

class UpdateUserRequest extends StrictFormRequest
{
    use ValidatesTrimmedName;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => 'string|max:254|email',
            'name' => ['string', 'max:100', 'regex:/\S/'],
            'password' => 'string|min:12|max:128',
            'role' => 'string|in:admin,user',
            'active' => 'boolean:strict',
        ];
    }
}
