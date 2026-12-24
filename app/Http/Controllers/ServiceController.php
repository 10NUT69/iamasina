<?php

namespace App\Http\Controllers;

use App\Jobs\ApplyServiceGalleryEdit;
use App\Jobs\ProcessServiceImages;
use App\Models\DealerFeedListing;
use App\Models\DealerWorkLocation;
use App\Models\Service;
use App\Models\ServiceDeactivationFeedback;
use App\Models\Category;
use App\Models\County;
use App\Models\Locality;
use App\Models\User;
use App\Services\AccountEmails;
use App\Services\TemporaryServiceImages;
use App\Support\DealerLocation;
use App\Support\ListingHeading;
use App\Support\RomanianLocalityNames;
use App\Support\ServiceImageStorage;
use App\Support\ServiceShowHeading;

// 🔹 MODELE AUTO
use App\Models\CarBrand;
use App\Models\CarModel;

// 🔹 MODELE NOMENCLATOR
use App\Models\Combustibil;
use App\Models\Culoare;
use App\Models\Caroserie;
use App\Models\CutieViteze;

// 🔹 MODELE LOOKUP NOI (IMPORTANT pentru dropdown)
use App\Models\CuloareOpt;
use App\Models\NormaPoluare;
use App\Models\Tractiune;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServiceController extends Controller
{
    private const SERVICE_TITLE_MAX_LENGTH = 90;
    private const SERVICE_DESCRIPTION_MAX_LENGTH = 10000;
    private const RELATED_SERVICES_LIMIT = 12;
    private const HOMEPAGE_DEALERS_LIMIT = 12;
    private const DEALERS_PER_PAGE = 24;
    private const DEALER_DIRECTORY_STOCK_LIMIT = 8;
    private const DEALER_DIRECTORY_STOCK_PER_DEALER = 2;
    private const DEALER_PORTFOLIO_VIEW = 'services.dealer-portfolio';
    private const DEALER_STOCK_PER_PAGE = 12;
    private const LISTING_SORTS = [
        'newest' => ['created_at', 'desc'],
        'price_asc' => ['price_eur', 'asc'],
        'price_desc' => ['price_eur', 'desc'],
        'km_asc' => ['km', 'asc'],
        'power_asc' => ['putere', 'asc'],
    ];

    // ==========================================
    // 1. INDEX (NESCHIMBAT)
    // ==========================================
    public function index(Request $request)
{
    if (!$request->ajax()) {
        $canonicalRedirect = $this->redirectToCleanAutoListingUrl($request);
        if ($canonicalRedirect) {
            return $canonicalRedirect;
        }
    }

    $isHomepage = $request->routeIs('services.index');
    $page = max(1, (int) $request->get('page', 1));
    $perPageHomepage = 12;
    $perPageListing = 20;

    if ($isHomepage) {
        $limit = $perPageHomepage;
        $offset = 0;
    } else {
        $limit = $perPageListing;
        $offset = ($page - 1) * $perPageListing;
    }

    $selectedLocality = $this->listingSelectedLocality($request);

    $query = Service::query()
        ->select($this->listingServiceCardColumns())
        ->with($this->listingServiceCardRelations())
        ->where('status', 'active');

    $this->applyListingFilters($query, $request, $selectedLocality);

    $sort = $request->get('sort', 'newest');
    $totalCount = $query->count();

    $publishedTodayCount = ($isHomepage && ! $request->ajax())
        ? Service::publishedToday()->count()
        : 0;

    $isListingDataRequest = $request->ajax() || (string) $request->input('ajax') === '1';
    $activeFilterCount = $this->listingFilterCount($request);
    $shouldLoadFilterFacets = $request->boolean('count_only')
        || ($isListingDataRequest ? $page === 1 : $activeFilterCount > 0);
    $filterFacets = $shouldLoadFilterFacets
        ? $this->listingFilterFacets($request, $selectedLocality)
        : null;

    if ($request->boolean('count_only')) {
        return response()->json([
            'total' => $totalCount,
            'facets' => $filterFacets,
        ]);
    }

    if ($isHomepage) {
        $query->whereJsonLength('images', '>', 0);
    }

    $this->applyListingSort($query, $sort);

    $this->withFavoriteStateForCurrentUser($query);

    $services = $query
        ->offset($offset)
        ->limit($limit)
        ->get();

    $loadedSoFar = $offset + $services->count();
    $hasMore     = $loadedSoFar < $totalCount;
    $paginationMeta = $isHomepage
        ? []
        : $this->listingPaginationMeta($request, $page, $totalCount, $perPageListing);

    $heading = null;
    if (!$isListingDataRequest || (!$isHomepage && $page === 1)) {
        $currentBrand = $this->selectedBrandForFilters($request);
        $currentModel = $this->selectedModelForFilters($request);

        if (!$currentBrand && $currentModel) {
            $currentBrand = CarBrand::query()
                ->select('id', 'name', 'slug', 'is_popular')
                ->find($currentModel->car_brand_id);
        }

        $currentCounty = $this->selectedCountyForFilters($request, $selectedLocality);
        $currentLocality = $request->attributes->get('currentLocality') ?: $selectedLocality;
        $budgetLabel = ListingHeading::budgetLabel($request);

        if (!$isHomepage) {
            $heading = ListingHeading::make(
                $totalCount,
                $currentBrand?->name,
                $currentModel?->name,
                $currentCounty?->name,
                $currentLocality?->name,
                $budgetLabel,
                $request->string('seller_type')->toString(),
            );
        }
    }

    if ($isListingDataRequest) {
        $cardsView = $request->routeIs('services.index')
            ? 'services.partials.service_cards_home'
            : 'services.partials.service_cards_horizontal';
        $html = view($cardsView, ['services' => $services])->render();

        return response()->json([
            'html'        => $html,
            'hasMore'     => $hasMore,
            'total'       => $totalCount,
            'loadedCount' => $services->count(),
            'pagination'  => $paginationMeta,
            'facets'      => $filterFacets,
            ...($heading ? ['heading' => $heading, 'activeFilterCount' => $activeFilterCount] : []),
        ]);
    }

    // Datele mari ale filtrelor auto sunt incarcate lazy prin AJAX.
    $brands = $currentBrand ? collect([$currentBrand]) : collect();
    $bodies = $this->selectedLookupOptions(Caroserie::class, $request->input('caroserie_id'), ['id', 'nume']);
    $fuels = $this->selectedLookupOptions(Combustibil::class, $request->input('combustibil_id'), ['id', 'nume']);
    $transmissions = $this->selectedLookupOptions(CutieViteze::class, $request->input('cutie_viteze_id'), ['id', 'nume']);
    $counties = (!$isHomepage && $currentCounty) ? collect([$currentCounty]) : collect();

    $categories = Cache::remember('iaauto:filter:categories:v1', now()->addDays(7), function () {
        return Category::orderBy('sort_order', 'asc')->get();
    });

    $view = $request->routeIs('services.index') ? 'services.index' : 'services.listing';
    $featuredDealers = $isHomepage
        ? $this->dealerCardsQuery()->limit(self::HOMEPAGE_DEALERS_LIMIT)->get()
        : collect();

    return view($view, [
        'services'        => $services,
        'hasMore'         => $hasMore,
        'totalCount'      => $totalCount,
        'publishedTodayCount' => $publishedTodayCount,
        'counties'        => $counties,
        'categories'      => $categories,
        'currentCategory' => $request->attributes->get('currentCategory'),
        'currentCounty'   => $currentCounty,
        'currentLocality' => $currentLocality,
        'budgetLabel'     => $budgetLabel,
        'listingHeading'  => $heading,
        'activeFilterCount' => $activeFilterCount,

        'brands'          => $brands,
        'bodies'          => $bodies,
        'fuels'           => $fuels,
        'transmissions'   => $transmissions,

        'currentBrand'    => $currentBrand,
        'currentModel'    => $currentModel,
        'listingPagination' => $paginationMeta,
        'featuredDealers' => $featuredDealers,
        'featuredDealerPlaces' => $isHomepage ? $this->dealerPrimaryPlaces($featuredDealers) : collect(),
        'filterFacets'    => $filterFacets,
    ]);
}

public function dealers(Request $request, ?string $countySlug = null, ?string $citySlug = null)
{
    $directory = $this->dealerCardsQuery()
        ->when($this->usersTableHasColumn('is_active'), fn ($query) => $query->where('is_active', true))
        ->get();

    $nationalDealerTotal = $directory->count();
    $dealerPlaces = $this->dealerPrimaryPlaces($directory);
    $counties = $dealerPlaces->whereNotNull('countySlug')->groupBy('countySlug');
    $resolvedCountySlug = $countySlug !== null ? Str::replaceStart('judetul-', '', Str::slug($countySlug)) : null;
    $resolvedCitySlug = $citySlug !== null ? Str::slug($citySlug) : null;
    $county = $resolvedCountySlug !== null ? $counties->get($resolvedCountySlug) : null;
    $localitiesByCounty = $counties->map(fn ($places) => $places->whereNotNull('citySlug')->groupBy('citySlug'));
    $locality = $resolvedCitySlug !== null ? $localitiesByCounty->get($resolvedCountySlug)?->get($resolvedCitySlug) : null;

    $countyName = $county?->first()['county'];
    $cityName = $locality?->first()['city'];
    if ($resolvedCountySlug !== null && $countyName === null) {
        $countyName = County::query()->where('slug', $resolvedCountySlug)->value('name');
        abort_if($countyName === null, 404);
    }
    if ($resolvedCitySlug !== null && $cityName === null) {
        $referenceLocality = Locality::query()->where('slug', $resolvedCitySlug)
            ->whereHas('county', fn (Builder $query) => $query->where('slug', $resolvedCountySlug))->firstOrFail();
        $cityName = RomanianLocalityNames::displayName((int) $referenceLocality->siruta_code, $referenceLocality->name);
    }

    if ($countySlug !== $resolvedCountySlug || $citySlug !== $resolvedCitySlug) {
        $parameterNames = ['countySlug' => $resolvedCountySlug];
        if ($resolvedCitySlug !== null) {
            $parameterNames['citySlug'] = $resolvedCitySlug;
        }

        return redirect()->route($resolvedCitySlug !== null ? 'dealers.locality' : 'dealers.county', $parameterNames + $request->query(), 301);
    }

    [$countyLinks, $localityLinks] = $this->dealerDirectoryLocationLinks($counties, $localitiesByCounty);
    $isCardsFragment = $countySlug === null && $request->query('fragment') === 'dealer-cards';
    $searchInput = $request->query('q');
    $search = is_string($searchInput) ? Str::limit(Str::squish($searchInput), 120, '') : '';
    $searchText = preg_replace('/^(?:parcuri|parc) auto /', '', $this->dealerDirectorySearchText($search));
    $searchText = preg_replace('/^judet(?:ul)? /', '', $searchText);
    $searchTerms = $searchText !== '' ? explode(' ', $searchText) : [];

    if ($searchTerms !== []) {
        $locationUrl = $this->dealerDirectorySearchUrl($searchText, $countyLinks, $localityLinks, $countySlug);
        if ($locationUrl !== null) {
            return redirect()->to($locationUrl);
        }

        if ($countySlug !== null) {
            return redirect()->route('dealers.index', ['q' => $search]);
        }
    } elseif (is_string($searchInput) && !$isCardsFragment) {
        return redirect()->route('dealers.index');
    }

    if ($resolvedCountySlug !== null) {
        $selectedPlace = $resolvedCitySlug !== null ? $locality : $county;
        $directory = $directory->only($selectedPlace?->pluck('dealerId')->all() ?? []);
    }

    $stockQuery = Service::query()->where('services.status', 'active')
        ->whereIntegerInRaw('services.user_id', $directory->modelKeys());

    $directory->load([
        'services' => function ($services) {
            $services->select('id', 'user_id', 'images', 'price_value', 'currency')
                ->where('status', 'active')
                ->whereJsonLength('images', '>', 0)
                ->latest('created_at')
                ->orderByDesc('id')
                ->limit(3);
        },
    ]);

    $page = LengthAwarePaginator::resolveCurrentPage();
    $dealers = (new LengthAwarePaginator(
        $directory->forPage($page, self::DEALERS_PER_PAGE),
        $directory->count(),
        self::DEALERS_PER_PAGE,
        $page,
        ['path' => $request->url()]
    ))->withQueryString();

    $dealerCards = $directory->map(function (User $dealer) use ($dealerPlaces, $searchTerms) {
        $name = Str::squish($dealer->company_name ?: $dealer->name ?: '') ?: 'Parc auto';
        $dealer->setRelation('dealerCounty', $dealer->dealerCounty ?: $dealer->dealerLocality?->county);
        $place = $dealerPlaces[$dealer->id];
        $keywords = $this->dealerDirectorySearchText(implode(' ', [
            $name, $place['streetAddress'], $place['label'], $place['citySlug'], $place['countySlug'],
        ]));

        return [
            'id' => $dealer->id,
            'name' => DealerLocation::withoutPlaceNames($name, $place['city'], $place['county']) ?: 'Parc auto',
            'streetAddress' => $place['streetAddress'],
            'location' => $place['label'],
            'url' => $dealer->dealer_public_url ?: route('cars.index', ['seller_type' => 'dealer']),
            'logo' => $dealer->dealer_logo_url,
            'stockCount' => (int) $dealer->active_services_count,
            'previews' => $dealer->services,
            'searchText' => $keywords,
            'matchesSearch' => $searchTerms === [] || Str::containsAll($keywords, $searchTerms),
        ];
    });

    if ($isCardsFragment) {
        return response()->view('services.partials.dealer-directory-cards', [
            'dealers' => $dealers,
            'dealerCards' => $dealerCards,
            'hasSearch' => $searchTerms !== [],
        ])->header('X-Robots-Tag', 'noindex');
    }

    return view('services.dealers', [
        'dealers' => $dealers,
        'dealerCards' => $dealerCards,
        'dealerPlaces' => $dealerPlaces,
        'nationalDealerTotal' => $nationalDealerTotal,
        'countyLinks' => $countyLinks,
        'localityLinks' => $localityLinks,
        'search' => $search,
        'hasSearch' => $searchTerms !== [],
        'countySlug' => $countySlug,
        'citySlug' => $citySlug,
        'countyName' => $countyName,
        'cityName' => $cityName,
        'locationLabel' => DealerLocation::label($cityName, $countyName),
        'dealerActiveServicesTotal' => (int) $directory->sum('active_services_count'),
        'recentDealerStock' => $this->dealerDirectoryRecentStock($stockQuery, distributeByDealer: $resolvedCountySlug === null),
        'localStockFacts' => $resolvedCountySlug !== null && $dealerCards->isNotEmpty()
            ? $this->dealerDirectoryStockFacts($stockQuery, $dealerCards)
            : null,
    ]);
}

private function dealerDirectoryLocationLinks(Collection $counties, Collection $localitiesByCounty): array
{
    $countyLinks = $counties->map(fn ($places, $slug) => [
        'name' => $places->first()['county'],
        'count' => $places->unique('dealerId')->count(),
        'url' => route('dealers.county', ['countySlug' => $slug]),
    ])->sortBy([['count', 'desc'], ['name', 'asc']]);

    $localityLinks = $localitiesByCounty->flatMap(function ($localities, $countySlug) {
        return $localities->map(function ($places, $citySlug) use ($countySlug) {
            $place = $places->first();

            return [
                'name' => $place['city'],
                'label' => $place['label'],
                'county' => $place['county'],
                'countySlug' => $countySlug,
                'citySlug' => $citySlug,
                'url' => route('dealers.locality', ['countySlug' => $countySlug, 'citySlug' => $citySlug]),
            ];
        })->values();
    })->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();

    return [$countyLinks, $localityLinks];
}

private function dealerDirectorySearchText(string $value): string
{
    return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($value))));
}

