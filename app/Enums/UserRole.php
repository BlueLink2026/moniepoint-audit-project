<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Auditor = 'auditor';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Auditor => 'Auditor',
            self::Viewer => 'Viewer',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Full governance access, RBAC administration, audit planning, and PII toggle control.',
            self::Auditor => 'Read/write audit investigations, CAATs queries, remediation triage, and optional PII unmasking.',
            self::Viewer => 'Read-only executive dashboard access with PII masking strictly enforced across all views.',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Admin => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
            self::Auditor => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            self::Viewer => 'bg-[#F6F1ED] text-[#221D1B] border-[#E9E3DE]',
        };
    }

    public function canTogglePiiMasking(): bool
    {
        return $this !== self::Viewer;
    }

    public function canManageUsers(): bool
    {
        return $this === self::Admin;
    }

    public function canEditRemediation(): bool
    {
        return in_array($this, [self::Admin, self::Auditor], true);
    }
}
