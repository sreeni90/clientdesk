// Browser pass for shared check S-T08: long labels, keyboard only, 360 px.
//
// Runs against an installed app (see .github/workflows/browser.yml) and:
//   1. visits the guest pages, signs in with the keyboard, then follows the
//      app's own links (same origin, GET only) up to a page limit;
//   2. on every page at 360 x 800 checks that nothing scrolls sideways, that
//      Tab reaches every visible control (opening the mobile menu with Enter
//      on the way), that each focused control shows a visible change and sits
//      inside the viewport;
//   3. signs in to the customer portal with a seeded one-time link and checks
//      its pages the same way;
//   4. submits the forms listed in browser.config.json with bad input and
//      checks that the errors show up, are tied to their field and can be
//      reached without a mouse;
//   5. saves full-page screenshots at 360 px and 1280 px.
//
// Usage: node tests/Browser/run.mjs   (BASE_URL, OUT_DIR, CHROME_PATH optional)
// Exits 1 when any check fails. The report is OUT_DIR/report.md.

import { chromium } from 'playwright-core';
import { copyFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const config = JSON.parse(readFileSync(join(here, 'browser.config.json'), 'utf8'));
// tests/Browser/seed.php may add pages whose address it only learns while
// seeding (a random slug, say). Its lists are appended to the config's.
const seeded = join(process.cwd(), 'storage', 'app', 'browser-pass.json');
if (existsSync(seeded)) {
    const extra = JSON.parse(readFileSync(seeded, 'utf8'));
    for (const key of ['guestPaths', 'startPaths', 'errorForms', 'keyScreens']) {
        if (extra[key]) config[key] = [...(config[key] || []), ...extra[key]];
    }
    if (extra.portal) config.portal = extra.portal;
}
const BASE = (process.env.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT = process.env.OUT_DIR || join(process.cwd(), 'browser-report');
const MOBILE = { width: 360, height: 800 };
const DESKTOP = { width: 1280, height: 800 };
const exclude = (config.exclude || []).map((p) => new RegExp(p));
const maxPages = config.maxPages || 40;

for (const dir of ['360', '1280', 'key']) mkdirSync(join(OUT, 'screenshots', dir), { recursive: true });

const results = []; // { phase, path, problems: [], focusCount, controlCount }
let workspace = null; // the signed-in user's workspace address, for {ws} in config paths
const resolve = (path) => path.replace('{ws}', workspace ?? '{ws}');
const shotNames = new Map(); // path -> file stem

function slug(path) {
    const s = path.replace(/^\/+|\/+$/g, '').replace(/[^a-zA-Z0-9]+/g, '-').toLowerCase();
    return s || 'home';
}

function keyName(path) {
    for (const key of config.keyScreens || []) {
        if (new RegExp(key.match).test(path)) return key.name;
    }
    return null;
}

async function launch() {
    const options = { headless: true };
    if (process.env.CHROME_PATH) {
        options.executablePath = process.env.CHROME_PATH;
        if (process.env.CHROME_ARGS) options.args = process.env.CHROME_ARGS.split(' ');
    } else {
        options.channel = 'chrome'; // Google Chrome is preinstalled on GitHub's ubuntu runners.
    }
    return chromium.launch(options);
}

// Marks every focusable element that a keyboard user should be able to reach.
async function collectControls(page) {
    return page.evaluate(() => {
        const selector = 'a[href], button, input:not([type="hidden"]), select, textarea, summary, [tabindex]';
        const list = [];
        const ids = new Set();
        for (const el of document.querySelectorAll(selector)) {
            if (el.closest('[inert]') || el.disabled) continue;
            if (el.tabIndex < 0) continue;
            if (!el.checkVisibility({ checkVisibilityCSS: true })) continue;
            // A summary's own children are not separate stops.
            if (el.tagName !== 'SUMMARY' && el.closest('summary')) continue;
            // Radios in one group share a single Tab stop, so they share one key.
            if (el.type === 'radio' && el.name) el.dataset.bp = 'radio:' + (el.form?.id || '') + el.name;
            if (!el.dataset.bp) el.dataset.bp = 'c' + (window.__bpCount = (window.__bpCount || 0) + 1);
            if (ids.has(el.dataset.bp)) continue;
            ids.add(el.dataset.bp);
            const style = getComputedStyle(el);
            el.dataset.bpBase = JSON.stringify([style.outlineStyle, style.outlineWidth, style.outlineColor, style.boxShadow,
                style.borderColor, style.backgroundColor, style.color, style.textDecorationLine]);
            list.push({ id: el.dataset.bp, label: describe(el) });
        }
        return list;

        function describe(el) {
            const text = (el.getAttribute('aria-label') || el.innerText || el.value || el.name || el.id || '').trim().replace(/\s+/g, ' ');
            return `${el.tagName.toLowerCase()}${el.type && el.tagName === 'INPUT' ? `[${el.type}]` : ''} "${text.slice(0, 40)}"`;
        }
    });
}

async function focusedInfo(page) {
    return page.evaluate((vw) => {
        const el = document.activeElement;
        if (!el || el === document.body || el === document.documentElement) return null;
        const style = getComputedStyle(el);
        const now = JSON.stringify([style.outlineStyle, style.outlineWidth, style.outlineColor, style.boxShadow,
            style.borderColor, style.backgroundColor, style.color, style.textDecorationLine]);
        const outline = style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0;
        const ring = style.boxShadow && style.boxShadow !== 'none';
        const changed = el.dataset.bpBase ? el.dataset.bpBase !== now : (outline || ring);
        const r = el.getBoundingClientRect();
        const text = (el.getAttribute('aria-label') || el.innerText || el.value || el.name || el.id || '').trim().replace(/\s+/g, ' ');
        return {
            id: el.dataset.bp || null,
            tag: el.tagName,
            isSummary: el.tagName === 'SUMMARY',
            detailsClosed: el.tagName === 'SUMMARY' && !el.parentElement.open,
            label: `${el.tagName.toLowerCase()} "${text.slice(0, 40)}"`,
            visibleFocus: changed || outline || ring,
            inView: r.width > 0 && r.height > 0 && r.left >= -1 && r.right <= vw + 1,
            rect: [Math.round(r.left), Math.round(r.top), Math.round(r.width), Math.round(r.height)],
        };
    }, MOBILE.width);
}

async function overflow(page) {
    return page.evaluate(() => {
        const root = document.documentElement;
        const vw = root.clientWidth;
        if (root.scrollWidth <= vw + 1) return null;
        const offenders = [];
        for (const el of document.body.querySelectorAll('*')) {
            const r = el.getBoundingClientRect();
            if (r.width === 0 || r.right <= vw + 1) continue;
            if (!el.checkVisibility()) continue;
            // Report the outermost element that sticks out; skip its children.
            if (offenders.some((o) => o.el.contains(el))) continue;
            offenders.push({ el, text: `${el.tagName.toLowerCase()}${el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\s+/).slice(0, 3).join('.') : ''} (right edge ${Math.round(r.right)} px)` });
            if (offenders.length >= 5) break;
        }
        return { scrollWidth: root.scrollWidth, width: vw, offenders: offenders.map((o) => o.text) };
    });
}

// Walks the page with Tab only. Opens closed disclosures (the mobile menu) with Enter.
async function keyboardPass(page, problems) {
    let controls = await collectControls(page);
    // Start from the top of the page even if a field has autofocus: focus a
    // throwaway marker placed before everything else, then press Tab.
    await page.evaluate(() => {
        const start = document.createElement('span');
        start.tabIndex = -1;
        start.id = 'bp-start';
        document.body.prepend(start);
        start.focus();
        window.scrollTo(0, 0);
    });
    const reached = new Set();
    let first = null;
    let steps = 0;
    const limit = controls.length * 3 + 20;
    while (steps++ < limit) {
        await page.keyboard.press('Tab');
        const info = await focusedInfo(page);
        if (!info) {
            if (reached.size) break; // focus left the page: one full lap done
            continue;
        }
        const key = info.id || info.label;
        if (first === key) break;
        if (first === null) first = key;
        if (reached.has(key)) continue;
        reached.add(key);
        if (!info.visibleFocus) problems.push(`No visible focus on ${info.label}`);
        if (!info.inView) problems.push(`Focused ${info.label} is outside the 360 px view at ${info.rect.join(',')}`);
        if (info.isSummary && info.detailsClosed) {
            await page.keyboard.press('Enter');
            controls = controls.concat((await collectControls(page)).filter((c) => !controls.some((o) => o.id === c.id)));
        }
    }
    await page.evaluate(() => document.getElementById('bp-start')?.remove());
    const missed = controls.filter((c) => !reached.has(c.id));
    for (const c of missed) problems.push(`Tab never reaches ${c.label}`);
    return { focusCount: controls.length - missed.length, controlCount: controls.length };
}

async function screenshot(page, path, suffix = '') {
    const stem = slug(path) + suffix;
    await page.setViewportSize(MOBILE);
    await page.screenshot({ path: join(OUT, 'screenshots', '360', stem + '.png'), fullPage: true });
    await page.setViewportSize(DESKTOP);
    await page.screenshot({ path: join(OUT, 'screenshots', '1280', stem + '.png'), fullPage: true });
    await page.setViewportSize(MOBILE);
    const key = keyName(path + suffix);
    if (key) {
        for (const w of ['360', '1280']) {
            copyFileSync(join(OUT, 'screenshots', w, stem + '.png'), join(OUT, 'screenshots', 'key', `${key}-${w}.png`));
        }
    }
    shotNames.set(path + suffix, stem);
}

function sameOriginPath(href) {
    try {
        const u = new URL(href, BASE);
        if (u.origin !== new URL(BASE).origin) return null;
        return u.pathname;
    } catch {
        return null;
    }
}

async function links(page) {
    const hrefs = await page.$$eval('a[href]', (as) => as.map((a) => a.getAttribute('href')));
    const out = [];
    for (const h of hrefs) {
        if (!h || h.startsWith('#') || h.startsWith('mailto:') || h.startsWith('tel:')) continue;
        const p = sameOriginPath(h);
        if (p && !exclude.some((re) => re.test(p))) out.push(p);
    }
    return out;
}

async function visit(page, phase, path, queue, seen, only = null) {
    const problems = [];
    const response = await page.goto(BASE + path, { waitUntil: 'networkidle' });
    const finalPath = new URL(page.url()).pathname;
    const type = response?.headers()['content-type'] || '';
    if (!type.includes('text/html')) return;
    if (phase === 'signed-in' && finalPath === '/login') {
        problems.push('Redirected to the sign-in page');
    }
    if (phase === 'portal' && finalPath !== path && /^\/portal\/[^/]+\/?$/.test(finalPath)) {
        problems.push('Redirected to the portal sign-in page');
    }
    if (response && response.status() >= 400) problems.push(`HTTP ${response.status()}`);
    if (finalPath !== path && seen.has(finalPath)) return; // a redirect to a page already checked
    seen.add(finalPath);

    const wide = await overflow(page);
    if (wide) problems.push(`Scrolls sideways at 360 px (content ${wide.scrollWidth} px): ${wide.offenders.join('; ')}`);
    await screenshot(page, finalPath); // before the keyboard pass opens the menu
    const { focusCount, controlCount } = await keyboardPass(page, problems);
    results.push({ phase, signedIn: phase !== 'guest', path: finalPath, problems, focusCount, controlCount });

    if (queue) {
        await page.goto(BASE + finalPath, { waitUntil: 'networkidle' });
        for (const p of await links(page)) {
            if (only && !only.some((re) => re.test(p))) continue;
            if (!seen.has(p) && !queue.includes(p)) queue.push(p);
        }
    }
}

// Fills the fields with the keyboard and sends the form with Enter.
async function errorForm(page, form) {
    const problems = [];
    await page.goto(BASE + resolve(form.path), { waitUntil: 'networkidle' });
    if (form.removeRequired) {
        // Let the server, not the browser, reject the input, so its messages are checked.
        await page.evaluate(() => document.querySelectorAll('[required], [minlength], [maxlength], [pattern]').forEach((el) => {
            ['required', 'minlength', 'maxlength', 'pattern'].forEach((a) => el.removeAttribute(a));
        }));
        await page.evaluate(() => document.querySelectorAll('form').forEach((form) => { form.noValidate = true; }));
    }
    const entries = Object.entries(form.fields);
    for (const [selector, value] of entries) {
        await page.focus(selector);
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.press('Delete');
        if (value) await page.keyboard.type(value);
    }
    // Move to the form's own submit button and press Enter, as a keyboard user
    // would (Enter in a textarea only adds a line).
    const lastSelector = entries[entries.length - 1][0];
    await page.evaluate((sel) => {
        const form = document.querySelector(sel).form;
        const button = [...form.elements].find((el) => el.matches('button:not([type]), button[type="submit"], input[type="submit"]'));
        button.focus();
    }, lastSelector);
    await submitWithEnter(page);
    const path = new URL(page.url()).pathname;

    const errors = await page.evaluate((vw) => {
        const found = [];
        const seen = new Set();
        const add = (el, field) => {
            if (!el || seen.has(el)) return;
            seen.add(el);
            const r = el.getBoundingClientRect();
            found.push({
                text: el.innerText.trim().split('\n').filter(Boolean).slice(-1)[0].slice(0, 100),
                visible: el.checkVisibility() && r.width > 0,
                inView: r.left >= -1 && r.right <= vw + 1,
                clipped: el.scrollWidth > el.clientWidth + 1,
                field,
            });
        };
        for (const input of document.querySelectorAll('[aria-invalid="true"]')) {
            // A choice group may describe its options on the fieldset around them.
            const describedBy = input.getAttribute('aria-describedby') || input.closest('fieldset')?.getAttribute('aria-describedby') || '';
            const ids = describedBy.split(/\s+/).filter(Boolean);
            const msg = ids.map((id) => document.getElementById(id)).find((el) => el && el.innerText.trim());
            if (!msg) found.push({ text: `${input.name || input.id} is marked invalid but no message is tied to it`, visible: false, inView: true, clipped: false, field: input.id });
            else add(msg, input.id || input.name);
        }
        for (const el of document.querySelectorAll('[role="alert"]')) if (el.innerText.trim()) add(el, null);
        return found;
    }, MOBILE.width);

    if (!errors.length) problems.push('No error message appeared after sending bad input');
    for (const e of errors) {
        if (!e.visible) problems.push(`Error not visible: ${e.text}`);
        if (!e.inView) problems.push(`Error runs outside the 360 px view: ${e.text}`);
        if (e.clipped) problems.push(`Error text is cut off: ${e.text}`);
    }
    const wide = await overflow(page);
    if (wide) problems.push(`Scrolls sideways at 360 px (content ${wide.scrollWidth} px): ${wide.offenders.join('; ')}`);
    await screenshot(page, path, '-error');
    // The fields with errors must be reachable by Tab, like everything else.
    const { focusCount, controlCount } = await keyboardPass(page, problems);
    results.push({ phase: `error: ${form.name}`, signedIn: !!form.signedIn, path, problems, focusCount, controlCount, errors: errors.map((e) => e.text) });
}

// Presses Enter in the focused field and waits for the page the server sends back.
async function submitWithEnter(page) {
    const loaded = page.waitForEvent('load', { timeout: 15000 });
    await page.keyboard.press('Enter');
    await loaded;
    await page.waitForLoadState('networkidle');
}

async function signIn(page) {
    await page.goto(BASE + '/login', { waitUntil: 'networkidle' });
    await page.focus(config.login.emailField || '#email');
    await page.keyboard.type(config.login.email);
    await page.keyboard.press('Tab');
    await page.keyboard.type(config.login.password);
    await submitWithEnter(page);
    if (new URL(page.url()).pathname === '/login') throw new Error('Keyboard sign-in failed');
    if (!new URL(page.url()).pathname.startsWith('/w/')) await page.goto(BASE + '/dashboard', { waitUntil: 'networkidle' });
    workspace = new URL(page.url()).pathname.match(/^\/w\/([^/]+)/)?.[1]
        ?? (await links(page)).map((p) => p.match(/^\/w\/([^/]+)/)?.[1]).find(Boolean) ?? null;
}

const browser = await launch();
try {
    // Guests
    const guestContext = await browser.newContext({ viewport: MOBILE });
    const guest = await guestContext.newPage();
    const guestSeen = new Set();
    // Guests follow links only into the areas listed in guestCrawl (public boards, say).
    const guestQueue = [...(config.guestPaths || ['/'])];
    const guestOnly = config.guestCrawl ? config.guestCrawl.map((p) => new RegExp(p)) : null;
    while (guestQueue.length && guestSeen.size < maxPages) {
        const p = guestQueue.shift();
        if (!guestSeen.has(p)) await visit(guest, 'guest', p, guestOnly ? guestQueue : null, guestSeen, guestOnly);
    }
    for (const form of (config.errorForms || []).filter((f) => !f.signedIn && !f.portal)) await errorForm(guest, form);
    await guestContext.close();

    // Customer portal: open the emailed sign-in link, continue with the
    // keyboard, then check the portal's own pages and forms.
    if (config.portal) {
        const portalContext = await browser.newContext({ viewport: MOBILE });
        const portal = await portalContext.newPage();
        const portalSeen = new Set();
        await portal.goto(BASE + config.portal.entry, { waitUntil: 'networkidle' });
        const enterPath = new URL(portal.url()).pathname;
        await visit(portal, 'portal', enterPath, null, portalSeen);
        await portal.goto(BASE + enterPath, { waitUntil: 'networkidle' });
        await portal.focus('main form button');
        await submitWithEnter(portal);
        const home = new URL(portal.url()).pathname;
        if (!/\/home$/.test(home)) {
            results.push({ phase: 'portal', signedIn: true, path: enterPath, problems: ['Signing in with the emailed portal link did not reach the portal home page'], focusCount: 0, controlCount: 0 });
        } else {
            const portalQueue = [home];
            const portalOnly = [new RegExp(config.portal.crawl)];
            while (portalQueue.length && portalSeen.size < maxPages) {
                const p = portalQueue.shift();
                if (!portalSeen.has(p)) await visit(portal, 'portal', p, portalQueue, portalSeen, portalOnly);
            }
            for (const form of (config.errorForms || []).filter((f) => f.portal)) await errorForm(portal, form);
        }
        await portalContext.close();
    }

    // Signed in
    const context = await browser.newContext({ viewport: MOBILE });
    const page = await context.newPage();
    for (const form of (config.errorForms || []).filter((f) => f.beforeSignIn)) await errorForm(page, form);
    await signIn(page);
    const queue = (config.startPaths || ['/dashboard']).map(resolve);
    const seen = new Set();
    while (queue.length && seen.size < maxPages) {
        const p = queue.shift();
        if (seen.has(p)) continue;
        await visit(page, 'signed-in', p, queue, seen);
    }
    for (const form of (config.errorForms || []).filter((f) => f.signedIn)) await errorForm(page, form);
    await context.close();
} finally {
    await browser.close();
}

// Report
const failed = results.filter((r) => r.problems.length);
const lines = [
    `# Browser pass (S-T08) at 360 px`,
    '',
    `${results.length} checks, ${failed.length} with problems. Base URL ${BASE}.`,
    '',
    '| Page | Signed in | Tab stops reached | Result |',
    '| --- | --- | --- | --- |',
    ...results.map((r) => `| \`${r.path}\`${r.phase.startsWith('error') ? ` (${r.phase})` : ''} | ${r.signedIn ? 'yes' : 'no'} | ${r.focusCount} of ${r.controlCount} | ${r.problems.length ? 'Problems' : 'Pass'} |`),
    '',
];
for (const r of failed) {
    lines.push(`## ${r.path} (${r.phase})`, '', ...r.problems.map((p) => `- ${p}`), '');
}
const errorLines = results.filter((r) => r.errors).flatMap((r) => [`- ${r.phase}: ${r.errors.join(' / ')}`]);
if (errorLines.length) lines.push('## Error messages seen', '', ...errorLines, '');
writeFileSync(join(OUT, 'report.md'), lines.join('\n'));
writeFileSync(join(OUT, 'report.json'), JSON.stringify(results, null, 2));
console.log(lines.join('\n'));
process.exit(failed.length ? 1 : 0);
