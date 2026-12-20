@extends('layouts.app')

@section('title', 'Global Country to State Geo Map')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
        $fxRate = (float) $currencyMeta['rate'];
        $symbol = $currencyMeta['symbol'];
    @endphp

    <div class="space-y-6"
         x-data="geoMapWorkspace({
             countries: @js($data['countries']),
             fxRate: @js($fxRate),
             symbol: @js($symbol),
             currencyCode: @js($currencyMeta['code']),
         })"
         x-init="init()">

        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Global Country to State Geo Map
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('geography.map') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Geo Map</a>
                    <a href="{{ route('geography.behaviour') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Behaviour</a>
                    <a href="{{ route('geography.concentration') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Concentration</a>
                    <a href="{{ route('geography.currency-mix') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Currency Mix</a>
                    <a href="{{ route('geography.cx') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Customer CX</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Maps global payment volume and failure rates interactively from world to country to state level, allowing auditors to click any state to inspect its live transactions.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('geography.cx') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    Channel CX &rarr;
                </a>
                <a href="{{ route('geography.export') }}" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Global KPI Strip --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]" x-text="selected ? `${selected.country} Volume` : 'Global Volume'"></div>
                <div class="mt-3 text-3xl font-bold mp-tabular" x-text="formatCompact(activeVolumeUsd())"></div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Transactions</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular" x-text="activeTxns().toLocaleString()"></div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Failure Rate</div>
                <div class="mt-3 text-3xl font-bold mp-tabular"
                     :class="activeFailureRate() > 1.8 ? 'text-rose-700' : 'text-[#221D1B]'"
                     x-text="`${activeFailureRate().toFixed(2)}%`"></div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Top Market</div>
                <div class="mt-3 text-2xl font-bold text-[#221D1B]" x-text="selected ? selected.country : '{{ $kpis['top_market'] }}'"></div>
            </div>
        </section>

        {{-- Country Quick Selector Pills --}}
        <div class="rounded-2xl bg-white p-3 shadow-sm border border-slate-100 flex flex-wrap items-center gap-2">
            <button type="button"
                    @click="clearSelection()"
                    :class="!selected ? 'bg-[#2B1919] text-white' : 'bg-[#F7F7F7] text-slate-700 hover:bg-slate-200/80'"
                    class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-colors cursor-pointer">
                Global View (All 8 Markets)
            </button>
            <template x-for="(c, idx) in countries" :key="c.country">
                <button type="button"
                        @click="selectCountry(c.country)"
                        :class="selected && selected.country === c.country ? 'bg-[#B92622] text-white shadow-xs' : 'bg-[#F7F7F7] text-slate-700 hover:bg-slate-200/80'"
                        class="px-3 py-2 rounded-xl text-xs font-semibold transition-colors cursor-pointer">
                    <span class="opacity-70 mr-1" x-text="`#${idx + 1}`"></span>
                    <span x-text="c.country"></span>
                </button>
            </template>
        </div>

        {{-- Main Interactive ECharts World Map + State/Region Drill-Down Panel --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            {{-- ECharts Interactive World Choropleth Map --}}
            <div class="lg:col-span-7 rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <h2 class="text-sm font-bold text-[#221D1B]">Global Payment Volume Map</h2>
                    <button type="button"
                            x-show="selected"
                            @click="clearSelection()"
                            class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-700 cursor-pointer">
                        Reset to World
                    </button>
                </div>
                <div id="echarts-world-map" class="w-full h-[430px]"></div>
            </div>

            {{-- State / Region Drill-Down Panel --}}
            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between gap-2 pb-4 border-b border-slate-100">
                        <div>
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-[#B92622]"
                                 x-text="selected ? 'State / Region Drill-Down' : 'Global Market Ranking'"></div>
                            <h2 class="text-lg font-bold text-[#221D1B] mt-0.5"
                                x-text="selected ? `${selected.country} (${selected.currency})` : 'Top Operating Markets'"></h2>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-[#F7F7F7] text-[#221D1B] mp-tabular"
                              x-text="selected ? `${selected.states.length} regions` : `${countries.length} countries`"></span>
                    </div>

                    {{-- ECharts State/Market Horizontal Bar Chart --}}
                    <div id="echarts-drilldown-bar" class="w-full h-56 mt-3"></div>

                    {{-- Granular State or Country Rows --}}
                    <div class="mt-4 space-y-2 max-h-56 overflow-y-auto pr-1">
                        <template x-if="selected">
                            <div class="space-y-2">
                                <template x-for="st in selected.states" :key="st.state_region">
                                    <button type="button"
                                            @click="inspectState(st.state_region)"
                                            class="w-full text-left rounded-xl bg-[#F7F7F7] hover:bg-[#FFF2F1]/70 border border-slate-200/70 hover:border-[#B92622]/45 px-3.5 py-2.5 flex items-center justify-between gap-2 transition-colors cursor-pointer group">
                                        <div>
                                            <div class="text-sm font-semibold text-[#221D1B] group-hover:text-[#B92622]" x-text="st.state_region"></div>
                                            <div class="text-[11px] text-slate-500 mp-tabular" x-text="`${st.txn_count.toLocaleString()} transactions | Failure rate ${st.failure_rate_pct}%`"></div>
                                        </div>
                                        <div class="text-right mp-tabular">
                                            <div class="text-sm font-bold text-[#B92622]" x-text="formatCompact(st.volume_usd)"></div>
                                            <div class="text-[11px] text-slate-500" x-text="`Avg ${formatExact(st.avg_ticket_usd)}`"></div>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </template>

                        <template x-if="!selected">
                            <div class="space-y-2">
                                <template x-for="(c, idx) in countries" :key="c.country">
                                    <button type="button"
                                            @click="selectCountry(c.country)"
                                            class="w-full text-left rounded-xl bg-[#F7F7F7] hover:bg-[#FFF2F1]/70 border border-slate-200/70 hover:border-[#B92622]/40 px-3.5 py-2.5 flex items-center justify-between gap-2 transition-colors cursor-pointer">
                                        <div>
                                            <div class="text-sm font-semibold text-[#221D1B]" x-text="`#${idx + 1} ${c.country}`"></div>
                                            <div class="text-[11px] text-slate-500 mp-tabular" x-text="`${c.currency} | Failure rate ${c.failure_rate_pct}%`"></div>
                                        </div>
                                        <div class="text-right mp-tabular">
                                            <div class="text-sm font-bold text-[#B92622]" x-text="formatCompact(c.volume_usd)"></div>
                                            <div class="text-[11px] text-slate-500" x-text="`${c.share_pct}% share`"></div>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </section>

        {{-- Selected Country Channel CX Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden" x-show="selected" x-cloak>
            <div class="p-5 border-b border-slate-100">
                <h2 class="text-base font-bold text-[#221D1B]" x-text="selected ? `${selected.country} Channel Performance & Failure Breakdown` : ''"></h2>
                <p class="text-xs text-slate-500 mt-0.5">Payment channel reliability and volume distribution inside the selected country.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Channel</th>
                            <th class="px-5 py-3 text-right">Transactions</th>
                            <th class="px-5 py-3 text-right">Volume ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3 text-right">Failure Rate %</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        <template x-for="ch in (selected ? selected.channels : [])" :key="ch.channel">
                            <tr @click="$store.recordInspector.open('currency_corridor', `${selected.country}-${ch.channel}`, { country: selected.country, state_region: '', channel: ch.channel, currency: selected.currency }, false)"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-semibold text-[#221D1B]" x-text="ch.channel"></td>
                                <td class="px-5 py-3 text-right text-slate-700" x-text="ch.txn_count.toLocaleString()"></td>
                                <td class="px-5 py-3 text-right font-bold text-[#B92622]" x-text="formatCompact(ch.volume_usd)"></td>
                                <td class="px-5 py-3 text-right font-semibold" :class="ch.failure_rate_pct > 2.0 ? 'text-rose-700' : 'text-emerald-700'" x-text="`${ch.failure_rate_pct.toFixed(2)}%`"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        function geoMapWorkspace(config) {
            return {
                countries: config.countries,
                fxRate: config.fxRate,
                symbol: config.symbol,
                currencyCode: config.currencyCode,
                selected: null,
                worldChart: null,
                barChart: null,

                activeVolumeUsd() {
                    if (this.selected) return this.selected.volume_usd;
                    return this.countries.reduce((sum, c) => sum + c.volume_usd, 0);
                },
                activeTxns() {
                    if (this.selected) return this.selected.txn_count;
                    return this.countries.reduce((sum, c) => sum + c.txn_count, 0);
                },
                activeFailureRate() {
                    if (this.selected) return this.selected.failure_rate_pct;
                    const txns = this.activeTxns();
                    if (!txns) return 0;
                    const weighted = this.countries.reduce((sum, c) => sum + c.failure_rate_pct * c.txn_count, 0);
                    return weighted / txns;
                },
                formatCompact(usd) {
                    const n = Number(usd) * this.fxRate;
                    if (Math.abs(n) >= 1e12) return `${this.symbol}${(n / 1e12).toFixed(2)}T`;
                    if (Math.abs(n) >= 1e9) return `${this.symbol}${(n / 1e9).toFixed(2)}B`;
                    if (Math.abs(n) >= 1e6) return `${this.symbol}${(n / 1e6).toFixed(2)}M`;
                    if (Math.abs(n) >= 1e3) return `${this.symbol}${(n / 1e3).toFixed(1)}K`;
                    return `${this.symbol}${n.toFixed(0)}`;
                },
                formatExact(usd) {
                    const n = Number(usd) * this.fxRate;
                    return `${this.symbol}${n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                },
                selectCountry(name) {
                    const found = this.countries.find((c) => c.country === name);
                    if (!found) return;
                    this.selected = found;
                    this.renderBarChart();
                },
                clearSelection() {
                    this.selected = null;
                    this.renderBarChart();
                },
                async init() {
                    await this.$nextTick();
                    if (!window.echarts) return;

                    const mapEl = document.getElementById('echarts-world-map');
                    const barEl = document.getElementById('echarts-drilldown-bar');
                    if (barEl) {
                        this.barChart = window.echarts.init(barEl);
                        this.renderBarChart();
                    }

                    if (!mapEl) return;
                    try {
                        const res = await fetch('/geo/world.json');
                        const worldGeoJson = await res.json();
                        window.echarts.registerMap('world', worldGeoJson);

                        this.worldChart = window.echarts.init(mapEl);
                        const mapSeriesData = this.countries.map((c) => ({
                            name: c.country,
                            value: Number((c.volume_usd * this.fxRate).toFixed(2)),
                            rawCountry: c,
                        }));

                        const maxVal = Math.max(...mapSeriesData.map((d) => d.value), 1);

                        this.worldChart.setOption({
                            tooltip: {
                                trigger: 'item',
                                backgroundColor: '#221D1B',
                                borderColor: '#492322',
                                textStyle: { color: '#F8FAFC', fontSize: 12 },
                                formatter: (params) => {
                                    if (!params.data || !params.data.rawCountry) {
                                        return `${params.name}<br/>No active payment volume`;
                                    }
                                    const c = params.data.rawCountry;
                                    return `<strong>${c.country}</strong> (${c.currency})<br/>Volume: ${this.formatCompact(c.volume_usd)}<br/>Txns: ${c.txn_count.toLocaleString()}<br/>Failure Rate: ${c.failure_rate_pct}%<br/><span style="color:#F8BBB5">Click to inspect ${c.states.length} states</span>`;
                                },
                            },
                            visualMap: {
                                min: 0,
                                max: maxVal,
                                left: 'left',
                                bottom: 8,
                                text: ['High Volume', 'Low'],
                                textStyle: { color: '#475569', fontSize: 11 },
                                inRange: { color: ['#FCE8E6', '#E58A84', '#D44842', '#B92622', '#492322'] },
                                calculable: false,
                            },
                            series: [{
                                name: 'Payment Volume',
                                type: 'map',
                                map: 'world',
                                roam: true,
                                emphasis: {
                                    label: { show: false },
                                    itemStyle: { areaColor: '#B92622' },
                                },
                                itemStyle: {
                                    areaColor: '#E2E8F0',
                                    borderColor: '#FFFFFF',
                                    borderWidth: 0.7,
                                },
                                data: mapSeriesData,
                            }],
                        });

                        this.worldChart.on('click', (params) => {
                            if (params.name) {
                                this.selectCountry(params.name);
                            }
                        });

                        window.addEventListener('resize', () => {
                            this.worldChart && this.worldChart.resize();
                            this.barChart && this.barChart.resize();
                        });
                    } catch (e) {
                        console.error('World GeoJSON load error:', e);
                    }
                },
                renderBarChart() {
                    if (!this.barChart) return;
                    const items = this.selected
                        ? this.selected.states.map((s) => ({ label: s.state_region, value: Number((s.volume_usd * this.fxRate).toFixed(2)) }))
                        : this.countries.map((c) => ({ label: c.country, value: Number((c.volume_usd * this.fxRate).toFixed(2)) }));

                    this.barChart.setOption({
                        grid: { left: 10, right: 16, top: 8, bottom: 8, containLabel: true },
                        tooltip: {
                            trigger: 'axis',
                            axisPointer: { type: 'shadow' },
                            backgroundColor: '#221D1B',
                            textStyle: { color: '#FFFFFF', fontSize: 12 },
                            formatter: (params) => `${params[0].name}: ${this.formatCompact(params[0].value / this.fxRate)}`,
                        },
                        xAxis: { type: 'value', show: false },
                        yAxis: {
                            type: 'category',
                            inverse: true,
                            data: items.map((i) => i.label),
                            axisLine: { show: false },
                            axisTick: { show: false },
                            axisLabel: { color: '#0F172A', fontWeight: 600, fontSize: 11 },
                        },
                        series: [{
                            type: 'bar',
                            data: items.map((i) => i.value),
                            barWidth: 14,
                            cursor: 'pointer',
                            itemStyle: { color: this.selected ? '#B92622' : '#B92622', borderRadius: [0, 6, 6, 0] },
                        }],
                    });

                    this.barChart.off('click');
                    this.barChart.on('click', (params) => {
                        if (!params.name) return;
                        if (this.selected) {
                            this.inspectState(params.name);
                        } else {
                            this.selectCountry(params.name);
                        }
                    });
                },
                inspectState(stateName) {
                    if (!this.selected || !stateName) return;
                    if (window.Alpine && window.Alpine.store('recordInspector')) {
                        window.Alpine.store('recordInspector').open(
                            'state_transactions',
                            stateName,
                            {
                                country: this.selected.country,
                                state_region: stateName,
                                page: 1,
                            },
                            false,
                        );
                    }
                },
            };
        }
    </script>
@endpush
