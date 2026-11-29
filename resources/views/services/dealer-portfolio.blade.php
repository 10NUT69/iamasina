@extends('layouts.app')

@php
    use App\Support\DealerLocation;
    use Illuminate\Support\Str;

    $rawDealerLocationCity = $dealerStockPlace['city'] ?? null;
    $dealerLocationCounty = $dealerStockPlace['county'] ?? null;
    $dealerLocationCity = DealerLocation::localityName($rawDealerLocationCity, $dealerLocationCounty) ?: null;
    $dealerLocation = DealerLocation::sameName($dealerLocationCity, $dealerLocationCounty)
        ? $dealerLocationCounty
        : implode(', ', array_filter([$dealerLocationCounty, $dealerLocationCity]));
    $seoLocality = $dealerLocationCity ?: $dealerLocationCounty;
    $seoTitleSubject = implode(' ', array_filter(['Parc auto', $dealerName, $seoLocality]));
    $dealerSeoTitle = $seoTitleSubject . ' – Mașini Second Hand | iaAuto';
    $seoStock = number_format($activeStockCount, 0, ',', '.') . ($activeStockCount === 1 ? ' mașină' : ' mașini') . ' second hand în stoc';
    $seoDescriptionSubject = 'parcului auto' . ($dealerName !== '' ? ' ' . $dealerName : '') . ($seoLocality ? ' din ' . $seoLocality : '');
    $dealerSeoDescription = 'Descoperă oferta ' . $seoDescriptionSubject . ': ' . $seoStock
        . '. Posibilitate de achiziție Cash, Rate, Leasing sau Buyback!';

    $galleryUrls = $dealer->dealer_gallery_urls;
    $firstGalleryUrl = $galleryUrls[0] ?? null;
    $dealerLogoUrl = $dealer->dealer_logo_url;
    $dealerAddress = trim((string) $dealer->address);
    $mapDealerName = trim((string) ($dealer->company_name ?: $dealer->name));
    $profileCity = trim((string) $dealer->city) ?: $dealer->dealerLocality?->name;
    $profileCounty = trim((string) $dealer->county)
        ?: ($dealer->dealerCounty?->name ?: $dealer->dealerLocality?->county?->name);
    $mapLocation = DealerLocation::label($profileCity, $profileCounty);
    if ($mapLocation === '' && $dealerAddress === '') {
        $mapLocation = DealerLocation::label($dealerLocationCity, $dealerLocationCounty);
    }
    $addressParts = array_map(fn ($part) => Str::slug($part), explode(',', $dealerAddress));
    $extraMapPlaces = array_filter(array_map('trim', explode(',', $mapLocation)), fn ($place) =>
        $place !== '' && !in_array(Str::slug($place), $addressParts, true)
    );
    $mapsQuery = implode(', ', array_filter([$mapDealerName, $dealerAddress, ...$extraMapPlaces]));
    $mapsUrl = $mapsQuery !== '' ? 'https://www.google.com/maps/search/?' . http_build_query(['api' => 1, 'query' => $mapsQuery]) : null;

    $dealerUrl = $dealer->dealer_public_url ?: url()->current();
    $dealerCanonicalUrl = $dealer->dealer_canonical_url ?: $dealerUrl;
    $dealerSeoImage = $firstGalleryUrl ?: ($services->first()?->main_image_url ?: asset('images/social-share.webp'));
    $dealerHeroImage = asset('images/dealer-profile-hero.webp');

    $phoneItems = collect([$dealer->phone, $dealer->phone_2, $dealer->phone_3])
        ->filter()
        ->map(function (string $phone) {
            $href = preg_replace('/\s+/', '', $phone);
            $digits = preg_replace('/\D+/', '', $phone);
            $display = match (true) {
                strlen($digits) === 10 && str_starts_with($digits, '0') =>
                    substr($digits, 0, 4) . ' ' . substr($digits, 4, 3) . ' ' . substr($digits, 7, 3),
                strlen($digits) === 12 && str_starts_with($digits, '40') =>
                    '+40 ' . substr($digits, 2, 3) . ' ' . substr($digits, 5, 3) . ' ' . substr($digits, 8, 3),
                default => trim($phone),
            };

            return ['href' => $href, 'label' => $display];
        });
    $primaryPhoneHref = $phoneItems->first()['href'] ?? null;
    $dealerDescription = Str::limit(trim((string) $dealer->dealer_description), 3000, '');
    $hasContact = $mapsUrl || $dealerAddress !== '' || $phoneItems->isNotEmpty();
    $hasAbout = $dealerDescription !== '' || $firstGalleryUrl;

    $dealerCountySlug = $dealerStockPlace['countySlug'] ?? null;
    $dealerLocalitySlug = $dealerStockPlace['citySlug'] ?? null;
    $dealerCountyId = $dealerStockPlace['countyId'] ?? null;
    $dealerBreadcrumbItems = [
        ['name' => 'Acasă', 'item' => route('services.index')],
        ['name' => 'Parcuri auto', 'item' => route('dealers.index')],
    ];

    if ($dealerLocationCounty && !DealerLocation::sameName($dealerLocationCity, $dealerLocationCounty)) {
        $dealerBreadcrumbItems[] = [
            'name' => $dealerLocationCounty,
            'item' => $dealerCountySlug
                ? route('brand.index', ['segment1' => $dealerCountySlug, 'seller_type' => 'dealer'])
                : ($dealerCountyId ? route('cars.index', ['seller_type' => 'dealer', 'county_id' => $dealerCountyId]) : null),
        ];
    }

    if ($dealerLocationCity) {
        $dealerBreadcrumbItems[] = [
            'name' => $dealerLocationCity,
            'item' => ($dealerCountySlug && $dealerLocalitySlug)
                ? route('brand.model.index', ['segment1' => $dealerCountySlug, 'segment2' => $dealerLocalitySlug, 'seller_type' => 'dealer'])
                : null,
        ];
    }

    $dealerBreadcrumbItems[] = ['name' => $dealerDisplayName, 'item' => $dealerUrl];
    $dealerAddressSchema = array_filter([
        'streetAddress' => Str::squish((string) $dealer->address),
        'addressLocality' => $dealerLocationCity,
        'addressRegion' => $dealerLocationCounty,
    ]);
    $dealerSchema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'AutoDealer',
        '@id' => $dealerCanonicalUrl . '#dealer',
        'name' => $dealerDisplayName,
        'url' => $dealerCanonicalUrl,
        'image' => $firstGalleryUrl ?: $dealerLogoUrl,
        'logo' => $dealerLogoUrl,
        'telephone' => preg_replace('/^0(?=\d{9}$)/', '+40', $primaryPhoneHref ?? ''),
        'address' => $dealerAddressSchema ? [
            '@type' => 'PostalAddress',
            ...$dealerAddressSchema,
            'addressCountry' => 'RO',
        ] : null,
    ]);
    $breadcrumbSchemaItems = array_filter($dealerBreadcrumbItems, fn ($crumb) => $crumb['item']);
    $breadcrumbSchemaItems[array_key_last($breadcrumbSchemaItems)]['item'] = $dealerCanonicalUrl;
    $dealerBreadcrumbSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => collect($breadcrumbSchemaItems)->values()->map(fn ($crumb, $index) => [
            '@type' => 'ListItem',
            'position' => $index + 1,
            ...$crumb,
        ])->all(),
    ];
