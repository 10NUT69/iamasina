// Executed by ConsentModeTest.php with the actual scripts rendered by Blade.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const cases = JSON.parse(readFileSync(0, 'utf8'));
const choice = (analytics, marketing) => ({ necessary: true, analytics, marketing, version: 2 });
const all = choice(true, true);
const denied = choice(false, false);

function visit(name, saved, { blocked, url, referrer } = {}) {
    let value = JSON.stringify(saved);
    const scripts = [], cookies = [], elements = new Map();
    const window = new EventTarget();
    const document = Object.assign(new EventTarget(), {
        readyState: 'loading', title: 'iaAuto', referrer: referrer || '',
        createElement: () => ({ remove() {} }),
        head: { appendChild: script => scripts.push(script) },
        getElementById(id) {
            if (!elements.has(id)) elements.set(id, Object.assign(new EventTarget(), {
                classList: { add() {}, remove() {} }, focus() {},
            }));
            return elements.get(id);
        },
    });
    Object.defineProperty(document, 'cookie', { set: v => cookies.push(v) });
    const localStorage = {
        getItem() { if (blocked) throw Error(); return value ?? null; },
        setItem(key, v) { if (blocked) throw Error(); value = v; },
        removeItem() { value = null; },
    };
    const location = new URL(url || 'https://iaauto.test/lista?search=test#filter');
    const el = key => document.getElementById('cookie-consent-' + key);
    const click = key => el(key).dispatchEvent(new Event('click'));
    for (const script of cases[name]) {
        runInNewContext(script, { window, document, localStorage, location, URL, URLSearchParams, CustomEvent });
    }
    document.dispatchEvent(new Event('DOMContentLoaded'));
    return {
        window, scripts, cookies, click,
        google: () => Array.from(window.dataLayer || [], x => Array.from(x)),
        meta: () => Array.from(window.fbq?.queue || [], x => Array.from(x)),
        load() {
            for (const script of scripts) {
                if (!script.loaded) { script.loaded = true; script.onload(); }
            }
        },
        save(analytics, marketing) {
            click('settings');
            el('analytics').checked = analytics;
            el('marketing').checked = marketing;
            click('save');
        },
        sync(selection) {
            value = JSON.stringify(selection);
            window.dispatchEvent(Object.assign(new Event('storage'), { key: 'iaauto_cookie_consent' }));
        },
    };
}

function checkState(page, analytics, ads) {
    const cmd = page.google().filter(([key]) => key === 'consent').at(-1);
    const state = ads ? 'granted' : 'denied';
    assert.deepEqual({ ...cmd[2] }, {
        analytics_storage: analytics ? 'granted' : 'denied',
        ad_storage: state, ad_user_data: state, ad_personalization: state,
    });
}

