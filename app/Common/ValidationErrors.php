<?php

namespace App\Common;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * Turns the failed rules of a validator into the error codes of annex A.2.
 *
 * @phpstan-import-type FieldError from ProblemException
 */
final class ValidationErrors
{
    private const REQUIRED = ['Required', 'RequiredIf', 'RequiredUnless', 'RequiredWith', 'RequiredWithAll', 'RequiredWithout', 'RequiredWithoutAll', 'RequiredArrayKeys', 'RequiredIfAccepted', 'RequiredIfDeclined', 'Present', 'Filled'];

    private const RANGE = ['Between', 'Gt', 'Gte', 'Lt', 'Lte', 'Digits', 'DigitsBetween', 'MinDigits', 'MaxDigits', 'MultipleOf', 'Size', 'DecimalPlaces'];

    private const VALUE = ['In', 'NotIn', 'Enum', 'InArray', 'Same', 'Different', 'Prohibited', 'ProhibitedIf', 'ProhibitedUnless', 'Accepted', 'Declined'];

    /** @return list<FieldError> one error per field: the first rule that failed */
    public static function fromValidator(ValidatorContract $validator): array
    {
        $data = $validator instanceof Validator ? $validator->getData() : [];
        $errors = [];
        $failed = $validator instanceof Validator ? $validator->failed() : [];
        foreach ($failed as $field => $rules) {
            $rule = (string) array_key_first($rules);
            $errors[] = ProblemDetails::error((string) $field, self::codeFor($rule, Arr::get($data, (string) $field)));
        }
        if ($errors === []) {
            foreach (array_keys($validator->errors()->messages()) as $field) {
                $errors[] = ProblemDetails::error((string) $field, 'invalid_format');
            }
        }

        return $errors;
    }

    public static function codeFor(string $rule, mixed $value): string
    {
        return match (true) {
            in_array($rule, self::REQUIRED, true) => 'required',
            $rule === 'Min' => is_string($value) ? 'too_short' : 'out_of_range',
            $rule === 'Max' => is_string($value) ? 'too_long' : 'out_of_range',
            in_array($rule, self::RANGE, true) => 'out_of_range',
            in_array($rule, self::VALUE, true) => 'invalid_value',
            $rule === 'Exists' => 'unknown_reference',
            default => 'invalid_format',
        };
    }
}
