@php
    $vehicleFilters = [
        'caroserie_id' => 'Caroserie',
        'combustibil_id' => 'Combustibil',
        'cutie_viteze_id' => 'Transmisie',
    ];
    $hasAdvancedFilters = collect($selectedStockFilters)->only(array_keys($vehicleFilters))->contains(fn ($value) => $value !== null);
@endphp

<form id="dealer-profile-filters" action="{{ $dealerUrl }}#dealer-listings" method="get" aria-label="Filtrează stocul dealerului"
      class="relative z-10 mx-auto w-full max-w-[920px] min-w-0 rounded-xl border border-red-100/70 bg-white p-3 shadow-[0_14px_40px_rgba(15,23,42,0.1)] dark:border-white/10 dark:bg-[#181516] dark:shadow-black/30 sm:p-4 lg:max-w-5xl">
    <div class="grid grid-cols-2 items-center gap-2 sm:gap-3 lg:grid-cols-[repeat(5,minmax(0,1fr))_minmax(0,0.8fr)]">
        <div class="min-w-0">
            <label for="brand_search" class="sr-only">Marcă</label>
            <x-combobox id="dealer-profile-brand" name="brand_id" label="Marcă" placeholder="Marcă"
                        :options="$brands" :selected="$selectedBrandId" />
        </div>

        <div class="min-w-0">
            <label for="model_search" class="sr-only">Model</label>
            <x-combobox id="dealer-profile-model" name="model_id" label="Model"
                        :placeholder="$selectedBrandId && $models->isEmpty() ? 'Nu sunt modele' : 'Model'"
                        :options="$models" :selected="$selectedModelId" :disabled="$models->isEmpty()" />
        </div>

        <button type="button" id="dealer-profile-more-filters" aria-controls="dealer-profile-extra-filters"
                aria-expanded="{{ $hasAdvancedFilters ? 'true' : 'false' }}"
                class="group col-start-1 row-start-2 inline-flex h-[46px] min-w-0 items-center justify-center gap-1 rounded-lg border border-gray-200 px-2 text-xs font-bold text-gray-800 transition hover:border-[#C81424] hover:text-[#C81424] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C81424] sm:text-sm lg:hidden dark:border-white/10 dark:text-gray-100 dark:hover:text-red-300">
            Mai multe filtre
            <svg aria-hidden="true" class="h-4 w-4 shrink-0 transition group-aria-expanded:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
            </svg>
        </button>

        <div id="dealer-profile-extra-filters"
             class="{{ $hasAdvancedFilters ? 'grid' : 'hidden' }} col-span-2 min-w-0 grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-3 lg:col-span-3 lg:col-start-3 lg:row-start-1 lg:grid">
            @foreach($vehicleFilters as $name => $label)
                <div class="min-w-0">
                    <label for="{{ str_replace('_id', '', $name) }}_search" class="sr-only">{{ $label }}</label>
                    <x-combobox :id="'dealer-profile-' . $name" :name="$name" :label="$label"
                                :options="$stockFilterOptions[$name]" :selected="$selectedStockFilters[$name]"
                                :disabled="$stockFilterOptions[$name]->isEmpty()" />
                </div>
            @endforeach
        </div>

        <button type="submit" class="col-start-2 row-start-2 inline-flex h-[46px] min-w-0 items-center justify-center gap-2 rounded-lg bg-[#C81424] px-2 text-sm font-bold text-white shadow-md transition hover:bg-[#94111B] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C81424] sm:text-base lg:col-start-6 lg:row-start-1">
            <svg aria-hidden="true" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z" />
            </svg>
            Caută
        </button>
    </div>
</form>

<p id="dealer-profile-stock-status" class="sr-only" role="status"></p>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const form = document.getElementById('dealer-profile-filters');
        const results = document.getElementById('dealer-stock-results');
        const status = document.getElementById('dealer-profile-stock-status');
        const moreFilters = document.getElementById('dealer-profile-more-filters');
        const extraFilters = document.getElementById('dealer-profile-extra-filters');
        const { brand_id: brand, model_id: model } = form.elements;
        const modelsByBrand = @json($carData);

        let activeRequest;
        let appliedSearch = window.location.search;

        moreFilters.addEventListener('click', () => {
            const open = moreFilters.getAttribute('aria-expanded') === 'false';
            moreFilters.setAttribute('aria-expanded', String(open));
            extraFilters.classList.toggle('grid', open);
            extraFilters.classList.toggle('hidden', !open);
        });

        if (!results || !window.fetch || !window.iaCombobox) return;

        function updateModels(selectedModel = '') {
            const modelCombobox = window.iaCombobox.get(model);
            const options = modelsByBrand[brand.value] ?? [];
            const placeholder = brand.value && !options.length ? 'Nu sunt modele' : 'Model';

            modelCombobox.placeholder = placeholder;
            modelCombobox.root.dataset.comboboxPlaceholder = placeholder;
            modelCombobox.setOptions(options, selectedModel);
            modelCombobox.setDisabled(options.length === 0);
        }

        function filterTarget() {
            const target = new URL(form.action);
            target.hash = window.location.hash === '#dealer-listings' ? '#dealer-listings' : '';

            for (const [name, value] of new FormData(form)) {
                if (value !== '') target.searchParams.set(name, value);
            }

            return target;
        }

        async function loadStock(target, updateHistory = true) {
            activeRequest?.abort();

            const request = new AbortController();
            activeRequest = request;
            status.textContent = '';
            results.setAttribute('aria-busy', 'true');

            try {
                const response = await fetch(target, {
                    headers: { Accept: 'application/json', 'X-Dealer-Stock-Fragment': '1' },
                    signal: request.signal,
                });
                if (!response.ok) throw new Error('Stocul nu a putut fi încărcat.');

                const { html } = await response.json();
                if (request.signal.aborted) return;
                if (typeof html !== 'string') throw new Error('Răspunsul nu conține stocul.');

                results.innerHTML = html;
                window.iaAutoFavorites?.refresh(results);
                appliedSearch = target.search;
                status.textContent = results.querySelector('[data-dealer-stock-summary]')?.textContent?.trim() ?? '';
            } catch {
                if (!request.signal.aborted) {
                    if (target.href === window.location.href) {
                        window.location.reload();
                    } else {
                        window.location.assign(target);
                    }
                }
                return;
            } finally {
                if (activeRequest === request) {
                    activeRequest = null;
                    results.removeAttribute('aria-busy');
                }
            }

            if (updateHistory && target.href !== window.location.href) {
                try {
                    window.history.pushState(null, '', target);
                } catch {
                    {{-- The refreshed stock remains available when history is restricted. --}}
                }
            }
        }

        form.addEventListener('change', (event) => {
            if (!event.target.matches('[data-combobox-value]')) return;
            if (event.target === brand) updateModels();
            loadStock(filterTarget());
        });

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            loadStock(filterTarget());
        });

        window.addEventListener('popstate', () => {
            const target = new URL(window.location.href);

            for (const field of form.querySelectorAll('[data-combobox-value]')) {
                if (field === model) continue;
                window.iaCombobox.setValue(field, target.searchParams.get(field.name) ?? '', { dispatch: false });
            }
            updateModels(target.searchParams.get('model_id') ?? '');

            if (target.search !== appliedSearch) {
                loadStock(target, false);
            } else {
                activeRequest?.abort();
            }
        });
    });
</script>
