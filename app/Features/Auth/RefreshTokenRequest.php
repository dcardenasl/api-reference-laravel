<?php

namespace App\Features\Auth;

use App\Common\StrictFormRequest;

/** Body of refresh and logout: `{refresh_token}`. */
class RefreshTokenRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['refresh_token' => 'required|string|min:1|max:512'];
    }
}
