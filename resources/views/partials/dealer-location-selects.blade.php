@php
    $locationOptions = $selectedCountyId
        ? \App\Models\Locality::query()->cities()->where('county_id', $selectedCountyId)->orderBy('type')->orderBy('name')->get(['id', 'name', 'slug'])
        : collect();
    if (!empty($selectedLocality) && !$locationOptions->contains('id', $selectedLocality->id)) {
        $locationOptions->prepend($selectedLocality);
    }
    if (empty($selectedLocality) && !empty($legacyCity)) {
        $citySlug = \Illuminate\Support\Str::slug($legacyCity);
        $matches = $locationOptions->filter(fn ($place) => $place->slug === $citySlug || \Illuminate\Support\Str::slug($place->name) === $citySlug);
        $selectedLocality = $matches->count() === 1 ? $matches->first() : null;
    }
    $selectedLocalityId = ($selectedLocality ?? null)?->id
        ?? (isset($localityField) ? filter_var(old($localityField), FILTER_VALIDATE_INT) : null);
@endphp

<div>
    <label for="{{ $fieldId }}County" class="{{ $dealerLocationLabelClass }}">Județ</label>
    <select id="{{ $fieldId }}County" class="{{ $dealerLocationControlClass }}"
            @isset($countyField) name="{{ $countyField }}" @endisset
            @required($requireLocation ?? false)
            data-localities-url="{{ route('api.localities.by.county', ['countyId' => '__county__'], false) }}">
        <option value="">Alege județul</option>
        @foreach($dealerCounties as $county)
            <option value="{{ $county->id }}" @if($requireLocation ?? false) data-slug="{{ $county->slug }}" @endif
                    @selected((string) $selectedCountyId === (string) $county->id)>{{ $county->name }}</option>
        @endforeach
    </select>
    @isset($countyField)
        <x-input-error :messages="$errors->get($countyField)" class="mt-1 text-xs text-red-500" />
    @endisset
</div>
<div>
    <label for="{{ $fieldId }}Locality" class="{{ $dealerLocationLabelClass }}">Municipiu / localitate</label>
    <select id="{{ $fieldId }}Locality" class="{{ $dealerLocationControlClass }}"
            @isset($localityField) name="{{ $localityField }}" @endisset
            @required($requireLocation ?? false)
            aria-describedby="{{ $fieldId }}LocalityStatus" @disabled(!$selectedCountyId)>
        <option value="">{{ $selectedCountyId ? 'Alege localitatea' : 'Alege mai întâi județul' }}</option>
        @foreach($locationOptions as $locality)
            <option value="{{ $locality->id }}" data-slug="{{ $locality->slug }}" @selected((string) $selectedLocalityId === (string) $locality->id)>{{ $locality->name }}</option>
        @endforeach
    </select>
    <p id="{{ $fieldId }}LocalityStatus" role="status" class="mt-1 text-xs text-gray-600 dark:text-gray-300"></p>
    <button type="button" id="{{ $fieldId }}LocalityRetry" hidden
            class="mt-1 text-xs font-bold text-[#C81424] underline-offset-2 hover:underline dark:text-red-300">
        Încarcă din nou localitățile
    </button>
    @isset($localityField)
        <x-input-error :messages="$errors->get($localityField)" class="mt-1 text-xs text-red-500" />
    @endisset
    @if(!empty($legacyLocation) && !$selectedLocalityId)
        <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">Locația salvată anterior: {{ $legacyLocation }}</p>
    @endif
</div>
