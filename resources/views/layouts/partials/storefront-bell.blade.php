<div id="store-alerts" class="relative" data-user="{{ auth()->id() }}"
     data-feed="{{ route('storefront.activity', [], false) }}">
    <button type="button" id="store-toggle" aria-label="RedHotDealz updates" aria-expanded="false"
            aria-controls="store-inbox" class="relative rounded-lg p-2 text-[#221D1B] hover:text-[#B92622] hover:bg-[#F6F1ED] transition-colors cursor-pointer">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21a3 3 0 0 0 4 0"/>
        </svg>
        <span id="store-count" hidden aria-live="polite"
              style="position:absolute;top:-3px;right:-4px;background:#B92622;color:white;border-radius:99px;padding:1px 5px;font:bold 11px/16px 'DM Sans',sans-serif"></span>
    </button>
    <section hidden id="store-inbox" aria-label="RedHotDealz activity"
             class="fixed right-3 top-16 sm:absolute sm:right-0 sm:top-full mt-1 bg-white text-[#221D1B] rounded-xl shadow-xl border border-[#E9E3DE] text-sm"
             style="width:min(25rem,94vw);z-index:60">
        <div class="p-4 border-b border-[#E9E3DE]">
            <div class="flex items-center justify-between gap-3">
                <strong class="text-[#221D1B]">Red<span class="text-[#B92622]">Hot</span>Dealz</strong>
                <button id="store-read" type="button" class="text-[#B92622] hover:text-[#971E18] text-xs font-semibold cursor-pointer">Mark all read</button>
            </div>
            <p class="text-xs text-stone-500 mt-1">Latest 50 orders and reviews | Live Warehouse</p>
            <p id="store-state" class="text-xs text-stone-500 mt-1">Checking for updates...</p>
        </div>
        <div id="store-items" style="max-height:55vh;overflow:auto"></div>
    </section>
</div>
@push('scripts')
    <script defer src="{{ asset('js/storefront.js') }}"></script>
@endpush