for (const name of Object.keys(cases).filter(s => s.startsWith('private-') || s === 'disabled')) {
    const page = visit(name, all);
    page.click('accept');
    assert.equal(page.scripts.length, 0, name);
}
const metaOnly = visit('metaOnly', all);
metaOnly.load();
assert.equal(metaOnly.google().length, 0);
assert.equal(metaOnly.meta().filter(c => c[1] === 'ListingPublished').length, 1);
const owner = visit('owner');
assert.equal(owner.scripts.length, 0);
owner.click('accept');
owner.load();
owner.click('withdraw');
owner.click('accept');
owner.load();
assert.equal(owner.google().filter(c => c[1] === 'listing_published').length, 1);
assert.equal(owner.meta().filter(c => c[1] === 'ListingPublished').length, 1);
assert.equal(owner.meta().filter(c => c[1] === 'PageView').length, 0);
assert.equal(owner.google().filter(c => c[0] === 'config').length, 1);
for (const opts of [{ url: 'https://iaauto.test/?email=test%40example.org' },
    { referrer: 'https://iaauto.test/reset-password/token' }, { url: 'https://iaauto.test/?signature=test' }]) {
    assert.equal(visit('public', all, opts).scripts.length, 0);
}
for (const saved of [null, { analytics: 'false', marketing: 'false' }, denied]) {
    const page = visit('public', saved);
    assert.equal(page.scripts.length, 1);
    assert.match(page.scripts[0].src, /googletagmanager/);
    assert.deepEqual(page.google()[0].slice(0, 2), ['consent', 'default']);
    checkState(page, false, false);
    page.load();
    const config = page.google().find(([key]) => key === 'config')[2];
    assert.equal(config.send_page_view, true);
    assert.ok(page.google().some(c => c[0] === 'set' && c[1].page_location === 'https://iaauto.test/lista'));
    page.click('reject');
    checkState(page, false, false);
    assert.equal(page.window.fbq, undefined);
}
for (const name of ['guest', 'owner']) {
    for (const { analytics, marketing } of [all, denied, choice(true, false), choice(false, true)]) {
        const page = visit(name, choice(analytics, marketing));
        page.load();
        const ga = page.google();
        if (analytics || name === 'guest') {
            checkState(page, analytics, marketing);
            assert.equal(ga[2][1], 'update');
            assert.equal(ga.find(([k]) => k === 'config')[2].send_page_view, name === 'guest');
        } else {
            assert.equal(ga.length, 0);
        }
        assert.equal(ga.filter(c => c[1] === 'listing_published').length, Number(analytics));
        assert.equal(page.meta().filter(c => c[1] === 'PageView').length, Number(marketing && name === 'guest'));
        const conversions = page.meta().filter(c => c[1] === 'ListingPublished');
        assert.equal(conversions.length, Number(marketing));
        if (marketing) assert.equal(conversions[0][3].eventID, 'test-id');
    }
}
const live = visit('guest', null, { blocked: true });
live.load();
live.save(true, false);
checkState(live, true, false);
live.click('accept');
live.load();
live.click('withdraw');
checkState(live, false, false);
assert.equal(live.window.iaAutoAnalytics.isReady(), false);
assert.equal(live.window.iaAutoMetaPixel.isReady(), false);
assert.ok(live.meta().some(c => c[1] === 'revoke'));
assert.ok(live.cookies.some(c => c.startsWith('_ga=')));
live.click('accept');
live.load();
assert.equal(live.google().filter(c => c[0] === 'config').length, 1);
assert.equal(live.google().filter(c => c[1] === 'listing_published').length, 1);
assert.equal(live.meta().filter(c => c[1] === 'PageView').length, 1);
assert.equal(live.meta().filter(c => c[1] === 'ListingPublished').length, 0);
assert.equal(live.scripts.length, 2);

const legacy = visit('public', { necessary: true, analytics: true, marketing: true });
legacy.load();
checkState(legacy, true, false);
assert.ok(legacy.window.iaAutoMetaPixel.isReady());
legacy.sync(denied);
checkState(legacy, false, false);
assert.equal(legacy.window.iaAutoMetaPixel.isReady(), false);
legacy.sync(all);
checkState(legacy, true, true);
legacy.sync(null);
checkState(legacy, false, false);

for (const [saved, suffix] of [[denied, ''], [choice(true, false), '?utm_source=social'], [all, '?utm_source=social&gclid=demo']]) {
    const page = visit('public', saved, {
        url: 'https://iaauto.test/?utm_source=social&gclid=demo&extra=private&utm_campaign=0777111222#private',
        referrer: 'https://example.test/other?foo=private',
    });
    page.load();
    const config = page.google().find(c => c[0] === 'config')[2];
    const sentLocation = () => page.google().filter(c => c[0] === 'set' && c[1].page_location).at(-1)[1].page_location;
    assert.equal(sentLocation(), 'https://iaauto.test/' + suffix);
    assert.equal(config.page_referrer, 'https://example.test');
    page.click('withdraw');
    assert.equal(sentLocation(), 'https://iaauto.test/');
}

for (const action of ['withdraw', 'pagehide']) {
    const pending = visit('guest', all);
    if (action === 'withdraw') pending.click(action);
    else pending.window.dispatchEvent(new Event('pagehide'));
    pending.load();
    assert.ok(!pending.google().some(c => c[1] === 'listing_published'));
    assert.ok(!pending.meta().some(c => c[1] === 'ListingPublished'));
}