@endphp

@section('title', $dealerSeoTitle)
@section('meta_title', $dealerSeoTitle)
@section('meta_description', $dealerSeoDescription)
@section('meta_image', $dealerSeoImage)
@section('og_url', $dealerCanonicalUrl)
@section('canonical')
    <link rel="canonical" href="{{ $dealerCanonicalUrl }}">
@endsection

@section('schema')
    <script type="application/ld+json">@json($dealerSchema)</script>
    <script type="application/ld+json">@json($dealerBreadcrumbSchema)</script>
@endsection

@section('hero')
    <div class="bg-[#fff7f8] pt-14 md:pt-[72px] dark:bg-[#171112]">
        <div class="mx-auto max-w-[1536px] px-4 sm:px-6 lg:px-8">
            <x-breadcrumbs :items="$dealerBreadcrumbItems" class="py-2" />

            <div class="relative isolate -mx-4 flex min-h-[176px] items-center overflow-hidden bg-[#f8e9e7] px-4 py-5 sm:-mx-6 sm:min-h-[206px] sm:px-6 lg:mx-0 lg:rounded-3xl lg:px-10 dark:bg-[#171112]">
                <img src="{{ $dealerHeroImage }}" alt="" width="1900" height="633" fetchpriority="high" decoding="async"
                     class="absolute inset-0 -z-20 h-full w-full object-cover object-right">
                <div aria-hidden="true" class="absolute inset-0 -z-10 bg-[linear-gradient(90deg,#fbefed_0%,rgba(251,239,237,0.96)_29%,rgba(251,239,237,0.64)_65%,rgba(251,239,237,0.10)_100%)] lg:bg-[linear-gradient(90deg,#fbefed_0%,rgba(251,239,237,0.92)_30%,rgba(251,239,237,0.05)_68%)] dark:bg-[linear-gradient(90deg,#171112_0%,rgba(23,17,18,0.94)_29%,rgba(23,17,18,0.67)_62%,rgba(23,17,18,0.16)_100%)] dark:lg:bg-[linear-gradient(90deg,#171112_0%,rgba(23,17,18,0.93)_29%,rgba(23,17,18,0.24)_70%)]"></div>

                <div class="w-full min-w-0 sm:max-w-xl">
                    <h1 class="break-words text-[1.4rem] font-black leading-tight tracking-tight text-gray-950 min-[360px]:text-[1.7rem] sm:text-4xl lg:text-[2.55rem] dark:text-white">{{ $dealerDisplayName }}</h1>
                    <p class="mt-1 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs font-semibold text-gray-700 min-[360px]:text-sm sm:text-base dark:text-gray-200">
                        <span>{{ $dealerLocation !== '' ? 'Parc auto din ' . $dealerLocation : 'Parc auto' }}</span>
                        <span class="font-bold text-[#a61723] dark:text-red-300">{{ number_format($activeStockCount, 0, ',', '.') }} {{ $activeStockCount === 1 ? 'mașină în stoc' : 'mașini în stoc' }}</span>
                    </p>
                    <div class="mt-4 flex flex-wrap items-center gap-1.5 text-sm font-bold min-[360px]:gap-2">
                        @if($primaryPhoneHref)
                            <a href="tel:{{ $primaryPhoneHref }}" class="inline-flex min-h-11 items-center gap-1.5 rounded-lg bg-[#C81424] px-3 text-white shadow-sm transition hover:bg-[#94111B] sm:gap-2 sm:px-4">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="h-4 w-4 shrink-0"><path stroke-linecap="round" stroke-linejoin="round" d="M7.1 3.5h2.1L11 8l-2.2 1.9a15.4 15.4 0 0 0 5.3 5.3L16 13l4.5 1.8v2.1a3 3 0 0 1-3.4 3A16 16 0 0 1 4.1 6.9a3 3 0 0 1 3-3.4Z"/></svg>
                                Sună
                            </a>
                        @endif
                        @if($hasContact)
                            <a href="#dealer-location" class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-white bg-white/95 px-3 text-gray-800 shadow-sm transition hover:text-[#C81424] sm:gap-2 sm:px-4 dark:border-white/10 dark:bg-[#272023] dark:text-white dark:hover:text-red-300">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="h-4 w-4 shrink-0"><path stroke-linecap="round" stroke-linejoin="round" d="M19 10c0 4.4-7 10-7 10s-7-5.6-7-10a7 7 0 0 1 14 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                Locație
                            </a>
                        @endif
                        @if($hasAbout)
                            <a href="#dealer-about" class="inline-flex min-h-11 items-center rounded-lg px-1.5 text-gray-800 underline-offset-4 hover:underline sm:px-2 dark:text-white">Despre parc</a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('content')
    <section id="dealer-listings" aria-labelledby="dealer-stock-heading" class="min-w-0 scroll-mt-20 md:scroll-mt-24">
        @if($activeStockCount > 0)
            <div class="-mt-3 mb-5 sm:-mt-4 sm:mb-7">
                @include('services.partials.dealer-profile-filters')
            </div>
        @endif

        <div id="dealer-stock-results">
            @include('services.partials.dealer-profile-stock-results')
        </div>
    </section>

    @if($hasContact)
        @include('services.partials.dealer-profile-contact')
    @endif

    @if($hasAbout)
        <section id="dealer-about" aria-labelledby="dealer-about-heading" class="mt-6 scroll-mt-20 rounded-2xl border border-gray-200 bg-white p-5 sm:p-7 md:scroll-mt-24 dark:border-white/10 dark:bg-[#1e1e1e]">
            <h2 id="dealer-about-heading" class="text-xl font-black tracking-tight text-gray-950 sm:text-2xl dark:text-white">Despre {{ $dealerDisplayName }}</h2>
            <div class="mt-4 min-w-0 space-y-5">
                @if($dealerDescription !== '')
                    <p class="whitespace-pre-line break-words text-sm leading-relaxed text-gray-700 sm:text-base dark:text-gray-200">{{ $dealerDescription }}</p>
                @endif
                @if($firstGalleryUrl)
                    @include('services.partials.dealer-profile-gallery')
                @endif
            </div>
        </section>
    @endif
@endsection
