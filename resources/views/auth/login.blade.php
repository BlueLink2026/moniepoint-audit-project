<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign In | RedHotDealz Continuous Audit</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/redhotdealz-favicon.svg') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @if ($googleGisReady)
        <script src="https://accounts.google.com/gsi/client" async defer></script>
    @endif
</head>
<body class="min-h-full bg-[#F7F7F7] text-[#221D1B] antialiased">
    <div class="min-h-screen grid lg:grid-cols-12">
        {{-- Left Brand Panel --}}
        <div class="lg:col-span-5 rhd-hero-surface text-white p-8 sm:p-12 flex flex-col justify-between">
            <div>
                <div class="flex items-center gap-3 flex-wrap">
                    <span class="inline-flex items-center rounded-xl bg-white px-3.5 py-2 shadow-xs shrink-0">
                        <img src="{{ asset('images/redhotdealz-logo.svg') }}"
                             alt="RedHotDealz"
                             class="h-7 sm:h-8 w-auto object-contain select-none">
                    </span>
                    <span class="text-white/25 font-light text-xl leading-none">/</span>
                    <span class="text-sm font-medium text-[#F4DFD9]">Continuous audit</span>
                </div>

                <div class="mt-14 max-w-sm">
                    <h1 class="text-3xl font-bold tracking-tight leading-tight text-white">
                        Continuous audit across global commerce &amp; payment rails.
                    </h1>
                </div>

                <div class="mt-10 grid grid-cols-2 gap-4 max-w-sm">
                    <div class="rounded-xl bg-white/8 border border-white/12 p-4">
                        <div class="text-xs text-[#F4DFD9]">Audit Modules</div>
                        <div class="mt-1 text-xl font-bold text-white mp-tabular">41 Live</div>
                    </div>
                    <div class="rounded-xl bg-white/8 border border-white/12 p-4">
                        <div class="text-xs text-[#F4DFD9]">Access</div>
                        <div class="mt-1 text-xl font-bold text-white">SSO &amp; RBAC</div>
                    </div>
                </div>
            </div>

            <div class="mt-10 pt-6 border-t border-white/12 flex items-center justify-between text-xs text-[#E8DBD5]">
                <span>RedHotDealz Audit Governance</span>
                <span class="font-mono text-[#F4DFD9]">{{ config('audit.bigquery.dataset', 'audit_data') }}</span>
            </div>
        </div>

        {{-- Right Auth Panel --}}
        <div class="lg:col-span-7 flex items-center justify-center p-6 sm:p-12">
            <div class="w-full max-w-md">
                <div class="bg-white rounded-2xl shadow-xs border border-[#E9E3DE] p-8">
                    <h2 class="text-xl font-bold text-[#221D1B] tracking-tight">Sign in</h2>

                    @if ($errors->any())
                        <div class="mt-4 rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-800 space-y-1">
                            @foreach ($errors->all() as $error)
                                <p class="font-medium">{{ $error }}</p>
                            @endforeach
                        </div>
                    @endif

                    {{-- Google SSO --}}
                    <div class="mt-6">
                        @if ($googleSocialiteReady)
                            <a href="{{ route('auth.google') }}"
                               class="w-full inline-flex items-center justify-center gap-3 px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition-colors shadow-2xs">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" aria-hidden="true">
                                    <path fill="#4285F4" d="M23.745 12.27c0-.79-.07-1.54-.19-2.27h-11.3v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
                                    <path fill="#34A853" d="M12.255 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96h-3.98v3.09C3.515 21.3 7.565 24 12.255 24z"/>
                                    <path fill="#FBBC05" d="M5.525 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62h-3.98a11.86 11.86 0 000 10.76l3.98-3.09z"/>
                                    <path fill="#EA4335" d="M12.255 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C18.205 1.19 15.495 0 12.255 0c-4.69 0-8.74 2.7-10.71 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
                                </svg>
                                <span>Continue with Google SSO</span>
                            </a>
                        @elseif ($googleGisReady)
                            <form id="google-gis-form" method="POST" action="{{ route('auth.google.token') }}">
                                @csrf
                                <input type="hidden" name="credential" id="google-gis-credential">
                            </form>

                            <div id="g_id_onload"
                                 data-client_id="{{ $googleClientId }}"
                                 data-context="signin"
                                 data-ux_mode="popup"
                                 data-callback="handleGoogleCredentialResponse"
                                 data-auto_prompt="false">
                            </div>

                            <div class="w-full flex justify-center">
                                <div class="g_id_signin"
                                     data-type="standard"
                                     data-shape="rectangular"
                                     data-theme="outline"
                                     data-text="continue_with"
                                     data-size="large"
                                     data-logo_alignment="left"
                                     data-width="380">
                                </div>
                            </div>

                            <script>
                                window.handleGoogleCredentialResponse = function (response) {
                                    if (!response || !response.credential) return;
                                    const input = document.getElementById('google-gis-credential');
                                    const form = document.getElementById('google-gis-form');
                                    if (input && form) {
                                        input.value = response.credential;
                                        form.submit();
                                    }
                                };
                            </script>
                        @else
                            <a href="{{ route('auth.google') }}"
                               class="w-full inline-flex items-center justify-center gap-3 px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-sm font-semibold text-slate-800 transition-colors shadow-2xs">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" aria-hidden="true">
                                    <path fill="#4285F4" d="M23.745 12.27c0-.79-.07-1.54-.19-2.27h-11.3v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
                                    <path fill="#34A853" d="M12.255 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96h-3.98v3.09C3.515 21.3 7.565 24 12.255 24z"/>
                                    <path fill="#FBBC05" d="M5.525 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62h-3.98a11.86 11.86 0 000 10.76l3.98-3.09z"/>
                                    <path fill="#EA4335" d="M12.255 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C18.205 1.19 15.495 0 12.255 0c-4.69 0-8.74 2.7-10.71 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
                                </svg>
                                <span>Continue with Google SSO</span>
                            </a>
                        @endif
                    </div>

                    <div class="relative my-6">
                        <div class="absolute inset-0 flex items-center" aria-hidden="true">
                            <div class="w-full border-t border-slate-200"></div>
                        </div>
                        <div class="relative flex justify-center text-xs uppercase tracking-wider">
                            <span class="bg-white px-3 text-slate-400 font-medium">Or sign in with email</span>
                        </div>
                    </div>

                    {{-- Email / Password Form --}}
                    <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                        @csrf
                        <div>
                            <label for="email" class="block text-xs font-semibold text-[#221D1B] mb-1.5">Work Email</label>
                            <input id="email"
                                   name="email"
                                   type="email"
                                   value="{{ old('email') }}"
                                   required
                                   autocomplete="email"
                                   placeholder="name@redhotdealz.com"
                                   class="w-full rounded-xl border border-[#E9E3DE] bg-[#F8F6F3] focus:bg-white px-3.5 py-2.5 text-sm text-[#221D1B] placeholder:text-stone-400 focus:border-[#B92622] focus:ring-2 focus:ring-[#B92622]/15 focus:outline-none">
                        </div>

                        <div>
                            <label for="password" class="block text-xs font-semibold text-[#221D1B] mb-1.5">Password</label>
                            <input id="password"
                                   name="password"
                                   type="password"
                                   required
                                   autocomplete="current-password"
                                   placeholder="Enter your password"
                                   class="w-full rounded-xl border border-[#E9E3DE] bg-[#F8F6F3] focus:bg-white px-3.5 py-2.5 text-sm text-[#221D1B] placeholder:text-stone-400 focus:border-[#B92622] focus:ring-2 focus:ring-[#B92622]/15 focus:outline-none">
                        </div>

                        <div class="flex items-center justify-between">
                            <label class="inline-flex items-center gap-2 text-xs text-stone-600 cursor-pointer">
                                <input type="checkbox" name="remember" value="1" class="rounded border-stone-300 text-[#B92622] focus:ring-[#B92622]">
                                <span>Keep session active</span>
                            </label>
                        </div>

                        <button type="submit"
                                class="w-full py-2.5 px-4 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-sm font-semibold shadow-xs transition-colors cursor-pointer">
                            Sign in
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
