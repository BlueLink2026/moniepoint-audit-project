@extends('layouts.app')

@section('title', 'Audit AI Assistant')

@section('content')
    @php
        $firstName = explode(' ', trim((string) (auth()->user()?->name ?? 'Auditor')))[0] ?: 'Auditor';
        $friendlyModel = str($geminiModel)->replace('-', ' ')->title()->toString();
    @endphp

    <div x-data="geminiAuditWorkspace()"
         x-cloak
         class="rounded-3xl bg-white border border-slate-200/80 shadow-xs overflow-hidden flex h-[calc(100vh-11.25rem)] min-h-[600px]">

        {{-- Collapsible Gemini-Style Left Rail --}}
        <aside :class="sidebarOpen ? 'w-72 border-r border-slate-200/75' : 'w-0 border-r-0'"
               class="hidden md:flex flex-col bg-[#FAF7F5] transition-all duration-200 overflow-hidden shrink-0">
            <div class="w-72 flex flex-col h-full">
                {{-- Top New Chat Action --}}
                <div class="p-4 flex items-center justify-between gap-2">
                    <button type="button"
                            @click="startNewChat()"
                            class="inline-flex items-center gap-2.5 px-4 py-2.5 rounded-full bg-[#FFF2F1] hover:bg-[#FDE4E2] text-[#221D1B] text-xs font-semibold transition-colors cursor-pointer border border-[#F3D5D2]">
                        <svg class="w-4 h-4 text-[#B92622]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span>New chat</span>
                    </button>

                    <button type="button"
                            @click="sidebarOpen = false"
                            title="Collapse sidebar"
                            class="p-2 rounded-full text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 transition-colors cursor-pointer">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
                        </svg>
                    </button>
                </div>

                {{-- Recent Conversations --}}
                <div class="flex-1 overflow-y-auto px-3 pb-4 space-y-5">
                    <div>
                        <div class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            Recent
                        </div>
                        <div class="space-y-1">
                            <template x-for="item in recentItems" :key="item.id">
                                <button type="button"
                                        @click="askPrompt(item.prompt)"
                                        class="w-full flex items-center gap-2.5 px-3 py-2 rounded-full text-left text-xs text-slate-700 hover:bg-slate-200/60 hover:text-[#221D1B] transition-colors cursor-pointer group">
                                    <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-[#971E18] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 9.75a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375m-13.5 3.01c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.184-4.183a1.14 1.14 0 01.778-.332 48.294 48.294 0 005.83-.498c1.585-.233 2.708-1.626 2.708-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z" />
                                    </svg>
                                    <span class="truncate font-medium" x-text="item.prompt"></span>
                                </button>
                            </template>

                            <template x-if="recentItems.length === 0">
                                <p class="px-3 py-2 text-xs text-slate-400">
                                    Your recent audit conversations will appear here.
                                </p>
                            </template>
                        </div>
                    </div>

                    <div>
                        <div class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            Suggested Topics
                        </div>
                        <div class="space-y-1">
                            @foreach ($quickTopics as $topic)
                                <button type="button"
                                        @click="askPrompt(@js($topic))"
                                        class="w-full flex items-start gap-2.5 px-3 py-2 rounded-xl text-left text-xs text-slate-600 hover:bg-slate-200/60 hover:text-[#221D1B] transition-colors cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-[#B92622]/70 mt-0.5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <path d="M12 2L14.4 9.6L22 12L14.4 14.4L12 22L9.6 14.4L2 12L9.6 9.6L12 2Z" />
                                    </svg>
                                    <span class="line-clamp-2 leading-relaxed">{{ $topic }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Bottom Workspace Utility Links --}}
                <div class="p-3 border-t border-slate-200/75 space-y-1">
                    <a href="{{ route('audit.trail') }}"
                       class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-200/60 hover:text-[#221D1B] transition-colors">
                        <span class="inline-flex items-center gap-2">
                            <svg class="w-4 h-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            Activity &amp; Audit Trail
                        </span>
                        <svg class="w-3.5 h-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
                        </svg>
                    </a>
                    <div class="px-3 py-1.5 flex items-center justify-between text-[11px] text-slate-500">
                        <span>Currency: <strong class="text-slate-700">{{ $auditContext['currency']['code'] }}</strong></span>
                        <span>PII: <strong class="text-slate-700">{{ $auditContext['piiMasked'] ? 'Protected' : 'Visible' }}</strong></span>
                    </div>
                </div>
            </div>
        </aside>

        {{-- Main Gemini Chat Stage --}}
        <div class="flex-1 flex flex-col bg-white min-w-0 relative">

            {{-- Minimal Top Stage Bar --}}
            <header class="px-4 sm:px-6 py-3.5 flex items-center justify-between gap-3 shrink-0">
                <div class="flex items-center gap-2.5">
                    <button type="button"
                            x-show="!sidebarOpen"
                            @click="sidebarOpen = true"
                            title="Expand sidebar"
                            class="hidden md:inline-flex p-2 rounded-full text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition-colors cursor-pointer">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </button>

                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-gradient-to-br from-[#FFF2F1] to-[#FDE4E2]">
                            <svg class="w-4 h-4 text-[#B92622]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 2L14.55 9.45L22 12L14.55 14.55L12 22L9.45 14.55L2 12L9.45 9.45L12 2Z" />
                            </svg>
                        </span>
                        <h1 class="text-base font-semibold tracking-tight text-[#221D1B]">
                            RedHotDealz Audit AI
                        </h1>
                        <span class="hidden sm:inline-flex items-center px-2.5 py-0.5 rounded-full bg-[#F6F1ED] text-[11px] font-medium text-stone-600">
                            {{ $friendlyModel }}
                        </span>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button"
                            x-show="messages.length > 0"
                            @click="startNewChat()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#F6F1ED] hover:bg-slate-200/80 text-xs font-medium text-slate-700 transition-colors cursor-pointer">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span>New chat</span>
                    </button>
                    <a href="{{ route('audit.trail') }}"
                       class="md:hidden inline-flex items-center px-3 py-1.5 rounded-full bg-[#F6F1ED] text-xs font-medium text-slate-700">
                        Audit Trail
                    </a>
                </div>
            </header>

            {{-- Scrollable Conversation Viewport --}}
            <div x-ref="chatScroll"
                 class="flex-1 overflow-y-auto px-4 sm:px-8 pb-6 scroll-smooth">

                {{-- Gemini Welcome Hero (Empty State) --}}
                <div x-show="messages.length === 0 && !loading"
                     class="max-w-3xl mx-auto min-h-full flex flex-col justify-center py-8 sm:py-12">

                    <div class="space-y-1.5">
                        <h2 class="text-3xl sm:text-[42px] font-semibold tracking-tight leading-tight gemini-gradient-text">
                            Hello, {{ $firstName }}
                        </h2>
                        <p class="text-2xl sm:text-[32px] font-medium tracking-tight text-slate-400 leading-snug">
                            What would you like to audit today?
                        </p>
                    </div>

                    {{-- 4 Clean Gemini Prompt Cards --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 mt-9">
                        @foreach ($starterCards as $card)
                            <button type="button"
                                    @click="askPrompt(@js($card['prompt']))"
                                    class="group relative flex flex-col justify-between text-left rounded-2xl bg-[#FAF7F5] hover:bg-[#FFF2F1] border border-slate-200/75 hover:border-[#B92622]/35 p-4 min-h-[124px] transition-all cursor-pointer">
                                <p class="text-[13.5px] font-medium text-slate-700 group-hover:text-[#221D1B] leading-relaxed">
                                    {{ $card['prompt'] }}
                                </p>
                                <div class="mt-4 flex items-center justify-between">
                                    <span class="text-[11px] font-semibold text-slate-500 group-hover:text-[#B92622]">
                                        {{ $card['category'] }}
                                    </span>
                                    <span class="w-8 h-8 rounded-full bg-white border border-slate-200/80 group-hover:border-[#B92622]/30 flex items-center justify-center text-[#B92622] shadow-2xs">
                                        @if ($card['icon'] === 'revenue')
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                        @elseif ($card['icon'] === 'recon')
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                                            </svg>
                                        @elseif ($card['icon'] === 'compliance')
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                                            </svg>
                                        @else
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                                            </svg>
                                        @endif
                                    </span>
                                </div>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Multi-Turn Conversation Thread --}}
                <div x-show="messages.length > 0 || loading"
                     class="max-w-3xl mx-auto w-full py-4 space-y-8">

                    <template x-for="msg in messages" :key="msg.id">
                        <div>
                            {{-- User Turn (Right-Aligned Gemini Pill) --}}
                            <template x-if="msg.role === 'user'">
                                <div class="flex justify-end">
                                    <div class="max-w-[82%] rounded-[24px] rounded-tr-md bg-[#FFF2F1] text-[#221D1B] px-5 py-3 text-[15px] leading-relaxed font-normal">
                                        <p class="whitespace-pre-wrap" x-text="msg.content"></p>
                                    </div>
                                </div>
                            </template>

                            {{-- Assistant Turn (Open Gemini Canvas) --}}
                            <template x-if="msg.role === 'assistant'">
                                <div class="flex items-start gap-3.5 sm:gap-4">
                                    {{-- Gemini Sparkle Emblem --}}
                                    <div class="w-8 h-8 rounded-full flex items-center justify-center shrink-0 mt-0.5"
                                         :class="msg.isError ? 'bg-rose-50 text-rose-600' : 'bg-gradient-to-br from-[#FFF2F1] via-[#FDE4E2] to-[#FFF2F1] text-[#B92622]'">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                            <path d="M12 2L14.55 9.45L22 12L14.55 14.55L12 22L9.45 14.55L2 12L9.45 9.45L12 2Z" />
                                        </svg>
                                    </div>

                                    {{-- Response Body --}}
                                    <div class="flex-1 min-w-0 space-y-4">
                                        {{-- Error Alert --}}
                                        <template x-if="msg.isError">
                                            <div class="rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800" x-text="msg.content"></div>
                                        </template>

                                        {{-- Rich Formatted Narrative --}}
                                        <template x-if="!msg.isError">
                                            <div class="text-[15px] text-slate-800 gemini-prose"
                                                 x-html="window.formatAuditAiMarkdown(msg.content)"></div>
                                        </template>

                                        {{-- Inline Evidence Data Table Card --}}
                                        <template x-if="msg.rows && msg.rows.length > 0">
                                            <div class="rounded-2xl border border-slate-200/90 bg-white overflow-hidden">
                                                <div class="px-4 py-2.5 bg-[#FAF7F5] border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-2">
                                                    <div class="flex items-center gap-2">
                                                        <span class="text-xs font-semibold text-[#221D1B]">Supporting Evidence</span>
                                                        <span class="text-[11px] text-slate-500 mp-tabular"
                                                              x-text="`Showing ${msg.rows.length} of ${msg.totalRows} records`"></span>
                                                    </div>
                                                    <span x-show="msg.hasInspectableRows"
                                                          class="text-[11px] font-medium text-[#B92622]">
                                                        Click a row to inspect details
                                                    </span>
                                                </div>

                                                <div class="overflow-x-auto max-h-80">
                                                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                                                        <thead class="bg-white sticky top-0 text-left text-[11px] font-semibold text-slate-500 border-b border-slate-100">
                                                            <tr>
                                                                <template x-for="col in msg.columns" :key="col">
                                                                    <th class="px-3.5 py-2.5 whitespace-nowrap"
                                                                        x-text="(msg.columnLabels && msg.columnLabels[col]) ? msg.columnLabels[col] : col"></th>
                                                                </template>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                                                            <template x-for="(row, rIdx) in msg.rows" :key="rIdx">
                                                                <tr @click="inspectMessageRow(msg, rIdx)"
                                                                    :class="(msg.rowInspectors && msg.rowInspectors[rIdx]) ? 'hover:bg-[#FFF2F1] cursor-pointer transition-colors' : 'hover:bg-slate-50/70'">
                                                                    <template x-for="col in msg.columns" :key="col">
                                                                        <td class="px-3.5 py-2 whitespace-nowrap text-slate-700"
                                                                            x-text="window.formatAuditCell(row[col], col)"></td>
                                                                    </template>
                                                                </tr>
                                                            </template>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </template>

                                        {{-- Collapsed-by-Default Verification Query Drawer --}}
                                        <div x-show="msg.showSql && msg.sql"
                                             x-transition
                                             class="rounded-2xl bg-[#221D1B] text-slate-100 p-4 space-y-2.5">
                                            <div class="flex items-center justify-between text-[11px] text-slate-300">
                                                <span class="font-semibold tracking-wide">Read-Only Verification Query</span>
                                                <button type="button"
                                                        @click="copyText(msg.sql, msg, 'copiedSql')"
                                                        class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-white font-medium transition-colors cursor-pointer"
                                                        x-text="msg.copiedSql ? 'Copied' : 'Copy Query'"></button>
                                            </div>
                                            <pre class="font-mono text-xs overflow-x-auto leading-relaxed text-[#F9E8E4]" x-text="msg.sql"></pre>
                                        </div>

                                        {{-- Gemini-Style Action Toolbar --}}
                                        <template x-if="!msg.isError">
                                            <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5">
                                                <div class="flex flex-wrap items-center gap-1">
                                                    <button type="button"
                                                            @click="copyText(msg.content, msg, 'copiedSummary')"
                                                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full text-xs font-medium text-slate-500 hover:text-[#221D1B] hover:bg-slate-100 transition-colors cursor-pointer">
                                                        <svg x-show="!msg.copiedSummary" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 01-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 011.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 00-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 01-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 00-3.375-3.375h-1.5a1.125 1.125 0 01-1.125-1.125v-1.5a3.375 3.375 0 00-3.375-3.375H9.75" />
                                                        </svg>
                                                        <svg x-show="msg.copiedSummary" class="w-3.5 h-3.5 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                                        </svg>
                                                        <span x-text="msg.copiedSummary ? 'Copied' : 'Copy'"></span>
                                                    </button>

                                                    <template x-if="msg.exportUrl">
                                                        <a :href="msg.exportUrl"
                                                           class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full text-xs font-medium text-slate-500 hover:text-[#221D1B] hover:bg-slate-100 transition-colors">
                                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                                            </svg>
                                                            <span>Export CSV</span>
                                                        </a>
                                                    </template>

                                                    <template x-if="msg.sql">
                                                        <button type="button"
                                                                @click="msg.showSql = !msg.showSql"
                                                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full text-xs font-medium text-slate-500 hover:text-[#221D1B] hover:bg-slate-100 transition-colors cursor-pointer">
                                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75L22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3l-4.5 16.5" />
                                                            </svg>
                                                            <span x-text="msg.showSql ? 'Hide verification query' : 'Verification query'"></span>
                                                        </button>
                                                    </template>
                                                </div>

                                                <span class="text-[11px] text-slate-400"
                                                      x-text="msg.metaLabel"></span>
                                            </div>
                                        </template>

                                        {{-- Follow-Up Chips (Latest Assistant Turn) --}}
                                        <template x-if="msg.followUps && msg.followUps.length > 0 && msg.id === latestAssistantId()">
                                            <div class="flex flex-wrap gap-2 pt-1">
                                                <template x-for="(fu, fIdx) in msg.followUps" :key="fIdx">
                                                    <button type="button"
                                                            @click="askPrompt(fu)"
                                                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-white hover:bg-[#FFF2F1] border border-slate-200 hover:border-[#B92622]/40 text-xs font-medium text-slate-700 hover:text-[#B92622] transition-colors cursor-pointer">
                                                        <span x-text="fu"></span>
                                                        <svg class="w-3 h-3 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                                        </svg>
                                                    </button>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>

                    {{-- Gemini Thinking Shimmer Loader --}}
                    <div x-show="loading" class="flex items-start gap-3.5 sm:gap-4">
                        <div class="w-8 h-8 rounded-full bg-gradient-to-br from-[#FFF2F1] via-[#FDE4E2] to-[#FFF2F1] text-[#B92622] flex items-center justify-center shrink-0 mt-0.5">
                            <svg class="w-4 h-4 gemini-sparkle-thinking" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 2L14.55 9.45L22 12L14.55 14.55L12 22L9.45 14.55L2 12L9.45 9.45L12 2Z" />
                            </svg>
                        </div>
                        <div class="flex-1 space-y-2.5 pt-1">
                            <div class="text-xs font-medium text-slate-500">Analyzing live audit records...</div>
                            <div class="h-3.5 w-full rounded-full gemini-shimmer"></div>
                            <div class="h-3.5 w-5/6 rounded-full gemini-shimmer"></div>
                            <div class="h-3.5 w-2/3 rounded-full gemini-shimmer"></div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Floating Bottom Pill Composer (Gemini Signature Input Bar) --}}
            <div class="px-4 sm:px-8 pb-4 pt-2 bg-gradient-to-t from-white via-white to-white/0 shrink-0">
                <form @submit.prevent="sendMessage()" class="max-w-3xl mx-auto w-full">
                    <div class="rounded-[28px] bg-[#F6F1ED] focus-within:bg-white border border-slate-200/80 focus-within:border-[#B92622]/45 shadow-2xs focus-within:shadow-md transition-all px-4 sm:px-5 pt-3 pb-2.5">
                        <label for="gemini-audit-composer" class="sr-only">Ask RedHotDealz Audit AI</label>
                        <textarea id="gemini-audit-composer"
                                  x-ref="composerInput"
                                  rows="1"
                                  x-model="prompt"
                                  @input="autoResize($event.target)"
                                  @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendMessage(); }"
                                  placeholder="Ask RedHotDealz Audit AI"
                                  class="w-full bg-transparent text-[15px] text-[#221D1B] placeholder:text-stone-500 focus:outline-none resize-none max-h-40 leading-relaxed"></textarea>

                        <div class="mt-2 flex items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/80 border border-slate-200/70 font-medium text-slate-600">
                                    <svg class="w-3.5 h-3.5 text-[#B92622]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375" />
                                    </svg>
                                    Live Audit Warehouse
                                </span>
                                <span class="hidden sm:inline-flex items-center px-2.5 py-1 rounded-full bg-white/80 border border-slate-200/70 font-medium text-slate-600">
                                    {{ $auditContext['currency']['code'] }}
                                </span>
                                <span class="hidden sm:inline-flex items-center px-2.5 py-1 rounded-full bg-white/80 border border-slate-200/70 font-medium text-slate-600">
                                    {{ $auditContext['piiMasked'] ? 'PII Protected' : 'PII Visible' }}
                                </span>
                            </div>

                            <button type="submit"
                                    :disabled="loading || !prompt.trim()"
                                    aria-label="Send message"
                                    class="w-9 h-9 rounded-full bg-[#B92622] hover:bg-[#971E18] disabled:bg-slate-200 disabled:text-slate-400 text-white flex items-center justify-center transition-all cursor-pointer disabled:cursor-not-allowed shrink-0">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 10.5L12 3m0 0l7.5 7.5M12 3v18" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <p class="mt-2 text-center text-[11px] text-slate-400">
                        Read-only analysis across live audit records. Every inquiry is recorded in the Audit Trail.
                    </p>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        function geminiAuditWorkspace() {
            const initialRecent = @js($recentQueries->map(fn ($ev) => [
                'id' => $ev->id,
                'prompt' => $ev->chronicle_payload['additional']['fields']['prompt'] ?? $ev->action,
            ])->values());

            return {
                sidebarOpen: true,
                prompt: '',
                loading: false,
                messages: [],
                recentItems: initialRecent,

                startNewChat() {
                    this.messages = [];
                    this.prompt = '';
                    this.$nextTick(() => {
                        if (this.$refs.composerInput) {
                            this.$refs.composerInput.style.height = 'auto';
                            this.$refs.composerInput.focus();
                        }
                    });
                },

                askPrompt(text) {
                    this.prompt = text;
                    this.sendMessage();
                },

                autoResize(el) {
                    el.style.height = 'auto';
                    el.style.height = Math.min(el.scrollHeight, 160) + 'px';
                },

                latestAssistantId() {
                    for (let i = this.messages.length - 1; i >= 0; i--) {
                        if (this.messages[i].role === 'assistant' && !this.messages[i].isError) {
                            return this.messages[i].id;
                        }
                    }
                    return null;
                },

                scrollToBottom() {
                    this.$nextTick(() => {
                        const el = this.$refs.chatScroll;
                        if (el) {
                            el.scrollTop = el.scrollHeight;
                        }
                    });
                },

                async sendMessage() {
                    const text = this.prompt.trim();
                    if (!text || this.loading) return;

                    const historyPayload = this.messages
                        .filter((m) => !m.isError)
                        .slice(-6)
                        .map((m) => ({
                            role: m.role,
                            content: m.content,
                        }));

                    this.messages.push({
                        id: Date.now(),
                        role: 'user',
                        content: text,
                    });

                    this.prompt = '';
                    if (this.$refs.composerInput) {
                        this.$refs.composerInput.style.height = 'auto';
                    }

                    // Keep sidebar recent list fresh
                    if (!this.recentItems.some((r) => r.prompt.toLowerCase() === text.toLowerCase())) {
                        this.recentItems.unshift({ id: 'local_' + Date.now(), prompt: text });
                        this.recentItems = this.recentItems.slice(0, 12);
                    }

                    this.loading = true;
                    this.scrollToBottom();

                    try {
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        const res = await fetch(@js(route('audit.ai.query')), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrf,
                            },
                            body: JSON.stringify({
                                prompt: text,
                                history: historyPayload,
                            }),
                        });

                        const data = await res.json();
                        if (!res.ok || !data.ok) {
                            throw new Error(data.message || 'Unable to complete audit inquiry.');
                        }

                        const r = data.result;
                        const inspectors = r.row_inspectors || [];
                        const hasInspectable = inspectors.some((item) => item !== null);
                        const metaParts = [];
                        if (r.total_rows > 0) {
                            metaParts.push(`${r.total_rows} ${r.total_rows === 1 ? 'record' : 'records'}`);
                        }
                        if (r.data_source === 'bigquery') {
                            metaParts.push('Live Warehouse');
                        } else if (r.data_source === 'gemini') {
                            metaParts.push('Audit Guidance');
                        }

                        this.messages.push({
                            id: Date.now() + 1,
                            role: 'assistant',
                            content: r.summary,
                            sql: r.sql || '',
                            showSql: false,
                            columns: r.columns || [],
                            columnLabels: r.column_labels || {},
                            rows: r.rows || [],
                            rowInspectors: inspectors,
                            hasInspectableRows: hasInspectable,
                            totalRows: r.total_rows || 0,
                            exportUrl: r.export_url || null,
                            followUps: r.follow_ups || [],
                            metaLabel: metaParts.join(' | '),
                            copiedSummary: false,
                            copiedSql: false,
                            isError: false,
                        });
                    } catch (err) {
                        this.messages.push({
                            id: Date.now() + 1,
                            role: 'assistant',
                            content: err instanceof Error ? err.message : 'Unable to reach Audit AI right now.',
                            isError: true,
                        });
                    } finally {
                        this.loading = false;
                        this.scrollToBottom();
                    }
                },

                inspectMessageRow(msg, rowIndex) {
                    const target = msg.rowInspectors ? msg.rowInspectors[rowIndex] : null;
                    if (!target || !target.type || !target.id) return;
                    if (window.Alpine && window.Alpine.store('recordInspector')) {
                        window.Alpine.store('recordInspector').open(target.type, target.id, {}, false);
                    }
                },

                async copyText(value, msg, flagKey) {
                    if (!value) return;
                    try {
                        await navigator.clipboard.writeText(value);
                        msg[flagKey] = true;
                        setTimeout(() => {
                            msg[flagKey] = false;
                        }, 1600);
                    } catch (_) {}
                },
            };
        }
    </script>
@endpush
