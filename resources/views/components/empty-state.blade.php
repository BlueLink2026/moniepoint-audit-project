@props([
    'title' => 'No matching records found',
    'description' => 'Adjust your active filters or search query to broaden the audit result set.',
])

<div class="px-6 py-12 text-center">
    <div class="mx-auto w-11 h-11 rounded-xl bg-[#F7F7F7] border border-slate-200 flex items-center justify-center text-slate-400">
        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
        </svg>
    </div>
    <h3 class="mt-3 text-sm font-bold text-[#221D1B]">{{ $title }}</h3>
    <p class="mt-1 text-xs text-slate-500 max-w-md mx-auto leading-relaxed">{{ $description }}</p>
</div>