private function dealerDirectorySearchUrl(string $searchText, Collection $countyLinks, Collection $localityLinks, ?string $currentCountySlug): ?string
{
    $searchSlug = str_replace(' ', '-', $searchText);
    $county = $countyLinks->get($searchSlug)
        ?? $countyLinks->first(fn ($link) => Str::slug($link['name']) === $searchSlug);
    if ($county !== null) {
        return $county['url'];
    }

    $matches = $localityLinks->filter(fn ($link) => in_array($searchSlug, [
        $link['citySlug'],
        Str::slug($link['name']),
        Str::slug($link['label']),
        Str::slug($link['county'] . ' ' . $link['name']),
    ], true));
    $locality = $matches->count() === 1 ? $matches->first() : $matches->firstWhere('countySlug', $currentCountySlug);

    return $locality['url'] ?? null;
}

private function dealerPrimaryPlaces(\Illuminate\Database\Eloquent\Collection $dealers): Collection
{
    if ($dealers->isEmpty()) {
        return collect();
    }

    $localityColumns = 'id,county_id,siruta_code,name,slug';
    $dealers->load([
        'dealerCounty:id,name,slug',
        "dealerLocality:{$localityColumns}",
        'dealerLocality.county:id,name,slug',
        'dealerUrlLocality:id,county_id,slug',
        'dealerUrlLocality.county:id,slug',
    ]);
    $hasWorkLocations = DealerWorkLocation::tableExists();
    if ($hasWorkLocations) {
        $dealers->load(["primaryDealerLocation.locality:{$localityColumns}", 'primaryDealerLocation.locality.county:id,name,slug']);
    }

    $legacyDealers = $hasWorkLocations ? $dealers->filter(fn (User $dealer) => !$dealer->primaryDealerLocation?->locality) : $dealers;
    $legacyCounties = County::query()
        ->whereIn('slug', $legacyDealers->map(fn (User $dealer) => Str::replaceStart('judetul-', '', Str::slug((string) $dealer->county)))->filter()->unique()->all())
        ->get(['id', 'name', 'slug'])->keyBy('slug');
    $legacyLocalities = Locality::query()
        ->whereIn('slug', $legacyDealers->map(fn (User $dealer) => Str::slug(DealerLocation::localityName($dealer->city, $dealer->county)))->filter()->unique()->all())
        ->get(['id', 'county_id', 'siruta_code', 'name', 'slug'])
        ->keyBy(fn (Locality $locality) => $locality->county_id . '/' . $locality->slug);

    return $dealers->mapWithKeys(function (User $dealer) use ($hasWorkLocations, $legacyCounties, $legacyLocalities) {
        $locality = $hasWorkLocations ? $dealer->primaryDealerLocation?->locality : null;
        $county = $locality?->county;
        $legacyCity = '';
        $legacyCounty = '';
        $legacyCountySlug = '';

        if (!$locality) {
            $legacyCounty = Str::squish((string) $dealer->county);
            $legacyCity = DealerLocation::localityName($dealer->city, $legacyCounty);
            $legacyCountySlug = Str::replaceStart('judetul-', '', Str::slug($legacyCounty));
            $county = $legacyCounty !== ''
                ? $legacyCounties->get($legacyCountySlug)
                : ($dealer->dealerCounty ?: $dealer->dealerLocality?->county);
            $locality = $legacyCity !== ''
                ? $legacyLocalities->get($county?->id . '/' . Str::slug($legacyCity))
                : $dealer->dealerLocality;
        }

        $countyName = $county?->name ?? ($legacyCounty ?: null);
        $cityName = $locality
            ? RomanianLocalityNames::displayName((int) $locality->siruta_code, $locality->name)
            : ($legacyCity ?: null);

        return [$dealer->id => [
            'dealerId' => (int) $dealer->id,
            'countyId' => $county?->id,
            'county' => $countyName,
            'city' => $cityName,
            'countySlug' => $county?->slug ?: ($legacyCountySlug ?: null),
            'citySlug' => $locality?->slug ?: (Str::slug($legacyCity) ?: null),
            'streetAddress' => DealerLocation::streetAddress($dealer->address, $cityName, $countyName),
            'label' => DealerLocation::label($cityName, $countyName),
        ]];
    });
}

private function dealerDirectoryRecentStock(Builder $stockQuery, bool $distributeByDealer): Collection
{
    $recentStock = (clone $stockQuery)->select($this->listingServiceCardColumns())
        ->with($this->listingServiceCardRelations());
    $this->withFavoriteStateForCurrentUser($recentStock);

    if (!$distributeByDealer) {
        $this->applyListingSort($recentStock, 'newest');

        return $recentStock->limit(self::DEALER_DIRECTORY_STOCK_LIMIT)->get();
    }

    $candidates = (clone $stockQuery)->select('services.id', 'services.user_id', 'services.created_at');
    $this->applyListingSort($candidates, 'newest');
    $byDealer = $candidates->groupLimit(self::DEALER_DIRECTORY_STOCK_PER_DEALER, 'services.user_id')
        ->toBase()->get()->sortBy([['created_at', 'desc'], ['id', 'desc']])->groupBy('user_id');

    $firstListings = $byDealer->map(fn (Collection $ads) => $ads->first())->values();
    $secondListings = $byDealer->map(fn (Collection $ads) => $ads->get(1))->filter()
        ->sortBy([['created_at', 'desc'], ['id', 'desc']])->values();
    $listingIds = $firstListings->concat($secondListings)->take(self::DEALER_DIRECTORY_STOCK_LIMIT)->pluck('id');
    $position = $listingIds->flip();

    return $recentStock->whereIntegerInRaw('services.id', $listingIds->all())->get()
        ->sortBy(fn (Service $ad) => $position[$ad->id])->values();
}

private function dealerDirectoryStockFacts(Builder $stockQuery, Collection $dealerCards): array
{
    $brandSources = ["NULLIF(TRIM(car_brands.name), '')", "NULLIF(TRIM(generation_brand.name), '')"];
    if ($this->servicesTableHasColumn('brand')) {
        $brandSources[] = "NULLIF(TRIM(services.brand), '')";
    }

    $brand = 'COALESCE(' . implode(', ', $brandSources) . ')';
    $topBrands = (clone $stockQuery)
        ->leftJoin('car_brands', 'services.brand_id', '=', 'car_brands.id')
        ->leftJoin('car_generations', 'services.car_generation_id', '=', 'car_generations.id')
        ->leftJoin('car_models', 'car_generations.car_model_id', '=', 'car_models.id')
        ->leftJoin('car_brands as generation_brand', 'car_models.car_brand_id', '=', 'generation_brand.id')
        ->whereRaw("$brand IS NOT NULL")
        ->selectRaw("MIN($brand) AS brand_name, COUNT(*) AS stock_count")
        ->groupByRaw("LOWER($brand)")
        ->orderByDesc('stock_count')
        ->orderBy('brand_name')
        ->limit(3)
        ->get()
        ->pluck('brand_name');

    $minimumPrice = (clone $stockQuery)
        ->selectRaw("MIN(CASE WHEN price_eur > 0 THEN price_eur WHEN UPPER(currency) = 'EUR' AND price_value > 0 THEN price_value END) AS minimum_price")
        ->value('minimum_price');

    return [
        'topDealers' => $dealerCards->sortByDesc('stockCount')->take(3)->pluck('name')->implode(', '),
        'topBrands' => $topBrands,
        'minimumPrice' => $minimumPrice !== null ? (float) $minimumPrice : null,
    ];
}

public function redirectBestAutoLegacyPortfolio()
{
    $dealer = User::findDealerByRouteSlug('best-auto-rulate');

    return redirect()->to($dealer?->dealer_canonical_url ?: route('dealers.show', [
        'countySlug' => 'buzau',
        'citySlug' => 'buzau',
        'dealerSlug' => 'best-auto-rulate',
    ]), 301);
}

