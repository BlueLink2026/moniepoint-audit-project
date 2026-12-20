@extends('layouts.app')

@section('title', 'Closure Evidence')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">Closure Evidence</h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Archives verified closed audit findings alongside supporting documentary evidence, closure dates, and independent auditor sign-offs for governance review.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('audit.findings.export', ['mode' => 'evidence'] + request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        @include('audit.remediation.partials.tabs')

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Verified &amp; Closed</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">{{ number_format($kpis['closed_count']) }}</div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['total_count']) }} total evidence records</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pending Sign-Off</div>
                <div class="mt-3 text-3xl font-bold text-[#B92622] mp-tabular">{{ number_format($kpis['pending_verification']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Ready for independent audit sign-off</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Covered Impact Value</div>
                <div class="mt-3 text-3xl font-bold text-emerald-700 mp-tabular">{{ $currency->format($kpis['total_impact_usd'], null, true) }}</div>
                <div class="mt-2 text-xs text-slate-500">Remediated &amp; pending proof</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Critical Items Verified</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['critical_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">High-impact closures</div>
            </div>
        </section>

        {{-- Filter & Evidence Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('audit.closure-evidence') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-4 gap-3">
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Search finding, evidence ref..." class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <select name="domain" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Domains</option>
                    @foreach ($options['domains'] as $d)
                        <option value="{{ $d }}" @selected($filters['domain'] === $d)>{{ $d }}</option>
                    @endforeach
                </select>
                <select name="status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Verification States</option>
                    <option value="Pending Verification" @selected($filters['status'] === 'Pending Verification')>Pending Verification</option>
                    <option value="Closed" @selected($filters['status'] === 'Closed')>Closed</option>
                </select>
                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold cursor-pointer">Apply</button>
                    <a href="{{ route('audit.closure-evidence') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Finding ID</th>
                            <th class="px-5 py-3.5">Finding &amp; Domain</th>
                            <th class="px-5 py-3.5">Evidence Pack</th>
                            <th class="px-5 py-3.5">Owner</th>
                            <th class="px-5 py-3.5">Verified By</th>
                            <th class="px-5 py-3.5">Closed Date</th>
                            <th class="px-5 py-3.5">Status / Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php $status = (string) ($row['status'] ?? 'Closed'); @endphp
                            <tr data-inspect-type="finding"
                                data-inspect-id="{{ $row['finding_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['finding_id'] ?? '' }}</td>
                                <td class="px-5 py-3.5 max-w-sm">
                                    <div class="font-semibold text-[#221D1B]">{{ $row['title'] ?? '' }}</div>
                                    <div class="text-[11px] text-[#B92622]">{{ $row['domain'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 max-w-xs">
                                    <div class="font-mono text-xs font-semibold text-slate-800">{{ $row['evidence_ref'] ?: 'Uploaded Memo' }}</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">{{ $row['evidence_summary'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 text-slate-700 whitespace-nowrap">{{ $row['owner'] ?? '' }}</td>
                                <td class="px-5 py-3.5 text-slate-700 whitespace-nowrap">{{ $row['verified_by'] ?: 'Pending' }}</td>
                                <td class="px-5 py-3.5 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['closed_date'] ?: 'Open' }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    @if ($status === 'Closed')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200">
                                            Verified &amp; Closed
                                        </span>
                                    @elseif ($canEdit && ! empty($row['finding_id']))
                                        <form method="POST" action="{{ route('audit.findings.status', $row['finding_id']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="Closed">
                                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#B92622] hover:bg-[#971E18] text-white text-[11px] font-semibold cursor-pointer">
                                                Verify &amp; Close
                                            </button>
                                        </form>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-semibold border bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]">
                                            {{ $status }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">No closure evidence records found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
