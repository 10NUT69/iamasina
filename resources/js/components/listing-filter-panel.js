window.initListingFilterPanel = function initListingFilterPanel(onClose = () => {}) {
    const overlay = document.getElementById('filters-overlay');
    const panel = document.getElementById('filters-panel');
    const openButton = document.getElementById('open-filters');
    const closeButton = document.getElementById('close-filters');
    const sheet = panel.querySelector('.filters-panel-sheet');
    const mobile = window.matchMedia('(max-width: 1023px)');
    const nav = document.getElementById('main-nav');
    const anchor = document.createComment('filters-panel-portal');
    overlay.before(anchor);
    let previousOverflow = '';

    function updateOffset() {
        const bottom = nav ? Math.ceil(nav.getBoundingClientRect().bottom) : 56;
        const height = window.visualViewport?.height ?? window.innerHeight;
        document.documentElement.style.setProperty('--mobile-filters-top', `${Math.max(0, Math.min(bottom, height))}px`);
    }

    function close() {
        if (panel.classList.contains('hidden')) return;

        overlay.classList.add('hidden');
        panel.classList.add('hidden');
        openButton.setAttribute('aria-expanded', 'false');
        sheet.style.removeProperty('--ia-filter-open-listbox-space');
        document.body.style.overflow = previousOverflow;
        panel.querySelectorAll('[data-combobox]').forEach((field) => window.iaCombobox?.get(field)?.close());
        onClose();
        anchor.after(overlay, panel);
        if (mobile.matches) openButton.focus({ preventScroll: true });
        updateOffset();
    }

    openButton.addEventListener('click', () => {
        if (!mobile.matches || !panel.classList.contains('hidden')) return;

        document.body.append(overlay, panel);
        overlay.classList.remove('hidden');
        panel.classList.remove('hidden');
        openButton.setAttribute('aria-expanded', 'true');
        sheet.style.removeProperty('--ia-filter-open-listbox-space');
        sheet.scrollTo({ top: 0 });
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        closeButton.focus({ preventScroll: true });
    });

    closeButton.addEventListener('click', close);
    overlay.addEventListener('click', close);
    panel.addEventListener('click', (event) => {
        if (event.target === panel) close();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !event.defaultPrevented) close();
    });
    document.getElementById('scroll-to-listing-top')?.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    mobile.addEventListener?.('change', () => {
        if (!mobile.matches) close();
        updateOffset();
    });
    window.addEventListener('main-nav-visibility-change', updateOffset);
    window.addEventListener('resize', updateOffset, { passive: true });
    window.visualViewport?.addEventListener('resize', updateOffset, { passive: true });
    window.visualViewport?.addEventListener('scroll', updateOffset, { passive: true });
    if (nav && 'ResizeObserver' in window) new ResizeObserver(updateOffset).observe(nav);
    updateOffset();

    return close;
};
