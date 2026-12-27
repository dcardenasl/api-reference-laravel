<?php

namespace App\Features\Product;

use App\Common\ProblemException;
use App\Features\Auth\AuthenticatedUser;
use App\Features\Auth\AuthenticateToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The product operations; every signed in user may use them. */
class ProductController
{
    public function __construct(private readonly ProductService $service) {}

    public function index(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $query */
        $query = $request->query();

        return new JsonResponse($this->service->list($query, '/'.$request->path()));
    }

    public function store(CreateProductRequest $request): JsonResponse
    {
        $product = $this->service->create($this->caller($request)->id, $request->validated());

        return new JsonResponse($product, 201, ['Location' => '/api/v1/products/'.$product['id']]);
    }

    public function show(string $id): JsonResponse
    {
        return new JsonResponse($this->service->get($id));
    }

    public function update(UpdateProductRequest $request, string $id): JsonResponse
    {
        return new JsonResponse($this->service->update($this->caller($request)->id, $id, $request->validated()));
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->service->delete($this->caller($request)->id, $id);

        return new Response(status: 204);
    }

    private function caller(Request $request): AuthenticatedUser
    {
        $user = $request->attributes->get(AuthenticateToken::ATTRIBUTE);

        return $user instanceof AuthenticatedUser ? $user : throw ProblemException::unauthorized();
    }
}
