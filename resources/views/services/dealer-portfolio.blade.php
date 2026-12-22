@extends('layouts.app')

@php
    use App\Support\DealerLocation;
    use Illuminate\Support\Collection;
    use Illuminate\Support\Str;

    $dealerLocationCounty = $dealerPlace['county'];
    $dealerLocationCity = $dealerPlace['city'];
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

    $dealerUrl = $dealer->dealer_public_url ?: url()->current();
    $dealerCanonicalUrl = $dealer->dealer_canonical_url ?: $dealerUrl;
    $dealerSeoImage = $firstGalleryUrl ?: ($services->first()?->main_image_url ?: asset('images/social-share.webp'));
    $dealerHeroImage = asset('images/dealer-profile-hero.webp');

    $formatPhones = static fn (array $numbers) => collect($numbers)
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
        })->values();
    $formatLocation = static function (string $label, ?string $address, ?string $city, ?string $county, Collection $phones) use ($mapDealerName): array {
        $fullAddress = DealerLocation::addressLabel(Str::squish((string) $address), $city, $county);
        $query = implode(', ', array_filter([$mapDealerName, $fullAddress]));

        return [
            'label' => $label,
            'fullAddress' => $fullAddress,
            'locality' => DealerLocation::label($city, $county),
            'phones' => $phones,
            'mapsUrl' => $query !== '' ? 'https://www.google.com/maps/search/?' . http_build_query(['api' => 1, 'query' => $query]) : null,
        ];
    };
    $phoneItems = $formatPhones([$dealer->phone, $dealer->phone_2, $dealer->phone_3]);
    $primaryPhoneHref = $phoneItems->first()['href'] ?? null;
    $workLocations = [$formatLocation('Punct principal', $dealerAddress, $dealerLocationCity, $dealerLocationCounty, $phoneItems)];
    if ($dealer->relationLoaded('primaryDealerLocation') && ($secondaryLocation = $dealer->secondaryDealerLocation)) {
        $secondaryLocality = $secondaryLocation->locality;
        $workLocations[] = $formatLocation(
            'Punct secundar',
            $secondaryLocation->address,
            $secondaryLocality?->name,
            $secondaryLocality?->county?->name,
            $formatPhones([$secondaryLocation->phone]),
        );
    }
    $hasTwoLocations = count($workLocations) === 2;
    $heroAddresses = array_filter(array_column($workLocations, 'fullAddress'), fn (string $address) => $address !== '');
    $stockRemainder = $activeStockCount % 100;
    $stockUnit = $activeStockCount === 1
        ? 'mașină'
        : ($activeStockCount >= 20 && ($stockRemainder >= 20 || $stockRemainder === 0) ? 'de mașini' : 'mașini');
    $dealerDescription = Str::limit(trim((string) $dealer->dealer_description), 3000, '');
    $hasContact = $hasTwoLocations || $workLocations[0]['mapsUrl'] || $dealerAddress !== '' || $phoneItems->isNotEmpty();
    $hasAbout = $dealerDescription !== '' || $firstGalleryUrl;

    $dealerCountySlug = $dealerPlace['countySlug'];
    $dealerLocalitySlug = $dealerPlace['citySlug'];
    $dealerBreadcrumbItems = [
        ['name' => 'Acasă', 'item' => route('services.index')],
        ['name' => 'Parcuri auto', 'item' => route('dealers.index')],
    ];

    if ($dealerLocationCounty && !DealerLocation::sameName($dealerLocationCity, $dealerLocationCounty)) {
        $dealerBreadcrumbItems[] = [
            'name' => $dealerLocationCounty,
            'item' => $dealerCountySlug ? route('dealers.county', ['countySlug' => $dealerCountySlug]) : null,
        ];
    }

    if ($dealerLocationCity) {
        $dealerBreadcrumbItems[] = [
            'name' => $dealerLocationCity,
            'item' => ($dealerCountySlug && $dealerLocalitySlug)
                ? route('dealers.locality', ['countySlug' => $dealerCountySlug, 'citySlug' => $dealerLocalitySlug])
                : null,
        ];
    }

    $dealerBreadcrumbItems[] = ['name' => $dealerDisplayName, 'item' => $dealerUrl];
    $dealerAddressSchema = array_filter([
        'streetAddress' => Str::squish($dealerAddress),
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
    <div class="pt-14 md:pt-[72px]">
        <div class="relative isolate overflow-hidden bg-[#f8e9e7] dark:bg-[#171112]">
            <img src="{{ $dealerHeroImage }}" alt="" width="1900" height="633" fetchpriority="high" decoding="async"
                 class="absolute inset-0 -z-20 h-full w-full object-cover object-right">
            <div aria-hidden="true" class="absolute inset-0 -z-10 bg-[linear-gradient(90deg,#fbefed_0%,rgba(251,239,237,0.96)_29%,rgba(251,239,237,0.64)_65%,rgba(251,239,237,0.10)_100%)] lg:bg-[linear-gradient(90deg,#fbefed_0%,rgba(251,239,237,0.92)_30%,rgba(251,239,237,0.05)_68%)] dark:bg-[linear-gradient(90deg,#171112_0%,rgba(23,17,18,0.94)_29%,rgba(23,17,18,0.67)_62%,rgba(23,17,18,0.16)_100%)] dark:lg:bg-[linear-gradient(90deg,#171112_0%,rgba(23,17,18,0.93)_29%,rgba(23,17,18,0.24)_70%)]"></div>

            <div class="mx-auto flex min-h-[196px] max-w-[1536px] flex-col px-4 pb-6 pt-3 sm:min-h-[206px] sm:px-6 lg:px-8 lg:pb-8">
                <x-breadcrumbs :items="$dealerBreadcrumbItems" tone="warm" class="[&>ol]:min-w-0 [&>ol]:flex-wrap [&>ol]:gap-y-1" />

                <div class="mt-3 flex min-w-0 flex-1 flex-col justify-center sm:max-w-xl">
                    <h1 class="break-words text-[1.4rem] font-black leading-tight tracking-tight text-gray-950 min-[360px]:text-[1.7rem] sm:text-4xl lg:text-[2.55rem] dark:text-white">{{ $dealerDisplayName }}</h1>
                    <p class="mt-1 text-xs font-semibold text-gray-700 min-[360px]:text-sm sm:text-base dark:text-gray-200">
                        Parc auto cu <span class="font-bold text-[#a61723] dark:text-red-300">{{ number_format($activeStockCount, 0, ',', '.') }} {{ $stockUnit }} în stoc</span>
                    </p>
                    @if($heroAddresses)
                        <ul aria-label="{{ $hasTwoLocations ? 'Adresele parcului auto' : 'Adresa parcului auto' }}" class="mt-3 space-y-1.5 text-sm font-medium leading-snug text-gray-800 sm:text-base dark:text-gray-200">
                            @foreach($heroAddresses as $address)
                                <li class="flex items-start gap-2">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="mt-0.5 h-4 w-4 shrink-0 text-[#b31826] dark:text-red-300"><path stroke-linecap="round" stroke-linejoin="round" d="M19 10c0 4.4-7 10-7 10s-7-5.6-7-10a7 7 0 0 1 14 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                    <span class="min-w-0 break-words">{{ $address }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

@section('content')
    {{-- Offset the shared main's py-6 before overlapping the hero by 12px or 20px. --}}
    <section id="dealer-listings" aria-labelledby="dealer-stock-heading"
             @class(['min-w-0 scroll-mt-20 md:scroll-mt-24', '-mt-9 lg:-mt-11' => $activeStockCount > 0 && !session('success') && !session('error')])>
        @if($activeStockCount > 0)
            <div class="mb-5 sm:mb-7">
                @include('services.partials.dealer-profile-filters')
            </div>
        @endif

        @include('services.partials.vehicle-spec-sprite')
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
