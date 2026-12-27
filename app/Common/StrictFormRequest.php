<?php

namespace App\Common;

use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of every request with a JSON body (annex A.1 and A.2).
 *
 * - Only the fields named by rules() are accepted: another top level field is 422 unknown_field.
 * - Invalid JSON, a body that is not an object, or a Content-Type other than JSON is 400.
 * - Types are not coerced: use the strict rules (`integer:strict`, `boolean:strict`, `string`). Blank strings are kept
 *   as sent (TrimStrings and ConvertEmptyStringsToNull are removed in bootstrap/app.php) and are validated too.
 * - A PATCH treats every rule as `sometimes`; an empty object is 422 required on `body`.
 * - A string containing U+0000 is 422 invalid_format on its field.
 *
 * @phpstan-import-type FieldError from ProblemException
 */
abstract class StrictFormRequest extends FormRequest
{
    /** @var array<string, mixed>|null */
    private ?array $body = null;

    /** @var list<FieldError> */
    private array $extraErrors = [];

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->body();
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        return $this->body ??= $this->trimmed($this->parseBody());
    }

    /** @return list<string> top level string fields trimmed of surrounding whitespace before validation */
    protected function trimmedFields(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function trimmed(array $body): array
    {
        foreach ($this->trimmedFields() as $field) {
            if (isset($body[$field]) && is_string($body[$field])) {
                $body[$field] = trim($body[$field]);
            }
        }

        return $body;
    }

    protected function prepareForValidation(): void
    {
        $this->body();
    }

    /** @return array<string, mixed> */
    protected function validationRules(): array
    {
        $rules = parent::validationRules();
        if (! $this->isMethod('PATCH')) {
            return $rules;
        }
        foreach ($rules as $field => $rule) {
            $rules[$field] = is_string($rule) ? 'sometimes|'.$rule : ['sometimes', ...(array) $rule];
        }

        return $rules;
    }

    protected function createDefaultValidator(ValidationFactory $factory): ValidatorContract
    {
        $validator = new StrictValidator($factory->getTranslator(), $this->validationData(), $this->validationRules(), $this->messages(), $this->attributes());
        $validator->setPresenceVerifier($factory->getPresenceVerifier());
        $validator->stopOnFirstFailure($this->stopOnFirstFailure);

        return $validator;
    }

    protected function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator): void {
            $this->extraErrors = $this->bodyErrors();
            foreach ($this->extraErrors as $error) {
                $validator->errors()->add($error['field'], $error['code']);
            }
        });
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        $errors = $this->extraErrors;
        $reported = array_column($errors, 'field');
        foreach (ValidationErrors::fromValidator($validator) as $error) {
            if (! in_array($error['field'], $reported, true)) {
                $errors[] = $error;
            }
        }

        throw ProblemException::validation($errors);
    }

    /** @return list<FieldError> */
    private function bodyErrors(): array
    {
        $body = $this->body();
        $errors = [];
        if ($this->isMethod('PATCH') && $body === []) {
            return [ProblemDetails::error('body', 'required')];
        }

        $allowed = $this->allowedFields();
        foreach ($body as $name => $value) {
            if (! in_array((string) $name, $allowed, true)) {
                $errors[] = ProblemDetails::error((string) $name, 'unknown_field');

                continue;
            }
            foreach ($this->nulFields((string) $name, $value) as $field) {
                $errors[] = ProblemDetails::error($field, 'invalid_format');
            }
        }

        return $errors;
    }

    /** @return list<string> */
    private function allowedFields(): array
    {
        $fields = [];
        foreach (array_keys(parent::validationRules()) as $key) {
            $fields[] = explode('.', (string) $key)[0];
        }

        return array_values(array_unique($fields));
    }

    /** @return list<string> the paths of the strings that contain U+0000 */
    private function nulFields(string $path, mixed $value): array
    {
        if (is_string($value)) {
            return str_contains($value, "\0") ? [$path] : [];
        }
        $found = [];
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                array_push($found, ...$this->nulFields("{$path}.{$key}", $item));
            }
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private function parseBody(): array
    {
        if (in_array($this->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return [];
        }
        $content = $this->getContent();
        if (trim($content) === '') {
            return [];
        }
        $mediaType = strtolower(trim(explode(';', (string) $this->headers->get('Content-Type'))[0]));
        if ($mediaType !== 'application/json') {
            throw ProblemException::badRequest('The body must be application/json.');
        }
        $decoded = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw ProblemException::badRequest('The body is not valid JSON.');
        }
        if (! is_array($decoded) || ($decoded !== [] && array_is_list($decoded)) || ! str_starts_with(ltrim($content), '{')) {
            throw ProblemException::badRequest('The body must be a JSON object.');
        }

        return $decoded;
    }
}
