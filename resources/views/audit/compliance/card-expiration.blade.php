@extends('layouts.app')

@section('title', 'Card Expiration')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Card Expiration
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    {{-- Hidden for demo: <a href="{{ route('compliance.expired-documents') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Expired Docs</a> --}}
                    <a href="{{ route('compliance.incomplete-verification') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Incomplete KYC</a>
                    <a href="{{ route('compliance.gl-doa') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Policy Violations</a>
                    <a href="{{ route('compliance.card-expiration') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Card Expiration</a>
                    <a href="{{ route('compliance.card-usage') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Card Usage</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Monitors issued payment cards across expiration windows and already-expired status to prevent unauthorized card usage and manage timely lifecycle renewals.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('compliance.card-expiration.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Identify all cards in card_lifecycle_audit with txns_after_expiry > 0 and list cards expiring within 30 days by scheme.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Post-Expiry Active Breaches</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">{{ number_format($kpis['breach_cards']) }}</div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['post_expiry_txns']) }} unauthorized post-expiry transactions</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Expired Cards</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['expired_cards']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Past expiry date</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Expiring in 0 to 30 Days</div>
                <div class="mt-3 text-3xl font-bold text-amber-700 mp-tabular">{{ number_format($kpis['expiring_30d']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Renewal queue priority</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Monitored Portfolio</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['total_cards']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Visa, Mastercard &amp; Verve</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Card Portfolio by Expiry Window</h2>
                    <span class="text-xs text-slate-400">Card Lifecycle Register</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="cardExpiryBucketChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Card Scheme Distribution</h2>
                    <span class="text-xs text-slate-500 mp-tabular">{{ number_format($kpis['total_cards']) }} cards</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="cardSchemeChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('compliance.card-expiration') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search token, PAN, customer..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="expiry_bucket" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Expiry Windows</option>
                    @foreach ($options['buckets'] as $b)
                        <option value="{{ $b }}" @selected($filters['expiry_bucket'] === $b)>{{ $b }}</option>
                    @endforeach
                </select>

                <select name="card_scheme" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Schemes</option>
                    @foreach ($options['schemes'] as $s)
                        <option value="{{ $s }}" @selected($filters['card_scheme'] === $s)>{{ $s }}</option>
                    @endforeach
                </select>

                <select name="country" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Countries</option>
                    @foreach ($options['countries'] as $c)
                        <option value="{{ $c }}" @selected($filters['country'] === $c)>{{ $c }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('compliance.card-expiration') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Card Token</th>
                            <th class="px-5 py-3.5">Masked PAN</th>
                            <th class="px-5 py-3.5">Customer</th>
                            <th class="px-5 py-3.5">Country</th>
                            <th class="px-5 py-3.5">Scheme / Type</th>
                            <th class="px-5 py-3.5">Expiry Date</th>
                            <th class="px-5 py-3.5 text-right">Days</th>
                            <th class="px-5 py-3.5 text-right">Post-Expiry Activity</th>
                            <th class="px-5 py-3.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $status = (string) ($row['card_status'] ?? 'Active');
                                $after = (int) ($row['txns_after_expiry'] ?? 0);
                                $badgeClass = match (true) {
                                    $status === 'Active (Breach)' || $after > 0 => 'bg-rose-50 text-rose-700 border-rose-200',
                                    $status === 'Expired' => 'bg-slate-100 text-slate-700 border-slate-200',
                                    $status === 'Renewal Pending' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                };
                            @endphp
                            <tr data-inspect-type="card"
                                data-inspect-id="{{ $row['card_token'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors {{ $after > 0 ? 'bg-rose-50/35' : '' }}">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['card_token'] ?? '' }}</td>
                                <td class="px-5 py-3 font-mono text-slate-700 whitespace-nowrap">{{ $row['masked_pan'] ?? '' }}</td>
                                <td class="px-5 py-3 font-mono text-slate-600 whitespace-nowrap">{{ $pii->maskIdentifier((string) ($row['customer_id'] ?? '')) }}</td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">{{ $row['country'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="font-medium text-[#B92622]">{{ $row['card_scheme'] ?? '' }}</span>
                                    <span class="text-slate-400"> / </span>
                                    <span class="text-slate-600">{{ $row['card_type'] ?? '' }}</span>
                                </td>
                                <td class="px-5 py-3 text-slate-700 mp-tabular whitespace-nowrap">{{ $row['expiry_date'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right font-semibold mp-tabular {{ ((int) ($row['days_to_expiry'] ?? 0)) < 0 ? 'text-rose-700' : 'text-slate-700' }}">
                                    {{ (int) ($row['days_to_expiry'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3 text-right font-bold mp-tabular {{ $after > 0 ? 'text-rose-700' : 'text-slate-400' }}">
                                    {{ $after }}
                                </td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $badgeClass }}">
                                        {{ $status }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No card records match the selected filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof window.Chart === 'undefined') return;

            const charts = @json($data['charts']);

            const bCtx = document.getElementById('cardExpiryBucketChart');
            if (bCtx) {
                new window.Chart(bCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.bucket_labels,
                        datasets: [{
                            label: 'Cards',
                            data: charts.bucket_counts,
                            backgroundColor: ['#E11D48', '#D97706', '#B92622', '#E58A84', '#10B981'],
                            borderRadius: 6,
                            maxBarThickness: 42,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { grid: { color: '#F1F5F9' }, ticks: { font: { size: 11 } } },
                            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }

            const sCtx = document.getElementById('cardSchemeChart');
            if (sCtx && charts.scheme_labels.length > 0) {
                new window.Chart(sCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.scheme_labels,
                        datasets: [{
                            data: charts.scheme_counts,
                            backgroundColor: ['#2B1919', '#B92622', '#D97757'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '66%',
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 14, font: { size: 11 } } } },
                    },
                });
            }
        });
    </script>
@endpush
