<?php

namespace App\Support;

class PiiMasker
{
    public function isMasked(): bool
    {
        $user = auth()->user();

        if ($user && ! $user->canTogglePiiMasking()) {
            return true;
        }

        return (bool) session('audit_pii_masked', true);
    }

    public function maskIdentifier(?string $value, ?bool $forceMask = null): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $shouldMask = $forceMask ?? $this->isMasked();
        if (! $shouldMask) {
            return $value;
        }

        $length = strlen($value);
        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        if (preg_match('/^([A-Za-z]{2,4}-)/', $value, $matches) === 1 && $length > strlen($matches[1]) + 4) {
            return $matches[1].'****'.substr($value, -4);
        }

        $prefix = substr($value, 0, min(3, max(2, intdiv($length, 3))));
        $suffix = substr($value, -4);

        return $prefix.'****'.$suffix;
    }

    public function maskEmail(?string $email, ?bool $forceMask = null): string
    {
        if ($email === null || $email === '') {
            return '';
        }

        $shouldMask = $forceMask ?? $this->isMasked();
        if (! $shouldMask) {
            return $email;
        }

        if (! str_contains($email, '@')) {
            return $this->maskIdentifier($email, true);
        }

        [$local, $domain] = explode('@', $email, 2);
        $visible = substr($local, 0, min(2, strlen($local)));

        return $visible.'***@'.$domain;
    }

    public function maskName(?string $name, ?bool $forceMask = null): string
    {
        if ($name === null || $name === '') {
            return '';
        }

        $shouldMask = $forceMask ?? $this->isMasked();
        if (! $shouldMask) {
            return $name;
        }

        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return implode(' ', array_map(function (string $part): string {
            if (mb_strlen($part) <= 2) {
                return mb_substr($part, 0, 1).'*';
            }

            return mb_substr($part, 0, 1).str_repeat('*', max(2, mb_strlen($part) - 2)).mb_substr($part, -1);
        }, $parts));
    }
}
