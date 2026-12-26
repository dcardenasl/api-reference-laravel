<?php

namespace App\Features\User;

/** The name is stored trimmed, so its length (1 to 100) is checked on the trimmed value. */
trait ValidatesTrimmedName
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        $data = $this->body();
        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        return $data;
    }
}
