<?php

namespace App\Features\Category;

use App\Common\StrictFormRequest;

class UpdateCategoryRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['string', 'max:80', 'regex:/\S/'],
            'description' => 'nullable|string|max:500',
        ];
    }

    /** @return list<string> */
    protected function trimmedFields(): array
    {
        return ['name'];
    }
}
