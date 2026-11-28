@if($countyLinks->isNotEmpty())
    <nav aria-labelledby="dealer-directory-locations" class="mt-5 rounded-[1.65rem] border border-zinc-200/80 bg-white p-6 dark:border-zinc-800 dark:bg-[#1E1E1E] sm:mt-7 sm:p-8 lg:p-10">
        <h2 id="dealer-directory-locations" class="text-2xl font-black leading-tight tracking-tight text-zinc-950 dark:text-white sm:text-3xl">
            Parcuri auto pe județe și localități
        </h2>

        <div class="mt-5 grid gap-6 lg:grid-cols-2">
            <div class="min-w-0">
                <h3 class="text-base font-bold text-zinc-950 dark:text-white">Județe</h3>
                <ul class="mt-2 grid gap-x-5 sm:grid-cols-2">
                    @foreach($countyLinks->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE) as $link)
                        <li>
                            <a href="{{ $link['url'] }}" class="inline-block break-words py-2 text-sm font-semibold text-zinc-700 hover:text-[#A31822] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#CC2E2E] dark:text-zinc-300 dark:hover:text-red-200">
                                Parcuri auto {{ $link['name'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            @if($localityLinks->isNotEmpty())
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-zinc-950 dark:text-white">Municipii și localități</h3>
                    <ul class="mt-2 grid gap-x-5 sm:grid-cols-2">
                        @foreach($localityLinks as $link)
                            <li>
                                <a href="{{ $link['url'] }}" class="inline-block break-words py-2 text-sm font-semibold text-zinc-700 hover:text-[#A31822] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#CC2E2E] dark:text-zinc-300 dark:hover:text-red-200">
                                    Parcuri auto {{ $link['label'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </nav>
@endif
