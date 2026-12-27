<?php

namespace App\Features\Auth;

use App\Common\StrictFormRequest;

class LoginRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['email' => 'required|string|max:254|email', 'password' => 'required|string|max:128'];
    }
}
