<?php

namespace Tests\Unit;

use App\Common\StrictFormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class StrictItemRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => 'required|string|min:2|max:5',
            'note' => 'nullable|string',
            'price' => 'required|integer:strict|min:0|max:100',
            'active' => 'boolean:strict',
        ];
    }
}

class StrictRequestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $handler = fn (StrictItemRequest $request) => response()->json(['validated' => $request->validated()]);
        Route::post('api/v1/_s', $handler);
        Route::patch('api/v1/_s', $handler);
        Route::get('api/v1/_s', fn () => response()->json(['q' => request()->query('q')]));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    private function submit(array $body): TestResponse
    {
        return $this->postJson('/api/v1/_s', $body);
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, string> field => code, sorted by field
     */
    private function codes(TestResponse $response): array
    {
        $response->assertStatus(422);
        $this->assertStringStartsWith('application/problem+json', (string) $response->headers->get('Content-Type'));
        $codes = [];
        foreach ($response->json('errors') as $error) {
            $codes[$error['field']] = $error['code'];
        }

        ksort($codes);

        return $codes;
    }

    /**
     * @param  array<string, string>  $codes
     * @return array<string, string>
     */
    private static function sorted(array $codes): array
    {
        ksort($codes);

        return $codes;
    }

    /** @return TestResponse<Response> */
    private function raw(string $method, string $body, string $type = 'application/json'): TestResponse
    {
        return $this->call($method, '/api/v1/_s', [], [], [], ['CONTENT_TYPE' => $type, 'HTTP_ACCEPT' => 'application/json'], $body);
    }

    public function test_a_valid_body_passes(): void
    {
        $this->submit(['name' => 'abc', 'price' => 5, 'active' => true])
            ->assertOk()->assertExactJson(['validated' => ['name' => 'abc', 'price' => 5, 'active' => true]]);
    }

    public function test_an_unknown_field_is_422_unknown_field(): void
    {
        $this->assertSame(self::sorted(['role' => 'unknown_field']), $this->codes($this->submit(['name' => 'abc', 'price' => 5, 'role' => 'admin'])));
    }

    public function test_wrong_json_types_are_rejected_without_coercion(): void
    {
        $codes = $this->codes($this->submit(['name' => 123, 'price' => '5', 'active' => 1, 'note' => ['x']]));
        $this->assertSame(['active' => 'invalid_format', 'name' => 'invalid_format', 'note' => 'invalid_format', 'price' => 'invalid_format'], $codes);
    }

    public function test_blank_strings_are_kept_untrimmed_and_not_nulled(): void
    {
        $this->submit(['name' => ' ab ', 'note' => '', 'price' => 1])->assertOk();
        $validated = $this->submit(['name' => ' a ', 'note' => '  ', 'price' => 1])->json('validated');
        $this->assertSame(' a ', $validated['name']);
        $this->assertSame('  ', $validated['note']);
        $this->assertSame('', $this->submit(['name' => 'ab', 'note' => '', 'price' => 1])->json('validated.note'));
    }

    public function test_a_blank_string_still_meets_the_rules(): void
    {
        $this->assertSame(self::sorted(['name' => 'required', 'active' => 'invalid_format']), $this->codes($this->submit(['name' => '', 'price' => 1, 'active' => ''])));
    }

    public function test_length_and_range_codes(): void
    {
        $this->assertSame(self::sorted(['name' => 'too_short', 'price' => 'out_of_range']), $this->codes($this->submit(['name' => 'a', 'price' => 101])));
        $this->assertSame(self::sorted(['name' => 'too_long']), $this->codes($this->submit(['name' => 'abcdef', 'price' => 1])));
    }

    public function test_missing_required_fields(): void
    {
        $this->assertSame(self::sorted(['name' => 'required', 'price' => 'required']), $this->codes($this->raw('POST', '{}')));
        $this->assertSame(self::sorted(['name' => 'required', 'price' => 'required']), $this->codes($this->raw('POST', '')));
    }

    public function test_invalid_json_is_400(): void
    {
        $this->raw('POST', '{"name": ')->assertStatus(400)->assertJsonPath('type', 'urn:api-reference:problem:bad-request');
        $this->raw('POST', "{\"name\":\"\xB1\"}")->assertStatus(400);
    }

    public function test_a_body_that_is_not_an_object_is_400(): void
    {
        foreach (['[]', '[1]', '"x"', '5', 'null', 'true'] as $body) {
            $this->raw('POST', $body)->assertStatus(400);
        }
    }

    public function test_a_content_type_other_than_json_is_400(): void
    {
        $this->raw('POST', 'name=abc', 'application/x-www-form-urlencoded')->assertStatus(400);
        $this->raw('POST', '{"name":"abc","price":1}', 'text/plain')->assertStatus(400);
        $this->raw('POST', '{"name":"abc","price":1}', 'application/json; charset=utf-8')->assertOk();
    }

    public function test_patch_validates_only_the_fields_sent(): void
    {
        $this->patchJson('/api/v1/_s', ['price' => 7])->assertOk()->assertExactJson(['validated' => ['price' => 7]]);
        $this->assertSame(self::sorted(['price' => 'out_of_range']), $this->codes($this->patchJson('/api/v1/_s', ['price' => 700])));
    }

    public function test_an_empty_patch_is_422_required_on_body(): void
    {
        $this->assertSame(self::sorted(['body' => 'required']), $this->codes($this->raw('PATCH', '{}')));
    }

    public function test_patch_still_rejects_unknown_fields_and_null_for_required_ones(): void
    {
        $this->assertSame(self::sorted(['x' => 'unknown_field']), $this->codes($this->patchJson('/api/v1/_s', ['x' => 1])));
        $this->assertSame(self::sorted(['name' => 'required']), $this->codes($this->patchJson('/api/v1/_s', ['name' => null])));
    }

    public function test_u0000_in_the_body_is_invalid_format(): void
    {
        $this->assertSame(self::sorted(['name' => 'invalid_format']), $this->codes($this->submit(['name' => "a\u{0000}b", 'price' => 1])));
        $this->assertSame(self::sorted(['note' => 'invalid_format']), $this->codes($this->submit(['name' => 'ab', 'note' => "\u{0000}", 'price' => 1])));
        $this->assertSame(self::sorted(['name' => 'invalid_format']), $this->codes($this->raw('POST', '{"name":"a\u0000b","price":1}')));
    }

    public function test_the_application_does_not_trim_or_null_the_query(): void
    {
        $this->getJson('/api/v1/_s?q=%20x%20')->assertOk()->assertExactJson(['q' => ' x ']);
        $this->getJson('/api/v1/_s?q=')->assertOk()->assertExactJson(['q' => '']);
    }
}
