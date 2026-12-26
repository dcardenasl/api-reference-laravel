<?php

namespace App\Features\Export;

use App\Common\ProblemException;
use App\Features\Auth\AuthenticatedUser;
use App\Features\Auth\AuthenticateToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Starting a product export and reading its job and result; every signed in user, each for their own jobs. */
class ExportController
{
    public function __construct(private readonly ExportService $service) {}

    public function store(ExportProductsRequest $request): JsonResponse
    {
        $job = $this->service->create($this->caller($request), $request->validated());

        return new JsonResponse($job, 202, ['Location' => '/api/v1/jobs/'.$job['id']]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return new JsonResponse($this->service->get($this->caller($request), $id));
    }

    public function result(Request $request, string $id): Response
    {
        $csv = $this->service->result($this->caller($request), $id);

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="products-'.strtolower($id).'.csv"',
        ]);
    }

    private function caller(Request $request): AuthenticatedUser
    {
        $user = $request->attributes->get(AuthenticateToken::ATTRIBUTE);

        return $user instanceof AuthenticatedUser ? $user : throw ProblemException::unauthorized();
    }
}
