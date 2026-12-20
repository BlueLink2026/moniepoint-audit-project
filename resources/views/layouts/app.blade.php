<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#B92622">

    <title>@yield('title', 'Continuous Audit') | RedHotDealz</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/redhotdealz-favicon.svg') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700&family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="min-h-full bg-[#F7F7F7] text-[#221D1B] antialiased selection:bg-[#B92622]/15 selection:text-[#221D1B]"
      x-data
      @keydown.escape.window="$store.auditShell.closeAiDrawer(); $store.recordInspector.close()">

    <div class="min-h-screen flex flex-col">
        {{-- Crisp White RedHotDealz Brand Header --}}
        @include('layouts.partials.top-header')

        {{-- Crimson Red 8-Section Primary Navigation Bar --}}
        @include('layouts.partials.primary-nav')

        {{-- Global Transaction & Dashboard Date Range Filter Bar --}}
        @include('layouts.partials.date-filter-bar')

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
            <section aria-label="RedHotDealz activity" class="mb-5 bg-white rounded-xl border border-[#E9E3DE] px-4 py-3">
                <div class="flex flex-wrap justify-between items-center gap-2">
                    <strong class="text-sm text-[#221D1B]">Red<span class="text-[#B92622]">Hot</span>Dealz | All time</strong>
                    <span id="store-health" class="text-xs text-stone-500">Checking live feed...</span>
                </div>
                <div id="store-metrics" class="flex flex-wrap gap-x-8 gap-y-2"
                     data-section="{{ explode('.', (string) request()->route()->getName())[0] }}"></div>
            </section>
            @yield('content')
        </main>

        {{-- Minimal Footer --}}
        <footer class="border-t border-[#E9E3DE] bg-white mt-auto">
            <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between text-xs text-stone-500">
                <span class="font-semibold text-[#221D1B]">Red<span class="text-[#B92622]">Hot</span>Dealz Continuous Audit</span>
                <span class="text-stone-500">Internal Audit &amp; Assurance Workbench</span>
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
