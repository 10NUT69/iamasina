@extends('layouts.app')

@php
    $isLocalDirectory = $countySlug !== null;
    $dealersCanonicalUrl = $isLocalDirectory ? url()->current() : route('dealers.index');
    $dealersPageName = $isLocalDirectory ? "Parcuri auto și dealeri din {$locationLabel}" : 'Parcuri auto și dealeri auto pe iaAuto';
    $dealersTotal = $dealers->total();
    $countLabel = static function (int $count, string $singular, string $plural) {
        $requiresDe = $count >= 20 && ($count % 100 === 0 || $count % 100 >= 20);

        return number_format($count, 0, ',', '.') . ($requiresDe ? ' de ' : ' ') . ($count === 1 ? $singular : $plural);
    };
    $dealerCountLabel = $countLabel($dealersTotal, 'parc auto', 'parcuri auto');
    $carCountLabel = $countLabel($dealerActiveServicesTotal, 'mașină second hand', 'mașini second hand');
    $minimumPrice = $localStockFacts['minimumPrice'] ?? null;
    $priceLabel = $minimumPrice !== null
        ? number_format($minimumPrice, floor($minimumPrice) === $minimumPrice ? 0 : 2, ',', '.')
        : null;
    $priceText = $priceLabel !== null ? ", de la {$priceLabel} EUR" : '';
    $metaTitle = $isLocalDirectory
        ? "Parcuri auto {$locationLabel} – Mașini Second Hand | iaAuto"
        : 'Parcuri auto și Dealeri auto – Mașini Second Hand | iaAuto';
    $metaDescription = match (true) {
        $isLocalDirectory && $dealersTotal === 0 => "Încă nu sunt parcuri auto cu anunțuri active în {$locationLabel}. Vezi parcurile auto din România pe iaAuto.",
        $isLocalDirectory => "Descoperă {$dealerCountLabel} din {$locationLabel} cu {$carCountLabel} în stoc{$priceText}. Compară oferte de la dealeri pe iaAuto!",
        default => 'Parcuri auto și dealeri auto din România. Anunțuri auto cu mașini second-hand cu garanție, istoric real, opțiuni de rate și buy-back.',
    };
    $breadcrumbItems = [
        ['name' => 'Acasă', 'item' => route('services.index')],
        ['name' => 'Parcuri auto', 'item' => route('dealers.index')],
    ];

    if ($isLocalDirectory) {
        $samePlaceName = \App\Support\DealerLocation::sameName($cityName, $countyName);
        $breadcrumbItems[] = [
            'name' => $samePlaceName ? 'Județ' : $countyName,
            'item' => $citySlug !== null ? route('dealers.county', ['countySlug' => $countySlug]) : null,
        ];
        if ($citySlug !== null) {
            $breadcrumbItems[] = ['name' => $cityName, 'item' => null];
        }

        $directoryBreadcrumbSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($breadcrumbItems)->map(fn ($crumb, $index) => [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['name'],
                'item' => $crumb['item'] ?? $dealersCanonicalUrl,
            ])->all(),
        ];
    }

    $firstDealerPosition = $dealers->firstItem() ?: 1;
    $dealerNames = $dealerCards->pluck('name', 'id');
    $dealerListItems = $dealers->values()->map(function ($dealer, $index) use ($dealerPlaces, $dealerNames, $firstDealerPosition) {
        $dealerUrl = $dealer->dealer_canonical_url ?: ($dealer->dealer_public_url ?: route('cars.index', ['seller_type' => 'dealer']));
        $place = $dealerPlaces[$dealer->id];
        $dealerSchema = [
            '@type' => 'AutoDealer',
            'name' => $dealerNames[$dealer->id],
            'url' => $dealerUrl,
        ];
        $address = [
            '@type' => 'PostalAddress',
            'addressCountry' => 'RO',
        ];

        if ($place['streetAddress']) {
            $address['streetAddress'] = $place['streetAddress'];
        }
        if ($place['city']) {
            $address['addressLocality'] = $place['city'];
        }
        if ($place['county']) {
            $address['addressRegion'] = $place['county'];
        }

        if (count($address) > 2) {
            $dealerSchema['address'] = $address;
        }

        return [
            '@type' => 'ListItem',
            'position' => $firstDealerPosition + $index,
            'item' => $dealerSchema,
        ];
    })->values()->all();

    $dealersSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        '@id' => $dealersCanonicalUrl . '#dealers',
        'name' => $dealersPageName,
        'description' => $metaDescription,
        'url' => $dealersCanonicalUrl,
        'mainEntity' => [
            '@type' => 'ItemList',
            'numberOfItems' => count($dealerListItems),
            'itemListElement' => $dealerListItems,
        ],
    ];
