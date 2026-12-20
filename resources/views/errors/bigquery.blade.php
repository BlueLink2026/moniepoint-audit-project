@extends('layouts.app')

@section('title', 'BigQuery Sync Error')

@section('content')
    <div class="max-w-xl mx-auto py-14">
        <div class="rounded-2xl bg-white shadow-sm border border-rose-200 overflow-hidden">
            <div class="bg-[#2B1919] text-white px-6 py-5 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-rose-500/20 border border-rose-400/35 flex items-center justify-center text-rose-300 shrink-0">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-white">Unable to Load BigQuery Data</h1>
                        @if ($tableName)
                            <div class="font-mono text-xs text-[#F4DFD9] mt-0.5">{{ config('audit.bigquery.dataset') }}.{{ $tableName }}</div>
                        @endif
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-rose-600 text-white">
                    Sync Error
                </span>
            </div>

            <div class="p-6 space-y-5">
                <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-mono text-rose-900 break-words">
                    {{ $errorMessage }}
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ $retryUrl }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-sm font-semibold shadow-xs transition-colors">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                        </svg>
                        <span>Refresh Data</span>
                    </a>

                    <a href="{{ route('overview.exposure') }}"
                       class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold transition-colors">
                        Executive Overview
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection
