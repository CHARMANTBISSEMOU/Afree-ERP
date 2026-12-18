/**
 * Browser smoke test. Run only against a disposable, empty ERP on localhost:
 * ERP_TEST_ALLOW_SETUP=1 ERP_URL=http://127.0.0.1:8787 node tests/browser/home-guide.cjs
 * Needs Playwright with Chromium in your test environment (not needed by Afree-ERP).
 */
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

const baseURL = process.env.ERP_URL;
const url = new URL(baseURL);
assert.ok(['127.0.0.1', 'localhost'].includes(url.hostname), 'Use localhost for this test.');
assert.equal(process.env.ERP_TEST_ALLOW_SETUP, '1', 'Use a disposable, empty test database.');

const carousel = '[data-home-carousel]';
const active = '[data-workflow][data-carousel-current="true"]';
const controls = '[data-carousel-navigation]';
const expectedActions = {
    product: '/espace/afree_catalog/nouveau-produit',
    stock: '/espace/afree_inventory/entrees/nouvelle',
    quote: '/espace/afree_sales/devis/nouveau',
};

async function setup(page) {
    const initial = await page.goto('/premier-demarrage');
    assert.equal(initial.status(), 200);
    assert.match(page.url(), /\/premier-demarrage$/);
    const token = () => page.locator('input[name="_token"]').first().inputValue();
    const start = await page.request.post('/premier-demarrage', {form: {
        _token: await token(), workspace: 'guide-dorf', name: 'Dorf Super',
        email: 'guide-dorf@example.invalid', password: 'mot-de-passe-fictif',
        password_confirmation: 'mot-de-passe-fictif',
    }, maxRedirects: 0});
    assert.equal(start.status(), 302);
    await page.goto('/accueil');
    const csrf = await token();
    assert.equal(await page.locator('[data-home-action]').count(), 0);
    for (const module of ['afree_partners', 'afree_catalog', 'afree_stock', 'afree_sales']) {
        const reply = await page.request.post(`/modules/${module}/installer`, {
            form: {_token: csrf}, maxRedirects: 0,
        });
        assert.equal(reply.status(), 302, module);
        assert.match(reply.headers().location, /prete$/, module);
    }
}

async function goHome(page) {
    assert.equal((await page.goto('/accueil')).status(), 200);
    await page.locator(controls).scrollIntoViewIfNeeded();
    await page.waitForFunction(selector => {
        const node = document.querySelector(selector);
        return node && !node.hidden;
    }, controls);
}

const current = page => page.locator(active).getAttribute('data-workflow');

async function assertActions(page) {
    const actions = await page.locator('[data-home-action]').evaluateAll(nodes =>
        Object.fromEntries(nodes.map(a => [a.dataset.homeAction, new URL(a.href).pathname])),
    );
    assert.deepEqual(actions, expectedActions);
    for (const href of Object.values(actions)) {
        assert.equal((await page.request.get(href, {maxRedirects: 0})).status(), 200, href);
    }
}

(async () => {
    const browser = await chromium.launch({
        ...(process.env.ERP_CHROMIUM ? {executablePath: process.env.ERP_CHROMIUM} : {}),
    });
    try {
        const desktop = await browser.newPage({baseURL, viewport: {width: 1200, height: 900}});
        const errors = [];
        desktop.on('pageerror', error => errors.push(error.message));
        await setup(desktop);
        await goHome(desktop);
        await assertActions(desktop);
        const first = await current(desktop);
        await desktop.waitForFunction(({active, first}) =>
            document.querySelector(active)?.dataset.workflow !== first, {active, first}, {timeout: 7000});
        const second = await current(desktop);
        const helpText = desktop.locator(active).locator('[data-workflow-help-text]');
        await desktop.locator(active).locator('h3').hover();
        assert.ok(await helpText.evaluate(text => text.hidden));
        await desktop.waitForFunction(selector => !document.querySelector(selector)?.hidden, `${active} [data-workflow-help-text]`);
        await desktop.waitForTimeout(3100);
        assert.equal(await current(desktop), second, 'Hover must pause the current slide.');
        await desktop.mouse.move(0, 0);
        await desktop.waitForFunction(({active, second}) =>
            document.querySelector(active)?.dataset.workflow !== second, {active, second}, {timeout: 6500});
        assert.equal(await desktop.locator('[data-carousel-pause]').count(), 0);
        await desktop.getByRole('button', {name: 'Parcours suivant'}).click();
        const afterClick = await current(desktop);
        await desktop.mouse.move(0, 0);
        await desktop.waitForFunction(({active, afterClick}) =>
            document.querySelector(active)?.dataset.workflow !== afterClick, {active, afterClick}, {timeout: 6500});
        const prev = await current(desktop);
        await desktop.getByRole('button', {name: 'Parcours précédent'}).focus();
        await desktop.keyboard.press('Tab');
        await desktop.waitForTimeout(3200);
        assert.equal(await current(desktop), prev, 'Keyboard focus must pause rotation.');
        await desktop.getByRole('heading', {name: 'Parcours de travail'}).evaluate(node => {
            node.tabIndex = -1;
            node.focus();
        });
        await desktop.locator('[data-home-action="product"]').focus();
        await desktop.waitForFunction(({active, prev}) =>
            document.querySelector(active)?.dataset.workflow !== prev, {active, prev}, {timeout: 6500});
        assert.deepEqual(await desktop.locator('[data-home-action]').evaluateAll(nodes => nodes.map(n => n.dataset.homeAction)), ['product', 'stock', 'quote']);
        await desktop.getByRole('button', {name: 'Tous les parcours'}).click();
        assert.ok(await desktop.locator('[data-workflow="approvisionnement"]').getByRole('link', {name: 'Stock disponible'}).isVisible());
        assert.ok(await desktop.locator('[data-workflow="vente"]').getByRole('link', {name: 'Devis', exact: true}).isVisible());
        assert.equal(await desktop.locator('[data-workflow][aria-hidden="true"]').count(), 0);

        const storageState = await desktop.context().storageState();
        const mobile = await browser.newPage({
            baseURL, viewport: {width: 412, height: 866}, hasTouch: true,
            reducedMotion: 'reduce', storageState,
        });
        mobile.on('pageerror', error => errors.push(error.message));
        await goHome(mobile);
        await assertActions(mobile);
        const mobileIndex = await current(mobile);
        const nav = mobile.getByRole('navigation', {name: 'Navigation principale'});
        const menu = mobile.getByRole('button', {name: 'Ouvrir le menu'});
        assert.equal(await nav.count(), 0, 'Initial mobile home must not force scrolling past the full menu.');
        await menu.tap();
        assert.equal(await nav.count(), 1);
        await mobile.getByRole('button', {name: 'Fermer le menu'}).tap();
        assert.equal(await nav.count(), 0);
        assert.equal(await mobile.locator('[data-carousel-pause]').isVisible(), false);
        await mobile.waitForTimeout(3300);
        assert.equal(await current(mobile), mobileIndex, 'Reduced motion must disable rotation.');
        await mobile.getByRole('button', {name: 'Parcours suivant'}).tap();
        assert.notEqual(await current(mobile), mobileIndex);
        const details = mobile.locator(active).locator('[data-workflow-help-text]');
        await mobile.locator(active).getByRole('button', {name: 'À quoi ça sert ?'}).tap();
        assert.ok(await details.isVisible());
        assert.equal(await mobile.locator(carousel).evaluate(node => node.scrollWidth <= node.clientWidth + 1), true);

        const noJS = await browser.newPage({baseURL, javaScriptEnabled: false, storageState});
        await noJS.goto('/accueil');
        assert.equal(await noJS.locator('[data-workflow][aria-hidden]').count(), 0);
        assert.ok(await noJS.locator('[data-workflow="approvisionnement"]').getByRole('link', {name: 'Stock disponible'}).isVisible());
        await noJS.locator('[data-workflow="vente"] img').evaluate(image => image.decode());
        assert.deepEqual(await noJS.locator('[data-workflow="vente"] img').evaluate(image =>
            [image.naturalWidth, image.naturalHeight]), [544, 306]);
        assert.deepEqual(errors, []);
        if (process.env.ERP_HOME_SCREENSHOT) {
            await desktop.evaluate(() => window.scrollTo(0, 0));
            await desktop.screenshot({path: process.env.ERP_HOME_SCREENSHOT, fullPage: true});
        }
        console.log('Accueil vérifié dans Chromium : formulaires, défilement, survol, clavier, mobile, mouvement réduit et accès aux liens sans JavaScript.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