@endphp

@section('title', $isLocalDirectory ? $dealersPageName : 'Parcuri auto și Dealeri auto')
@section('meta_title', $metaTitle)
@section('meta_description', $metaDescription)
@section('og_url', $dealersCanonicalUrl)
@section('canonical')
    <link rel="canonical" href="{{ $dealersCanonicalUrl }}">
@endsection
@section('schema')
<script type="application/ld+json">
@json($dealersSchema)
</script>
@if($isLocalDirectory)
<script type="application/ld+json">
@json($directoryBreadcrumbSchema)
</script>
@endif
@endsection

@section('head')
    @if($isLocalDirectory && $dealersTotal === 0)
        <meta name="robots" content="noindex,follow">
    @endif
    <link rel="preload" as="image" href="{{ asset('images/dealer-directory-hero.webp') }}" fetchpriority="high">
@endsection

@section('hero')
@php
    $stockLabel = number_format($dealerActiveServicesTotal, 0, ',', '.');
    $searchOptions = [
        'search' => $search,
        'locationLabel' => $locationLabel,
        'previewUrl' => route('dealers.index', ['fragment' => 'dealer-cards']),
    ];
    $countyChips = collect([[
        'name' => 'Toate',
        'count' => $nationalDealerTotal,
        'url' => route('dealers.index'),
        'current' => $isLocalDirectory || $hasSearch ? null : 'page',
    ]])->concat($countyLinks->take(11)->map(fn ($place, $slug) => $place + [
        'current' => $slug === $countySlug ? ($citySlug !== null ? 'location' : 'page') : null,
    ]));
@endphp

