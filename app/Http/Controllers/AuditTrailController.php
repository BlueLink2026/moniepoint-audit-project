<?php

namespace App\Http\Controllers;

use App\Models\AuditTrailEvent;
use App\Services\AuditTrailService;
use App\Support\PiiMasker;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditTrailController extends Controller
{
    public function __construct(
        private readonly AuditTrailService $auditTrail,
        private readonly PiiMasker $piiMasker,
    ) {}

    public function index(): View
    {
        $events = AuditTrailEvent::query()
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $integrity = $this->auditTrail->verifyChainIntegrity();

        $counts = [
            'total' => AuditTrailEvent::query()->count(),
            'login' => AuditTrailEvent::query()->where('category', 'LOGIN')->count(),
            'export' => AuditTrailEvent::query()->where('category', 'EXPORT')->count(),
            'ai_query' => AuditTrailEvent::query()->where('category', 'AI_QUERY')->count(),
            'remediation' => AuditTrailEvent::query()->whereIn('category', ['REMEDIATION', 'GOVERNANCE'])->count(),
        ];

        return view('audit.trail.index', [
            'events' => $events,
            'integrity' => $integrity,
            'counts' => $counts,
            'pii' => $this->piiMasker,
        ]);
    }

    public function exportChronicleJson(): StreamedResponse
    {
        $events = AuditTrailEvent::query()->orderByDesc('id')->limit(500)->get();
        $filename = 'redhotdealz_chronicle_udm_audit_trail_'.now()->format('Y-m-d_His').'.ndjson';

        return response()->streamDownload(function () use ($events): void {
            foreach ($events as $event) {
                $payload = $event->chronicle_payload;
                $payload['integrity'] = [
                    'previous_hash' => $event->previous_hash,
                    'event_hash' => $event->event_hash,
                ];
                echo json_encode($payload, JSON_UNESCAPED_SLASHES)."\n";
            }
        }, $filename, ['Content-Type' => 'application/x-ndjson']);
    }
}
