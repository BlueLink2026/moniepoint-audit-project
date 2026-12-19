<?php

use App\Exceptions\BigQueryUnavailableException;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\RecordAuditExports;
use App\Http\Middleware\ShareAuditShellContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        $middleware->web(append: [
            ShareAuditShellContext::class,
            RecordAuditExports::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (BigQueryUnavailableException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'error' => 'bigquery_unavailable',
                    'table' => $e->tableName,
                    'message' => $e->getMessage(),
                ], 503);
            }

            // Ensure View::share context exists if error occurred early
            if (! view()->shared('auditContext')) {
                app(ShareAuditShellContext::class)->handle($request, fn ($req) => response(''));
            }

            $retryUrl = $request->fullUrlWithQuery(['refresh' => '1']);

            return response()->view('errors.bigquery', [
                'errorMessage' => $e->getMessage(),
                'tableName' => $e->tableName,
                'retryUrl' => $retryUrl,
            ], 503);
        });
    })->create();
