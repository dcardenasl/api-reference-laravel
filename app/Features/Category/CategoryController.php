<?php

namespace App\Features\Category;

use App\Common\ProblemException;
use App\Features\Auth\AuthenticatedUser;
use App\Features\Auth\AuthenticateToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The category operations; every signed in user may use them. */
class CategoryController
{
    public function __construct(private readonly CategoryService $service) {}

    public function index(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $query */
        $query = $request->query();

        return new JsonResponse($this->service->list($query, '/'.$request->path()));
    }

    public function store(CreateCategoryRequest $request): JsonResponse
    {
        $category = $this->service->create($this->caller($request)->id, $request->validated());

        return new JsonResponse($category, 201, ['Location' => '/api/v1/categories/'.$category['id']]);
    }

    public function show(string $id): JsonResponse
    {
        return new JsonResponse($this->service->get($id));
    }

    public function update(UpdateCategoryRequest $request, string $id): JsonResponse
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
