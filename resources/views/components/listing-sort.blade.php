@props(['selected' => 'newest'])

<div {{ $attributes->class(['listing-sort-compact min-w-0 lg:ml-auto lg:flex lg:w-auto lg:items-center lg:gap-2']) }}>
    <x-combobox
        id="sort-select"
        name="sort_select"
        label="Sortare"
        placeholder="Sortare"
        :options="[
            ['value' => 'newest', 'label' => 'Recomandată'],
            ['value' => 'price_asc', 'label' => 'Ieftine'],
            ['value' => 'price_desc', 'label' => 'Scumpe'],
            ['value' => 'km_asc', 'label' => 'Km crescător'],
            ['value' => 'power_asc', 'label' => 'Putere crescător'],
        ]"
        :selected="$selected"
        :searchable="false"
        class="listing-filter listing-sort-combobox w-full lg:w-56"
    />
</div>

@push('page_styles')
<style>
    .listing-sort-combobox .ia-combobox__control,
    .listing-sort-combobox .ia-combobox__input {
        cursor: default;
    }

    .listing-sort-combobox .ia-combobox__input {
        caret-color: transparent;
    }

    .listing-sort-combobox .ia-combobox__clear {
        display: none !important;
    }

    .listing-sort-combobox.ia-combobox.has-value .ia-combobox__input {
        padding-right: 2.75rem !important;
    }

    .listing-sort-combobox .ia-combobox__listbox {
        left: auto;
        width: 100%;
        min-width: min(11rem, calc(100vw - 2rem));
    }

    @media (max-width: 1023px) {
        .listing-actions-row {
            display: grid;
            grid-template-columns: minmax(0, 0.58fr) minmax(0, 0.68fr) minmax(0, 0.74fr) minmax(0, 1.5fr);
            gap: 0.5rem;
        }

        .listing-actions-row > .listing-sort-compact {
            grid-column: -2 / -1;
        }

        .listing-sort-combobox .ia-combobox__control {
            height: 42px;
            border-radius: 8px;
        }

        .listing-sort-combobox .ia-combobox__floating {
            top: 0.35rem;
            left: 0.55rem;
            font-size: 0.54rem;
        }

        .listing-sort-combobox .ia-combobox__input,
        .listing-sort-combobox.ia-combobox.has-value .ia-combobox__input {
            padding: 0.72rem 1.3rem 0 0.55rem !important;
            font-size: 0.76rem !important;
            line-height: 1.05;
        }

        .listing-sort-combobox .ia-combobox__toggle {
            top: 0.55rem;
            right: 0;
            transform: none;
        }
    }

    @media (max-width: 390px) {
        .listing-actions-row {
            gap: 0.375rem;
        }

        .listing-sort-combobox .ia-combobox__floating {
            left: 0.4rem;
        }

        .listing-sort-combobox .ia-combobox__input,
        .listing-sort-combobox.ia-combobox.has-value .ia-combobox__input {
            padding-left: 0.4rem !important;
            padding-right: 1.15rem !important;
            font-size: 0.72rem !important;
        }

        .listing-sort-combobox .ia-combobox__toggle {
            width: 1.5rem;
        }
    }
</style>
@endpush
