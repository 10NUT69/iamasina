@php
    $topBrands = $localStockFacts['topBrands'];
    $minimumPrice = $localStockFacts['minimumPrice'];
    $priceLabel = $minimumPrice !== null
        ? number_format($minimumPrice, floor($minimumPrice) === $minimumPrice ? 0 : 2, ',', '.')
        : null;
@endphp

<section aria-labelledby="dealer-directory-guide" class="mt-11 rounded-[1.65rem] border border-zinc-200/80 bg-white p-6 dark:border-zinc-800 dark:bg-[#1E1E1E] sm:mt-16 sm:p-8 lg:p-10">
    <h2 id="dealer-directory-guide" class="text-2xl font-black leading-tight tracking-tight text-zinc-950 dark:text-white sm:text-3xl">
        Parcuri auto cu mașini second hand în {{ $locationLabel }}
    </h2>

    <div class="mt-5 space-y-4 text-justify text-sm leading-6 text-zinc-700 dark:text-zinc-300 sm:text-base sm:leading-7">
        <p>
            Pe iaAuto poți compara rapid oferta <strong>{{ $dealersTotal === 1 ? 'unui parc auto' : "a {$dealerCountLabel}" }} din {{ $locationLabel }}</strong>, având la dispoziție un stoc actualizat de <strong>{{ $carCountLabel }}</strong> de vânzare.
            @if($dealersTotal === 1)
                Dealerul activ din zonă pe care îl poți contacta direct este <strong>{{ $localStockFacts['topDealers'] }}</strong>.
            @else
                Printre dealerii activi din zonă pe care îi poți contacta direct se numără <strong>{{ $localStockFacts['topDealers'] }}</strong>.
            @endif
        </p>
        <p>
            @if($topBrands->isNotEmpty())
                În prezent, {{ $topBrands->count() === 1 ? 'marca disponibilă' : 'cele mai populare mărci disponibile' }} în parcurile auto din {{ $locationLabel }}
                {{ $topBrands->count() === 1 ? 'este' : 'sunt' }} <strong>{{ $topBrands->implode(', ') }}</strong>@if($priceLabel !== null), iar prețurile pornesc de la <strong>{{ $priceLabel }} EUR</strong>@endif.
            @elseif($priceLabel !== null)
                Prețurile în parcurile auto din {{ $locationLabel }} pornesc de la <strong>{{ $priceLabel }} EUR</strong>.
            @endif
            Fiecare parc auto are propria pagină dedicată unde poți consulta stocul complet, datele de contact și opțiunile de achiziție disponibile: plata cash, mașini în rate, leasing sau buyback.
        </p>
    </div>
</section>
