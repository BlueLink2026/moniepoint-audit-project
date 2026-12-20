@php
    $drawerFirstName = explode(' ', trim((string) (auth()->user()?->name ?? 'Auditor')))[0] ?: 'Auditor';
@endphp

{{-- Floating Bottom-Right Gemini Trigger Pill (hidden on full-page Audit AI route) --}}
@unless (request()->routeIs('audit.ai'))
    <button type="button"
            @click="$store.auditShell.toggleAiDrawer()"
            class="fixed bottom-6 right-6 z-40 inline-flex items-center gap-2.5 pl-4 pr-5 py-3 rounded-full bg-white hover:bg-[#FFF2F1] text-[#221D1B] text-sm font-semibold shadow-lg shadow-[#221D1B]/15 border border-[#E9E3DE] hover:border-[#B92622]/45 transition-all cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#B92622] focus:ring-offset-2">
        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-gradient-to-br from-[#B92622] via-[#971E18] to-[#492322] text-white">
            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12 2L14.55 9.45L22 12L14.55 14.55L12 22L9.45 14.55L2 12L9.45 9.45L12 2Z" />
            </svg>
        </span>
        <span>Ask Audit AI</span>
    </button>
@endunless

{{-- Backdrop --}}
<div x-show="$store.auditShell.aiDrawerOpen"
     x-cloak
     x-transition:enter="transition-opacity ease-out duration-200"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition-opacity ease-in duration-150"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     @click="$store.auditShell.closeAiDrawer()"
     class="fixed inset-0 bg-[#221D1B]/35 backdrop-blur-[1px] z-50"></div>

{{-- Slide-Out Gemini-Standard Audit AI Drawer --}}
<aside x-show="$store.auditShell.aiDrawerOpen"
       x-cloak
       x-transition:enter="transform transition ease-out duration-250"
       x-transition:enter-start="translate-x-full"
       x-transition:enter-end="translate-x-0"
       x-transition:leave="transform transition ease-in duration-200"
       x-transition:leave-start="translate-x-0"
       x-transition:leave-end="translate-x-full"
       class="fixed inset-y-0 right-0 w-full max-w-[560px] bg-white shadow-2xl border-l border-slate-200/80 z-50 flex flex-col"
       aria-label="RedHotDealz Audit AI Assistant">

    {{-- Clean White Gemini Header --}}
    <div class="px-5 py-3.5 bg-white border-b border-[#E9E3DE] flex items-center justify-between gap-3 shrink-0">
        <div class="flex items-center gap-2.5">
            <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-gradient-to-br from-[#FFF2F1] to-[#FDE4E2] text-[#B92622]">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M12 2L14.55 9.45L22 12L14.55 14.55L12 22L9.45 14.55L2 12L9.45 9.45L12 2Z" />
                </svg>
            </span>
            <div>
                <div class="text-sm font-semibold tracking-tight text-[#221D1B]">RedHotDealz Audit AI</div>
                <div class="text-[11px] text-slate-400">
                    {{ $auditContext['currency']['code'] }} | {{ $auditContext['piiMasked'] ? 'PII Protected' : 'PII Visible' }}
                </div>
            </div>
        </div>

        <div class="flex items-center gap-1">
            <button type="button"
                    x-show="$store.auditShell.aiHistory.length > 0"
                    @click="$store.auditShell.clearAiHistory()"
                    title="New chat"
                    class="p-2 rounded-full text-slate-500 hover:text-[#221D1B] hover:bg-slate-100 transition-colors cursor-pointer">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
            </button>

            <a href="{{ route('audit.ai') }}"
               title="Open full workspace"
               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-full text-xs font-medium text-slate-600 hover:text-[#B92622] hover:bg-slate-100 transition-colors">
                <span>Expand</span>
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                </svg>
            </a>

            <button type="button"
                    @click="$store.auditShell.closeAiDrawer()"
                    class="p-2 rounded-full text-slate-500 hover:text-[#221D1B] hover:bg-slate-100 transition-colors cursor-pointer"
                    aria-label="Close Audit AI drawer">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>

    {{-- Open White Conversation Canvas --}}
    <div id="audit-ai-drawer-scroll" class="flex-1 overflow-y-auto px-5 py-6 bg-white scroll-smooth">

        {{-- Empty State Gemini Greeting --}}
        <template x-if="$store.auditShell.aiHistory.length === 0 && !$store.auditShell.aiLoading">
            <div class="min-h-full flex flex-col justify-center space-y-6 py-4">
                <div class="space-y-1">
                    <h2 class="text-2xl font-semibold tracking-tight gemini-gradient-text">
                        Hello, {{ $drawerFirstName }}
                    </h2>
                    <p class="text-lg font-medium text-slate-400">
                        How can I help with your review?
                    </p>
                </div>

                <div class="space-y-2">
                    @foreach ([
                        'Summarize unreconciled settlement exposure aged 14+ days by partner',
                        'Show top fee undercharging channels and currencies by shortfall',
                        'List Tier 1 KYC limit breaches above $1,000',
                        'Identify ledger postings over authority limits or self-approved',
                    ] as $starter)
                        <button type="button"
                                @click="$store.auditShell.submitShellPrompt(@js($starter))"
                                class="w-full text-left rounded-2xl bg-[#FAF7F5] hover:bg-[#FFF2F1] border border-slate-200/75 hover:border-[#B92622]/35 px-4 py-3 text-[13px] font-medium text-slate-700 hover:text-[#221D1B] transition-all cursor-pointer flex items-center justify-between gap-3">
                            <span>{{ $starter }}</span>
                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </button>
                    @endforeach
                </div>
            </div>
        </template>

        {{-- Conversation Thread --}}
        <div x-show="$store.auditShell.aiHistory.length > 0 || $store.auditShell.aiLoading" class="space-y-6">
            <template x-for="msg in $store.auditShell.aiHistory" :key="msg.id">
                <div>
                    {{-- User Bubble --}}
                    <template x-if="msg.role === 'user'">
                        <div class="flex justify-end">
                            <div class="max-w-[85%] rounded-[22px] rounded-tr-md bg-[#FFF2F1] text-[#221D1B] px-4 py-2.5 text-sm leading-relaxed">
                                <p class="whitespace-pre-wrap" x-text="msg.content"></p>
                            </div>
                        </div>
                    </template>

                    {{-- Assistant Open-Canvas Turn --}}
                    <template x-if="msg.role === 'assistant'">
                        <div class="flex items-start gap-3">
                            <div class="w-7 h-7 rounded-full flex items-center justify-center shrink-0 mt-0.5"
                                 :class="msg.isError ? 'bg-rose-50 text-rose-600' : 'bg-gradient-to-br from-[#FFF2F1] to-[#FFF2F1] text-[#B92622]'">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M12 2L14.55 9.45L22 12L14.55 14.55L12 22L9.45 14.55L2 12L9.45 9.45L12 2Z" />
                                </svg>
                            </div>

                            <div class="flex-1 min-w-0 space-y-3">
                                <template x-if="msg.isError">
                                    <div class="rounded-2xl bg-rose-50 border border-rose-200 px-3.5 py-2.5 text-xs text-rose-800" x-text="msg.content"></div>
                                </template>

                                <template x-if="!msg.isError">
                                    <div class="text-sm text-slate-800 gemini-prose"
                                         x-html="window.formatAuditAiMarkdown(msg.content)"></div>
                                </template>

                                {{-- Compact Clickable Evidence Table --}}
                                <template x-if="msg.rows && msg.rows.length > 0">
                                    <div class="rounded-2xl border border-slate-200/90 overflow-hidden bg-white">
                                        <div class="px-3 py-2 bg-[#FAF7F5] border-b border-slate-200/75 flex items-center justify-between text-[11px]">
                                            <span class="font-semibold text-[#221D1B]" x-text="`Evidence (${msg.rows.length} of ${msg.totalRows})`"></span>
                                            <span x-show="msg.hasInspectableRows" class="text-[#B92622] font-medium">Click row to inspect</span>
                                        </div>
                                        <div class="overflow-x-auto">
                                            <table class="min-w-full divide-y divide-slate-100 text-[11px] mp-tabular">
                                                <thead class="bg-white text-left text-slate-500 font-semibold">
                                                    <tr>
                                                        <template x-for="col in msg.columns.slice(0, 4)" :key="col">
                                                            <th class="px-3 py-2 whitespace-nowrap"
                                                                x-text="(msg.columnLabels && msg.columnLabels[col]) ? msg.columnLabels[col] : col"></th>
                                                        </template>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100 bg-white">
                                                    <template x-for="(r, rIdx) in msg.rows" :key="rIdx">
                                                        <tr @click="$store.auditShell.inspectDrawerRow(msg, rIdx)"
                                                            :class="(msg.rowInspectors && msg.rowInspectors[rIdx]) ? 'hover:bg-[#FFF2F1] cursor-pointer transition-colors' : 'hover:bg-slate-50/70'">
                                                            <template x-for="col in msg.columns.slice(0, 4)" :key="col">
                                                                <td class="px-3 py-1.5 whitespace-nowrap text-slate-700"
                                                                    x-text="window.formatAuditCell(r[col], col)"></td>
                                                            </template>
                                                        </tr>
                                                    </template>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </template>

                                {{-- Collapsed Verification Query --}}
                                <div x-show="msg.showSql && msg.sql"
                                     x-transition
                                     class="rounded-xl bg-[#221D1B] text-slate-100 p-3 space-y-2">
                                    <div class="flex items-center justify-between text-[11px] text-slate-300">
                                        <span class="font-semibold">Read-Only Verification Query</span>
                                        <button type="button"
                                                @click="$store.auditShell.copyDrawerText(msg.sql, msg, 'copiedSql')"
                                                class="px-2 py-0.5 rounded bg-white/10 hover:bg-white/20 text-white cursor-pointer"
                                                x-text="msg.copiedSql ? 'Copied' : 'Copy'"></button>
                                    </div>
                                    <pre class="font-mono text-[11px] overflow-x-auto leading-relaxed text-[#F9E8E4]" x-text="msg.sql"></pre>
                                </div>

                                {{-- Subtle Gemini Toolbar --}}
                                <template x-if="!msg.isError">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <button type="button"
                                                    @click="$store.auditShell.copyDrawerText(msg.content, msg, 'copiedSummary')"
                                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-[11px] font-medium text-slate-500 hover:text-[#221D1B] hover:bg-slate-100 transition-colors cursor-pointer">
                                                <span x-text="msg.copiedSummary ? 'Copied' : 'Copy'"></span>
                                            </button>

                                            <template x-if="msg.exportUrl">
                                                <a :href="msg.exportUrl"
                                                   class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-[11px] font-medium text-slate-500 hover:text-[#221D1B] hover:bg-slate-100 transition-colors">
                                                    Export CSV
                                                </a>
                                            </template>

                                            <template x-if="msg.sql">
                                                <button type="button"
                                                        @click="msg.showSql = !msg.showSql"
                                                        class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-[11px] font-medium text-slate-500 hover:text-[#221D1B] hover:bg-slate-100 transition-colors cursor-pointer"
                                                        x-text="msg.showSql ? 'Hide query' : 'Query'"></button>
                                            </template>
                                        </div>

                                        <span class="text-[10px] text-slate-400" x-text="msg.metaLabel"></span>
                                    </div>
                                </template>

                                {{-- Follow-up Suggestions --}}
                                <template x-if="msg.followUps && msg.followUps.length > 0 && msg.id === $store.auditShell.latestAssistantId()">
                                    <div class="flex flex-wrap gap-1.5 pt-0.5">
                                        <template x-for="(fu, fIdx) in msg.followUps.slice(0, 2)" :key="fIdx">
                                            <button type="button"
                                                    @click="$store.auditShell.submitShellPrompt(fu)"
                                                    class="px-3 py-1 rounded-full bg-white hover:bg-[#FFF2F1] border border-slate-200 hover:border-[#B92622]/40 text-[11px] font-medium text-slate-600 hover:text-[#B92622] transition-colors cursor-pointer text-left"
                                                    x-text="fu"></button>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            {{-- Gemini Thinking Shimmer --}}
            <div x-show="$store.auditShell.aiLoading" class="flex items-start gap-3">
                <div class="w-7 h-7 rounded-full bg-gradient-to-br from-[#FFF2F1] to-[#FFF2F1] text-[#B92622] flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="w-3.5 h-3.5 gemini-sparkle-thinking" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2L14.55 9.45L22 12L14.55 14.55L12 22L9.45 14.55L2 12L9.45 9.45L12 2Z" />
                    </svg>
                </div>
                <div class="flex-1 space-y-2 pt-1">
                    <div class="text-[11px] font-medium text-slate-500">Analyzing live audit records...</div>
                    <div class="h-3 w-full rounded-full gemini-shimmer"></div>
                    <div class="h-3 w-4/5 rounded-full gemini-shimmer"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Floating Pill Prompt Composer --}}
    <form @submit.prevent="$store.auditShell.submitShellPrompt()" class="px-4 pb-4 pt-2 bg-white border-t border-slate-100 shrink-0">
        <div class="rounded-[24px] bg-[#F6F1ED] focus-within:bg-white border border-slate-200/80 focus-within:border-[#B92622]/45 px-4 py-2.5 flex items-end gap-2 transition-all">
            <label for="audit-ai-prompt" class="sr-only">Ask RedHotDealz Audit AI</label>
            <textarea id="audit-ai-prompt"
                      rows="1"
                      x-model="$store.auditShell.aiPrompt"
                      @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $store.auditShell.submitShellPrompt(); }"
                      placeholder="Ask RedHotDealz Audit AI"
                      class="flex-1 bg-transparent text-sm text-[#221D1B] placeholder:text-stone-500 focus:outline-none resize-none max-h-28 py-1 leading-relaxed"></textarea>

            <button type="submit"
                    :disabled="$store.auditShell.aiLoading || !$store.auditShell.aiPrompt.trim()"
                    aria-label="Send message"
                    class="w-8 h-8 rounded-full bg-[#B92622] hover:bg-[#971E18] disabled:bg-slate-200 disabled:text-slate-400 text-white flex items-center justify-center transition-all cursor-pointer disabled:cursor-not-allowed shrink-0">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 10.5L12 3m0 0l7.5 7.5M12 3v18" />
                </svg>
            </button>
        </div>
    </form>
</aside>
