<?php

namespace Tests\Unit;

use App\Common\ProblemException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ProblemDetailsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => true, 'logging.default' => 'null']);
        Route::prefix('api/v1/_t')->group(function (): void {
            Route::get('unauthenticated', fn () => throw new AuthenticationException);
            Route::get('forbidden', fn () => throw new AuthorizationException);
            Route::get('forbidden-abort', fn () => abort(403));
            Route::get('missing-model', fn () => throw new ModelNotFoundException);
            Route::get('conflict', fn () => throw ProblemException::conflict('Name already used.'));
            Route::get('validation', function (): void {
                Validator::make(['n' => 'x'], ['n' => 'integer', 'm' => 'required'])->validate();
            });
            Route::get('boom', fn () => throw new RuntimeException('SQLSTATE[23505] select * from users in /var/www/secret.php'));
            Route::get('teapot', fn () => abort(418));
            Route::get('only-get', fn () => 'ok');
        });
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private function assertProblem(TestResponse $response, int $status, string $slug): array
    {
        $response->assertStatus($status);
        $this->assertStringStartsWith('application/problem+json', (string) $response->headers->get('Content-Type'));
        $body = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertSame('urn:api-reference:problem:'.$slug, $body['type']);
        $this->assertSame($status, $body['status']);
        $this->assertIsString($body['title']);
        $this->assertNotSame('', $body['title']);
        $this->assertSame($status === 422, array_key_exists('errors', $body));

        return $body;
    }

    public function test_401_carries_www_authenticate_bearer(): void
    {
        $response = $this->getJson('/api/v1/_t/unauthenticated');
        $this->assertProblem($response, 401, 'unauthorized');
        $this->assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
    }

    public function test_403_from_a_policy_and_from_abort(): void
    {
        $this->assertProblem($this->getJson('/api/v1/_t/forbidden'), 403, 'forbidden');
        $this->assertProblem($this->getJson('/api/v1/_t/forbidden-abort'), 403, 'forbidden');
    }

    public function test_404_for_an_unknown_route_and_a_missing_model(): void
    {
        $this->assertProblem($this->getJson('/api/v1/nothing-here'), 404, 'not-found');
        $this->assertProblem($this->getJson('/api/v1/_t/missing-model'), 404, 'not-found');
    }

    public function test_405_names_the_allowed_methods(): void
    {
        $response = $this->postJson('/api/v1/_t/only-get');
        $this->assertProblem($response, 405, 'method-not-allowed');
        $this->assertStringContainsString('GET', (string) $response->headers->get('Allow'));
    }

    public function test_409_with_its_detail(): void
    {
        $body = $this->assertProblem($this->getJson('/api/v1/_t/conflict'), 409, 'conflict');
        $this->assertSame('Name already used.', $body['detail']);
    }

    public function test_422_lists_each_field_with_a_contract_code(): void
    {
        $body = $this->assertProblem($this->getJson('/api/v1/_t/validation'), 422, 'validation-error');
        $codes = [];
        foreach ($body['errors'] as $error) {
            $this->assertSame(['field', 'code', 'message'], array_keys($error));
            $codes[$error['field']] = $error['code'];
        }
        $this->assertSame(['n' => 'invalid_format', 'm' => 'required'], $codes);
    }

    public function test_a_validation_exception_without_failed_rules_is_still_422(): void
    {
        $response = $this->getJson('/api/v1/_t/validation');
        $this->assertSame(422, $response->status());
        $this->assertInstanceOf(ValidationException::class, ValidationException::withMessages(['a' => 'b']));
    }

    public function test_500_leaks_no_sql_path_or_trace_even_in_debug(): void
    {
        $response = $this->getJson('/api/v1/_t/boom');
        $body = $this->assertProblem($response, 500, 'internal-error');
        $text = (string) $response->getContent();
        foreach (['SQLSTATE', 'select', '/var/www', 'trace', 'exception', 'file', 'line'] as $leak) {
            $this->assertStringNotContainsStringIgnoringCase($leak, $text);
        }
        $this->assertArrayNotHasKey('detail', $body);
    }

    public function test_another_client_error_keeps_its_status(): void
    {
        $this->assertProblem($this->getJson('/api/v1/_t/teapot'), 418, 'i-m-a-teapot');
    }
}
