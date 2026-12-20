{{-- Universal Live Audit Record Inspector Modal --}}
<div x-data
     x-show="$store.recordInspector.isOpen"
     x-cloak
     @keydown.escape.window="$store.recordInspector.close()"
     class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
     role="dialog"
     aria-modal="true"
     aria-label="Audit Record Details">

    {{-- Backdrop --}}
    <div x-show="$store.recordInspector.isOpen"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
          @click="$store.recordInspector.close()"
          class="fixed inset-0 bg-[#221D1B]/60 backdrop-blur-[2px]"></div>

    {{-- Modal Container --}}
    <div x-show="$store.recordInspector.isOpen"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-3 scale-[0.98]"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
         x-transition:leave-end="opacity-0 translate-y-2 scale-[0.98]"
         class="relative z-10 w-full max-w-4xl max-h-[88vh] rounded-2xl bg-white shadow-2xl border border-[#E9E3DE] flex flex-col overflow-hidden">

        {{-- Deep Espresso-Maroon Executive Header --}}
        <div class="rhd-hero-surface text-white px-6 py-4 flex items-start justify-between gap-4 shrink-0">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <template x-if="$store.recordInspector.history.length > 0">
                        <button type="button"
                                @click="$store.recordInspector.goBack()"
                                class="px-2 py-0.5 rounded-md bg-white/10 hover:bg-white/20 text-[11px] font-semibold text-[#F4DFD9] transition-colors cursor-pointer">
                            &larr; Back
                        </button>
                    </template>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-[#F4DFD9]"
                          x-text="$store.recordInspector.data?.category || 'Audit Record Details'"></span>
                    <template x-if="$store.recordInspector.data?.badge">
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold border"
                              :class="{
                                  'bg-rose-500/20 text-rose-100 border-rose-400/35': $store.recordInspector.data.badge.tone === 'danger',
                                  'bg-amber-500/20 text-amber-100 border-amber-400/35': $store.recordInspector.data.badge.tone === 'warning',
                                  'bg-emerald-500/20 text-emerald-100 border-emerald-400/35': $store.recordInspector.data.badge.tone === 'success',
                                  'bg-sky-500/20 text-[#F9E8E4] border-sky-400/35': $store.recordInspector.data.badge.tone === 'info'
                              }"
                              x-text="$store.recordInspector.data.badge.label"></span>
                    </template>
                </div>

                <h3 class="mt-1 text-lg font-bold tracking-tight text-white truncate"
                    x-text="$store.recordInspector.loading ? 'Loading live audit record...' : ($store.recordInspector.data?.title || 'Audit Record')"></h3>
                <p class="mt-0.5 text-xs text-slate-300 truncate"
                   x-show="!$store.recordInspector.loading && $store.recordInspector.data?.subtitle"
                   x-text="$store.recordInspector.data?.subtitle"></p>
            </div>

            <button type="button"
                    @click="$store.recordInspector.close()"
                    class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-white/10 transition-colors cursor-pointer shrink-0"
                    aria-label="Close record details">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        {{-- Body --}}
        <div class="flex-1 overflow-y-auto p-6 space-y-6 bg-[#F7F7F7]">
            {{-- Loading Skeleton --}}
            <template x-if="$store.recordInspector.loading">
                <div class="space-y-4">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div class="h-20 rounded-xl bg-white border border-slate-200/80 p-4">
                            <div class="h-2.5 w-20 bg-slate-200 rounded"></div>
                            <div class="mt-3 h-6 w-24 bg-slate-200 rounded"></div>
                        </div>
                        <div class="h-20 rounded-xl bg-white border border-slate-200/80 p-4">
                            <div class="h-2.5 w-20 bg-slate-200 rounded"></div>
                            <div class="mt-3 h-6 w-24 bg-slate-200 rounded"></div>
                        </div>
                        <div class="h-20 rounded-xl bg-white border border-slate-200/80 p-4">
                            <div class="h-2.5 w-20 bg-slate-200 rounded"></div>
                            <div class="mt-3 h-6 w-24 bg-slate-200 rounded"></div>
                        </div>
                        <div class="h-20 rounded-xl bg-white border border-slate-200/80 p-4">
                            <div class="h-2.5 w-20 bg-slate-200 rounded"></div>
                            <div class="mt-3 h-6 w-24 bg-slate-200 rounded"></div>
                        </div>
                    </div>
                    <div class="h-44 rounded-xl bg-white border border-slate-200/80 p-5 space-y-3">
                        <div class="h-3 w-36 bg-slate-200 rounded"></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="h-10 bg-slate-100 rounded-lg"></div>
                            <div class="h-10 bg-slate-100 rounded-lg"></div>
                            <div class="h-10 bg-slate-100 rounded-lg"></div>
                            <div class="h-10 bg-slate-100 rounded-lg"></div>
                        </div>
                    </div>
                </div>
            </template>

            {{-- Error State --}}
            <template x-if="!$store.recordInspector.loading && $store.recordInspector.error">
                <div class="rounded-2xl bg-rose-50 border border-rose-200 p-5 text-sm text-rose-800">
                    <div class="font-semibold">Unable to Load Record</div>
                    <p class="mt-1 text-xs" x-text="$store.recordInspector.error"></p>
                </div>
            </template>

            {{-- Loaded Content --}}
            <template x-if="!$store.recordInspector.loading && $store.recordInspector.data">
                <div class="space-y-5">
                    {{-- Optional Customer Pivot Action --}}
                    <template x-if="$store.recordInspector.data.pivot">
                        <div class="flex items-center justify-between rounded-xl bg-[#FFF2F1] border border-[#F3D5D2] px-4 py-3">
                            <span class="text-xs font-medium text-[#221D1B]">Linked customer profile available with full transaction history.</span>
                            <button type="button"
                                    @click="$store.recordInspector.open($store.recordInspector.data.pivot.type, $store.recordInspector.data.pivot.id, {}, true)"
                                    class="px-3 py-1.5 rounded-lg bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold transition-colors cursor-pointer"
                                    x-text="$store.recordInspector.data.pivot.label"></button>
                        </div>
                    </template>

                    {{-- Summary KPIs --}}
                    <template x-if="$store.recordInspector.data.kpis && $store.recordInspector.data.kpis.length > 0">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <template x-for="(kpi, idx) in $store.recordInspector.data.kpis" :key="idx">
                                <div class="rounded-xl bg-white border border-[#E9E3DE] p-4 shadow-2xs">
                                    <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500" x-text="kpi.label"></div>
                                    <div class="mt-1.5 text-lg font-bold text-[#221D1B] mp-tabular truncate" x-text="kpi.value"></div>
                                </div>
                            </template>
                        </div>
                    </template>

                    {{-- Key-Value Audit Attributes --}}
                    <div class="rounded-2xl bg-white border border-[#E9E3DE] p-5 shadow-2xs">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-stone-500 pb-3 border-b border-[#F2ECE7]">
                            Audit Profile &amp; Attributes
                        </h4>
                        <dl class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-xs">
                            <template x-for="[label, value] in Object.entries($store.recordInspector.data.details || {})" :key="label">
                                <div class="flex flex-col py-1.5 border-b border-[#F8F5F2]">
                                    <dt class="text-[11px] font-medium text-stone-500" x-text="label"></dt>
                                    <dd class="mt-0.5 font-semibold text-[#221D1B] break-words" x-text="value || 'Not Recorded'"></dd>
                                </div>
                            </template>
                        </dl>
                    </div>

                    {{-- Related Live Transactions / Linked Evidence --}}
                    <template x-if="$store.recordInspector.data.related && $store.recordInspector.data.related.rows && $store.recordInspector.data.related.rows.length > 0">
                        <div class="rounded-2xl bg-white border border-[#E9E3DE] shadow-2xs overflow-hidden">
                            <div class="px-5 py-3.5 border-b border-[#F2ECE7] flex items-center justify-between">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-[#221D1B]"
                                    x-text="$store.recordInspector.data.related.title"></h4>
                                <span class="text-[11px] font-medium text-stone-500 mp-tabular"
                                      x-text="`${$store.recordInspector.data.related.rows.length} records`"></span>
                            </div>

                            <div class="overflow-x-auto max-h-64">
                                <table class="min-w-full divide-y divide-[#F2ECE7] text-left text-xs">
                                    <thead class="bg-[#F6F1ED] text-[10px] font-semibold uppercase tracking-wider text-stone-600 sticky top-0">
                                        <tr>
                                            <template x-for="(col, cIdx) in $store.recordInspector.data.related.columns" :key="cIdx">
                                                <th class="px-4 py-2.5 whitespace-nowrap" x-text="col"></th>
                                            </template>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#F2ECE7] bg-white">
                                        <template x-for="(r, rIdx) in $store.recordInspector.data.related.rows" :key="rIdx">
                                            <tr @click="if (r.inspect) { $store.recordInspector.open(r.inspect.type, r.inspect.id, r.inspect.context || {}, true); }"
                                                :class="r.inspect ? 'cursor-pointer hover:bg-[#FFF2F1]/70 transition-colors' : 'hover:bg-[#F6F1ED]/50'">
                                                <template x-for="(cell, cellIdx) in r.cells" :key="cellIdx">
                                                    <td class="px-4 py-2.5 whitespace-nowrap"
                                                        :class="cellIdx === 1 && r.inspect ? 'font-mono font-semibold text-[#B92622]' : 'text-stone-700 mp-tabular'"
                                                        x-text="cell"></td>
                                                </template>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>

                            {{-- Pagination Controls when paginated --}}
                            <template x-if="$store.recordInspector.data.pagination && $store.recordInspector.data.pagination.total_pages > 1">
                                <div class="px-5 py-3 bg-[#F6F1ED] border-t border-[#E9E3DE] flex items-center justify-between gap-3 text-xs">
                                    <span class="text-stone-600 mp-tabular"
                                          x-text="`Page ${$store.recordInspector.data.pagination.page} of ${$store.recordInspector.data.pagination.total_pages} (${$store.recordInspector.data.pagination.total.toLocaleString()} total)`"></span>
                                    <div class="flex items-center gap-2">
                                        <button type="button"
                                                :disabled="$store.recordInspector.data.pagination.page <= 1 || $store.recordInspector.loading"
                                                @click="$store.recordInspector.goToPage($store.recordInspector.data.pagination.page - 1)"
                                                class="px-3 py-1.5 rounded-lg border border-[#E9E3DE] bg-white hover:bg-[#FFF2F1] disabled:opacity-40 text-xs font-semibold text-[#221D1B] cursor-pointer">
                                            &larr; Previous
                                        </button>
                                        <button type="button"
                                                :disabled="$store.recordInspector.data.pagination.page >= $store.recordInspector.data.pagination.total_pages || $store.recordInspector.loading"
                                                @click="$store.recordInspector.goToPage($store.recordInspector.data.pagination.page + 1)"
                                                class="px-3 py-1.5 rounded-lg bg-[#B92622] hover:bg-[#971E18] disabled:opacity-40 text-xs font-semibold text-white cursor-pointer">
                                            Next &rarr;
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
        </div>

        {{-- Footer Actions --}}
        <div class="bg-white border-t border-[#E9E3DE] px-6 py-3.5 flex flex-wrap items-center justify-between gap-3 shrink-0">
            <span class="text-[11px] text-stone-500">Live data verified directly from the audit warehouse</span>
            <div class="flex items-center gap-2">
                <template x-if="$store.recordInspector.data?.ai_prompt">
                    <button type="button"
                            @click="const p = $store.recordInspector.data.ai_prompt; $store.recordInspector.close(); $store.auditShell.openAiDrawer(p);"
                            class="px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold transition-colors cursor-pointer">
                        Ask Audit AI About This Record
                    </button>
                </template>
                <button type="button"
                        @click="$store.recordInspector.close()"
                        class="px-3.5 py-2 rounded-xl border border-[#E9E3DE] bg-white hover:bg-[#F6F1ED] text-xs font-semibold text-[#221D1B] transition-colors cursor-pointer">
                    Close
                </button>
            </div>
        </div>
    </div>
</div>
