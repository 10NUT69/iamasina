@php
    $secondaryLocation = $accountUser->user_type === 'dealer' ? $accountUser->secondaryDealerLocation : null;
    $secondaryLocality = $secondaryLocation?->locality;
@endphp

<section id="secondaryDealerLocationEditor" class="rounded-2xl border border-gray-200 p-4 dark:border-[#333333] md:col-span-2"
         aria-labelledby="secondaryDealerLocationHeading">
    <h3 id="secondaryDealerLocationHeading" class="text-sm font-bold text-gray-900 dark:text-white">Punct de lucru secundar</h3>

    <button type="button" id="addSecondaryDealerLocation" aria-controls="secondaryDealerLocationFields"
            aria-expanded="{{ $secondaryLocation ? 'true' : 'false' }}" @if($secondaryLocation) hidden @endif
            class="mt-2 rounded-lg border border-gray-200 px-3 py-2 text-sm font-bold text-gray-900 transition hover:border-[#C81424] hover:text-[#C81424] dark:border-[#404040] dark:text-white">
        Adaugă un punct de lucru
    </button>

    <div id="secondaryDealerLocationFields" @if(!$secondaryLocation) hidden @endif>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="editSecondaryDealerAddress" class="{{ $dealerLocationLabelClass }}">Adresă secundară</label>
                <input id="editSecondaryDealerAddress" type="text" value="{{ $secondaryLocation?->address }}"
                       aria-describedby="secondaryDealerLocationError" maxlength="255" placeholder="Stradă, număr" class="{{ $dealerLocationControlClass }}">
            </div>
            @include('account.partials.dealer-location-selects', [
                'locationKind' => 'Secondary',
                'selectedCountyId' => $secondaryLocality?->county_id,
                'selectedLocality' => $secondaryLocality,
                'legacyCity' => null,
                'legacyLocation' => null,
            ])
            <div>
                <label for="editSecondaryDealerPhone" class="{{ $dealerLocationLabelClass }}">Telefon punct de lucru</label>
                <input id="editSecondaryDealerPhone" type="tel" value="{{ $secondaryLocation?->phone }}"
                       aria-describedby="secondaryDealerLocationError" maxlength="30" class="{{ $dealerLocationControlClass }}">
            </div>
        </div>
        <button type="button" id="removeSecondaryDealerLocation"
                class="mt-3 rounded-lg px-2 py-1.5 text-sm font-bold text-[#C81424] underline-offset-2 hover:underline dark:text-red-300">
            Elimină punctul de lucru
        </button>
    </div>

    <p id="secondaryDealerLocationError" role="alert" hidden class="mt-3 text-sm font-semibold text-[#C81424] dark:text-red-300"></p>
</section>
