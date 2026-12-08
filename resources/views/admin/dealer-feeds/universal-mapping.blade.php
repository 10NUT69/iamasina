@php
    $columnSamples = $check['column_samples'] ?? [];
    $feedOptions = array_map(fn ($column) => [
        'value' => (string) $column,
        'label' => $column . (isset($columnSamples[$column][0]) ? ' · ' . \Illuminate\Support\Str::limit($columnSamples[$column][0], 38) : ''),
        'name' => (string) $column,
    ], $columns);
@endphp

<form id="mapare-feed" method="POST" action="{{ route('admin.dealer-feeds.update', $source) }}"
      class="scroll-mt-6 space-y-4 rounded-xl border border-slate-200 bg-white p-5">
    @csrf
    @method('PATCH')
    <input type="hidden" name="save_mapping_and_simulate" value="1">
    <input type="hidden" name="run_id" value="{{ $check['run_id'] }}">
    <input type="hidden" name="mapping_version" value="{{ $source->mappingVersion() }}">

    <div>
        <h2 class="font-semibold text-slate-800">Maparea câmpurilor</h2>
        @unless ($source->hasConfirmedMapping())
            <p class="mt-1 text-sm text-slate-600">Confirmă câmpurile înainte de primul import. Poți căuta după denumirea din feed și verifica valorile citite.</p>
        @endunless
    </div>
    @if ($errors->has('mapping'))
        <div role="alert">
            <x-input-error :messages="$errors->get('mapping')" />
        </div>
    @endif

    <div class="grid gap-3 md:grid-cols-2">
        @foreach ($fields as $field => $label)
            @php
                $selected = old('mapping.'.$field, $mapping[$field] ?? $automaticMapping) ?? '';
                $suggestion = $suggested[$field] ?? '';
                $effective = $selected === $automaticMapping ? $suggestion : $selected;
                $manual = $selected !== $automaticMapping && in_array($selected, $columns, true);
                $options = [
                    ['value' => $automaticMapping, 'label' => $suggestion !== '' ? 'Automat · '.$suggestion : 'Automat'],
                    ['value' => '', 'label' => 'Nemapat'],
                    ...$feedOptions,
                ];
                if ($effective !== '' && ! in_array($effective, $columns, true) && $selected !== $automaticMapping) {
                    $options[] = ['value' => $selected, 'label' => $selected.' · lipsește din feed'];
                }
            @endphp
            <div class="min-w-0 space-y-2 rounded-lg border border-slate-200 p-3" data-mapping-field="{{ $field }}">
                <label for="mapping_{{ $field }}_search" class="block font-medium text-slate-800">
                    {{ $label }}
                    @if (in_array($field, ['id', 'brand', 'model', 'year'], true))
                        <span class="text-sm font-normal text-slate-500">· obligatoriu</span>
                    @endif
                </label>
                <x-combobox name="mapping[{{ $field }}]" id="universal-mapping-{{ $field }}" :label="$label"
                    placeholder="Nemapat" :options="$options" :selected="$selected" />
                <p class="break-words text-sm text-slate-600" data-mapping-example aria-live="polite">
                    @if (isset($columnSamples[$effective]) && $columnSamples[$effective] !== [])
                        {{ implode(' · ', $columnSamples[$effective]) }}
                    @elseif ($effective === '')
                        {{ $selected === $automaticMapping ? 'Fără potrivire automată.' : 'Câmp neimportat.' }}
                    @elseif (! in_array($effective, $columns, true))
                        Câmpul salvat lipsește din feed.
                    @else
                        Fără valori în exemplele citite.
                    @endif
                </p>
                <div data-promotion-option @if (! $manual) hidden @endif>
                    <label class="flex items-start gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="promote_aliases[]" value="{{ $field }}" data-promote-alias
                            class="mt-0.5 rounded border-slate-300" @disabled(! $manual)>
                        <span>Adaugă denumirea aleasă în catalogul comun</span>
                    </label>
                </div>
            </div>
        @endforeach
    </div>

    <x-primary-button>Salvează maparea și simulează</x-primary-button>
</form>

<script>
    (() => {
        const form = document.getElementById('mapare-feed');
        const automatic = @js($automaticMapping);
        const suggestions = @js($suggested);
        const columnNames = new Set(@js(array_map('strval', $columns)));
        const samples = new Map(Object.entries(@js($columnSamples)));

        form.addEventListener('change', (event) => {
            if (!event.target.matches('[data-combobox-value]')) return;

            const row = event.target.closest('[data-mapping-field]');
            const selected = event.target.value;
            const effective = selected === automatic ? (suggestions[row.dataset.mappingField] ?? '') : selected;
            const values = samples.get(effective) ?? [];
            const summary = row.querySelector('[data-mapping-example]');
            if (values.length > 0) {
                summary.textContent = values.join(' · ');
            } else if (effective === '') {
                summary.textContent = selected === automatic ? 'Fără potrivire automată.' : 'Câmp neimportat.';
            } else {
                summary.textContent = columnNames.has(effective) ? 'Fără valori în exemplele citite.' : 'Câmpul salvat lipsește din feed.';
            }

            const promotion = row.querySelector('[data-promote-alias]');
            const canPromote = selected !== automatic && columnNames.has(selected);
            promotion.closest('[data-promotion-option]').hidden = !canPromote;
            promotion.disabled = !canPromote;
            promotion.checked = false;
        });
    })();
</script>
