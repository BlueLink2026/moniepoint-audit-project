@php
    $navigation = $auditContext['navigation'];
    $currentRoute = request()->route()?->getName() ?? '';
@endphp

<nav class="bg-[#0047AB] text-white shadow-sm relative z-30" aria-label="Primary audit navigation">
    {{-- Desktop Horizontal 8-Section Bar --}}
    <div class="hidden xl:block max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between gap-1 h-12">
            @foreach ($navigation as $section)
                @php
                    $isSectionActive = str_starts_with($currentRoute, $section['route_prefix']);
                    $alignRight = $loop->index >= 5;
                @endphp

                <div class="relative h-full flex items-center"
                     x-data="{ open: false }"
                     @mouseenter="open = true"
                     @mouseleave="open = false"
                     @click.outside="open = false">
                    <button type="button"
                            @click="open = !open"
                            :aria-expanded="open"
                            class="h-full inline-flex items-center gap-1 px-2.5 text-[13px] font-medium whitespace-nowrap transition-colors cursor-pointer border-b-2 {{ $isSectionActive ? 'border-teal-300 text-white bg-[#0052FF]/85 font-semibold' : 'border-transparent text-blue-50/95 hover:text-white hover:bg-[#0052FF]/55' }}">
                        <span>{{ $section['label'] }}</span>
                        <svg class="w-3.5 h-3.5 text-blue-100/80 transition-transform duration-150"
                             :class="open ? 'rotate-180' : ''"
                             viewBox="0 0 20 20"
                             fill="currentColor"
                             aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                        </svg>
                    </button>

                    {{-- Clean Compact Dropdown Panel --}}
                    <div x-show="open"
                         x-cloak
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100 translate-y-0"
                         x-transition:leave-end="opacity-0 translate-y-1"
                         class="absolute top-full {{ $alignRight ? 'right-0' : 'left-0' }} mt-0.5 w-64 rounded-xl bg-white text-slate-900 shadow-xl border border-slate-200/90 p-1.5 z-50">
                        <div class="space-y-0.5">
                            @foreach ($section['items'] as $item)
                                @php
                                    $isItemActive = $currentRoute === $item['route'];
                                @endphp
                                <a href="{{ route($item['route']) }}"
                                   class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-[13px] transition-colors {{ $isItemActive ? 'bg-[#0047AB]/10 text-[#0047AB] font-semibold' : 'text-slate-700 hover:bg-slate-50 hover:text-[#0B1F3A] font-medium' }}">
                                    <span>{{ $item['label'] }}</span>
                                    @if ($isItemActive)
                                        <span class="text-[10px] font-semibold uppercase text-[#0047AB]">Current</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Tablet / Mobile Collapsible Navigation Drawer --}}
    <div class="xl:hidden border-t border-white/10" x-show="$store.auditShell.mobileMenuOpen" x-cloak>
        <div class="max-w-[1440px] mx-auto px-4 py-4 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 bg-[#003E96]">
            @foreach ($navigation as $section)
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider text-blue-200 mb-2">
                        {{ $section['label'] }}
                    </div>
                    <ul class="space-y-1">
                        @foreach ($section['items'] as $item)
                            @php
                                $isItemActive = $currentRoute === $item['route'];
                            @endphp
                            <li>
                                <a href="{{ route($item['route']) }}"
                                   class="block rounded-lg px-2.5 py-1.5 text-sm transition-colors {{ $isItemActive ? 'bg-white text-[#0B1F3A] font-semibold' : 'text-blue-50 hover:bg-white/10' }}">
                                    {{ $item['label'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
</nav>