<div class="w-full"
    x-data="dealerDirectory(@js($searchOptions))"
    @click.document="confirmOutsideClick($event)"
    @scroll.window.passive="confirmDraft()"
    @pageshow.window="restorePage($event)">
    <div class="bg-[linear-gradient(180deg,#fff7f8_0%,#fff_72%)] pb-1 pt-14 dark:bg-[linear-gradient(180deg,#171112_0%,#121212_76%)] md:pt-[72px] lg:pb-0">
        <div class="mx-auto max-w-[1536px] px-4 sm:px-6 lg:px-8">
            <div @class(['grid min-w-0', 'lg:grid-cols-[minmax(0,1.05fr)_minmax(0,0.95fr)] lg:gap-x-8 lg:gap-y-2' => $nationalDealerTotal > 0])>
                <x-breadcrumbs :items="$breadcrumbItems" class="relative z-10 col-start-1 row-start-1 mt-2 self-start" />
                <header @class([
                    'dealer-directory-hero relative isolate col-start-1 row-span-2 row-start-1 -mx-4 min-w-0 overflow-hidden bg-white/70 px-4 pb-5 pt-11 sm:-mx-6 sm:px-6 lg:mx-0 lg:rounded-b-[0.85rem] lg:px-10 lg:pb-3 dark:bg-[#171112]',
                    'lg:col-start-2 lg:pt-2' => $nationalDealerTotal > 0,
                ])>
                    <img src="{{ asset('images/dealer-directory-hero.webp') }}" alt="" fetchpriority="high" decoding="async"
                         class="dealer-directory-hero-photo absolute inset-0 -z-20 h-full w-full object-cover">
                    <div class="relative max-w-[15rem] min-[430px]:max-w-xs sm:max-w-sm">
                        <h1 class="text-[1.75rem] font-black leading-[0.98] tracking-tight text-gray-950 min-[360px]:text-[1.9rem] sm:text-[2.35rem] lg:text-[2rem] xl:text-[2.35rem] dark:text-white">
                            @if($isLocalDirectory)
                                {{ $dealersPageName }}
                            @else
                                Parcuri auto &amp; <span class="text-[#C81424] dark:text-red-300">Dealeri auto</span>
                            @endif
                        </h1>
                        <p class="mt-2 text-sm font-semibold leading-snug text-gray-600 sm:text-base dark:text-gray-200">
                            @if($isLocalDirectory)
                                Anunțuri auto cu mașini second hand de vânzare oferite de parcuri auto și dealeri din {{ $locationLabel }}.
                            @else
                                Anunțuri auto cu mașini second hand de vânzare oferite de parcuri auto și dealeri auto
                            @endif
                        </p>
                        <ul class="mt-2 flex flex-wrap gap-x-2.5 gap-y-1 text-[0.68rem] font-black tracking-wide text-[#A31822] dark:text-red-200" aria-label="Servicii auto">
                            <li>MAȘINI ÎN RATE</li>
                            <li>LEASING AUTO</li>
                            <li>BUYBACK</li>
                            <li>GARANȚIE</li>
                        </ul>
                        <dl class="mt-3 flex w-fit max-w-full divide-x divide-red-100 rounded-xl border border-red-100 bg-white/85 text-gray-950 shadow-sm dark:divide-white/10 dark:border-white/10 dark:bg-zinc-950/65 dark:text-white">
                            <div class="flex flex-col-reverse px-3 py-2 sm:px-3.5">
                                <dt class="text-[0.68rem] font-semibold text-gray-600 dark:text-gray-300">{{ $dealersTotal === 1 ? 'Parc auto' : 'Parcuri auto' }}</dt>
                                <dd class="text-lg font-black leading-tight tabular-nums">{{ number_format($dealersTotal, 0, ',', '.') }}</dd>
                            </div>
                            <div class="flex flex-col-reverse px-3 py-2 sm:px-3.5">
                                <dt class="text-[0.68rem] font-semibold text-gray-600 dark:text-gray-300">{{ $dealerActiveServicesTotal === 1 ? 'Mașină în stoc' : 'Mașini în stoc' }}</dt>
                                <dd class="text-lg font-black leading-tight tabular-nums text-[#C81424] dark:text-red-300">{{ $stockLabel }}</dd>
                            </div>
                        </dl>
                    </div>
                </header>

                @if($nationalDealerTotal > 0)
                    <div class="relative z-10 col-start-1 row-start-3 -mt-3 flex min-w-0 flex-col gap-2.5 rounded-xl border border-red-100/80 bg-white p-3 shadow-[0_15px_40px_rgba(15,23,42,0.1)] dark:border-white/10 dark:bg-[#181516] sm:p-4 lg:row-start-2 lg:mt-0 lg:self-end lg:px-6 lg:py-5">
                        <form method="GET" action="{{ route('dealers.index') }}" role="search" x-ref="dealerSearchForm"
                              @submit="beginSubmission($event)"
                              class="flex min-w-0 items-center gap-2.5 rounded-xl border border-zinc-200 bg-[#f6f7fb] px-3.5 focus-within:border-[#CC2E2E] focus-within:ring-2 focus-within:ring-[#CC2E2E]/20 dark:border-zinc-700 dark:bg-zinc-900 w-full">
                            <label for="dealer-directory-search" class="sr-only">Caută după nume, localitate, județ sau adresă</label>
                            <span class="dealer-directory-search-icon relative mr-1 h-3.5 w-3.5 shrink-0 rounded-full border-2 border-current text-zinc-500 dark:text-zinc-400" aria-hidden="true"></span>
                            <input type="search" id="dealer-directory-search" name="q" value="{{ $search }}" x-model="search"
                                   placeholder="Parc auto sau adresă" maxlength="120" enterkeyhint="search"
                                   @input="editSearch($event)" @compositionstart="composing = true"
                                   @compositionend="composing = false; editSearch($event)"
                                   @keydown.enter="if (!$event.isComposing) { $event.preventDefault(); $el.form.requestSubmit(); }"
                                   class="h-12 min-w-0 flex-1 border-0 bg-transparent px-0 font-medium text-zinc-950 placeholder:text-zinc-500 focus:outline-none focus:ring-0 dark:text-white dark:placeholder:text-zinc-400">
                            <button type="submit" class="min-h-11 shrink-0 rounded-md px-1 text-sm font-bold text-[#A31822] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#CC2E2E] dark:text-red-200">
                                Caută
                            </button>
                        </form>
                        <nav aria-label="Județe" class="dealer-directory-counties flex min-w-0 gap-2 overflow-x-auto p-1 lg:flex-wrap lg:overflow-visible">
                            @foreach($countyChips as $chip)
                                <a href="{{ $chip['url'] }}" data-selection="{{ $chip['current'] }}"
                                   @if($chip['current']) aria-current="{{ $chip['current'] }}" @endif
                                   :aria-current="isSearching ? null : ($el.dataset.selection || null)"
                                   class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full border border-zinc-200 px-3.5 text-sm font-bold text-zinc-700 transition hover:border-[#CC2E2E] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#CC2E2E] dark:border-zinc-700 dark:text-zinc-100">
                                    {{ $chip['name'] }}
                                    <span class="text-xs tabular-nums">({{ number_format($chip['count'], 0, ',', '.') }})</span>
                                </a>
                            @endforeach
                        </nav>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="mx-auto max-w-[1536px] px-4 pt-2 sm:px-6 lg:px-8">
        @if($nationalDealerTotal > 0)
        <section aria-labelledby="dealer-directory-results">
            <h2 id="dealer-directory-results" x-text="resultHeading" class="mb-4 border-l-[5px] border-[#C81424] pl-3 text-xl font-bold tracking-tight text-gray-950 sm:text-2xl dark:text-white">{{ $isLocalDirectory ? "Parcuri auto {$locationLabel}" : 'Parcuri auto' }}</h2>

            <div x-ref="dealerCards" x-show="!waitingForNationalCards" class="grid gap-4 sm:gap-5 md:grid-cols-2 lg:grid-cols-4">
                @include('services.partials.dealer-directory-cards')
            </div>

            @if($dealerCards->isEmpty())
                <p x-show="!isSearching" class="rounded-2xl border border-dashed border-zinc-300 bg-white p-8 text-center text-sm font-semibold text-zinc-700 dark:border-zinc-700 dark:bg-[#1E1E1E] dark:text-zinc-200">
                    Momentan, niciun parc auto cu anunțuri active nu are adresa principală în {{ $locationLabel }}.
                </p>
            @endif

            <p x-show="waitingForNationalCards" style="display: none" role="status" class="py-3 text-sm text-zinc-700 dark:text-zinc-300"
               x-text="previewState === 'failed' ? 'Apasă Caută pentru a vedea rezultatele.' : 'Se încarcă parcurile auto…'"></p>

            <template x-if="emptySearchMessage">
                <p role="status" x-text="emptySearchMessage" class="rounded-2xl border border-dashed border-zinc-300 bg-white p-8 text-center text-sm font-semibold text-zinc-700 dark:border-zinc-700 dark:bg-[#1E1E1E] dark:text-zinc-200"></p>
            </template>

            @if($dealers->hasPages())
                <div x-show="!isSearching" @if($hasSearch) style="display: none" @endif class="pt-2">
                    {{ $dealers->links() }}
                </div>
            @endif
        </section>
        @else
        <section class="rounded-2xl border border-dashed border-zinc-300 bg-white px-5 py-10 text-center dark:border-zinc-700 dark:bg-[#1E1E1E]">
            <h2 class="text-xl font-black text-gray-950 dark:text-white">Nu avem încă parcuri auto cu anunțuri active</h2>
        </section>
        @endif
    </div>
</div>
@endsection

@section('content')
<div class="w-full min-w-0 pb-12">
    @include('services.partials.dealer-directory-stock')

    @if($isLocalDirectory && $dealersTotal > 0)
        @include('services.partials.dealer-directory-local-guide')
    @elseif(!$isLocalDirectory)
    <section aria-labelledby="dealer-directory-guide" class="mt-11 rounded-[1.65rem] border border-zinc-200/80 bg-white p-6 dark:border-zinc-800 dark:bg-[#1E1E1E] sm:mt-16 sm:p-8 lg:p-10">
        <h2 id="dealer-directory-guide" class="text-2xl font-black leading-tight tracking-tight text-zinc-950 dark:text-white sm:text-3xl">
            De ce tot mai mulți șoferi aleg să cumpere dintr-un parc auto autorizat?
        </h2>

        <div class="mt-5 space-y-4 text-justify text-sm leading-6 text-zinc-700 dark:text-zinc-300 sm:text-base sm:leading-7">
            <p>
                Achiziția unei mașini second-hand vine la pachet cu multe semne de întrebare, motiv pentru care tot mai mulți cumpărători renunță la tranzacțiile riscante cu persoane fizice și se orientează către parcuri auto și dealeri autorizați. Pe iaAuto, am reunit într-un singur loc cele mai serioase parcuri auto din România, astfel încât tu să ai acces rapid la sute de anunțuri auto și la mașini de vânzare pregătite de drum.
            </p>
            <p>
                Spre deosebire de o vizionare clasică într-o parcare de cartier, experiența oferită de aceste parcuri auto îți aduce avantaje concrete, care îți protejează bugetul și îți oferă liniște pe termen lung:
            </p>

            <ul class="list-disc space-y-2 pl-5">
                <li>
                    <strong>Zeci de modele într-un singur loc:</strong> Într-un parc auto poți vedea, compara și testa mai multe masini de vanzare în aceeași zi, economisind timp și drumuri inutile prin oraș sau prin țară.
                </li>
                <li>
                    <strong>Garanție și istoric transparent:</strong> Marea majoritate a dealerilor parteneri oferă garanție pentru motor și cutia de viteze. Mai mult, kilometrajul este trecut obligatoriu pe factura de achiziție, oferindu-ți certitudinea că ai cumpărat o mașină cu kilometri reali, verificabili.
                </li>
                <li>
                    <strong>Mașini pregătite de livrare:</strong> Multe dintre aceste masini de vanzare au deja reviziile efectuate înainte de a fi puse la vânzare, scutindu-te de cheltuieli neprevăzute imediat după cumpărare.
                </li>
                <li>
                    <strong>Finanțare flexibilă și rapidă:</strong> Dacă nu vrei să blochezi toți banii odată, majoritatea dealerilor pun la dispoziție soluții de masini in rate direct în parc, leasing financiar sau plată cash, cu aprobare rapidă doar cu buletinul.
                </li>
                <li>
                    <strong>Servicii de Buy-Back:</strong> Atât dealerii autorizați, cât și aceste parcuri auto oferă opțiunea de Buy-Back – îți poți lăsa vechea mașină ca avans pentru una mai nouă, fără bătăi de cap cu vânzarea pe cont propriu.
                </li>
            </ul>

            <p>
                Indiferent dacă ești în căutarea unei mașini de familie, a unui SUV sau a unui autoturism economic de oraș, explorează lista de parcuri auto disponibile pe iaAuto. Răsfoiește cele mai noi anunturi auto, compară ofertele de masini in rate și ia legătura direct cu dealerii pentru a programa un test drive.
            </p>
        </div>
    </section>

    @endif

    @include('services.partials.dealer-directory-location-links')

    <section class="dealer-directory-cta mt-5 rounded-[1.65rem] p-6 text-white sm:mt-7 sm:p-8 lg:px-10">
        <h2 class="text-2xl font-black leading-tight tracking-tight sm:text-3xl">
            Ai un parc auto? Adu-ți stocul în fața cumpărătorilor, 100% gratuit!
        </h2>
        <p class="mt-2 text-sm font-medium leading-6 text-zinc-200 sm:text-base">
            Creează-ți cont pe iaAuto și primești propria pagină dedicată, unde clienții pot vedea toate mașinile tale într-un singur loc. Publici anunțurile gratuit, iar dacă ai deja un site propriu, scrie-ne pe email și îți configurăm importul automat – mașinile tale se vor sincroniza singure, fără niciun efort din partea ta.
        </p>
        <a href="{{ route('services.create') }}"
           class="mt-5 inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-[#CC2E2E] px-6 py-3 text-sm font-black text-white shadow-md shadow-red-700/20 transition hover:bg-[#A52222] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white active:scale-[0.98]">
            Publică stocul gratuit <span aria-hidden="true">&rarr;</span>
        </a>
    </section>
</div>
@endsection

@push('page_styles')
<style>
    .dealer-directory-hero {
        background: #faf6f6;
    }

    .dealer-directory-hero::before {
        content: '';
        position: absolute;
        inset: 0;
        z-index: -10;
        pointer-events: none;
        background: linear-gradient(90deg, rgb(255 255 255 / 99%) 0%, rgb(255 255 255 / 95%) 36%, rgb(255 255 255 / 82%) 54%, rgb(255 255 255 / 24%) 78%, transparent 100%);
    }

    .dealer-directory-hero-photo {
        object-position: 72% center;
    }

    .dealer-directory-search-icon::after {
        content: '';
        position: absolute;
        right: -0.28rem;
        bottom: -0.18rem;
        width: 0.4rem;
        height: 0.125rem;
        border-radius: 1rem;
        background: currentColor;
        transform: rotate(45deg);
    }

    .dealer-directory-counties {
        scrollbar-color: #aeb1bb transparent;
        scrollbar-width: thin;
    }

    .dealer-directory-counties a[aria-current] {
        border-color: #CC2E2E;
        background-color: #CC2E2E;
        color: white;
    }

    .dealer-directory-mosaic {
        height: clamp(9rem, 18vw, 12rem);
        grid-template-rows: minmax(0, 1fr);
    }

    .dealer-directory-mosaic[data-photos="2"] {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .dealer-directory-mosaic[data-photos="3"] {
        grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr);
        grid-template-rows: repeat(2, minmax(0, 1fr));
    }

    .dealer-directory-mosaic[data-photos="3"] > :first-child {
        grid-row: span 2;
    }

    .dealer-directory-cta {
        background: radial-gradient(ellipse at 100% 100%, #552128, transparent 65%), #1c1a1e;
    }

    @media (min-width: 1024px) {
        .dealer-directory-hero::before {
            background: linear-gradient(90deg, #fff 4%, rgb(255 255 255 / 90%) 33%, rgb(255 255 255 / 55%) 56%, transparent 83%);
        }

        .dealer-directory-hero-photo {
            object-position: center right;
        }
    }

    @media (prefers-color-scheme: dark) {
        .dealer-directory-hero {
            background: #171112;
        }

        .dealer-directory-hero::before {
            background: linear-gradient(90deg, #171112 2%, rgb(23 17 18 / 95%) 32%, rgb(23 17 18 / 80%) 54%, rgb(23 17 18 / 35%) 83%);
        }

        .dealer-directory-counties {
            scrollbar-color: #66636b transparent;
        }
    }
</style>
@endpush
