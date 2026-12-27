<?php

namespace App\Features\User;

use App\Common\ProblemException;
use App\Features\Auth\AuthenticatedUser;
use App\Features\Auth\AuthenticateToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The user operations. The admin ones sit behind RequireAdmin; `me` is for any signed in user. */
class UserController
{
    public function __construct(private readonly UserService $service) {}

    public function index(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $query */
        $query = $request->query();

        return new JsonResponse($this->service->list($query, '/'.$request->path()));
    }

    public function store(CreateUserRequest $request): JsonResponse
    {
        $user = $this->service->create($this->caller($request)->id, $request->validated());

        return new JsonResponse($user, 201, ['Location' => '/api/v1/users/'.$user['id']]);
    }

    public function show(string $id): JsonResponse
    {
        return new JsonResponse($this->service->get($id));
    }

    public function update(UpdateUserRequest $request, string $id): JsonResponse
    {
        return new JsonResponse($this->service->update($this->caller($request)->id, $id, $request->validated()));
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->service->delete($this->caller($request)->id, $id);

        return new Response(status: 204);
    }

    public function me(Request $request): JsonResponse
    {
        return new JsonResponse($this->service->me($this->caller($request)->id));
    }

    public function updateMe(UpdateProfileRequest $request): JsonResponse
    {
        return new JsonResponse($this->service->updateMe($this->caller($request)->id, $request->validated()));
    }

    private function caller(Request $request): AuthenticatedUser
    {
        $user = $request->attributes->get(AuthenticateToken::ATTRIBUTE);

        return $user instanceof AuthenticatedUser ? $user : throw ProblemException::unauthorized();
    }
}
