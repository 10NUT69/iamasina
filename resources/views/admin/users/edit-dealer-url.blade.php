@extends('admin.layout')

@section('content')
    <div class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
        <a href="{{ route('admin.users.index', ['search' => $dealer->id]) }}" class="text-sm font-medium text-slate-700 hover:underline">
            Înapoi la utilizatori
        </a>

        <div class="mt-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-2xl font-bold text-slate-800">Schimbă linkul public</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $dealer->company_name }}</p>

            @if(session('success'))
                <p role="status" class="mt-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</p>
            @endif
            <x-input-error :messages="$errors->get('dealer_url')" class="mt-4" />

            <dl class="mt-5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
                <dt class="font-medium text-slate-700">Link curent</dt>
                <dd class="mt-1 break-all">
                    <a href="{{ $dealer->dealer_canonical_url }}" class="text-blue-700 underline">{{ $dealer->dealer_canonical_url }}</a>
                </dd>
            </dl>

            <form method="POST" action="{{ route('admin.users.dealer-url.update', $dealer) }}" class="mt-6 space-y-4">
                @csrf
                @method('PATCH')

                <div class="grid gap-4 sm:grid-cols-2">
                    @include('partials.dealer-location-selects', [
                        'fieldId' => 'adminDealerUrl',
                        'countyField' => 'county_id',
                        'localityField' => 'locality_id',
                        'requireLocation' => true,
                        'dealerLocationLabelClass' => 'block text-sm font-medium text-slate-700',
                        'dealerLocationControlClass' => 'mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 disabled:opacity-60',
                    ])
                </div>

                <div>
                    <x-input-label for="dealer_slug" value="Numele parcului în link" />
                    <x-text-input id="dealer_slug" name="dealer_slug" class="mt-1 block w-full" :value="$dealerSlug"
                        maxlength="255" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" autocomplete="off" spellcheck="false"
                        aria-describedby="dealerSlugHint" required />
                    <p id="dealerSlugHint" class="mt-1 text-xs text-slate-600">Folosește litere mici, cifre și cratime între cuvinte.</p>
                    <x-input-error :messages="$errors->get('dealer_slug')" class="mt-1" />
                </div>

                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
                    <label for="dealerUrlPreview" class="font-medium text-slate-700">Link după salvare</label>
                    <output id="dealerUrlPreview" for="adminDealerUrlCounty adminDealerUrlLocality dealer_slug"
                        class="mt-1 block break-all text-slate-700"
                        data-url-template="{{ rtrim(config('app.url'), '/') . route('dealers.show', ['countySlug' => '__county__', 'citySlug' => '__locality__', 'dealerSlug' => '__dealer__'], false) }}"></output>
                </div>
                <p class="text-sm text-slate-600">Linkul vechi va redirecționa permanent către cel nou (301).</p>

                <x-primary-button>Salvează linkul</x-primary-button>
            </form>
        </div>
    </div>

    @include('partials.dealer-location-picker-script')
    <script>
        initializeDealerLocalityPicker('adminDealerUrl');

        const county = document.getElementById('adminDealerUrlCounty');
        const locality = document.getElementById('adminDealerUrlLocality');
        const dealerSlug = document.getElementById('dealer_slug');
        const preview = document.getElementById('dealerUrlPreview');

        function updateDealerUrlPreview() {
            const countySlug = county.selectedOptions[0]?.dataset.slug;
            const localitySlug = locality.selectedOptions[0]?.dataset.slug;
            const slug = dealerSlug.value;

            if (!countySlug || !localitySlug || !dealerSlug.validity.valid) {
                preview.textContent = 'Alege localitatea și completează numele din link pentru previzualizare.';
                return;
            }

            preview.textContent = preview.dataset.urlTemplate
                .replace('__county__', () => encodeURIComponent(countySlug))
                .replace('__locality__', () => encodeURIComponent(localitySlug))
                .replace('__dealer__', () => encodeURIComponent(slug));
        }

        county.addEventListener('change', updateDealerUrlPreview);
        locality.addEventListener('change', updateDealerUrlPreview);
        dealerSlug.addEventListener('input', updateDealerUrlPreview);
        updateDealerUrlPreview();
    </script>
@endsection
