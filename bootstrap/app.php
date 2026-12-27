<?php

use App\Common\ProblemDetails;
use App\Common\ProblemException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
    )
    // The API is stateless. Form requests resolve a redirector, which would otherwise open the database session store.
    ->registered(fn (Application $app) => $app['config']->set('session.driver', 'array'))
    ->withMiddleware(function (Middleware $middleware): void {
        // They rewrite the body, which annex A.1 forbids: blanks are kept as sent.
        $middleware->remove([TrimStrings::class, ConvertEmptyStringsToNull::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Client errors raised on purpose are not application faults: keep them out of the log.
        $exceptions->dontReport(ProblemException::class);
        $exceptions->shouldRenderJsonWhen(fn () => true);
        // Every error is application/problem+json (annex A.2); a 500 never carries internals.
        $exceptions->render(fn (Throwable $e) => ProblemDetails::fromThrowable($e));
    })->create();
