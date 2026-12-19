<?php

namespace App\Http\Middleware;

use App\Services\AuditTrailService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordAuditExports
{
    public function __construct(
        private readonly AuditTrailService $auditTrail,
    ) {}

    /**
     * Automatically log every CSV or Chronicle JSON export download.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        $disposition = strtolower((string) $response->headers->get('Content-Disposition', ''));

        if ($response->getStatusCode() === 200
            && $request->user() !== null
            && (str_contains($contentType, 'text/csv') || str_contains($disposition, 'attachment'))) {
            $routeName = (string) ($request->route()?->getName() ?? $request->path());

            $this->auditTrail->record(
                category: 'EXPORT',
                action: 'Data Export Downloaded',
                targetResource: $routeName,
                sqlQuery: null,
                context: [
                    'summary' => "Exported report via {$routeName}",
                    'path' => $request->path(),
                    'query_params' => $request->query(),
                    'content_type' => $contentType,
                ],
                actor: $request->user(),
                request: $request,
            );
        }

        return $response;
    }
}
