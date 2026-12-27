<?php

namespace App\Features\Export;

use App\Common\StrictFormRequest;

/** The optional filters of an export; an empty or absent body is `{}`. */
class ExportProductsRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category_id' => 'string|uuid',
            'active' => 'boolean:strict',
        ];
    }
}
