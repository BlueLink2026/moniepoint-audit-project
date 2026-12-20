<?php

namespace App\Services;

use App\Models\AuditTrailEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AuditTrailService
{
    private const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Append a tamper-evident, Chronicle UDM-formatted event to the audit trail.
     *
     * @param  array<string, mixed>  $context
     */
    public function record(
        string $category,
        string $action,
        ?string $targetResource = null,
        ?string $sqlQuery = null,
        array $context = [],
        ?User $actor = null,
        ?Request $request = null,
    ): ?AuditTrailEvent {
        if (! Schema::hasTable('audit_trail_events')) {
            return null;
        }

        $req = $request ?? request();
        $user = $actor ?? ($req?->user() instanceof User ? $req->user() : null);
        $occurredAt = CarbonImmutable::now('UTC');
        $eventUuid = (string) Str::uuid();
        $ipAddress = $req?->ip() ?? '127.0.0.1';
        $userAgent = (string) ($req?->userAgent() ?? 'CLI');

        $previous = AuditTrailEvent::query()->orderByDesc('id')->first();
        $previousHash = $previous?->event_hash ?? self::GENESIS_HASH;

        $chroniclePayload = [
            'metadata' => [
                'id' => $eventUuid,
                'event_timestamp' => $occurredAt->toIso8601String(),
                'event_type' => $this->mapChronicleEventType($category),
                'vendor_name' => 'RedHotDealz',
                'product_name' => 'RedHotDealz Continuous Audit',
                'product_event_type' => $action,
                'log_type' => 'REDHOTDEALZ_CONTINUOUS_AUDIT',
            ],
            'principal' => [
                'user' => [
                    'userid' => $user ? (string) $user->getKey() : 'system',
                    'user_display_name' => $user?->name ?? 'System',
                    'email_addresses' => $user?->email ? [$user->email] : [],
                    'attribute' => [
                        'roles' => [$user?->role?->value ?? 'system'],
                    ],
                ],
                'ip' => [$ipAddress],
                'application' => Str::limit($userAgent, 120),
            ],
            'target' => [
                'resource' => [
                    'name' => $targetResource ?? $action,
                    'resource_type' => $category,
                ],
            ],
            'security_result' => [
                [
                    'action' => ['ALLOW'],
                    'summary' => $context['summary'] ?? $action,
                    'severity' => $context['severity'] ?? 'INFORMATIONAL',
                ],
            ],
            'additional' => [
                'fields' => array_merge($context, [
                    'sql_query' => $sqlQuery,
                    'currency' => session('audit_currency', 'USD'),
                    'pii_masked' => (bool) session('audit_pii_masked', true),
                ]),
            ],
        ];

        $canonicalMaterial = implode('|', [
            $previousHash,
            $eventUuid,
            $occurredAt->toIso8601String(),
            (string) ($user?->getKey() ?? '0'),
            $category,
            $action,
            (string) ($targetResource ?? ''),
            (string) ($sqlQuery ?? ''),
            $ipAddress,
        ]);

        $eventHash = hash('sha256', $canonicalMaterial);

        return AuditTrailEvent::create([
            'event_uuid' => $eventUuid,
            'occurred_at' => $occurredAt,
            'user_id' => $user?->getKey(),
            'user_name' => $user?->name ?? 'System',
            'user_email' => $user?->email ?? 'system@redhotdealz.com',
            'user_role' => $user?->role?->value ?? 'system',
            'ip_address' => $ipAddress,
            'category' => strtoupper($category),
            'action' => $action,
            'target_resource' => $targetResource,
            'sql_query' => $sqlQuery,
            'chronicle_payload' => $chroniclePayload,
            'previous_hash' => $previousHash,
            'event_hash' => $eventHash,
        ]);
    }

    /**
     * Verify the entire cryptographic SHA-256 hash chain for tamper detection.
     *
     * @return array{valid: bool, checked_count: int, broken_event_id: ?int}
     */
    public function verifyChainIntegrity(): array
    {
        if (! Schema::hasTable('audit_trail_events')) {
            return ['valid' => true, 'checked_count' => 0, 'broken_event_id' => null];
        }

        $events = AuditTrailEvent::query()->orderBy('id')->get();
        $expectedPrev = self::GENESIS_HASH;

        foreach ($events as $event) {
            if ($event->previous_hash !== $expectedPrev) {
                return [
                    'valid' => false,
                    'checked_count' => $events->count(),
                    'broken_event_id' => (int) $event->getKey(),
                ];
            }

            $canonicalMaterial = implode('|', [
                $event->previous_hash,
                $event->event_uuid,
                CarbonImmutable::parse($event->occurred_at, 'UTC')->toIso8601String(),
                (string) ($event->user_id ?? '0'),
                $event->category,
                $event->action,
                (string) ($event->target_resource ?? ''),
                (string) ($event->sql_query ?? ''),
                (string) ($event->ip_address ?? ''),
            ]);

            if (hash('sha256', $canonicalMaterial) !== $event->event_hash) {
                return [
                    'valid' => false,
                    'checked_count' => $events->count(),
                    'broken_event_id' => (int) $event->getKey(),
                ];
            }

            $expectedPrev = $event->event_hash;
        }

        return [
            'valid' => true,
            'checked_count' => $events->count(),
            'broken_event_id' => null,
        ];
    }

    private function mapChronicleEventType(string $category): string
    {
        return match (strtoupper($category)) {
            'LOGIN' => 'USER_LOGIN',
            'EXPORT' => 'RESOURCE_READ',
            'AI_QUERY' => 'USER_RESOURCE_ACCESS',
            'REMEDIATION' => 'USER_RESOURCE_UPDATE_CONTENT',
            'GOVERNANCE' => 'USER_CHANGE_PERMISSIONS',
            default => 'GENERIC_EVENT',
        };
    }
}
