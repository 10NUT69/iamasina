@props(['backClass', 'filterClass', 'activeFilterCount' => null])

<button type="button" id="scroll-to-listing-top"
    class="{{ $backClass }} lg:hidden">
    <span class="shrink-0 text-base leading-none">↑</span>
    <span class="listing-action-label">Sus</span>
</button>

<button type="button" id="open-filters" aria-controls="filters-panel" aria-expanded="false"
    @if($activeFilterCount)
        aria-label="Filtre, {{ $activeFilterCount }} {{ $activeFilterCount === 1 ? 'filtru activ' : 'filtre active' }}"
    @endif
    class="{{ $filterClass }} lg:hidden{{ $activeFilterCount ? ' has-active-filters' : '' }}">
    @if($activeFilterCount !== null)
        <span class="listing-filter-count" aria-hidden="true">{{ $activeFilterCount }}</span>
    @endif
    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M4 7h10" />
        <path d="M18 7h2" />
        <path d="M16 5v4" />
        <path d="M4 17h2" />
        <path d="M10 17h10" />
        <path d="M8 15v4" />
    </svg>
    <span class="listing-action-label">Filtre</span>
</button>
