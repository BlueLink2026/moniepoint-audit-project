@props([
    'rows' => 4,
    'label' => 'Loading audit data...',
])

<div class="rounded-2xl bg-white border border-slate-100 p-5 space-y-3" role="status" aria-live="polite">
    <div class="text-xs font-semibold text-slate-500">{{ $label }}</div>
    <div class="space-y-2.5">
        @for ($i = 0; $i < $rows; $i++)
            <div class="h-3.5 rounded-md bg-slate-100 overflow-hidden relative {{ $i === 0 ? 'w-3/4' : ($i === $rows - 1 ? 'w-1/2' : 'w-full') }}">
                <div class="absolute inset-0 bg-gradient-to-r from-slate-100 via-slate-200/70 to-slate-100"></div>
            </div>
        @endfor
    </div>
</div>
