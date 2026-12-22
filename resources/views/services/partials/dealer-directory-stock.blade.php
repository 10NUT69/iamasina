@if($recentDealerStock->isNotEmpty())
    <section id="dealer-listings" aria-labelledby="recent-dealer-stock" class="mt-6 scroll-mt-24 sm:mt-9">
        <h2 id="recent-dealer-stock" class="mb-5 text-2xl font-black leading-tight tracking-tight text-zinc-950 dark:text-white sm:mb-6 sm:text-3xl">
            {{ $isLocalDirectory ? "Anunțuri recente de la parcuri auto din {$locationLabel}" : 'Anunțuri recente' }}
        </h2>

        @include('services.partials.vehicle-spec-sprite')
        <div class="grid min-w-0 grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4 lg:gap-5" data-dealer-stock-list>
            @include('services.partials.service_cards_home', ['services' => $recentDealerStock, 'serviceCardVariant' => 'index', 'serviceCardTrackItem' => true])
        </div>

        @include('services.partials.dealer-directory-catalog-links')
    </section>
@endif
