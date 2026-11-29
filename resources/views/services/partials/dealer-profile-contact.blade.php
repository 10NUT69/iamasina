<section id="dealer-location" aria-labelledby="dealer-contact-heading"
         class="mt-6 scroll-mt-20 rounded-2xl border border-gray-200 bg-white p-5 sm:p-7 md:scroll-mt-24 dark:border-white/10 dark:bg-[#1e1e1e]">
    <h2 id="dealer-contact-heading" class="text-xl font-black tracking-tight text-gray-950 sm:text-2xl dark:text-white">{{ $hasTwoLocations ? 'Puncte de lucru și contact' : 'Adresă și contact' }}</h2>
    <div @class(['mt-4 grid gap-6', 'lg:grid-cols-2' => $hasTwoLocations])>
        @foreach($workLocations as $point)
            <div @class([
                'grid min-w-0 gap-5 sm:gap-6',
                'lg:grid-cols-[minmax(0,0.45fr)_minmax(0,1fr)]' => !$hasTwoLocations && $point['mapsUrl'],
                'rounded-xl border border-gray-200 p-4 dark:border-white/10' => $hasTwoLocations,
            ])>
                <div class="min-w-0">
                    @if($hasTwoLocations)
                        <h3 class="mb-3 font-black text-gray-950 dark:text-white">{{ $point['label'] }}</h3>
                    @endif
                    <dl class="space-y-3">
                        <div>
                            <dt class="font-bold text-gray-950 dark:text-white">Adresă</dt>
                            <dd class="mt-1 whitespace-pre-line break-words text-sm leading-relaxed text-gray-700 sm:text-base dark:text-gray-200">{{ $point['address'] !== '' ? ($hasTwoLocations || $primaryLocality ? $point['fullAddress'] : $point['address']) : 'Adresa nu a fost publicată.' }}</dd>
                        </div>
                        @if($point['phones']->isNotEmpty())
                            <div>
                                <dt class="font-bold text-gray-950 dark:text-white">{{ $point['phones']->count() === 1 ? 'Telefon' : 'Telefoane' }}</dt>
                                @foreach($point['phones'] as $phone)
                                    <dd>
                                        <a href="tel:{{ $phone['href'] }}" class="inline-flex min-h-9 items-center text-sm font-semibold text-[#b31826] underline-offset-4 hover:underline sm:text-base dark:text-red-300">{{ $phone['label'] }}</a>
                                    </dd>
                                @endforeach
                            </div>
                        @endif
                    </dl>
                </div>

                @if($point['mapsUrl'])
                    <a href="{{ $point['mapsUrl'] }}" target="_blank" rel="noopener"
                       class="group block min-w-0 self-end rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C81424]"
                       aria-label="{{ $hasTwoLocations ? 'Caută pe hartă ' . \Illuminate\Support\Str::lower($point['label']) : 'Caută pe hartă parcul ' . ($mapDealerName ?: $dealerDisplayName) }}">
                        <div aria-hidden="true" class="relative h-44 overflow-hidden rounded-lg border border-gray-200 bg-gray-100 sm:h-52 dark:border-[#333] dark:bg-[#202024]">
                            <div class="absolute left-[6%] top-[58%] h-3 w-[88%] -rotate-6 rounded-full bg-white/90 dark:bg-white/10"></div>
                            <div class="absolute left-[18%] top-[8%] h-[120%] w-3 rotate-[32deg] rounded-full bg-white/90 dark:bg-white/10"></div>
                            <div class="absolute right-[12%] top-[10%] h-10 w-16 rounded bg-green-200/80 dark:bg-green-500/15"></div>
                            <div class="absolute bottom-[8%] left-[6%] h-14 w-24 rounded bg-green-100/90 dark:bg-green-500/10"></div>
                            @if($point['locality'] !== '')
                                <span class="absolute right-4 top-4 max-w-[calc(100%-2rem)] truncate text-xs font-black tracking-wide text-gray-500 dark:text-gray-400">{{ $point['locality'] }}</span>
                            @endif
                            <div class="absolute left-1/2 top-1/2 flex max-w-[calc(100%-2rem)] -translate-x-1/2 -translate-y-1/2 items-center gap-2">
                                <span class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#C81424] text-white shadow-lg shadow-red-700/30">
                                    <span class="absolute h-14 w-14 rounded-full bg-[#C81424]/15"></span>
                                    <svg class="relative h-6 w-6" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2a7 7 0 00-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 00-7-7zm0 9.5A2.5 2.5 0 1112 6a2.5 2.5 0 010 5.5z"/></svg>
                                </span>
                                <span class="min-w-0 truncate rounded bg-white/95 px-2.5 py-1 text-xs font-black uppercase text-[#C81424] shadow-sm dark:bg-[#18181B] dark:text-red-300">{{ $mapDealerName ?: $dealerDisplayName }}</span>
                            </div>
                        </div>
                        <span class="mt-3 flex min-h-11 items-center justify-center gap-2 rounded-lg border border-gray-200 bg-white px-3 text-sm font-bold text-gray-900 transition group-hover:border-[#C81424] group-hover:text-[#C81424] dark:border-white/15 dark:bg-[#262326] dark:text-white dark:group-hover:text-red-300">
                            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true"><path fill="#1a73e8" d="M12 2a7 7 0 0 00-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 00-7-7z"/><circle cx="12" cy="9" r="2.5" fill="#fff"/></svg>
                            Caută pe hartă
                        </span>
                    </a>
                @endif
            </div>
        @endforeach
    </div>
</section>
