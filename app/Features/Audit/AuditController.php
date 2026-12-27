<?php

namespace App\Features\Audit;

use App\Common\ProblemException;
use App\Features\Auth\AuthenticatedUser;
use App\Features\Auth\AuthenticateToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The two read operations of the audit trail; admin only. */
class AuditController
{
    public function __construct(private readonly AuditService $service) {}

    public function index(Request $request): JsonResponse
    {
        $this->requireAdmin($request);
        /** @var array<string, mixed> $query */
        $query = $request->query();

        return new JsonResponse($this->service->list($query, '/'.$request->path()));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $this->requireAdmin($request);

        return new JsonResponse($this->service->get($id));
    }

    private function requireAdmin(Request $request): void
    {
        $user = $request->attributes->get(AuthenticateToken::ATTRIBUTE);
        if (! $user instanceof AuthenticatedUser || ! $user->isAdmin()) {
            throw ProblemException::forbidden();
        }
    }
}
