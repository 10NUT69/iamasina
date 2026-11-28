document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('dealer-stock-filters');
    if (!form) return;

    window.iaCombobox.init(form);
    const closeMobileFilters = window.initListingFilterPanel();
    const mobile = window.matchMedia('(max-width: 1023px)');
    const brand = form.elements.brand_id;
    const model = form.elements.model_id;
    const sort = document.getElementById('sort-select');
    const modelCombobox = window.iaCombobox.get(model);
    const submitLabel = form.querySelector('[data-filter-submit-count]');
    const heading = document.querySelector('[data-dealer-stock-heading]');
    const results = document.querySelector('[data-dealer-stock-list]');
    const stock = JSON.parse(document.getElementById('dealer-stock-filter-data').textContent);
    const numberFormat = new Intl.NumberFormat('ro-RO');
    let appliedSearch = window.location.search;
    let activeRequest;
    let timer;

    function updateModels() {
        const options = stock.models[brand.value] ?? [];
        const placeholder = options.length ? 'Toate modelele' : (brand.value ? 'Nu sunt modele' : 'Alege marca');
        modelCombobox.placeholder = placeholder;
        modelCombobox.root.dataset.comboboxPlaceholder = placeholder;
        modelCombobox.setOptions(options);
        modelCombobox.setDisabled(!options.length);
    }

    function updateSubmitLabel() {
        const selected = model.value
            ? stock.models[brand.value]?.find((option) => String(option.value) === model.value)
            : stock.brands.find((option) => String(option.value) === brand.value);
        const count = selected?.count ?? stock.total;
        submitLabel.textContent = count === 0 ? 'Niciun anunț găsit'
            : `Caută ${numberFormat.format(count)} ${count === 1 ? 'anunț' : 'anunțuri'}`;
    }

    async function applyFilters({ replace = false, scroll = false, keepAppliedFilters = false } = {}) {
        window.clearTimeout(timer);
        activeRequest?.abort();
        const target = new URL(form.action);
        const filters = keepAppliedFilters ? new URLSearchParams(appliedSearch) : new FormData(form);
        for (const name of ['brand_id', 'model_id']) {
            const value = filters.get(name);
            if (value) target.searchParams.set(name, value);
        }
        if (sort.value !== 'newest') target.searchParams.set('sort', sort.value);

        if (mobile.matches) closeMobileFilters();
        if (target.search === appliedSearch) {
            if (scroll) document.getElementById('dealer-listings').scrollIntoView();
            return;
        }

        const request = new AbortController();
        activeRequest = request;
        results.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(target, { headers: { Accept: 'application/json' }, signal: request.signal });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();
            if (request.signal.aborted) return;

            results.innerHTML = data.html;
            heading.textContent = data.heading;
            window.iaAutoFavorites?.refresh(results);
            window.history[replace ? 'replaceState' : 'pushState'](null, '', target);
            appliedSearch = target.search;
            if (scroll) document.getElementById('dealer-listings').scrollIntoView();
        } catch {
            if (!request.signal.aborted) window.location.assign(target);
        } finally {
            if (activeRequest === request) {
                activeRequest = null;
                results.removeAttribute('aria-busy');
            }
        }
    }

    function selectionChanged() {
        updateSubmitLabel();
        window.clearTimeout(timer);
        if (mobile.matches) return;

        activeRequest?.abort();
        timer = window.setTimeout(() => applyFilters({ replace: true }), 450);
    }

    brand.addEventListener('change', () => {
        updateModels();
        selectionChanged();
    });
    model.addEventListener('change', selectionChanged);
    sort.addEventListener('change', () => applyFilters({ keepAppliedFilters: mobile.matches }));
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        applyFilters({ scroll: mobile.matches });
    });
    form.querySelector('[data-dealer-stock-reset]').addEventListener('click', (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        window.iaCombobox.clear(brand, { dispatch: false });
        window.iaCombobox.setValue(sort, 'newest', { dispatch: false });
        updateModels();
        updateSubmitLabel();
        applyFilters({ replace: !mobile.matches, scroll: mobile.matches });
    });
    window.addEventListener('popstate', () => {
        if (window.location.search !== appliedSearch) window.location.reload();
    });
});
