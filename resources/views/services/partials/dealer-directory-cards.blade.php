@php
    $currentDealerIds = $dealers->pluck('id')->flip();
@endphp

@foreach($dealerCards as $card)
    @php
        $onPage = $currentDealerIds->has($card['id']);
        $visibleOnLoad = $hasSearch ? $card['matchesSearch'] : $onPage;
        $initials = collect(preg_split('/\s+/', $card['name'], -1, PREG_SPLIT_NO_EMPTY))
            ->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
        $previewCount = $card['previews']->count();
    @endphp
    <article class="flex min-w-0 flex-col"
             data-showroom-card data-on-page="{{ $onPage ? '1' : '0' }}"
             data-search="{{ $card['searchText'] }}" x-show="matches($el)" @unless($visibleOnLoad) style="display: none" @endunless>
        <a href="{{ $card['url'] }}" aria-labelledby="dealer-name-{{ $card['id'] }} dealer-stock-{{ $card['id'] }}"
           @if($card['location'] || $card['streetAddress']) aria-describedby="dealer-location-{{ $card['id'] }}" @endif
           class="group flex flex-1 flex-col overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm transition hover:border-zinc-300 hover:shadow-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#CC2E2E] dark:border-zinc-800 dark:bg-[#1E1E1E] dark:hover:border-zinc-600">
            @if($previewCount)
                <ul class="dealer-directory-mosaic grid gap-0.5 overflow-hidden bg-zinc-200 dark:bg-zinc-900" data-photos="{{ $previewCount }}" aria-label="Fotografii din stoc">
                    @foreach($card['previews'] as $preview)
                        <li class="relative min-h-0 min-w-0 overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                            <img src="{{ $preview->card_image_url }}" alt="" class="h-full w-full object-cover motion-safe:transition-transform motion-safe:duration-300 motion-safe:group-hover:scale-[1.025]" loading="lazy">
                            @if($preview->price_value > 0)
                                <span class="absolute bottom-2 left-2 max-w-[calc(100%-1rem)] rounded-md bg-zinc-950/85 px-2 py-1 text-xs font-bold leading-tight text-white tabular-nums">
                                    {{ number_format($preview->price_value, 0, ',', '.') }} {{ strtoupper($preview->currency ?? '') === 'EUR' ? '€' : $preview->currency }}
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="flex flex-1 flex-col gap-3 p-4">
                <div class="flex min-w-0 items-center gap-3">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-zinc-200 text-sm font-black text-[#A52222] dark:border-zinc-700 {{ $card['logo'] ? 'bg-white p-1.5' : 'bg-red-50 dark:bg-red-950/55 dark:text-red-200' }}">
                        @if($card['logo'])
                            <img src="{{ $card['logo'] }}" alt="" class="h-full w-full object-contain" loading="lazy">
                        @else
                            <span aria-hidden="true">{{ $initials }}</span>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <h3 id="dealer-name-{{ $card['id'] }}" class="break-words text-lg font-black leading-tight tracking-tight text-zinc-950 dark:text-white">{{ $card['name'] }}</h3>
                        @if($card['location'] || $card['streetAddress'])
                            <div id="dealer-location-{{ $card['id'] }}" class="mt-1 space-y-0.5">
                                @if($card['location'])
                                    <p class="break-words text-sm font-medium text-zinc-600 dark:text-zinc-300">{{ $card['location'] }}</p>
                                @endif
                                @if($card['streetAddress'])
                                    <p class="break-words text-xs text-zinc-600 dark:text-zinc-300">{{ $card['streetAddress'] }}</p>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                <span id="dealer-stock-{{ $card['id'] }}" class="mt-auto flex min-h-11 items-center justify-center rounded-lg bg-[#C81424] px-3.5 py-2.5 text-center text-sm font-bold text-white transition group-hover:bg-[#A52222] group-focus-visible:bg-[#A52222]">
                    Mașini de vânzare ({{ number_format($card['stockCount'], 0, ',', '.') }})
                </span>
            </div>
        </a>
    </article>
@endforeach
