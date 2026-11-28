@php
    $rangeGroups = [
        [
            'field' => 'year',
            'label' => 'Anul',
            'values' => range((int) now()->year, 1990),
            'format' => fn ($value) => (string) $value,
        ],
        [
            'field' => 'km',
            'label' => 'Km',
            'values' => [5000, 10000, 20000, 35000, 50000, 75000, 100000, 125000, 150000, 170000, 175000, 180000, 200000, 250000],
            'format' => fn ($value) => number_format($value, 0, ',', '.') . ' km',
        ],
        [
            'field' => 'price',
            'label' => 'Preț',
            'values' => [1000, 1500, 2000, 2500, 3000, 3500, 4000, 4500, 5000, 6000, 7000, 8000, 9000, 10000, 12000, 15000, 20000, 25000, 30000, 35000, 40000, 50000, 100000],
            'format' => fn ($value) => number_format($value, 0, ',', '.') . ' €',
        ],
    ];

    $legacyRangeAliases = ['year_min' => 'an_min', 'year_max' => 'an_max', 'price_min' => 'pret_min', 'price_max' => 'pret_max'];
@endphp

@foreach($rangeGroups as $group)
    <div class="grid grid-cols-2 gap-2">
        @foreach(['min' => 'de la', 'max' => 'până la'] as $bound => $caption)
            @php
                $name = $group['field'] . '_' . $bound;
                $label = $group['label'] . ' ' . $caption;
                $alias = $legacyRangeAliases[$name] ?? null;
                $selected = request($name, $alias ? request($alias) : null);
                $options = array_map(fn ($value) => ['value' => $value, 'label' => $group['format']($value)], $group['values']);
            @endphp
            <x-combobox
                :id="str_replace('_', '-', $name)"
                :name="$name"
                :label="$label"
                :placeholder="$label"
                :options="$options"
                :selected="$selected"
                :searchable="false"
                class="listing-filter"
            />
        @endforeach
    </div>
@endforeach
