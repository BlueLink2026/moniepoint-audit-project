<?php

namespace App\Http\Middleware;

use App\Support\AuditDateFilter;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class ShareAuditShellContext
{
    /**
     * Share global Moniepoint Continuous Audit shell state with all views.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $currencies = config('audit.currencies', []);
        $currencyCode = (string) $request->session()->get('audit_currency', 'USD');

        if (! array_key_exists($currencyCode, $currencies)) {
            $currencyCode = 'USD';
        }

        $user = $request->user();
        $piiLocked = $user ? ! $user->canTogglePiiMasking() : true;
        $piiMasked = $piiLocked ? true : (bool) $request->session()->get('audit_pii_masked', true);

        $projectId = (string) config('audit.bigquery.project_id');
        $keyFile = (string) config('audit.bigquery.key_file');
        $resolvedKeyPath = $keyFile !== '' && ! str_starts_with($keyFile, '/') && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $keyFile)
            ? base_path($keyFile)
            : $keyFile;

        $isBigQueryLive = $projectId !== '' && $resolvedKeyPath !== '' && is_file($resolvedKeyPath) && is_readable($resolvedKeyPath);

        $navigation = collect(config('audit.navigation', []))
            ->map(function (array $section) use ($user): array {
                $section['items'] = collect($section['items'])
                    ->filter(function (array $item) use ($user): bool {
                        if (! isset($item['roles'])) {
                            return true;
                        }

                        return $user !== null && $user->hasAnyRole($item['roles']);
                    })
                    ->values()
                    ->all();

                return $section;
            })
            ->all();

        View::share('auditContext', [
            'currency' => $currencies[$currencyCode],
            'currencies' => $currencies,
            'dateRange' => AuditDateFilter::context(),
            'piiMasked' => $piiMasked,
            'piiLocked' => $piiLocked,
            'dataMode' => $isBigQueryLive ? 'live' : 'offline',
            'dataStatusLabel' => $isBigQueryLive ? 'LIVE BIGQUERY SYNC' : 'BIGQUERY DISCONNECTED',
            'navigation' => $navigation,
            'geminiConfigured' => filled(config('audit.gemini.api_key')),
        ]);

        return $next($request);
    }
}
