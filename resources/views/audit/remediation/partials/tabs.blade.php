@php
    $current = request()->route()?->getName() ?? '';
    $tabs = [
        ['route' => 'audit.open-findings', 'label' => 'Open Findings'],
        ['route' => 'audit.overdue-actions', 'label' => 'Overdue Actions'],
        ['route' => 'audit.closure-evidence', 'label' => 'Closure Evidence'],
        ['route' => 'audit.trail', 'label' => 'Audit Trail'],
        ['route' => 'audit.control-scripts', 'label' => 'Control Scripts'],
        ['route' => 'audit.access-reviews', 'label' => 'Access Reviews'],
        ['route' => 'audit.people-rewards', 'label' => 'People & Rewards'],
        ['route' => 'audit.data-governance', 'label' => 'Data Governance'],
    ];
@endphp

<div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
    @foreach ($tabs as $tab)
        @php
            $isActive = $current === $tab['route'] || ($tab['route'] === 'audit.people-rewards' && $current === 'operations.people');
        @endphp
        <a href="{{ route($tab['route']) }}"
           class="px-2.5 py-1.5 rounded-lg transition-colors {{ $isActive ? 'bg-[#0047AB] text-white' : 'text-slate-600 hover:text-[#0B1F3A]' }}">
            {{ $tab['label'] }}
        </a>
    @endforeach
</div>
