@php
    $user = auth()->user();
    $activeCurrency = $auditContext['currency'];
    $currencies = $auditContext['currencies'];
    $piiMasked = $auditContext['piiMasked'];
    $piiLocked = $auditContext['piiLocked'];
    $isLive = $auditContext['dataMode'] === 'live';
@endphp

<header class="bg-[#0B1F3A] text-white border-b border-white/10 relative z-40">
    <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
        {{-- Left: Official Moniepoint Logo & Brand Title --}}
        <div class="flex items-center gap-3.5 min-w-0">
            <a href="{{ route('overview.exposure') }}" class="flex items-center gap-3 group focus:outline-none">
                <img src="{{ asset('images/moniepoint-logo-white.svg') }}"
                     alt="Moniepoint"
                     class="h-8 w-auto shrink-0 select-none">
                <span class="text-white/25 font-light text-lg leading-none">/</span>
                <span class="text-sm font-medium text-slate-200 tracking-tight truncate">Continuous audit</span>
            </a>
        </div>

        {{-- Right: Sync Status Pill, Currency Switcher, PII Toggle, User Profile --}}
        <div class="flex items-center gap-2.5 sm:gap-3 shrink-0">
            @include('layouts.partials.storefront-bell')
            {{-- Data Source Status Pill + Force Refresh --}}
            <div class="hidden xl:inline-flex items-center gap-1.5">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-[11px] font-semibold tracking-wider uppercase border {{ $isLive ? 'bg-emerald-500/15 text-emerald-200 border-emerald-400/30' : 'bg-rose-500/20 text-rose-200 border-rose-400/35' }}">
                    {{ $auditContext['dataStatusLabel'] }}
                </span>
                <a href="{{ request()->fullUrlWithQuery(['refresh' => '1']) }}"
                   title="Refresh BigQuery data"
                   class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-white/10 transition-colors">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                    </svg>
                </a>
            </div>

            {{-- Currency Switcher (USD / NGN / GBP) --}}
            <div class="hidden md:flex items-center bg-[#071529] p-0.5 rounded-lg border border-white/10" role="group" aria-label="Display currency">
                @foreach ($currencies as $code => $meta)
                    <form method="POST" action="{{ route('preferences.currency') }}">
                        @csrf
                        <input type="hidden" name="currency" value="{{ $code }}">
                        <button type="submit"
                                class="px-2.5 py-1 rounded-md text-xs font-semibold transition-colors cursor-pointer {{ $activeCurrency['code'] === $code ? 'bg-[#0052FF] text-white shadow-xs' : 'text-slate-300 hover:text-white' }}">
                            {{ $code }}
                        </button>
                    </form>
                @endforeach
            </div>

            {{-- PII Masking Toggle --}}
            @if ($piiLocked)
                <div title="PII masking is strictly enforced for Viewer accounts"
                     class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-[#071529] border border-white/10 text-xs font-medium text-slate-200">
                    <svg class="w-3.5 h-3.5 text-sky-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
                        <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                    </svg>
                    <span>PII Masked</span>
                    <span class="text-[10px] uppercase tracking-wide px-1.5 py-0.5 rounded bg-white/10 text-slate-300">Locked</span>
                </div>
            @else
                <form method="POST" action="{{ route('preferences.pii') }}" class="hidden sm:block">
                    @csrf
                    <input type="hidden" name="masked" value="{{ $piiMasked ? '0' : '1' }}">
                    <button type="submit"
                            title="{{ $piiMasked ? 'PII is masked. Click to unmask identifiers for investigation.' : 'PII is visible. Click to mask customer identifiers.' }}"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition-colors cursor-pointer {{ $piiMasked ? 'bg-[#071529] border-white/15 text-slate-100 hover:bg-white/10' : 'bg-amber-500/15 border-amber-400/40 text-amber-200 hover:bg-amber-500/25' }}">
                        @if ($piiMasked)
                            <svg class="w-3.5 h-3.5 text-sky-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                            </svg>
                            <span>PII Masked</span>
                        @else
                            <svg class="w-3.5 h-3.5 text-amber-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                            <span>PII Visible</span>
                        @endif
                    </button>
                </form>
            @endif

            {{-- User Profile Dropdown --}}
            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                <button type="button"
                        @click="open = !open"
                        class="flex items-center gap-2.5 pl-1.5 pr-2.5 py-1 rounded-lg hover:bg-white/10 transition-colors cursor-pointer focus:outline-none">
                    @if ($user?->avatar)
                        <img src="{{ $user->avatar }}" alt="{{ $user->name }}" class="w-8 h-8 rounded-full object-cover ring-1 ring-white/25">
                    @else
                        <div class="w-8 h-8 rounded-full bg-[#0047AB] text-white text-xs font-bold flex items-center justify-center ring-1 ring-white/20">
                            {{ $user?->initials() ?? 'MP' }}
                        </div>
                    @endif
                    <div class="hidden lg:block text-left leading-tight">
                        <div class="text-xs font-semibold text-white">{{ $user?->name }}</div>
                        <div class="text-[11px] text-slate-300">{{ $user?->role?->label() ?? 'Viewer' }}</div>
                    </div>
                    <svg class="w-3.5 h-3.5 text-slate-300 transition-transform" :class="open ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                    </svg>
                </button>

                <div x-show="open"
                     x-cloak
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-100"
                     x-transition:leave-start="opacity-100 translate-y-0"
                     x-transition:leave-end="opacity-0 translate-y-1"
                     class="absolute right-0 mt-2 w-72 rounded-xl bg-white text-slate-900 shadow-xl border border-slate-200/90 py-2 z-50">
                    <div class="px-4 py-3 border-b border-slate-100">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-semibold text-slate-900 truncate">{{ $user?->name }}</p>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $user?->role?->badgeClasses() }}">
                                {{ $user?->role?->label() }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 truncate mt-0.5">{{ $user?->email }}</p>
                        @if ($user?->department)
                            <p class="text-[11px] text-slate-400 mt-1">{{ $user->department }}</p>
                        @endif
                    </div>

                    {{-- Mobile Currency & PII Controls --}}
                    <div class="px-4 py-2.5 border-b border-slate-100 md:hidden space-y-2.5">
                        <div>
                            <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Currency</div>
                            <div class="grid grid-cols-4 gap-1">
                                @foreach ($currencies as $code => $meta)
                                    <form method="POST" action="{{ route('preferences.currency') }}">
                                        @csrf
                                        <input type="hidden" name="currency" value="{{ $code }}">
                                        <button type="submit"
                                                class="w-full py-1 rounded-md text-xs font-semibold border {{ $activeCurrency['code'] === $code ? 'bg-[#0047AB] text-white border-[#0047AB]' : 'bg-slate-50 text-slate-700 border-slate-200' }}">
                                            {{ $code }}
                                        </button>
                                    </form>
                                @endforeach
                            </div>
                        </div>

                        @if (! $piiLocked)
                            <form method="POST" action="{{ route('preferences.pii') }}">
                                @csrf
                                <input type="hidden" name="masked" value="{{ $piiMasked ? '0' : '1' }}">
                                <button type="submit" class="w-full py-1.5 px-2.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 text-left">
                                    {{ $piiMasked ? 'Unmask Customer PII' : 'Mask Customer PII' }}
                                </button>
                            </form>
                        @endif
                    </div>

                    <div class="py-1">
                        @if ($user?->isAdmin())
                            <a href="{{ route('audit.users') }}" class="flex items-center justify-between px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 transition-colors">
                                <span>User Management</span>
                                <span class="text-[11px] text-slate-400">Admin</span>
                            </a>
                        @endif
                        <a href="{{ route('audit.ai') }}" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 transition-colors">
                            Gemini AI Audit Assistant
                        </a>
                        <a href="{{ route('audit.planning') }}" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 transition-colors">
                            Risk-Based Audit Planning
                        </a>
                        <a href="{{ route('audit.reports') }}" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 transition-colors">
                            Scheduled Reports
                        </a>
                        <a href="{{ route('audit.trail') }}" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 transition-colors">
                            Audit Trail
                        </a>
                    </div>

                    <div class="border-t border-slate-100 pt-1">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="w-full text-left px-4 py-2 text-sm font-medium text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer">
                                Sign out
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Mobile Nav Toggle --}}
            <button type="button"
                    @click="$store.auditShell.mobileMenuOpen = !$store.auditShell.mobileMenuOpen"
                    class="xl:hidden p-2 rounded-lg text-slate-200 hover:bg-white/10 focus:outline-none"
                    aria-label="Toggle navigation menu">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
        </div>
    </div>
</header>
