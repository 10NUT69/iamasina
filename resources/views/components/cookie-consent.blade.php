@props(['publicPage' => false, 'published' => false])
@once
    <div id="cookie-consent-banner" class="hidden fixed inset-x-0 bottom-0 z-[80]" role="region" aria-label="Preferințe cookies">
        <div class="ia-consent-inner">
            <div class="min-w-0">
                <div class="ia-consent-heading">
                    <span class="ia-consent-icon" aria-hidden="true">
                        <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 2.5c2.4 1.9 5.3 2.9 8 3.4v5c0 5.4-3.7 8.6-8 10.6-4.3-2-8-5.2-8-10.6v-5c2.7-.5 5.6-1.5 8-3.4z"/>
                            <path d="m8.6 11.6 2.3 2.2 4.7-5"/>
                        </svg>
                    </span>
                    <h2>Tu alegi, noi ținem minte.</h2>
                    <a class="ia-consent-policy" href="{{ route('page.cookies') }}">Cookie-uri</a>
                </div>
                <div class="ia-consent-description">
                    <div id="cookie-consent-info" tabindex="0" role="group" aria-label="Informații despre cookie-uri">
                        <p>Fie că îți cauți următoarea mașină sau vrei să o vinzi pe cea de acum, ne dorim ca totul să fie cât mai simplu pentru tine.</p>
                        <p>Folosim cookie-uri și tehnologii similare pentru ca iaAuto.ro să funcționeze corect.
                            Cu acordul tău, le folosim și ca să înțelegem ce îți este util, să facem site-ul mai ușor de folosit și să îți arătăm reclame mai relevante.</p>
                        <p>Dacă alegi „Refuz toate”, folosim doar cookie-urile necesare. Pe paginile publice, Google poate primi date statistice fără cookie-uri atât înainte să alegi, cât și dacă refuzi.</p>
                        <p><strong>Indiferent ce alegi, poți căuta și publica anunțuri gratuit.</strong>
                            Te poți răzgândi oricând din „Setări cookies”. <a href="{{ route('page.cookies') }}">Află mai multe</a></p>
                    </div>
                    <button type="button" id="cookie-consent-more" aria-label="Derulează explicațiile" aria-controls="cookie-consent-info">
                        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.7" aria-hidden="true">
                            <path d="m4 7 6 6 6-6"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="ia-consent-choices">
                <button type="button" id="cookie-consent-accept">Accept toate</button>
                <button type="button" id="cookie-consent-reject">Refuz toate</button>
                <button type="button" id="cookie-consent-settings" aria-controls="cookie-consent-panel" aria-haspopup="dialog">
                    <svg width="17" height="17" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                        <path d="M3 7h3m6 0h9M3 17h9m6 0h3"/>
                        <circle cx="9" cy="7" r="3"/><circle cx="15" cy="17" r="3"/>
                    </svg>
                    Administrează preferințele
                </button>
            </div>
        </div>
    </div>

    <div id="cookie-consent-panel" class="hidden fixed inset-x-0 bottom-0 z-[90] px-4 pb-4 sm:pb-6" role="dialog" aria-modal="true" aria-labelledby="cookie-consent-title">
        <div class="mx-auto max-h-[85dvh] overflow-y-auto max-w-2xl rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl shadow-black/20 dark:border-[#333333] dark:bg-[#1E1E1E] sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="cookie-consent-title" class="text-lg font-black text-gray-900 dark:text-white">
                        Setări cookies
                    </h2>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                        Alege separat ce permiți. Fără acord, Google poate primi pe paginile publice semnale limitate fără cookie-uri.
                        <a class="font-bold underline" href="{{ route('page.cookies') }}">Politica de cookies</a> ·
                        <a class="font-bold underline" href="{{ route('page.privacy') }}">Confidențialitate</a>
                    </p>
                </div>
                <button type="button"
                        id="cookie-consent-close"
                        class="rounded-full p-2 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-[#2C2C2C] dark:hover:text-gray-100"
                        aria-label="Închide setările cookies">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="mt-5 space-y-3">
                <label class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-[#333333] dark:bg-[#18181B]">
                    <span>
                        <span class="block text-sm font-bold text-gray-900 dark:text-white">Cookie-uri necesare</span>
                        <span class="mt-1 block text-xs leading-relaxed text-gray-500 dark:text-gray-400">Active mereu pentru securitate, sesiune și funcționalități de bază.</span>
                    </span>
                    <input type="checkbox" checked disabled class="h-5 w-5 rounded border-gray-300 text-[#C81424] opacity-70">
                </label>

                <label class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 p-4 dark:border-[#333333]">
                    <span>
                        <span class="block text-sm font-bold text-gray-900 dark:text-white">Analytics</span>
                        <span class="mt-1 block text-xs leading-relaxed text-gray-500 dark:text-gray-400">Permite Google Analytics să folosească cookie-uri pentru a măsura vizitele și publicarea anunțurilor.</span>
                    </span>
                    <input id="cookie-consent-analytics" type="checkbox" class="h-5 w-5 rounded border-gray-300 text-[#C81424]">
                </label>

                <label class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 p-4 dark:border-[#333333]">
                    <span>
                        <span class="block text-sm font-bold text-gray-900 dark:text-white">Marketing</span>
                        <span class="mt-1 block text-xs leading-relaxed text-gray-500 dark:text-gray-400">Permite Meta Pixel și folosirea cookie-urilor și a datelor de către Google și Meta pentru măsurarea campaniilor și personalizarea reclamelor.</span>
                    </span>
                    <input id="cookie-consent-marketing" type="checkbox" class="h-5 w-5 rounded border-gray-300 text-[#C81424]">
                </label>
            </div>

            <div class="mt-5 flex flex-col gap-2 sm:flex-row sm:justify-end">
                <button type="button" id="cookie-consent-withdraw"
                        class="rounded-xl border border-gray-300 px-5 py-2.5 text-sm font-bold text-gray-800 dark:text-white">
                    Refuză toate cookie-urile opționale
                </button>
                <button type="button"
                        id="cookie-consent-save"
                        class="inline-flex items-center justify-center rounded-xl bg-[#C81424] px-5 py-2.5 text-sm font-bold text-white transition hover:bg-[#a6101d]">
                    Salvează preferințele
                </button>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const storageKey = 'iaauto_cookie_consent';
            const analyticsId = @json(config('services.google.analytics_id'));
            const metaPixelId = @json(config('services.facebook.pixel_id'));
            const publicPage = @js($publicPage);
            const published = @js($published);
            const canMeasure = (publicPage || published) && !sensitiveUrl(location.href)
                && !sensitiveUrl(document.referrer) && !/@|\b0[237]\d{8}\b/.test(document.title);
            let currentConsent = null;
            let analyticsConsentActive = false;
            let googleInitialized = false;
            let analyticsLoaded = false;
            let analyticsReady = false;
            let metaPixelLoading = false;
            let metaPixelLoaded = false;
            let metaPixelInitialized = false;
            let metaPixelPageViewSent = false;
            let metaPixelConsentGranted = false;
            let marketingConsentActive = false;

            function sensitiveUrl(value) {
                if (!value) return false;
                try {
                    const decoded = decodeURIComponent(value);
                    return /@|\/(?:reset-password|verify-email)(?:\/|[?#]|$)|[?&#](?:email|password|token|signature|phone|telefon|code)=/i.test(decoded);
                } catch {
                    return true;
                }
            }

            function getStoredConsent() {
                try {
                    const saved = JSON.parse(localStorage.getItem(storageKey));
                    if (saved?.necessary !== true || typeof saved.analytics !== 'boolean'
                        || typeof saved.marketing !== 'boolean') return null;
                    return saved;
                } catch (error) {
                    return null;
                }
            }

            function storeConsent(consent) {
                try {
                    localStorage.setItem(storageKey, JSON.stringify(consent));
                } catch (error) {
                    {{-- Avoid restoring an older grant after a failed save. --}}
                    try { localStorage.removeItem(storageKey); } catch {}
                }
            }

            function buildConsent(analytics, marketing) {
                return {
                    version: 2,
                    necessary: true,
                    analytics: Boolean(analytics),
                    marketing: Boolean(marketing),
                    acceptedAt: new Date().toISOString(),
                };
            }

            function showElement(element) {
                if (element) {
                    element.classList.remove('hidden');
                }
            }

            function hideElement(element) {
                if (element) {
                    element.classList.add('hidden');
                }
            }

            function dispatchAnalyticsReady() {
                window.dispatchEvent(new CustomEvent('iaauto:analytics-ready', {
                    detail: {
                        analyticsId: analyticsId,
                    },
                }));
            }

            function googleConsent(consent) {
                {{-- Legacy preferences didn't explicitly cover the new Google advertising signals. --}}
                const ads = consent?.version === 2 && consent.marketing ? 'granted' : 'denied';
                return {
                    analytics_storage: consent?.analytics ? 'granted' : 'denied',
                    ad_storage: ads,
                    ad_user_data: ads,
                    ad_personalization: ads,
                };
            }

            function measurementLocation() {
                if (!publicPage) return location.origin + '/anunt-publicat';
                const clean = new URL(location.href);
                const params = new URLSearchParams(clean.search);
                clean.username = clean.password = clean.search = clean.hash = '';
                const keys = analyticsConsentActive ? ['utm_source', 'utm_medium', 'utm_campaign', 'utm_id'] : [];
                if (googleConsent(currentConsent).ad_storage === 'granted') {
                    keys.push('gclid', 'dclid', 'gbraid', 'wbraid');
                }
                for (const key of keys) {
                    const value = params.get(key);
                    if (value && /^[\p{L}\d._~ -]{1,200}$/u.test(value) && !/\d{9,}/.test(value)) {
                        clean.searchParams.set(key, value);
                    }
                }
                return clean.href;
            }

            function updateGoogleConsent(consent) {
                if (!canMeasure || !analyticsId) return;
                {{-- A successful publication can land in the account. There we only load GA --}}
                {{-- for a consented conversion, never for a cookieless page view. --}}
                if (!googleInitialized && !publicPage && !analyticsConsentActive) return;
                if (!googleInitialized) {
                    window.dataLayer = window.dataLayer || [];
                    window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
                    window.gtag('consent', 'default', googleConsent(null));
                    window.gtag('set', 'ads_data_redaction', true);
                    googleInitialized = true;
                }
                if (analyticsReady) window.gtag('set', { page_location: measurementLocation() });
                if (consent) window.gtag('consent', 'update', googleConsent(consent));
                window.loadAnalyticsScripts();
            }

            window.loadAnalyticsScripts = function () {
                if (analyticsLoaded || !googleInitialized || (!publicPage && !analyticsConsentActive)) {
                    return;
                }

                analyticsLoaded = true;
                const script = document.createElement('script');
                script.async = true;
                script.referrerPolicy = 'no-referrer';
                script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(analyticsId);
                script.onload = function () {
                    if (!publicPage && !analyticsConsentActive) return;
                    window.gtag('js', new Date());
                    window.gtag('set', { page_location: measurementLocation() });
                    window.gtag('config', analyticsId, {
                        send_page_view: publicPage,
                        page_title: publicPage ? document.title : 'Anunț publicat',
                        page_referrer: publicPage && document.referrer ? new URL(document.referrer).origin : '',
                    });
                    analyticsReady = true;
                    dispatchAnalyticsReady();
                };
                script.onerror = function () {
                    analyticsLoaded = false;
                    script.remove();
                };
                document.head.appendChild(script);
            };

            window.iaAutoAnalytics = window.iaAutoAnalytics || {};
            window.iaAutoAnalytics.isReady = function () {
                return Boolean(analyticsConsentActive && analyticsReady && analyticsId && typeof window.gtag === 'function');
            };

            function hasMarketingConsent() {
                return Boolean(marketingConsentActive);
            }

            function canUseMetaPixel() {
                return Boolean(canMeasure && metaPixelId && hasMarketingConsent() && metaPixelLoaded && typeof window.fbq === 'function');
            }

            function dispatchCookieConsentApplied(consent, source) {
                window.dispatchEvent(new CustomEvent('iaauto:cookie-consent-applied', {
                    detail: {
                        analytics: Boolean(consent && consent.analytics),
                        marketing: Boolean(consent && consent.marketing),
                        source: source || 'stored',
                    },
                }));
            }

            function notifyMetaPixelReady() {
                if (!canUseMetaPixel()) {
                    return;
                }

                window.dispatchEvent(new CustomEvent('iaauto:meta-pixel-ready'));
            }

            window.iaAutoMetaPixel = window.iaAutoMetaPixel || {};
            window.iaAutoMetaPixel.track = function (eventName, parameters, options) {
                if (!eventName || !canUseMetaPixel()) {
                    return false;
                }

                if (typeof options === 'undefined') {
                    window.fbq('track', eventName, parameters || {});
                } else {
                    window.fbq('track', eventName, parameters || {}, options);
                }

                return true;
            };
            window.iaAutoMetaPixel.trackCustom = function (eventName, parameters, options) {
                if (!eventName || !canUseMetaPixel()) {
                    return false;
                }

                if (typeof options === 'undefined') {
                    window.fbq('trackCustom', eventName, parameters || {});
                } else {
                    window.fbq('trackCustom', eventName, parameters || {}, options);
                }

                return true;
            };
            window.iaAutoMetaPixel.isReady = canUseMetaPixel;

            function ensureMetaPixelQueue() {
                if (window.fbq) {
                    return;
                }

                const fbq = function () {
                    if (fbq.callMethod) {
                        fbq.callMethod.apply(fbq, arguments);
                    } else {
                        fbq.queue.push(arguments);
                    }
                };

                if (!window._fbq) {
                    window._fbq = fbq;
                }

                fbq.push = fbq;
                fbq.loaded = true;
                fbq.version = '2.0';
                fbq.queue = [];
                window.fbq = fbq;
            }

            function initializeMetaPixel() {
                if (metaPixelInitialized || !canUseMetaPixel()) {
                    return;
                }

                grantMetaPixelConsent();
                window.fbq('set', 'autoConfig', 'false', metaPixelId);
                window.fbq('init', metaPixelId);
                metaPixelInitialized = true;
            }

            function sendMetaPixelPageView() {
                if (metaPixelPageViewSent || !canUseMetaPixel()) {
                    return;
                }

                initializeMetaPixel();

                if (!metaPixelInitialized) {
                    return;
                }

                if (publicPage) window.fbq('track', 'PageView');
                metaPixelPageViewSent = true;
            }

            function grantMetaPixelConsent() {
                if (metaPixelConsentGranted || !canUseMetaPixel()) {
                    return;
                }

                window.fbq('consent', 'grant');
                metaPixelConsentGranted = true;
            }

            function revokeMetaPixelConsent() {
                if (metaPixelLoaded && typeof window.fbq === 'function') {
                    window.fbq('consent', 'revoke');
                    metaPixelConsentGranted = false;
                }
            }

            function activateMetaPixel() {
                if (!canMeasure || !metaPixelId || !hasMarketingConsent()) {
                    return;
                }

                ensureMetaPixelQueue();

                if (metaPixelLoaded) {
                    grantMetaPixelConsent();
                    sendMetaPixelPageView();
                    notifyMetaPixelReady();
                    return;
                }

                if (metaPixelLoading) {
                    return;
                }

                metaPixelLoading = true;

                const script = document.createElement('script');
                script.async = true;
                script.referrerPolicy = 'no-referrer';
                script.id = 'iaauto-meta-pixel-script';
                script.src = 'https://connect.facebook.net/en_US/fbevents.js';
                script.onload = function () {
                    metaPixelLoading = false;
                    metaPixelLoaded = true;

                    if (hasMarketingConsent()) {
                        sendMetaPixelPageView();
                        notifyMetaPixelReady();
                    } else {
                        revokeMetaPixelConsent();
                    }
                };
                script.onerror = function () {
                    metaPixelLoading = false;
                    script.remove();
                };
                document.head.appendChild(script);
            }

            window.loadMarketingScripts = activateMetaPixel;

            function removeCookies(names) {
                for (const name of names) {
                    const expired = name + '=; Path=/; Max-Age=0';
                    try {
                        document.cookie = expired;
                        document.cookie = expired + '; Domain=' + location.hostname.replace(/^www\./, '');
                    } catch {
                        {{-- Cookies can be unavailable in private browsing. --}}
                    }
                }
            }

            function applyConsent(consent, source) {
                const consentSource = source || 'stored';
                const hadAnalyticsConsent = analyticsConsentActive;
                const hadMarketingConsent = marketingConsentActive;
                currentConsent = consent;
                analyticsConsentActive = consent?.analytics === true;
                marketingConsentActive = consent?.marketing === true;
                const decision = consent || (source === 'storage' ? buildConsent(false, false) : null);
                updateGoogleConsent(decision);

                if (marketingConsentActive) {
                    window.loadMarketingScripts();
                } else if (hadMarketingConsent) {
                    revokeMetaPixelConsent();
                }

                if (hadAnalyticsConsent && !analyticsConsentActive && analyticsId) {
                    removeCookies(['_ga', '_gid', '_ga_' + analyticsId.replace(/^G-/, '')]);
                }
                if (hadMarketingConsent && !marketingConsentActive) {
                    removeCookies(['_fbp', '_fbc', '_gcl_au', '_gcl_aw', '_gcl_dc']);
                }

                if (decision) dispatchCookieConsentApplied(decision, consentSource);
            }

            window.openCookieSettings = function () {
                const consent = currentConsent;
                const analyticsInput = document.getElementById('cookie-consent-analytics');
                const marketingInput = document.getElementById('cookie-consent-marketing');

                if (analyticsInput) {
                    analyticsInput.checked = Boolean(consent && consent.analytics);
                }

                if (marketingInput) {
                    marketingInput.checked = Boolean(consent && consent.marketing);
                }

                hideElement(document.getElementById('cookie-consent-banner'));
                showElement(document.getElementById('cookie-consent-panel'));
                document.getElementById('cookie-consent-close')?.focus();
            };

            function initCookieConsent() {
                const banner = document.getElementById('cookie-consent-banner');
                const panel = document.getElementById('cookie-consent-panel');
                const acceptButton = document.getElementById('cookie-consent-accept');
                const settingsButton = document.getElementById('cookie-consent-settings');
                const closeButton = document.getElementById('cookie-consent-close');
                const saveButton = document.getElementById('cookie-consent-save');
                const analyticsInput = document.getElementById('cookie-consent-analytics');
                const marketingInput = document.getElementById('cookie-consent-marketing');
                function save(analytics, marketing, source) {
                    const consent = buildConsent(analytics, marketing);
                    storeConsent(consent);
                    applyConsent(consent, source);
                    hideElement(banner);
                    hideElement(panel);
                }

                applyConsent(getStoredConsent(), 'stored');
                if (!currentConsent) showElement(banner);

                function syncConsent() {
                    const saved = getStoredConsent();
                    if (JSON.stringify(saved) === JSON.stringify(currentConsent)) return;
                    applyConsent(saved, 'storage');
                    hideElement(panel);
                    if (saved) hideElement(banner);
                    else showElement(banner);
                }

                window.addEventListener('storage', event => {
                    if (event.key === storageKey || event.key === null) syncConsent();
                });
                window.addEventListener('pageshow', event => {
                    if (event.persisted) syncConsent();
                });

                acceptButton?.addEventListener('click', () => save(true, true, 'accept'));
                const reject = () => save(false, false, 'reject');
                document.getElementById('cookie-consent-reject')?.addEventListener('click', reject);
                document.getElementById('cookie-consent-withdraw')?.addEventListener('click', reject);

                settingsButton?.addEventListener('click', window.openCookieSettings);

                const info = document.getElementById('cookie-consent-info');
                const more = document.getElementById('cookie-consent-more');
                info.addEventListener('scroll', () => {
                    const atEnd = info.scrollTop + info.clientHeight >= info.scrollHeight - 2;
                    info.classList.toggle('at-end', atEnd);
                    more.setAttribute('aria-label', atEnd ? 'Înapoi la începutul explicațiilor' : 'Derulează explicațiile');
                });
                more.addEventListener('click', () => {
                    info.scrollTop = info.classList.contains('at-end') ? 0 : info.scrollTop + info.clientHeight;
                });

                closeButton?.addEventListener('click', function () {
                    hideElement(panel);

                    if (!currentConsent) {
                        showElement(banner);
                    }
                });

                saveButton?.addEventListener('click', function () {
                    save(analyticsInput?.checked, marketingInput?.checked, 'save');
                });
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initCookieConsent);
            } else {
                initCookieConsent();
            }
        })();
    </script>
@endonce
