@php
    $mapLocations = array_filter($workLocations, fn ($point) => $point['mapsUrl']);
@endphp

<section id="dealer-location" aria-labelledby="dealer-contact-heading"
         class="mt-6 scroll-mt-20 rounded-2xl border border-gray-200 bg-white p-4 sm:px-5 md:scroll-mt-24 dark:border-white/10 dark:bg-[#1e1e1e]">
    <div @class([
        'grid items-center gap-4',
        'lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]' => $mapLocations,
    ])>
        <div class="min-w-0">
            <h2 id="dealer-contact-heading" class="break-words text-lg font-black leading-tight tracking-tight text-gray-950 sm:text-xl dark:text-white">{{ $dealerDisplayName }}</h2>
            <address class="mt-2.5 text-sm not-italic">
                <ul class="space-y-1.5">
                    @foreach($workLocations as $point)
                        <li class="flex items-start gap-2 text-gray-700 dark:text-gray-200">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="mt-0.5 h-4 w-4 shrink-0 text-gray-500 dark:text-gray-400"><path stroke-linecap="round" stroke-linejoin="round" d="M19 10c0 4.4-7 10-7 10s-7-5.6-7-10a7 7 0 0 1 14 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                            <div class="min-w-0">
                                @if($hasTwoLocations)
                                    <span class="mr-1 text-xs font-semibold text-gray-600 dark:text-gray-400">{{ $point['label'] }}</span>
                                @endif
                                <span class="whitespace-pre-line break-words">{{ $point['fullAddress'] !== '' ? $point['fullAddress'] : 'Adresa nu a fost publicată.' }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>

                @foreach($workLocations as $point)
                    @if($point['phones']->isNotEmpty())
                        <div class="flex items-center gap-2">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="h-4 w-4 shrink-0 text-[#b31826] dark:text-red-300"><path stroke-linecap="round" stroke-linejoin="round" d="M8 3H5a2 2 0 0 0-2 2c0 8.8 7.2 16 16 16a2 2 0 0 0 2-2v-3l-5-2-2 2a13 13 0 0 1-6-6l2-2-2-5Z"/></svg>
                            <div class="flex min-w-0 flex-wrap items-center gap-x-3">
                                @if($hasTwoLocations)
                                    <span class="text-xs font-semibold text-gray-600 dark:text-gray-400">{{ $point['label'] }}</span>
                                @endif
                                @foreach($point['phones'] as $phone)
                                    <a href="tel:{{ $phone['href'] }}" class="inline-flex min-h-10 items-center font-bold text-[#b31826] underline-offset-4 hover:underline dark:text-red-300">{{ $phone['label'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            </address>
        </div>

        @if($mapLocations)
            <div @class(['grid min-w-0 gap-2', 'sm:grid-cols-2' => count($mapLocations) > 1])>
                @foreach($mapLocations as $point)
                    <a href="{{ $point['mapsUrl'] }}" target="_blank" rel="noopener"
                       class="group relative isolate flex h-24 min-w-0 items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-gray-100 px-2.5 transition hover:border-[#C81424]/50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C81424] sm:h-28 dark:border-white/10 dark:bg-[#242428] dark:hover:border-red-300/50">
                        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
                            <div class="absolute left-[5%] top-[53%] h-2.5 w-[94%] -rotate-6 rounded-full bg-white/90 dark:bg-white/10"></div>
                            <div class="absolute left-[23%] top-[-22%] h-[150%] w-2.5 rotate-[33deg] rounded-full bg-white/90 dark:bg-white/10"></div>
                            <div class="absolute bottom-1 left-[7%] h-7 w-14 rounded bg-green-100 dark:bg-green-500/10"></div>
                            <div class="absolute right-[9%] top-2 h-6 w-11 rounded bg-green-200/70 dark:bg-green-500/15"></div>
                        </div>

                        <span class="flex min-w-0 items-center gap-2.5 rounded-lg border border-gray-200 bg-white/95 p-1.5 pr-2.5 text-gray-900 shadow-sm transition group-hover:text-[#b31826] dark:border-white/10 dark:bg-[#1e1e1e] dark:text-white dark:group-hover:text-red-300">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-[#C81424] text-white">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 10c0 4.4-7 10-7 10s-7-5.6-7-10a7 7 0 0 1 14 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-bold leading-tight">Caută pe hartă</span>
                                @if($hasTwoLocations)
                                    <span class="block text-xs text-gray-600 dark:text-gray-300">{{ $point['label'] }}</span>
                                @elseif($point['locality'] !== '')
                                    <span aria-hidden="true" class="block truncate text-xs text-gray-600 dark:text-gray-300">{{ $point['locality'] }}</span>
                                @endif
                                @unless($hasTwoLocations)
                                    <span class="sr-only">{{ $dealerDisplayName }}</span>
                                @endunless
                            </span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="h-4 w-4 shrink-0"><path stroke-linecap="round" stroke-linejoin="round" d="M7 17 17 7M7 7h10v10"/></svg>
                        </span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</section>
