<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Continuous Audit') | Moniepoint</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/moniepoint-mark.svg') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="min-h-full bg-[#F4F7FA] text-slate-900 antialiased selection:bg-[#0052FF]/15 selection:text-[#0B1F3A]"
      x-data
      @keydown.escape.window="$store.auditShell.closeAiDrawer(); $store.recordInspector.close()">

    <div class="min-h-screen flex flex-col">
        {{-- Deep Navy Top Brand Header --}}
        @include('layouts.partials.top-header')

        {{-- Royal Blue 8-Section Primary Navigation Bar --}}
        @include('layouts.partials.primary-nav')

        {{-- Flash Feedback Bar --}}
        @if (session('status') || session('warning') || $errors->any())
            <div class="max-w-[1440px] w-full mx-auto px-4 sm:px-6 lg:px-8 pt-5">
                @if (session('status'))
                    <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-900 flex items-center justify-between">
                        <span class="font-medium">{{ session('status') }}</span>
                    </div>
                @endif

                @if (session('warning'))
                    <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-900 flex items-center justify-between">
                        <span class="font-medium">{{ session('warning') }}</span>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-900">
                        <ul class="space-y-1">
                            @foreach ($errors->all() as $error)
                                <li class="font-medium">{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif

        {{-- Main Page Canvas --}}
        <main class="flex-1 max-w-[1440px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-7">
            <section aria-label="RedHotDealz activity" class="mb-5 bg-white rounded-xl border border-slate-200 px-4 py-3">
                <div class="flex flex-wrap justify-between items-center gap-2">
                    <strong class="text-sm text-slate-900">RedHotDealz · All time</strong>
                    <span id="store-health" class="text-xs text-slate-500">Checking BigQuery…</span>
                </div>
                <div id="store-metrics" class="flex flex-wrap gap-x-8 gap-y-2"
                     data-section="{{ explode('.', (string) request()->route()->getName())[0] }}"></div>
            </section>
            @yield('content')
        </main>

        {{-- Minimal Footer --}}
        <footer class="border-t border-slate-200/70 bg-white/60 mt-auto">
            <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between text-xs text-slate-500">
                <span class="font-medium text-slate-600">Moniepoint Continuous Audit</span>
                <span class="text-slate-500">Internal Audit &amp; Assurance Workbench</span>
            </div>
        </footer>
    </div>

    {{-- Universal Live Audit Record Inspector Modal --}}
    @include('layouts.partials.record-inspector-modal')

    {{-- Floating "Ask Audit AI" Trigger & Slide-Out Drawer --}}
    @include('layouts.partials.ai-drawer')

    @stack('scripts')
</body>
</html>
