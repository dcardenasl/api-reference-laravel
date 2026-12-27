<?php

namespace App\Features\Product;

use App\Common\StrictFormRequest;

class CreateProductRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9._-]+\z/'],
            'name' => ['required', 'string', 'max:120', 'regex:/\S/'],
            'description' => 'nullable|string|max:2000',
            'price_cents' => 'required|integer:strict|between:0,100000000',
            'category_id' => 'required|string|uuid',
            'stock' => 'integer:strict|between:0,2147483647',
            'active' => 'boolean:strict',
        ];
    }

    /** @return list<string> */
    protected function trimmedFields(): array
    {
        return ['name'];
    }
}
