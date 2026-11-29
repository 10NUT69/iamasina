<div class="mb-4 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-gray-200 pb-3 dark:border-white/10">
    <h2 id="dealer-stock-heading" class="border-l-[5px] border-[#C81424] pl-3 text-xl font-black tracking-tight text-gray-950 sm:text-2xl dark:text-white">Mașini de vânzare</h2>
    @if($totalCount > 0)
        <p data-dealer-stock-summary class="text-xs font-semibold text-gray-600 min-[360px]:text-sm dark:text-gray-300">
            @if($services->hasPages())
                {{ $services->firstItem() }}–{{ $services->lastItem() }} din
            @endif
            {{ number_format($totalCount, 0, ',', '.') }} {{ $totalCount === 1 ? 'anunț' : 'anunțuri' }}
        </p>
    @endif
</div>

@if($services->isNotEmpty())
    <div id="dealer-stock-grid" class="grid grid-cols-1 gap-4 md:grid-cols-2 md:gap-6 xl:grid-cols-4">
        @include('services.partials.service_cards_home', ['serviceCardVariant' => 'index', 'serviceCardTrackItem' => true])
    </div>
    @if($services->hasPages())
        <div class="mt-6" data-dealer-stock-pagination>
            {{ $services->links() }}
        </div>
    @endif
@else
    <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-5 py-9 text-center dark:border-white/15 dark:bg-[#1e1e1e]">
        <p data-dealer-stock-summary class="font-semibold">
            {{ $activeStockCount > 0 ? 'Nu am găsit mașini pentru filtrele alese.' : 'Momentan, parcul nu are mașini în stoc.' }}
        </p>
    </div>
@endif