public function showDealerPortfolio(Request $request, string $countySlug, string $citySlug, string $dealerSlug)
{
    $dealer = User::findDealerByRouteSlug($dealerSlug);

    abort_unless($dealer, 404);

    $canonicalPath = $dealer->dealer_public_path;
    $canonicalUrl = $dealer->dealer_canonical_url ?: $dealer->dealer_public_url;
    $requestPath = '/' . ltrim($request->path(), '/');

    if ($canonicalPath && $canonicalUrl && ($request->routeIs('dealers.show.legacy') || $requestPath !== $canonicalPath)) {
        return redirect()->to($canonicalUrl, 301);
    }

    $baseQuery = Service::query()
        ->where('status', 'active')
        ->where('user_id', $dealer->id);

    $dealerPlace = $this->dealerPrimaryPlaces($dealer->newCollection([$dealer]))[$dealer->id];
    $dealerName = DealerLocation::withoutPlaceNames(
        Str::squish($dealer->company_name ?: $dealer->name ?: ''),
        $dealerPlace['city'],
        $dealerPlace['county'],
    );
    $dealerDisplayName = $dealerName ?: 'Parc auto';

    $legacyPortfolio = self::DEALER_PORTFOLIO_VIEW === 'services.dealer-portfolio-old';
    $stockFilters = $this->dealerStockFilters($baseQuery, $request, $legacyPortfolio);
    ['selectedBrandId' => $selectedBrandId, 'selectedModelId' => $selectedModelId] = $stockFilters;
    $wantsJson = $request->expectsJson();
    $wantsStockFragment = !$legacyPortfolio && $wantsJson && $request->header('X-Dealer-Stock-Fragment') === '1';
    $servicesQuery = (clone $baseQuery)->with([
        ...$this->listingServiceCardRelations(),
        'locality.county:id,slug',
        'generation.model.brand',
    ]);

    $this->applyDealerStockFilters($servicesQuery, $selectedBrandId, $selectedModelId);
    $this->applyListingFilters($servicesQuery, new Request($stockFilters['selectedStockFilters']));
    $this->withFavoriteStateForCurrentUser($servicesQuery);

    $selectedSort = $this->applyListingSort($servicesQuery, $request->query('sort'));
    if ($legacyPortfolio || ($wantsJson && !$wantsStockFragment)) {
        $services = $servicesQuery->get();
        $totalCount = $services->count();
    } else {
        $services = $servicesQuery->paginate(self::DEALER_STOCK_PER_PAGE)->withQueryString()->fragment('dealer-listings');
        $totalCount = $services->total();
        if ($services->currentPage() > $services->lastPage()) {
            return redirect()->to($services->url($services->lastPage()));
        }
    }

    if ($wantsStockFragment) {
        return response()->json([
            'html' => view('services.partials.dealer-profile-stock-results', [
                'dealer' => $dealer,
                'dealerUrl' => $canonicalPath ? url($canonicalPath) : url()->current(),
                'services' => $services,
                'totalCount' => $totalCount,
                'activeStockCount' => $stockFilters['activeStockCount'],
            ])->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    $hasStockFilters = $selectedBrandId || collect($stockFilters['selectedStockFilters'])->contains(fn ($value) => $value !== null);
    $selectionText = $hasStockFilters ? ' conform selecției tale' : '';
    $dealerOffer = ' în oferta ' . $dealerDisplayName;
    $stockHeadingLabel = match ($totalCount) {
        0 => $hasStockFilters ? 'Nu am găsit autoturisme' . $selectionText . $dealerOffer : 'Momentan nu sunt autoturisme' . $dealerOffer,
        1 => 'Am găsit un autoturism' . $selectionText . $dealerOffer,
        default => 'Am găsit ' . number_format($totalCount, 0, ',', '.') . ' autoturisme'
            . $selectionText . $dealerOffer,
    };

    if ($wantsJson) {
        return response()->json([
            'html' => view('services.partials.service_cards_horizontal', ['services' => $services])->render(),
            'heading' => $stockHeadingLabel,
        ]);
    }

    return view(self::DEALER_PORTFOLIO_VIEW, [
        'dealer' => $dealer,
        'dealerDisplayName' => $dealerDisplayName,
        'dealerName' => $dealerName,
        'dealerPlace' => $dealerPlace,
        ...($legacyPortfolio ? ['dealerStockPlace' => $dealerPlace] : []),
        'services' => $services,
        'totalCount' => $totalCount,
        'stockHeadingLabel' => $stockHeadingLabel,
        'selectedSort' => $selectedSort,
        'hasStockFilters' => (bool) $hasStockFilters,
        ...$stockFilters,
    ]);
}

// ==========================================
// INDEX LOCATION (aliniat pe ID-uri)
// ==========================================
public function indexLocation(Request $request, $categorySlug, $countySlug = null)
{
    $category = Category::where('slug', $categorySlug)->firstOrFail();
    $county = null;

    if ($countySlug) {
        $county = County::where('slug', $countySlug)->firstOrFail();
    }

    // Trimitem parametrii noi (category_id, county_id)
    $request->merge([
        'category_id' => $category->id,
        'county_id'   => $county ? $county->id : null,
    ]);

    $request->attributes->set('currentCategory', $category);
    if ($county) {
        $request->attributes->set('currentCounty', $county);
    }

    return $this->index($request);
}

public function indexAutoPath(
    Request $request,
    string $segment1,
    ?string $segment2 = null,
    ?string $segment3 = null,
    ?string $segment4 = null
) {
    $request->attributes->set('originalAutoQuery', $request->query());

    $segments = array_values(array_filter([$segment1, $segment2, $segment3, $segment4], fn ($segment) => $segment !== null && $segment !== ''));
    $segments = array_map(fn ($segment) => Str::slug($segment), $segments);

    $brand = CarBrand::where('slug', $segments[0])->first();

    if ($brand) {
        $this->applyBrandRouteFilter($request, $brand);

        if (!isset($segments[1])) {
            return $this->index($request);
        }

        $model = CarModel::where('slug', $segments[1])
            ->where('car_brand_id', $brand->id)
            ->first();

        if ($model) {
            $this->applyModelRouteFilter($request, $model);

            if (isset($segments[2])) {
                $county = $this->findCountyBySlug($segments[2]);
                if (!$county) {
                    abort(404);
                }

                $this->applyCountyRouteFilter($request, $county);

                if (isset($segments[3])) {
                    $city = $this->findCityBySlug($segments[3], $county);
                    if (!$city) {
                        abort(404);
                    }

                    $this->applyCityRouteFilter($request, $city);
                }
            }

            return $this->index($request);
        }

        $county = $this->findCountyBySlug($segments[1]);
        if (!$county) {
            abort(404);
        }

        $this->applyCountyRouteFilter($request, $county);

        if (isset($segments[2])) {
            $city = $this->findCityBySlug($segments[2], $county);
            if (!$city || isset($segments[3])) {
                abort(404);
            }

            $this->applyCityRouteFilter($request, $city);
        }

        return $this->index($request);
    }

    $county = $this->findCountyBySlug($segments[0]);
    if (!$county) {
        abort(404);
    }

    $this->applyCountyRouteFilter($request, $county);

    if (isset($segments[1])) {
        $city = $this->findCityBySlug($segments[1], $county);
        if (!$city || isset($segments[2])) {
            abort(404);
        }

        $this->applyCityRouteFilter($request, $city);
    }

    return $this->index($request);
}

    // ==========================================
    // 3. SHOW (NESCHIMBAT)
    // ==========================================
    public function showCar(
        Request $request,
        string $brandSlug,
        string $modelSlug,
        string $countySlug,
        string $citySlug,
        string $slug,
        int $id
    ) {
        $service = Service::withTrashed()
            ->with([
            'category',
            'county',
            'locality',
            'user',

    // auto
    'generation.model.brand',
    'brandRel',
    'modelRel',

    'combustibil',
    'cutieViteze',
    'caroserie',
    'culoare',

    // ✅ NOI
    'tractiune',
    'normaPoluare',
    'culoareOpt',
])
            ->findOrFail($id);

        if ($service->status === 'pending' && ! auth()->user()?->is_admin
            && Schema::hasTable('dealer_feed_listings') && DealerFeedListing::where('service_id', $service->id)->exists()) {
            abort(404);
        }

        $canonicalUrl = $service->public_url;
        $canonicalPath = ltrim((string) parse_url($canonicalUrl, PHP_URL_PATH), '/');

        if ($canonicalPath && $request->path() !== $canonicalPath) {
            return redirect()->to($canonicalUrl, 301);
        }

        if (!$service->trashed()) {
            $service->increment('views');
        }

        $showHeading = ServiceShowHeading::make($service);
        $mobileSpecsLine = ServiceShowHeading::mobileSpecs($service);
        [$relatedServices, $relatedServicesTitle] = $this->similarServicesForShow($service);

        return view('services.show', compact('service', 'showHeading', 'mobileSpecsLine', 'relatedServices', 'relatedServicesTitle'));
    }

    private function similarServicesForShow(Service $service, int $limit = self::RELATED_SERVICES_LIMIT): array
    {
        $brandName = $this->serviceDisplayBrand($service);

        if (!$brandName) {
            return [collect(), null];
        }

        $modelName = $this->serviceDisplayModel($service);
        $title = 'Alte ' . trim($brandName . ($modelName ? ' ' . $modelName : ''));
        $limit = max(1, min($limit, self::RELATED_SERVICES_LIMIT));
        $query = $this->similarServicesBaseQuery($service, $brandName, $modelName);

        if ($service->county_id) {
            $query->orderByRaw('CASE WHEN `county_id` = ? THEN 0 ELSE 1 END', [$service->county_id]);
        }

        $relatedServices = $query
            ->latest('created_at')
            ->limit($limit)
            ->get();

        return [$relatedServices, $relatedServices->isNotEmpty() ? $title : null];
    }

    private function similarServicesBaseQuery(Service $service, string $brandName, ?string $modelName)
    {
        $query = Service::query()
            ->select($this->similarServiceCardColumns())
            ->with($this->similarServiceCardRelations())
            ->where('status', 'active')
            ->whereNotNull('images')
            ->whereRaw('JSON_LENGTH(`images`) > 0')
            ->whereKeyNot($service->getKey());

        $this->withFavoriteStateForCurrentUser($query);

        if ($service->brand_id) {
            $query->where('brand_id', $service->brand_id);
        } else {
            $query->where(function ($brandQuery) use ($brandName) {
                if ($this->servicesTableHasColumn('brand')) {
                    $brandQuery
                        ->where('brand', $brandName)
                        ->orWhereHas('brandRel', fn ($relationQuery) => $relationQuery->where('name', $brandName));

                    return;
                }

                $brandQuery->whereHas('brandRel', fn ($relationQuery) => $relationQuery->where('name', $brandName));
            });
        }

        if ($service->model_id) {
            $query->where('model_id', $service->model_id);
        } elseif ($modelName) {
            $query->where(function ($modelQuery) use ($modelName) {
                if ($this->servicesTableHasColumn('model')) {
                    $modelQuery
                        ->where('model', $modelName)
                        ->orWhereHas('modelRel', fn ($relationQuery) => $relationQuery->where('name', $modelName));

                    return;
                }

                $modelQuery->whereHas('modelRel', fn ($relationQuery) => $relationQuery->where('name', $modelName));
            });
        }

        return $query;
    }

    private function similarServiceCardColumns(): array
    {
        return [
            'id',
            'title',
            'slug',
            'brand_id',
            'model_id',
            'county_id',
            'locality_id',
            'city',
            'combustibil_id',
            'cutie_viteze_id',
            'images',
            'price_value',
            'price_type',
            'currency',
            'an_fabricatie',
            'km',
            'putere',
            'capacitate_cilindrica',
            'published_at',
            'created_at',
        ];
    }

    private function listingServiceCardColumns(): array
    {
        return [
            'id',
            'title',
            'slug',
            'category_id',
            'brand_id',
            'model_id',
            'car_generation_id',
            'county_id',
            'locality_id',
            'city',
            'combustibil_id',
            'cutie_viteze_id',
            'norma_poluare_id',
            'images',
            'price_value',
            'price_type',
            'currency',
            'an_fabricatie',
            'km',
            'putere',
            'capacitate_cilindrica',
            'published_at',
            'created_at',
        ];
    }

    private function listingServiceCardRelations(): array
    {
        return [
            'county:id,name,slug',
            'locality:id,county_id,name,slug',
            'category:id,slug',
            'combustibil:id,nume',
            'cutieViteze:id,nume',
            'brandRel:id,name,slug',
            'modelRel:id,car_brand_id,name,slug',
            'normaPoluare:id,nume',
        ];
    }

    private function listingSelectedLocality(Request $request): ?Locality
    {
        if (!$request->filled('locality_id')) {
            return null;
        }

        return Locality::query()
            ->cities()
            ->select('id', 'county_id', 'name', 'slug')
            ->find($request->input('locality_id'));
    }

    private function applyListingFilters(
        Builder $query,
        Request $request,
        ?Locality $selectedLocality = null,
        array $except = []
    ): Builder {
        if (!in_array('search', $except, true) && $request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($searchQuery) use ($search) {
                $searchQuery
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if (!in_array('locality', $except, true) && $selectedLocality) {
            $query->where('locality_id', $selectedLocality->id);
        }

        if (!in_array('county', $except, true)) {
            $countyFilter = $request->input('county_id', $request->input('county'));
            if ($countyFilter) {
                $query->where('county_id', $countyFilter);
            }
        }

        if (!in_array('category', $except, true)) {
            if ($request->filled('category_id')) {
                $query->where('category_id', $request->input('category_id'));
            } elseif ($request->filled('category')) {
                $query->where('category_id', $request->input('category'));
            }
        }

        if (!in_array('brand', $except, true)) {
            if ($request->filled('brand_id')) {
                $query->where('brand_id', $request->input('brand_id'));
            } elseif ($request->filled('brand')) {
                $brandName = $request->input('brand');
                $query->whereHas('generation.model.brand', function ($brandQuery) use ($brandName) {
                    $brandQuery->where('name', $brandName);
                });
            }
        }

        if (!in_array('model', $except, true)) {
            if ($request->filled('model_id')) {
                $query->where('model_id', $request->input('model_id'));
            } elseif ($request->filled('model')) {
                $modelName = $request->input('model');
                $query->whereHas('generation.model', function ($modelQuery) use ($modelName) {
                    $modelQuery->where('name', $modelName);
                });
            }
        }

        $simpleFilters = [
            'caroserie_id',
            'combustibil_id',
            'cutie_viteze_id',
        ];

        foreach ($simpleFilters as $filter) {
            if (!in_array($filter, $except, true) && $request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }

        $ranges = [
            ['year_min', 'an_min', 'an_fabricatie', '>=', 'int'],
            ['year_max', 'an_max', 'an_fabricatie', '<=', 'int'],
            ['km_min', null, 'km', '>=', 'int'],
            ['km_max', null, 'km', '<=', 'int'],
        ];

        foreach ($ranges as [$key, $fallbackKey, $column, $operator, $type]) {
            if (in_array($key, $except, true)) {
                continue;
            }

            $value = $fallbackKey
                ? $request->input($key, $request->input($fallbackKey))
                : $request->input($key);

            if ($value !== null && $value !== '') {
                $query->where($column, $operator, $type === 'int' ? (int) $value : $value);
            }
        }

        $priceMin = $request->input('price_min', $request->input('pret_min'));
        $priceMax = $request->input('price_max', $request->input('pret_max'));

        if (!in_array('price', $except, true)) {
            if ($priceMin !== null && $priceMin !== '') {
                $query->where('price_eur', '>=', (float) $priceMin);
            }

            if ($priceMax !== null && $priceMax !== '') {
                $query->where('price_eur', '<=', (float) $priceMax);
            }
        }

        if (
            !in_array('seller_type', $except, true)
            && $request->filled('seller_type')
            && in_array($request->input('seller_type'), ['individual', 'dealer'], true)
        ) {
            $sellerType = $request->input('seller_type');
            $query->whereHas('user', function ($userQuery) use ($sellerType) {
                $userQuery->where('user_type', $sellerType);
            });
        }

        return $query;
    }

    private function listingFilterFacets(Request $request, ?Locality $selectedLocality = null): array
    {
        $brandQuery = Service::query()->where('status', 'active');
        $this->applyListingFilters($brandQuery, $request, $selectedLocality, ['brand', 'model']);

        $brandCounts = $brandQuery
            ->whereNotNull('brand_id')
            ->selectRaw('brand_id, COUNT(*) as aggregate')
            ->groupBy('brand_id')
            ->pluck('aggregate', 'brand_id')
            ->map(fn ($count) => (int) $count)
            ->all();

        $modelCounts = [];
        if ($request->filled('brand_id')) {
            $modelQuery = Service::query()->where('status', 'active');
            $this->applyListingFilters($modelQuery, $request, $selectedLocality, ['model']);

            $modelCounts = $modelQuery
                ->whereNotNull('model_id')
                ->selectRaw('model_id, COUNT(*) as aggregate')
                ->groupBy('model_id')
                ->pluck('aggregate', 'model_id')
                ->map(fn ($count) => (int) $count)
                ->all();
        }

        return [
            'brands' => $brandCounts,
            'models' => $modelCounts,
        ];
    }

    private function listingFilterCount(Request $request): int
    {
        $count = in_array($request->input('seller_type'), ['individual', 'dealer'], true) ? 1 : 0;

        // Each range counts once, including when both bounds or legacy aliases are present.
        foreach ([
            ['search'],
            ['county_id', 'county'],
            ['locality_id'],
            ['category_id', 'category'],
            ['brand_id', 'brand'],
            ['model_id', 'model'],
            ['caroserie_id'],
            ['combustibil_id'],
            ['cutie_viteze_id'],
            ['year_min', 'year_max', 'an_min', 'an_max'],
            ['km_min', 'km_max'],
            ['price_min', 'price_max', 'pret_min', 'pret_max'],
        ] as $keys) {
            if ($request->anyFilled($keys)) {
                $count++;
            }
        }

        return $count;
    }

    private function withFavoriteStateForCurrentUser($query)
    {
        if (! Auth::check()) {
            return $query;
        }

        return $query->withExists([
            'favorites as is_favorited_by_current_user' => fn ($favoriteQuery) => $favoriteQuery
                ->where('user_id', Auth::id()),
        ]);
    }

    private function applyListingSort(Builder $query, mixed $sort): string
    {
        $sort = is_string($sort) && isset(self::LISTING_SORTS[$sort]) ? $sort : 'newest';
        [$column, $direction] = self::LISTING_SORTS[$sort];

        $query->orderBy($column, $direction)->orderBy('id', $direction);

        return $sort;
    }

    private function dealerStockFilters(Builder $stock, Request $request, bool $legacyPortfolio): array
    {
        $stockAttributes = $legacyPortfolio ? [] : [
            'caroserie_id' => Caroserie::class,
            'combustibil_id' => Combustibil::class,
            'cutie_viteze_id' => CutieViteze::class,
        ];
        $stockColumns = ['brand_id', 'model_id', ...array_keys($stockAttributes)];
        $stockCounts = (clone $stock)
            ->select($stockColumns)
            ->selectRaw('COUNT(*) as stock_count')
            ->groupBy($stockColumns)
            ->get();

        $activeStockCount = (int) $stockCounts->sum('stock_count');
        $countsByBrand = $stockCounts->whereNotNull('brand_id')->groupBy('brand_id');
        $brandCounts = $countsByBrand->map(fn ($counts) => (int) $counts->sum('stock_count'));
        $modelCountsByBrand = $countsByBrand->map(fn ($counts) => $counts->whereNotNull('model_id')
            ->groupBy('model_id')->map(fn ($models) => (int) $models->sum('stock_count')));

        $stockOption = static fn (int $id, string $name, int $count) => [
            'value' => $id,
            'name' => $name,
            'label' => $name . ' (' . number_format($count, 0, ',', '.') . ')',
            'count' => $count,
        ];

        $brands = CarBrand::query()
            ->whereIn('id', $brandCounts->keys())
            ->ordered()
            ->get(['id', 'name'])
            ->map(fn ($brand) => $stockOption($brand->id, $brand->name, $brandCounts[$brand->id]));

        $selectedBrandId = $request->integer('brand_id') ?: null;
        if ($selectedBrandId && ! $brands->contains('value', $selectedBrandId)) {
            $selectedBrandId = null;
        }

        $carData = CarModel::query()
            ->whereIn('id', $stockCounts->pluck('model_id')->filter()->unique())
            ->whereIn('car_brand_id', $brandCounts->keys())
            ->ordered()
            ->get(['id', 'car_brand_id', 'name'])
            ->filter(fn ($model) => isset($modelCountsByBrand[$model->car_brand_id][$model->id]))
            ->groupBy('car_brand_id')
            ->map(fn ($models) => $models
                ->map(fn ($model) => $stockOption($model->id, $model->name, $modelCountsByBrand[$model->car_brand_id][$model->id]))
                ->values());

        $models = $carData->get($selectedBrandId, collect());
        $selectedModelId = $selectedBrandId ? ($request->integer('model_id') ?: null) : null;
        if ($selectedModelId && ! $models->contains('value', $selectedModelId)) {
            $selectedModelId = null;
        }

        $stockFilterOptions = [];
        $selectedStockFilters = [];
        foreach ($stockAttributes as $field => $lookup) {
            $counts = $stockCounts->whereNotNull($field)->groupBy($field)
                ->map(fn ($rows) => (int) $rows->sum('stock_count'));
            $options = $lookup::query()->whereIn('id', $counts->keys())
                ->orderBy('nume')
                ->get(['id', 'nume'])
                ->map(fn ($option) => $stockOption($option->id, $option->nume, $counts[$option->id]));

            $selected = filter_var($request->query($field), FILTER_VALIDATE_INT);
            $stockFilterOptions[$field] = $options;
            $selectedStockFilters[$field] = $options->contains('value', $selected ?: null) ? $selected : null;
        }

        if (!$legacyPortfolio) {
            foreach (['year_min', 'year_max', 'km_min', 'km_max', 'price_min', 'price_max'] as $field) {
                $filterType = str_starts_with($field, 'price_') ? FILTER_VALIDATE_FLOAT : FILTER_VALIDATE_INT;
                $value = filter_var($request->query($field), $filterType, ['options' => ['min_range' => 0]]);
                $selectedStockFilters[$field] = $value === false ? null : $value;
            }
        }

        return compact(
            'activeStockCount', 'brands', 'models', 'carData', 'selectedBrandId', 'selectedModelId',
            'stockFilterOptions', 'selectedStockFilters',
        );
    }

    private function applyDealerStockFilters(Builder $query, ?int $brandId, ?int $modelId): void
    {
        if ($brandId) {
            $query->where('brand_id', $brandId);
        }

        if ($modelId) {
            $query->where('model_id', $modelId);
        }
    }

    private function servicesTableHasColumn(string $column): bool
    {
        static $columns = null;

        if ($columns === null) {
            $columns = Schema::getColumnListing('services');
        }

        return in_array($column, $columns, true);
    }

    private function similarServiceCardRelations(): array
    {
        return [
            'county:id,name,slug',
            'locality:id,county_id,name,slug',
            'combustibil:id,nume',
            'cutieViteze:id,nume',
            'brandRel:id,name,slug',
            'modelRel:id,car_brand_id,name,slug',
        ];
    }

    private function dealerCardsQuery()
    {
        $query = $this->dealerDirectoryUsers()
            ->select($this->dealerCardColumns())
            ->whereHas('services', fn ($servicesQuery) => $servicesQuery->where('status', 'active'))
            ->withCount([
                'services as active_services_count' => fn ($servicesQuery) => $servicesQuery->where('status', 'active'),
            ]);

        if ($this->usersTableHasColumn('dealer_tier')) {
            $query->orderByRaw('CASE WHEN dealer_tier = ? THEN 0 ELSE 1 END', [User::DEALER_TIER_FOUNDING]);
        }

        return $query
            ->orderByDesc('active_services_count')
            ->orderBy('company_name')
            ->orderBy('id');
    }

    private function dealerDirectoryUsers(): Builder
    {
        return User::query()
            ->where('user_type', 'dealer')
            ->whereNotNull('company_name')
            ->where('company_name', '!=', '');
    }

    private function dealerCardColumns(): array
    {
        $columns = [
            'id',
            'name',
            'user_type',
            'company_name',
            'county',
            'county_id',
            'city',
            'locality_id',
            'address',
            'created_at',
        ];

        foreach (['dealer_slug', 'dealer_logo', 'dealer_tier', 'dealer_url_locality_id'] as $column) {
            if ($this->usersTableHasColumn($column)) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    private function usersTableHasColumn(string $column): bool
    {
        static $columns = null;

        if ($columns === null) {
            $columns = Schema::getColumnListing('users');
        }

        return in_array($column, $columns, true);
    }

    private function serviceDisplayBrand(Service $service): ?string
    {
        $generation = $service->relationLoaded('generation') ? $service->getRelation('generation') : null;
        $generationModel = $generation?->relationLoaded('model') ? $generation->getRelation('model') : null;
        $generationBrand = $generationModel?->relationLoaded('brand') ? $generationModel->getRelation('brand') : null;

        return $this->cleanServiceLabel(
            optional($service->brandRel)->name
                ?: optional($generationBrand)->name
                ?: $service->brand
        );
    }

    private function serviceDisplayModel(Service $service): ?string
    {
        $generation = $service->relationLoaded('generation') ? $service->getRelation('generation') : null;
        $generationModel = $generation?->relationLoaded('model') ? $generation->getRelation('model') : null;

        return $this->cleanServiceLabel(
            optional($service->modelRel)->name
                ?: optional($generationModel)->name
                ?: $service->model
        );
    }

    private function cleanServiceLabel(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $label = trim(preg_replace('/\s+/', ' ', (string) $value) ?: '');

        return $label === '' ? null : $label;
    }

    // ==========================================
    // 4. CREATE (ALINIAT CU create.blade NOU)
    // ==========================================
    public function create(Request $request, TemporaryServiceImages $temporaryImages)
    {
        if ($request->query->has('temporary_image')) {
            return $temporaryImages->preview($request);
        }

        $brands = CarBrand::ordered()->get();

        $colors        = Culoare::orderBy('nume')->get();
        $fuels         = Combustibil::orderBy('nume')->get();
        $bodies        = Caroserie::orderBy('nume')->get();
        $transmissions = CutieViteze::orderBy('nume')->get();
		$tractiuni = Tractiune::orderBy('sort_order')->orderBy('nume')->get();
		$normePoluare = NormaPoluare::ordered()->get();
		$colorOpts = CuloareOpt::orderBy('id')->get(); // Mat / Metalizată / Perlat




        $carData = $this->buildCarData();
		$autoCategoryId = \App\Models\Category::where('slug', 'autoturisme')->value('id')
    ?? \App\Models\Category::where('name', 'Autoturisme')->value('id');


        return view('services.create', [
            'temporaryImageIds' => $temporaryImages->availableIds($request, (array) $request->old('temporary_image_ids', [])),
            'categories'    => Category::orderBy('sort_order', 'asc')->get(),
			'autoCategoryId' => $autoCategoryId,

            'counties'      => County::orderBy('name')->get(),

            'brands'        => $brands,
            'carData'       => $carData,

            'colors'        => $colors,
            'fuels'         => $fuels,
            'bodies'        => $bodies,
            'transmissions' => $transmissions,
			'tractiuni' => $tractiuni,
			'normePoluare' => $normePoluare,
			'colorOpts' => $colorOpts,


        ]);
    }

    // ==========================================
    // 5. STORE (salvează FK-uri)
    // ==========================================
    public function store(Request $request, TemporaryServiceImages $temporaryImages)
{
    if ($request->boolean('upload_temporary')) {
        return $temporaryImages->upload($request);
    }
    if ($request->has('remove_temporary')) {
        return $temporaryImages->discard($request);
    }

    $rules = [
        'title'       => 'required|string|max:' . self::SERVICE_TITLE_MAX_LENGTH,
        'description' => 'required|string|max:' . self::SERVICE_DESCRIPTION_MAX_LENGTH,
        'category_id' => 'required|exists:categories,id',
        'county_id'   => 'required|exists:counties,id',
        'locality_id' => [
            'required',
            Rule::exists('localities', 'id')
                ->where('county_id', $request->input('county_id'))
                ->whereIn('type', Locality::CITY_TYPES),
        ],
        'phone'       => 'required|string|max:30',
        'price_value' => 'nullable|numeric',
        'price_type'  => 'required|in:fixed,negotiable',
        'currency'    => 'required|in:RON,EUR',
        'name'        => 'nullable|string|max:255',
        'images'      => ['nullable', 'array', 'prohibits:temporary_image_ids', 'max:' . ServiceImageStorage::MAX_IMAGES],
        'images.*'    => ServiceImageStorage::UPLOAD_RULES,
        'temporary_image_ids' => ['nullable', 'array', 'list', 'max:' . ServiceImageStorage::MAX_IMAGES],
        'temporary_image_ids.*' => ['required', 'string', 'distinct:strict', 'regex:' . TemporaryServiceImages::ID_PATTERN],
        'primary_image_index' => 'nullable|integer|min:0|max:' . (ServiceImageStorage::MAX_IMAGES - 1),

        // ✅ dacă vrei parc/proprietar la creare anunț (guest)
        // dacă NU trimiți user_type din form, rămâne individual
        'user_type'    => 'nullable|in:individual,dealer',
        'company_name' => ['nullable', 'string', 'max:255', 'required_if:user_type,dealer', Rule::unique('users', 'company_name')],
        'cui'          => 'nullable|string|max:32',
        'dealer_phone' => 'nullable|string|max:32|required_if:user_type,dealer',
        'dealer_county'=> 'nullable|string|max:255',
        'dealer_city'  => 'nullable|string|max:255',
        'dealer_address'=> 'nullable|string|max:255',

        // FK-uri noi
        'brand_id'          => 'required|exists:car_brands,id',
        'model_id'          => 'required|exists:car_models,id',

        // rest auto
        'an_fabricatie'         => 'required|integer',
        'km'                    => 'nullable|integer',
        'capacitate_cilindrica' => 'nullable|integer',
        'putere'                => 'nullable|integer',
        'vin'                   => 'nullable|string|max:17',

        'combustibil_id'  => 'nullable|integer',
        'cutie_viteze_id' => 'nullable|integer',
        'caroserie_id'    => 'nullable|integer',
        'culoare_id'      => 'nullable|integer',
        'tractiune_id'    => 'nullable|exists:tractiuni,id',
        'norma_poluare_id'=> 'nullable|exists:norme_poluare,id',
        'numar_usi'       => 'nullable|integer|min:2|max:6',
        'numar_locuri'    => 'nullable|integer|min:1|max:9',
        'culoare_opt_id'  => 'nullable|exists:culoare_opt,id',

    ];

    foreach (array_keys(Service::FEATURE_OPTIONS) as $field) {
        $rules[$field] = 'nullable|boolean';
    }

    if (!Auth::check() && $request->filled('email') && $request->filled('password')) {
        $rules['email']    = 'required|email|unique:users,email|max:120';
        $rules['password'] = 'required|string|min:6';
    }

    $messages = [
        'title.max'         => 'Titlul poate avea maxim ' . self::SERVICE_TITLE_MAX_LENGTH . ' de caractere.',
        'description.max'   => 'Descrierea poate avea maxim ' . number_format(self::SERVICE_DESCRIPTION_MAX_LENGTH, 0, ',', '.') . ' de caractere.',
        'images.max'        => 'Poți încărca maxim ' . ServiceImageStorage::MAX_IMAGES . ' imagini.',
        'images.*.max'      => 'Una dintre imagini este prea mare (max ' . ServiceImageStorage::MAX_IMAGE_MIB . ' MB).',
        'images.*.uploaded' => 'Eroare la încărcare server.',
    ];

    $messages['company_name.required_if'] = 'Completează numele parcului auto.';
    $messages['company_name.unique'] = 'Numele parcului auto este deja folosit.';
    $messages['company_name.max'] = 'Numele parcului auto poate avea maximum 255 de caractere.';
    $messages['dealer_phone.required_if'] = 'Completează numărul de telefon al parcului auto.';

    $validated = $request->validate($rules, $messages);
    $this->validateImageUploadLimits($request);

    $ids = $validated['temporary_image_ids'] ?? [];
    if ($ids !== []) {
        $primary = $validated['primary_image_index'] ?? 0;
        if (!isset($ids[$primary])) {
            throw ValidationException::withMessages(['primary_image_index' => 'Alege o poză principală din selecție.']);
        }
        if ($primary > 0) {
            $cover = array_splice($ids, (int) $primary, 1);
            $ids = array_merge($cover, $ids);
        }
        [$service, $newUser, $pendingImages] = $temporaryImages->attach(
            $request, $ids, fn () => $this->savePublishedService($request, $validated)
        );
        $this->dispatchServiceImageProcessing($service->id, $pendingImages, true);
    } else {
        [$service, $newUser] = $this->savePublishedService($request, $validated);
        $pendingImages = $this->storePendingServiceImages($service, $request);
        if ($pendingImages) {
            $this->dispatchServiceImageProcessing($service->id, $pendingImages, true, $this->validPrimaryPendingIndex($request));
        }
    }

    $this->logGalleryReport($request, $service, 'create', count($pendingImages));

    if ($newUser) {
        Auth::login($newUser);
        $request->session()->regenerate();
        $newUser->sendEmailVerificationNotification();
    }

    $serviceOwner = Auth::user();
    if ($serviceOwner?->email && (int) $serviceOwner->id === (int) $service->user_id) {
        rescue(fn () => app(AccountEmails::class)->publication($service));
    }

    $redirectUrl = $service->user_id
        ? url('/contul-meu?tab=anunturi')
        : route('cars.index');
    $metaEventId = (string) Str::uuid();

    $message = 'Anunțul tău a fost publicat cu succes!';
    if ($pendingImages) {
        $message .= ' Fotografiile sunt în curs de procesare și vor apărea în scurt timp.';
    } elseif ($service->user_id) {
        $message .= ' Poți adăuga fotografii oricând din contul tău.';
    }
    if ($newUser) {
        $message .= ' Verifică emailul, inclusiv dosarul Spam, pentru a confirma adresa noului cont.';
    }

    return redirect()->to($redirectUrl)
        ->with('ga4_listing_published_event', true)
        ->with('meta_listing_published_event', [
            'meta_event_id' => $metaEventId,
        ])
        ->with('success', $message);
}

private function logGalleryReport(Request $request, Service $service, string $action, int $submitted): void
{
    // Optional browser diagnostics only. They must never decide whether a listing can be saved.
    $report = $request->input('photo_report');
    if (!is_array($report)) {
        return;
    }

    $counts = [];
    foreach (['oversize', 'format', 'capacity', 'missing', 'failed', 'removed'] as $key) {
        $count = filter_var($report[$key] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 9999],
        ]);
        if ($count !== false) {
            $counts[$key] = $count;
        }
    }
    $confirmed = $submitted === 0 && ($report['confirmed_empty'] ?? null) === '1';
    if (!$counts && !$confirmed) {
        return;
    }

    rescue(fn () => Log::info('Manual listing gallery report', [
        'service_id' => $service->id,
        'action' => $action,
        'submitted_photos' => $submitted,
        'confirmed_empty' => $confirmed,
        'browser_counts' => $counts,
    ]), report: false);
}

private function savePublishedService(Request $request, array $validated): array
{
    // 1) CALCULARE NUME UTILIZATOR (VISITOR)
    $calculatedName = $request->input('name');
    if (empty($calculatedName) && $request->filled('email')) {
        $emailParts = explode('@', $request->input('email'));
        $rawName    = $emailParts[0];
        $nameParts  = preg_split('/[\.\_\-\d]/', $rawName);
        if (!empty($nameParts[0])) {
            $calculatedName = ucfirst($nameParts[0]);
        } else {
            $calculatedName = ucfirst(preg_replace('/[^A-Za-z0-9]/', '', $rawName));
        }
    }
    if (empty($calculatedName)) {
        $calculatedName = 'Vizitator';
    }

    // 2) LOGICA USER
    $userId = null;
    $newUser = null;

    if (Auth::check()) {
        $userId = Auth::id();
    } elseif ($request->filled('email') && $request->filled('password')) {

        // ✅ tip user (default individual dacă nu vine nimic din form)
        $userType = $request->input('user_type', 'individual');
        if (!in_array($userType, ['individual', 'dealer'], true)) {
            $userType = 'individual';
        }

        $newUser = User::create([
            'user_type' => $userType,
            'name'      => $calculatedName,
            'email'     => $request->email,
            'password'  => Hash::make($request->password),

            // ✅ câmpuri parc auto doar dacă dealer
            'company_name' => $userType === 'dealer' ? $request->input('company_name') : null,
            'cui'          => $userType === 'dealer' ? $request->input('cui') : null,

            // atenție: ai deja "phone" la anunț; la user am pus dealer_phone ca să nu ciocnim
            'phone'        => $userType === 'dealer' ? $request->input('dealer_phone') : null,
            'county'       => $userType === 'dealer' ? $request->input('dealer_county') : null,
            'city'         => $userType === 'dealer' ? $request->input('dealer_city') : null,
            'address'      => $userType === 'dealer' ? $request->input('dealer_address') : null,
        ]);

        $userId = $newUser->id;
    }

    // 3) CREARE SERVICE
    $service          = new Service();
    $service->user_id = $userId;

    if (!$userId) {
        $service->contact_name = $calculatedName;
    }

    // Standard
    $service->title       = $validated['title'];
    $service->description = $validated['description'];
    $service->category_id = $validated['category_id'];
    $service->county_id   = $validated['county_id'];
    $service->phone       = $validated['phone'];
    $service->price_value = $request->price_value;
    $service->price_type  = $validated['price_type'];
    $service->currency    = $validated['currency'];

    $this->applyLocality($service, $request);

    if ($request->filled('email')) {
        $service->email = $request->email;
    }

    // FK-uri noi
    $service->brand_id          = $request->input('brand_id');
    $service->model_id          = $request->input('model_id');
    $service->car_generation_id = null;

    // Auto
    $service->an_fabricatie         = $request->input('an_fabricatie');
    $service->km                    = $request->input('km');
    $service->vin                   = $request->input('vin');
    $service->putere                = $request->input('putere');
    $service->capacitate_cilindrica = $request->input('capacitate_cilindrica');

    $service->combustibil_id  = $request->input('combustibil_id');
    $service->cutie_viteze_id = $request->input('cutie_viteze_id');
    $service->caroserie_id    = $request->input('caroserie_id');
    $service->culoare_id      = $request->input('culoare_id');
    $service->tractiune_id    = $request->input('tractiune_id');
    $service->norma_poluare_id= $request->input('norma_poluare_id');
    $service->numar_usi       = $request->input('numar_usi');
    $service->numar_locuri    = $request->input('numar_locuri');
    $service->culoare_opt_id  = $request->input('culoare_opt_id');

    foreach (array_keys(Service::FEATURE_OPTIONS) as $field) {
        $service->{$field} = $request->boolean($field);
    }

    // SLUG
    $words      = Str::of($validated['title'])->explode(' ')->take(5)->implode(' ');
    $baseSlug   = Str::slug($words);
    $uniqueSlug = $baseSlug;
    $i          = 2;

    while (Service::where('slug', $uniqueSlug)->exists()) {
        $uniqueSlug = $baseSlug . '-' . $i;
        $i++;
    }

    $service->slug   = $uniqueSlug;
    $service->status = 'active';
    $service->published_at = $service->published_at ?: now();

    $service->images = [];
    $service->save();

    return [$service, $newUser];
}

   // ==========================================
// 6. EDIT (ALINIAT CU create.blade NOU)
// Categoria rămâne invizibilă (autoCategoryId)
// ==========================================
public function edit(Request $request, $id, TemporaryServiceImages $temporaryImages)
{
    $service = $this->findOwnedServiceForManagement($id);
    if ($request->query->has('temporary_image')) {
        return $temporaryImages->preview($request, $service);
    }
    $service->load(['generation.model.brand', 'modelRel']);

    // EXACT ca la create()
    $brands = CarBrand::ordered()->get();

    $colors        = Culoare::orderBy('nume')->get();
    $fuels         = Combustibil::orderBy('nume')->get();
    $bodies        = Caroserie::orderBy('nume')->get();
    $transmissions = CutieViteze::orderBy('nume')->get();

    $tractiuni   = Tractiune::orderBy('sort_order')->orderBy('nume')->get();
    $normePoluare = NormaPoluare::ordered()->get();
    $colorOpts    = CuloareOpt::orderBy('id')->get(); // Mat / Metalizată / Perlat

    $carData = $this->buildCarData();
    $this->ensureCurrentServiceModelInCarData($carData, $service);

    $autoCategoryId = Category::where('slug', 'autoturisme')->value('id')
        ?? Category::where('name', 'Autoturisme')->value('id');

    return view('services.edit', [
        'service'        => $service,
        ...$this->editGalleryDraft($request, $service, $temporaryImages),

        // ca în create (categoria e hidden în blade, dar ai nevoie de id-ul ei)
        'autoCategoryId' => $autoCategoryId,

        'counties'       => County::orderBy('name')->get(),

        'brands'         => $brands,
        'carData'        => $carData,

        'colors'         => $colors,
        'fuels'          => $fuels,
        'bodies'         => $bodies,
        'transmissions'  => $transmissions,

        'tractiuni'      => $tractiuni,
        'normePoluare'   => $normePoluare,
        'colorOpts'      => $colorOpts,
    ]);
}

private function editGalleryDraft(Request $request, Service $service, TemporaryServiceImages $temporaryImages): array
{
    $images = ServiceImageStorage::listingImages($service->images);
    $revision = ServiceImageStorage::galleryRevision($images);
    $existing = [];
    foreach ($images as $index => $image) {
        $existing['existing:' . $index] = ServiceImageStorage::cardImageUrl($image) ?? asset('images/defaults/placeholder.png');
    }

    $oldOrder = array_values(array_filter((array) $request->old('gallery_order', []), 'is_string'));
    $newIds = [];
    foreach ($oldOrder as $token) {
        if (str_starts_with($token, 'new:')) {
            $newIds[] = substr($token, 4);
        }
    }
    $available = $temporaryImages->availableIds($request, $newIds, $service);
    $known = $existing + array_fill_keys(array_map(fn ($id) => 'new:' . $id, $available), null);
    $sameRevision = $request->old('gallery_revision') === $revision;
    $order = $sameRevision ? $oldOrder : array_keys($existing);
    $order = array_values(array_unique($order));
    $photos = [];
    foreach ($order as $token) {
        if (array_key_exists($token, $known)) {
            $photos[] = ['token' => $token, 'src' => $known[$token]];
        }
    }

    return [
        'galleryRevision' => $revision,
        'galleryPhotos' => $photos,
        'galleryDraftMissingCount' => $sameRevision ? count($order) - count($photos) : count($newIds),
    ];
}

private function ensureCurrentServiceModelInCarData(array &$carData, Service $service): void
{
    if (! $service->brand_id || ! $service->model_id) {
        return;
    }

    $currentModel = $service->relationLoaded('modelRel')
        ? $service->modelRel
        : CarModel::query()->find($service->model_id);

    if (! $currentModel) {
        return;
    }

    $brandId = (string) $service->brand_id;
    $models = collect($carData[$brandId] ?? []);
    $hasCurrentModel = $models->contains(
        fn ($model) => (string) data_get($model, 'id') === (string) $service->model_id
    );

    if ($hasCurrentModel) {
        return;
    }

    $carData[$brandId] = $models
        ->push([
            'id' => $currentModel->id,
            'name' => $currentModel->name,
            'slug' => $currentModel->slug,
        ])
        ->sortBy(fn ($model) => mb_strtolower((string) data_get($model, 'name')))
        ->values()
        ->all();
}


    // ==========================================
    // 7. UPDATE (salvează FK-uri)
    // ==========================================
   public function update(Request $request, $id, TemporaryServiceImages $temporaryImages)
{
    $service = $this->findOwnedServiceForManagement($id);

    if ($request->boolean('upload_temporary')) {
        return $temporaryImages->upload($request, $service);
    }
    if ($request->has('remove_temporary')) {
        return $temporaryImages->discard($request, $service);
    }

    // forțăm categoria Autoturisme (exact ca în create)
    $autoCategoryId = Category::where('slug', 'autoturisme')->value('id')
        ?? Category::where('name', 'Autoturisme')->value('id');

    $rules = [
        'title'       => 'required|string|max:' . self::SERVICE_TITLE_MAX_LENGTH,
        'description' => 'required|string|max:' . self::SERVICE_DESCRIPTION_MAX_LENGTH,

        // categoria NU vine din UI (hidden sau deloc). O forțăm mai jos.
        // 'category_id' => ... (NU mai validăm din request)

        'county_id'   => 'required|exists:counties,id',
        'locality_id' => [
            'required',
            Rule::exists('localities', 'id')
                ->where('county_id', $request->input('county_id'))
                ->whereIn('type', Locality::CITY_TYPES),
        ],
        'phone'       => 'required|string|max:30',
        'email'       => 'nullable|email|max:120',
        'price_value' => 'nullable|numeric',
        'price_type'  => 'required|in:fixed,negotiable',
        'currency'    => 'required|in:RON,EUR',
        'images'      => ['nullable', 'array', 'prohibits:gallery_revision', 'max:' . ServiceImageStorage::MAX_IMAGES],
        'images.*'    => ServiceImageStorage::UPLOAD_RULES,
        'gallery_revision' => ['required_with:gallery_order', 'string', 'regex:' . TemporaryServiceImages::ID_PATTERN],
        'gallery_order' => ['nullable', 'array', 'list', 'max:' . ServiceImageStorage::MAX_IMAGES],
        'gallery_order.*' => ['required', 'string', 'distinct:strict', 'regex:/\A(?:existing:(?:0|[1-9][0-9]{0,8})|new:[a-f0-9]{64})\z/'],
        'primary_image_index' => 'nullable|integer|min:0|max:' . (ServiceImageStorage::MAX_IMAGES - 1),
        'primary_existing_image' => 'nullable|string',

        // FK-uri (pe care le trimite create.blade)
        'brand_id'          => 'required|exists:car_brands,id',
        'model_id'          => 'required|exists:car_models,id',

        // rest auto
        'an_fabricatie'         => 'required|integer',
        'km'                    => 'nullable|integer',
        'vin'                   => 'nullable|string|max:17',
        'putere'                => 'nullable|integer',
        'capacitate_cilindrica' => 'nullable|integer',

        'combustibil_id'    => 'nullable|integer',
        'cutie_viteze_id'   => 'nullable|integer',
        'caroserie_id'      => 'nullable|integer',
        'culoare_id'        => 'nullable|integer',

        // câmpurile NOI din create.blade
        'tractiune_id'      => 'nullable|exists:tractiuni,id',
        'norma_poluare_id'  => 'nullable|exists:norme_poluare,id',
        'numar_usi'         => 'nullable|integer|min:2|max:6',
        'numar_locuri'      => 'nullable|integer|min:1|max:9',

        // tu ai zis clar: tabelul e culoare_opt (singular)
        'culoare_opt_id'    => 'nullable|exists:culoare_opt,id',

    ];

    foreach (array_keys(Service::FEATURE_OPTIONS) as $field) {
        $rules[$field] = 'nullable|boolean';
    }

    $validated = $request->validate($rules, [
        'title.max'         => 'Titlul poate avea maxim ' . self::SERVICE_TITLE_MAX_LENGTH . ' de caractere.',
        'description.max'   => 'Descrierea poate avea maxim ' . number_format(self::SERVICE_DESCRIPTION_MAX_LENGTH, 0, ',', '.') . ' de caractere.',
        'images.max'        => 'Poți avea maxim ' . ServiceImageStorage::MAX_IMAGES . ' imagini în total.',
        'images.*.max'      => 'Una dintre imagini este prea mare (max ' . ServiceImageStorage::MAX_IMAGE_MIB . ' MB).',
        'images.*.uploaded' => 'Eroare la încărcare server.',
        'gallery_order.max' => 'Poți avea maxim ' . ServiceImageStorage::MAX_IMAGES . ' poze în total.',
    ]);

    // Standard
    $service->title       = $request->input('title');
    $service->description = $request->input('description');

    // categoria e invizibilă => o setăm noi (ca în create)
    $service->category_id = $autoCategoryId;

    $service->county_id   = $request->input('county_id');
    $service->phone       = $request->input('phone');
    $service->email       = $request->input('email');
    $service->price_value = $request->input('price_value');
    $service->price_type  = $request->input('price_type');
    $service->currency    = $request->input('currency');

    $this->applyLocality($service, $request);

    // FK-uri
    $service->brand_id          = $request->input('brand_id');
    $service->model_id          = $request->input('model_id');
    $service->car_generation_id = null;

    // Auto
    $service->an_fabricatie         = $request->input('an_fabricatie');
    $service->km                    = $request->input('km');
    $service->vin                   = $request->input('vin');
    $service->putere                = $request->input('putere');
    $service->capacitate_cilindrica = $request->input('capacitate_cilindrica');

    $service->combustibil_id  = $request->input('combustibil_id');
    $service->cutie_viteze_id = $request->input('cutie_viteze_id');
    $service->caroserie_id    = $request->input('caroserie_id');
    $service->culoare_id      = $request->input('culoare_id');

    // NOI
    $service->tractiune_id      = $request->input('tractiune_id');
    $service->norma_poluare_id  = $request->input('norma_poluare_id');
    $service->numar_usi         = $request->input('numar_usi');
    $service->numar_locuri      = $request->input('numar_locuri');
    $service->culoare_opt_id    = $request->input('culoare_opt_id');

    foreach (array_keys(Service::FEATURE_OPTIONS) as $field) {
        $service->{$field} = $request->boolean($field);
    }

    $accountTab = ! $service->trashed() && $service->status === 'active' && $service->is_active
        ? 'anunturi' : 'dezactivate';

    if (isset($validated['gallery_revision'])) {
        $processing = $this->saveGalleryDraft($request, $service, $validated, $temporaryImages);
        $this->logGalleryReport($request, $service, 'edit', count($validated['gallery_order'] ?? []));

        return redirect('/contul-meu?tab=' . $accountTab)
            ->with('success', $processing
                ? 'Modificările au fost salvate. Galeria actuală rămâne vizibilă până când toate pozele noi sunt procesate.'
                : 'Anunțul a fost actualizat.');
    }

    // An already-open older form can still save metadata. Its gallery needs a fresh draft.
    $currentImages = ServiceImageStorage::listingImages($service->images);
    if ($request->hasFile('images') || ($request->filled('primary_existing_image')
        && $request->input('primary_existing_image') !== ($currentImages[0] ?? null))) {
        throw ValidationException::withMessages(['gallery_order' => 'Formularul de editare a fost actualizat. Reîncarcă pagina și alege din nou pozele.']);
    }
    $service->save();

    return redirect('/contul-meu?tab=' . $accountTab)
        ->with('success', $service->trashed()
            ? 'Anunțul dezactivat a fost actualizat.'
            : 'Anunțul a fost actualizat.');
}

private function saveGalleryDraft(Request $request, Service $service, array $validated, TemporaryServiceImages $temporaryImages): bool
{
    $revision = $validated['gallery_revision'];
    $tokens = $validated['gallery_order'] ?? [];
    $newIds = [];
    $order = [];
    foreach ($tokens as $token) {
        [$kind, $value] = explode(':', $token, 2);
        if ($kind === 'existing') {
            $order[] = ['existing' => (int) $value];
        } else {
            $order[] = ['new' => count($newIds)];
            $newIds[] = $value;
        }
    }

    $save = function () use ($service, $revision, $order, $newIds) {
        $current = Service::withTrashed()->lockForUpdate()->findOrFail($service->id);
        abort_unless((int) $current->user_id === (int) $service->user_id
            && (!$current->trashed() || $current->status === Service::STATUS_DEACTIVATED), 404);
        $previous = ServiceImageStorage::listingImages($current->images);
        if (ServiceImageStorage::galleryRevision($previous) !== $revision) {
            throw ValidationException::withMessages(['gallery_order' => 'Galeria a fost modificată între timp. Verifică pozele și salvează din nou.']);
        }
        foreach ($order as $item) {
            if (isset($item['existing']) && !array_key_exists($item['existing'], $previous)) {
                throw ValidationException::withMessages(['gallery_order' => 'Una dintre pozele existente nu aparține galeriei.']);
            }
        }

        $current->forceFill($service->getDirty());
        if ($newIds === []) {
            $current->images = array_map(fn ($item) => $previous[$item['existing']], $order);
        }
        $current->save();

        return [$current, $previous];
    };

    if ($newIds === []) {
        [$current, $previous] = DB::transaction($save);
        ServiceImageStorage::deleteDisplacedImages($previous, $current->images);
        return false;
    }

    [$current, , $paths] = $temporaryImages->attach($request, $newIds, $save, $service);
    $this->dispatchServiceImageJob(new ApplyServiceGalleryEdit(
        $current->id, $paths, (int) $current->user_id, $revision, $current->status, $current->trashed(), $order,
    ));

    return true;
}

    public function deactivate(Request $request, $id)
    {
        $validated = $request->validate([
            'answer' => ['nullable', 'in:sold,not_sold'],
            'sold_on' => ['nullable', 'in:iaauto,other_site'],
            'completion_status' => ['required', 'in:completed,skipped'],
        ]);

        $completionStatus = $validated['completion_status'];
        $answer = $validated['answer'] ?? null;
        $soldOn = $validated['sold_on'] ?? null;

        if ($completionStatus === 'completed' && $answer === null) {
            throw ValidationException::withMessages([
                'answer' => 'Alege un răspuns înainte de dezactivare.',
            ]);
        }

        if ($answer === 'sold' && $soldOn === null) {
            throw ValidationException::withMessages([
                'sold_on' => 'Alege unde a fost vândută mașina.',
            ]);
        }

        if ($answer !== 'sold') {
            $soldOn = null;
        }

        $feedback = DB::transaction(function () use ($id, $completionStatus, $answer, $soldOn) {
            $service = Service::withTrashed()
                ->where('id', $id)
                ->where('user_id', auth()->id())
                ->lockForUpdate()
                ->firstOrFail();

            if ($service->trashed() || $service->status !== 'active') {
                throw ValidationException::withMessages([
                    'service' => 'Acest anunț nu mai poate fi dezactivat.',
                ]);
            }

            $service->loadMissing(['user', 'brandRel', 'modelRel', 'category', 'county', 'locality']);

            $deactivatedAt = now();
            $servicePublishedAt = $service->published_at ?: $service->created_at;
            $daysToDeactivate = $servicePublishedAt
                ? $servicePublishedAt->diffInDays($deactivatedAt)
                : null;

            // Un anunț are o singură înregistrare de vânzare. Dacă este
            // reactivat și dezactivat din nou, păstrăm doar ultima modificare.
            $feedback = ServiceDeactivationFeedback::query()
                ->where('service_id', $service->id)
                ->lockForUpdate()
                ->first() ?? new ServiceDeactivationFeedback();

            $feedback->fill([
                'service_id' => $service->id,
                'user_id' => $service->user_id,
                'answer' => $answer,
                'sold_on' => $soldOn,
                'completion_status' => $completionStatus,
                'survey_version' => 'v1',
                'deactivated_at' => $deactivatedAt,
                'title' => $service->title,
                'brand_id' => $service->brand_id,
                'model_id' => $service->model_id,
                'brand_name' => $service->brandRel?->name ?: $service->brand,
                'model_name' => $service->modelRel?->name ?: $service->model,
                'an_fabricatie' => $service->an_fabricatie,
                'km' => $service->km,
                'price_value' => $service->price_value,
                'currency' => $service->currency,
                'price_eur' => $service->price_eur,
                'category_id' => $service->category_id,
                'county_id' => $service->county_id,
                'locality_id' => $service->locality_id,
                'county_name' => $service->county?->name,
                'locality_name' => $service->locality?->name,
                'seller_type' => $service->user?->user_type,
                'service_created_at' => $service->created_at,
                'service_published_at' => $servicePublishedAt,
                'days_to_deactivate' => $daysToDeactivate,
                'is_current' => true,
            ]);
            $feedback->save();

            $service->deactivateListing();

            return $feedback;
        });

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'deactivated',
                'feedback_id' => $feedback->id,
                'message' => 'Anunțul a fost dezactivat.',
            ]);
        }

        return redirect('/contul-meu?tab=dezactivate')
            ->with('success', 'Anunțul a fost dezactivat.');
    }

    public function activate(Request $request, $id)
    {
        DB::transaction(function () use ($id) {
            $service = Service::withTrashed()
                ->where('id', $id)
                ->where('user_id', auth()->id())
                ->where('status', Service::STATUS_DEACTIVATED)
                ->lockForUpdate()
                ->firstOrFail();

            $service->reactivateListing();
        });

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'activated',
                'message' => 'Anunțul a fost activat.',
            ]);
        }

        return redirect('/contul-meu?tab=anunturi')
            ->with('success', 'Anunțul a fost activat.');
    }

    // ==========================================
    // 9. DESTROY
    // ==========================================
    public function destroy(Request $request, $id)
    {
        try {
            $service = $this->findOwnedServiceForManagement($id);

            $images = $service->images;
            if (is_null($images)) {
                $images = [];
            } elseif (is_string($images)) {
                $images = json_decode($images, true) ?? [];
            }

            ServiceImageStorage::deleteServiceImages($images);

            $service->images = null;
            if ($service->status === Service::STATUS_DEACTIVATED) {
                // Păstrăm rândul soft-deleted și URL-ul public, dar îl scoatem din tabul Dezactivate.
                $service->status = 'expired';
            }
            $service->save();
            $service->delete();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['status' => 'deleted']);
            }

            return back()->with('success', 'Anunțul a fost șters.');
        } catch (\Exception $e) {
            if (!($request->expectsJson() || $request->ajax())) {
                return back()->with('error', 'Anunțul nu a putut fi șters.');
            }

            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteImage($id)
    {
        $this->findOwnedServiceForManagement($id);

        return response()->json([
            'success' => false,
            'message' => 'Reîncarcă pagina de editare, elimină poza și apasă Salvează.',
        ], 409);
    }

    // ==========================================
    // 10. RENEW
    // ==========================================
    public function renew(Request $request, $id)
    {
        DB::transaction(function () use ($id) {
            $service = Service::activeForAccount()
                ->whereKey($id)
                ->where('user_id', auth()->id())
                ->lockForUpdate()
                ->firstOrFail();

            $service->created_at = now();
            Service::withoutTimestamps(fn () => $service->save());
        });

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Anuntul a fost reactualizat.',
            ]);
        }
        return back()->with('success', 'Reînnoit!');
    }

    private function findOwnedServiceForManagement($id): Service
    {
        return Service::withTrashed()
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->where(function (Builder $query) {
                $query->whereNull('deleted_at')
                    ->orWhere('status', Service::STATUS_DEACTIVATED);
            })
            ->firstOrFail();
    }

    // ==========================================
    // 11. AJAX HELPER (coloana corectă: car_brand_id)
    // ==========================================
    public function getBrands()
    {
        $brands = Cache::remember('iaauto:ajax:brands:v2', now()->addMinutes(5), function () {
            return CarBrand::query()
                ->withCount([
                    'services as active_services_count' => fn ($query) => $query->where('status', 'active'),
                ])
                ->ordered()
                ->get(['id', 'name', 'slug', 'is_popular', 'sort_order']);
        });

        return response()->json($brands);
    }

    public function getCarBodyTypes()
    {
        $bodies = Cache::remember('iaauto:ajax:bodies:v1', now()->addDays(7), function () {
            return Caroserie::query()
                ->orderBy('nume')
                ->get(['id', 'nume']);
        });

        return response()->json($bodies);
    }

    public function getFuelTypes()
    {
        $fuels = Cache::remember('iaauto:ajax:fuels:v1', now()->addDays(7), function () {
            return Combustibil::query()
                ->orderBy('nume')
                ->get(['id', 'nume']);
        });

        return response()->json($fuels);
    }

    public function getTransmissionTypes()
    {
        $transmissions = Cache::remember('iaauto:ajax:transmissions:v1', now()->addDays(7), function () {
            return CutieViteze::query()
                ->orderBy('nume')
                ->get(['id', 'nume']);
        });

        return response()->json($transmissions);
    }

    public function getCounties()
    {
        $counties = Cache::remember('iaauto:ajax:counties:v1', now()->addDays(7), function () {
            return County::query()
                ->orderBy('name')
                ->get(['id', 'name', 'slug']);
        });

        return response()->json($counties);
    }

    public function getModelsByBrand(Request $request)
    {
        $brandId = $request->integer('brand_id');

        if (!$brandId) {
            return response()->json([]);
        }

        $models = Cache::remember("iaauto:ajax:models:brand:{$brandId}:v2", now()->addMinutes(5), function () use ($brandId) {
            return CarModel::query()
                ->where('car_brand_id', $brandId)
                ->withCount([
                    'services as active_services_count' => fn ($query) => $query->where('status', 'active'),
                ])
                ->ordered()
                ->get(['id', 'car_brand_id', 'name', 'slug', 'sort_order']);
        });

        return response()->json($models);
    }

    // ==========================================
    // helper: buildCarData pe ID-uri
    // carData[brand_id] = [{ id, name, slug }]
    // ==========================================
    protected function buildCarData()
    {
        return Cache::remember('iaauto:car_data:v1', now()->addDays(7), function () {
            $models = CarModel::with('brand')->ordered()->get();

            $carData = [];

            foreach ($models as $model) {
                if (!$model->brand) {
                    continue;
                }

                $brandId = $model->brand->id;

                if (!isset($carData[$brandId])) {
                    $carData[$brandId] = [];
                }

                $carData[$brandId][] = [
                    'id'   => $model->id,
                    'name' => $model->name,
                    'slug' => $model->slug,
                ];
            }

            return $carData;
        });
    }

    public function getLocalitiesByCounty(int $countyId)
    {
        $localities = Cache::remember("iaauto:localities:county:{$countyId}:v1", now()->addDays(7), function () use ($countyId) {
            return Locality::query()
                ->cities()
                ->where('county_id', $countyId)
                ->orderBy('type')
                ->orderBy('name')
                ->get(['id', 'name', 'slug']);
        });

        return response()->json($localities);
    }

    private function applyLocality(Service $service, Request $request): void
    {
        $locality = null;
        if ($request->filled('locality_id')) {
            $locality = Locality::query()
                ->cities()
                ->select('id', 'name', 'latitude', 'longitude', 'county_id')
                ->where('county_id', $service->county_id)
                ->find($request->locality_id);
        }

        if (Schema::hasColumn('services', 'locality_id')) {
            $service->locality_id = $locality?->id;
        }
        if (Schema::hasColumn('services', 'latitude')) {
            $service->latitude = $locality?->latitude;
        }
        if (Schema::hasColumn('services', 'longitude')) {
            $service->longitude = $locality?->longitude;
        }
        if ($locality) {
            $service->city = $locality->name;
        }
    }

    private function storePendingServiceImages(Service $service, Request $request, int $limit = ServiceImageStorage::MAX_IMAGES): array
    {
        if ($limit <= 0 || !$request->hasFile('images')) {
            return [];
        }

        $storedPaths = [];
        $directory = 'service-image-queue/' . $service->id;

        foreach (array_slice($request->file('images'), 0, $limit) as $image) {
            if (!$image->isValid()) {
                continue;
            }

            $extension = strtolower($image->getClientOriginalExtension() ?: $image->guessExtension() ?: 'jpg');
            $extension = preg_replace('/[^a-z0-9]/', '', $extension) ?: 'jpg';
            $storedPath = $image->storeAs($directory, (string) Str::uuid() . '.' . $extension);

            if ($storedPath) {
                $storedPaths[] = $storedPath;
            }
        }

        return $storedPaths;
    }

    private function dispatchServiceImageProcessing(
        int $serviceId,
        array $pendingImages,
        bool $replaceExisting,
        ?int $primaryPendingIndex = null
    ): void {
        $this->dispatchServiceImageJob(new ProcessServiceImages($serviceId, $pendingImages, $replaceExisting, $primaryPendingIndex));
    }

    private function dispatchServiceImageJob(ProcessServiceImages $job): void
    {
        $dispatch = dispatch($job);
        $queue = config('queue.service_images_queue');

        if (is_string($queue) && trim($queue) !== '') {
            $dispatch->onQueue(trim($queue));
        }
    }

    private function validateImageUploadLimits(Request $request, int $existingCount = 0): void
    {
        $files = $request->file('images', []);
        $files = is_array($files) ? array_values(array_filter($files)) : [$files];

        if ($existingCount + count($files) > ServiceImageStorage::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => 'Poți avea maxim ' . ServiceImageStorage::MAX_IMAGES . ' imagini în total.',
            ]);
        }

        foreach ($files as $file) {
            if ($file && $file->getSize() > ServiceImageStorage::MAX_IMAGE_KB * 1024) {
                throw ValidationException::withMessages([
                    'images' => 'Una dintre imagini este prea mare (max ' . ServiceImageStorage::MAX_IMAGE_MIB . ' MB).',
                ]);
            }
        }
    }

    private function validPrimaryPendingIndex(Request $request): ?int
    {
        if (!$request->hasFile('images') || !$request->filled('primary_image_index')) {
            return null;
        }

        $index = (int) $request->input('primary_image_index');
        $files = $request->file('images', []);

        return isset($files[$index]) ? $index : null;
    }



    private function selectedBrandForFilters(Request $request): ?CarBrand
    {
        $brand = $request->attributes->get('currentBrand');

        if ($brand instanceof CarBrand) {
            return $brand;
        }

        if (!$request->filled('brand_id')) {
            return null;
        }

        return CarBrand::query()
            ->select('id', 'name', 'slug', 'is_popular')
            ->find($request->input('brand_id'));
    }

    private function selectedModelForFilters(Request $request): ?CarModel
    {
        $model = $request->attributes->get('currentModel');

        if ($model instanceof CarModel) {
            return $model;
        }

        if (!$request->filled('model_id')) {
            return null;
        }

        return CarModel::query()
            ->select('id', 'car_brand_id', 'name', 'slug')
            ->find($request->input('model_id'));
    }

    private function selectedCountyForFilters(Request $request, ?Locality $selectedLocality = null): ?County
    {
        $county = $request->attributes->get('currentCounty');

        if ($county instanceof County) {
            return $county;
        }

        if ($selectedLocality?->county_id) {
            return County::query()
                ->select('id', 'name', 'slug')
                ->find($selectedLocality->county_id);
        }

        $countyId = $request->input('county_id', $request->input('county'));

        if (!$countyId) {
            return null;
        }

        return County::query()
            ->select('id', 'name', 'slug')
            ->find($countyId);
    }

    private function selectedLookupOptions(string $modelClass, $id, array $columns)
    {
        if (!$id) {
            return collect();
        }

        $record = $modelClass::query()
            ->select($columns)
            ->find($id);

        return $record ? collect([$record]) : collect();
    }

    private function redirectToCleanAutoListingUrl(Request $request)
    {
        $isAutoListing = $request->routeIs('cars.index')
            || $request->routeIs('brand.*')
            || str_starts_with($request->path(), 'anunturi-auto-de-vanzare');

        $originalQuery = $this->originalAutoQuery($request);
        $hasFilterQuery = collect($originalQuery)->except(['page'])->filter(fn ($value) => $value !== null && $value !== '')->isNotEmpty();
        if (!$isAutoListing && !($request->routeIs('services.index') && $hasFilterQuery)) {
            return null;
        }

        if ($isAutoListing && !$this->hasDirtyAutoQuery($request, $originalQuery) && $this->pathUsesCanonicalSlugs($request)) {
            return null;
        }

        $brand = $request->attributes->get('currentBrand');
        $model = $request->attributes->get('currentModel');
        $county = $request->attributes->get('currentCounty');
        $city = $request->attributes->get('currentLocality');

        if (!$brand && $request->filled('brand_id')) {
            $brand = CarBrand::find($request->brand_id);
        }

        if (!$model && $request->filled('model_id')) {
            $model = CarModel::with('brand')->find($request->model_id);
            if (!$brand && $model?->brand) {
                $brand = $model->brand;
            }
        }

        if (!$city && $request->filled('locality_id')) {
            $city = Locality::query()
                ->with('county')
                ->cities()
                ->find($request->locality_id);
        }

        if (!$county && $city?->county) {
            $county = $city->county;
        }

        if (!$county && $request->filled('county_id')) {
            $county = County::find($request->county_id);
        }

        $path = $this->buildAutoListingPath(
            $brand?->slug,
            $model?->slug,
            $county?->slug,
            $city?->slug
        );
        $query = $this->cleanAdvancedQuery($request, $originalQuery);

        if (
            '/' . ltrim($request->path(), '/') === $path
            && !$this->hasDirtyAutoQuery($request, $originalQuery)
        ) {
            return null;
        }

        $target = $this->buildUrlWithQuery($path, $query);

        return redirect()->to($target, 301);
    }

    private function buildAutoListingPath(?string $brandSlug = null, ?string $modelSlug = null, ?string $countySlug = null, ?string $citySlug = null): string
    {
        $segments = ['anunturi-auto-de-vanzare'];

        if ($brandSlug) {
            $segments[] = Str::slug($brandSlug);

            if ($modelSlug) {
                $segments[] = Str::slug($modelSlug);
            }

            if ($countySlug) {
                $segments[] = Str::slug($countySlug);

                if ($citySlug) {
                    $segments[] = Str::slug($citySlug);
                }
            }
        } elseif ($countySlug) {
            $segments[] = Str::slug($countySlug);

            if ($citySlug) {
                $segments[] = Str::slug($citySlug);
            }
        }

        return '/' . implode('/', $segments);
    }

    private function cleanAdvancedQuery(Request $request, ?array $originalQuery = null): array
    {
        $originalQuery ??= $this->originalAutoQuery($request);
        $query = [];
        $queryValue = static function (array $sourceKeys) use ($originalQuery) {
            foreach ($sourceKeys as $sourceKey) {
                $value = $originalQuery[$sourceKey] ?? null;
                if ($value !== null && $value !== '') {
                    return $value;
                }
            }

            return null;
        };

        $sellerType = $queryValue(['seller_type']);
        $vehicleType = $queryValue(['vehicle_type']);

        if ($sellerType && $sellerType !== 'all') {
            $query['seller_type'] = $sellerType;
        }

        if ($vehicleType && !in_array($vehicleType, ['anunturi-auto-de-vanzare', 'autoturisme'], true)) {
            $query['vehicle_type'] = $vehicleType;
        }

        $mapping = [
            'caroserie_id'      => ['caroserie_id'],
            'combustibil_id'    => ['combustibil_id'],
            'cutie_viteze_id'   => ['cutie_viteze_id'],
            'pret_min'          => ['pret_min', 'price_min'],
            'pret_max'          => ['pret_max', 'price_max'],
            'km_min'            => ['km_min'],
            'km_max'            => ['km_max'],
            'an_min'            => ['an_min', 'year_min'],
            'an_max'            => ['an_max', 'year_max'],
            'search'            => ['search'],
        ];

        foreach ($mapping as $targetKey => $sourceKeys) {
            $value = $queryValue($sourceKeys);
            if ($value !== null) {
                $query[$targetKey] = $value;
            }
        }

        $sort = $queryValue(['sort']);
        if ($sort && $sort !== 'newest') {
            $query['sort'] = $sort;
        }

        $page = $queryValue(['page']);
        if ($page && (int) $page > 1) {
            $query['page'] = $page;
        }

        return $query;
    }

    private function hasDirtyAutoQuery(Request $request, ?array $originalQuery = null): bool
    {
        $query = collect($originalQuery ?? $this->originalAutoQuery($request))
            ->filter(fn ($value) => $value !== null && $value !== '');

        if ($query->isEmpty()) {
            return false;
        }

        if ($query->has('vehicle_type') && in_array($query->get('vehicle_type'), ['anunturi-auto-de-vanzare', 'autoturisme'], true)) {
            return true;
        }

        if ($query->get('seller_type') === 'all') {
            return true;
        }

        if ($query->get('sort') === 'newest') {
            return true;
        }

        if ($query->has('page') && (int) $query->get('page') <= 1) {
            return true;
        }

        return count(array_intersect(
            array_keys($query->all()),
            ['brand_id', 'model_id', 'county_id', 'locality_id', 'price_min', 'price_max', 'year_min', 'year_max']
        )) > 0;
    }

    private function originalAutoQuery(Request $request): array
    {
        $originalQuery = $request->attributes->get('originalAutoQuery');

        if (is_array($originalQuery)) {
            return $originalQuery;
        }

        return $request->query();
    }

    private function pathUsesCanonicalSlugs(Request $request): bool
    {
        $segments = explode('/', trim($request->path(), '/'));
        array_shift($segments);

        foreach ($segments as $segment) {
            if ($segment !== Str::slug($segment)) {
                return false;
            }
        }

        return true;
    }

    private function listingPaginationMeta(Request $request, int $page, int $totalCount, int $perPage): array
    {
        $totalPages = max(1, (int) ceil($totalCount / $perPage));

        $currentPage = max(1, $page);

        return [
            'currentPage' => $currentPage,
            'totalPages' => $totalPages,
            'canonicalUrl' => $this->listingPageUrl($request, $currentPage),
            'prevUrl' => $currentPage > 1 ? $this->listingPageUrl($request, $currentPage - 1) : null,
            'nextUrl' => $currentPage < $totalPages ? $this->listingPageUrl($request, $currentPage + 1) : null,
            'pages' => $this->listingPaginationPages($request, $currentPage, $totalPages),
        ];
    }

    private function listingPaginationPages(Request $request, int $currentPage, int $totalPages): array
    {
        if ($totalPages <= 1) {
            return [];
        }

        $items = [];
        $addPage = function (int $page) use (&$items, $request, $currentPage) {
            $items[] = [
                'page' => $page,
                'url' => $this->listingPageUrl($request, $page),
                'isCurrent' => $page === $currentPage,
                'isGap' => false,
            ];
        };

        $addGap = function () use (&$items) {
            $items[] = ['isGap' => true];
        };

        $windowStart = max(2, $currentPage - 2);
        $windowEnd = min($totalPages - 1, $currentPage + 2);

        $addPage(1);

        if ($windowStart > 2) {
            $addGap();
        }

        for ($page = $windowStart; $page <= $windowEnd; $page++) {
            $addPage($page);
        }

        if ($windowEnd < $totalPages - 1) {
            $addGap();
        }

        $addPage($totalPages);

        return $items;
    }

    private function listingPageUrl(Request $request, int $page): string
    {
        $query = $this->cleanAdvancedQuery($request);

        if ($page > 1) {
            $query['page'] = $page;
        } else {
            unset($query['page']);
        }

        return $this->buildUrlWithQuery('/' . ltrim($request->path(), '/'), $query);
    }

    private function buildUrlWithQuery(string $path, array $query = []): string
    {
        $url = url($path);

        if ($query) {
            $url .= '?' . http_build_query($query);
        }

        return $url;
    }

    private function findCountyBySlug(string $slug): ?County
    {
        return County::where('slug', $slug)->first();
    }

    private function findCityBySlug(string $slug, ?County $county = null): ?Locality
    {
        $query = Locality::query()
            ->with('county')
            ->cities()
            ->where('slug', $slug);

        if ($county) {
            $query->where('county_id', $county->id);
        }

        return $query->first();
    }

    private function applyBrandRouteFilter(Request $request, CarBrand $brand): void
    {
        $request->merge(['brand_id' => $brand->id]);
        $request->attributes->set('currentBrand', $brand);
    }

    private function applyModelRouteFilter(Request $request, CarModel $model): void
    {
        $request->merge(['model_id' => $model->id]);
        $request->attributes->set('currentModel', $model);
    }

    private function applyCountyRouteFilter(Request $request, County $county): void
    {
        $request->merge(['county_id' => $county->id]);
        $request->attributes->set('currentCounty', $county);
    }

    private function applyCityRouteFilter(Request $request, Locality $city): void
    {
        $request->merge([
            'county_id'   => $city->county_id,
            'locality_id' => $city->id,
        ]);

        if ($city->county) {
            $request->attributes->set('currentCounty', $city->county);
        }

        $request->attributes->set('currentLocality', $city);
    }
}
