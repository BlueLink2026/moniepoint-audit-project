@php
    $dateRange = $auditContext['dateRange'];
    $activePreset = $dateRange['preset'];
    $isDateActive = $dateRange['active'];
@endphp

<div class="bg-white border-b border-[#E9E3DE] relative z-20">
    <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 py-2 flex flex-wrap items-center justify-between gap-3">
        {{-- Left: Quick Date Presets --}}
        <div class="flex flex-wrap items-center gap-1.5">
            <span class="inline-flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-stone-500 mr-1.5">
                <svg class="w-3.5 h-3.5 text-[#B92622]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                </svg>
                <span>Date Filter</span>
            </span>

            @foreach ($dateRange['presets'] as $presetKey => $presetLabel)
                <form method="POST" action="{{ route('preferences.date-range') }}" class="inline">
                    @csrf
                    <input type="hidden" name="preset" value="{{ $presetKey }}">
                    <button type="submit"
                            class="px-2.5 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer {{ $activePreset === $presetKey ? 'bg-[#B92622] text-white shadow-2xs' : 'bg-[#F6F1ED] text-stone-600 hover:bg-[#FFF2F1] hover:text-[#B92622]' }}">
                        {{ $presetLabel }}
                    </button>
                </form>
            @endforeach

            @if ($isDateActive)
                <span class="hidden sm:inline-flex items-center px-2.5 py-1 rounded-full bg-[#FFF2F1] border border-[#F3D5D2] text-[11px] font-semibold text-[#B92622] mp-tabular ml-1">
                    Active: {{ $dateRange['from'] ?? 'Start' }} to {{ $dateRange['to'] ?? 'Today' }}
                </span>
            @endif
        </div>

        {{-- Right: Custom From / To Date Pickers --}}
        <form method="POST" action="{{ route('preferences.date-range') }}" class="flex flex-wrap items-center gap-2">
            @csrf
            <input type="hidden" name="preset" value="custom">

            <div class="flex items-center gap-1.5">
                <label for="global-date-from" class="text-[11px] font-semibold text-stone-500">From</label>
                <input id="global-date-from"
                       name="date_from"
                       type="date"
                       value="{{ $dateRange['from'] ?? '' }}"
                       class="rounded-lg border border-[#E2DBD5] bg-[#F8F6F3] focus:bg-white px-2.5 py-1 text-xs text-[#221D1B] mp-tabular focus:border-[#B92622] focus:outline-none">
            </div>

            <div class="flex items-center gap-1.5">
                <label for="global-date-to" class="text-[11px] font-semibold text-stone-500">To</label>
                <input id="global-date-to"
                       name="date_to"
                       type="date"
                       value="{{ $dateRange['to'] ?? '' }}"
                       class="rounded-lg border border-[#E2DBD5] bg-[#F8F6F3] focus:bg-white px-2.5 py-1 text-xs text-[#221D1B] mp-tabular focus:border-[#B92622] focus:outline-none">
            </div>

            <button type="submit"
                    class="px-3 py-1 rounded-lg bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold transition-colors cursor-pointer">
                Apply
            </button>

            @if ($isDateActive)
                <button type="submit"
                        name="preset"
                        value="all"
                        class="px-2.5 py-1 rounded-lg border border-[#E9E3DE] bg-white hover:bg-[#F6F1ED] text-xs font-semibold text-stone-600 hover:text-[#221D1B] transition-colors cursor-pointer">
                    Clear
                </button>
            @endif
        </form>
    </div>
</div>
