<?php

namespace App\Features\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class AuthController
{
    public function __construct(private readonly AuthService $service) {}

    public function login(LoginRequest $request): JsonResponse
    {
        /** @var array{email: string, password: string} $data */
        $data = $request->validated();

        return new JsonResponse($this->service->login($data['email'], $data['password']));
    }

    public function refresh(RefreshTokenRequest $request): JsonResponse
    {
        return new JsonResponse($this->service->refresh((string) $request->validated('refresh_token')));
    }

    public function logout(RefreshTokenRequest $request): Response
    {
        $this->service->logout((string) $request->validated('refresh_token'));

        return new Response(status: 204);
    }
}
