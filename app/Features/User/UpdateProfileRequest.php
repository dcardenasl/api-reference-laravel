<?php

namespace App\Features\User;

use App\Common\StrictFormRequest;

/** The own profile: role, email and active are not in the list, so they are unknown fields. */
class UpdateProfileRequest extends StrictFormRequest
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
            'name' => ['string', 'max:100', 'regex:/\S/'],
            'current_password' => 'string|max:128',
            'new_password' => 'string|min:12|max:128',
        ];
    }
}
