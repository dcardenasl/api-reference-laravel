<?php

namespace App\Features\User;

use App\Common\StrictFormRequest;

class CreateUserRequest extends StrictFormRequest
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
            'email' => 'required|string|max:254|email',
            'name' => ['required', 'string', 'max:100', 'regex:/\S/'],
            'password' => 'required|string|min:12|max:128',
            'role' => 'string|in:admin,user',
        ];
    }
}
