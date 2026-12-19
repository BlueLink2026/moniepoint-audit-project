<?php

namespace App\Http\Controllers;

use App\Services\AuditTrailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PreferenceController extends Controller
{
    public function __construct(
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function updateCurrency(Request $request): JsonResponse|RedirectResponse
    {
        $supported = array_keys(config('audit.currencies', ['USD' => []]));

        $validated = $request->validate([
            'currency' => ['required', 'string', 'in:'.implode(',', $supported)],
        ]);

        $request->session()->put('audit_currency', $validated['currency']);

        if ($request->expectsJson()) {
            return response()->json([
                'currency' => config('audit.currencies.'.$validated['currency']),
            ]);
        }

        return back();
    }

    public function togglePiiMasking(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        if (! $user || ! $user->canTogglePiiMasking()) {
            $request->session()->put('audit_pii_masked', true);

            if ($request->expectsJson()) {
                return response()->json([
                    'piiMasked' => true,
                    'locked' => true,
                    'message' => 'PII masking is strictly enforced for Viewer accounts.',
                ], 403);
            }

            return back()->with('warning', 'PII masking is strictly enforced for Viewer accounts.');
        }

        $nextState = $request->has('masked')
            ? $request->boolean('masked')
            : ! (bool) $request->session()->get('audit_pii_masked', true);

        $request->session()->put('audit_pii_masked', $nextState);

        $this->auditTrail->record('GOVERNANCE', $nextState ? 'PII Masking Enabled' : 'PII Masking Disabled', 'preferences.pii', null, [
            'summary' => $nextState ? 'Re-enabled PII masking' : 'Temporarily unmasked PII for audit review',
            'pii_masked' => $nextState,
            'severity' => $nextState ? 'INFORMATIONAL' : 'MEDIUM',
        ], $user, $request);

        if ($request->expectsJson()) {
            return response()->json([
                'piiMasked' => $nextState,
                'locked' => false,
            ]);
        }

        return back();
    }
}
