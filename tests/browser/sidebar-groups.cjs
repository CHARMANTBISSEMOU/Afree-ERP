// Against a fresh disposable ERP, using Playwright and Chromium.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = new URL(process.env.ERP_URL);
assert.equal(base.hostname, '127.0.0.1');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1');

(async () => {
    const browser = await chromium.launch(process.env.ERP_CHROMIUM ? { executablePath: process.env.ERP_CHROMIUM } : {});
    try {
        const page = await browser.newPage({ baseURL: base.toString(), viewport: { width: 1280, height: 850 } });
        page.setDefaultTimeout(9000);
        await page.goto('/premier-demarrage');
        const csrf = () => page.locator('input[name="_token"]').first().inputValue();
        const setup = await page.request.post('/premier-demarrage', { form: {
            _token: await csrf(), workspace: 'dorf-menu', name: 'Dorf Super', email: 'menu@example.invalid',
            password: 'recette-jetable', password_confirmation: 'recette-jetable',
        }, maxRedirects: 0 });
        assert.match(setup.headers().location ?? '', /\/accueil$/);
        await page.goto('/accueil');
        for (const id of ['afree_partners', 'afree_catalog', 'afree_stock', 'afree_purchases', 'afree_sales', 'afree_billing', 'afree_hr']) {
            const installed = await page.request.post('/modules/' + id + '/installer', { form: { _token: await csrf() }, maxRedirects: 0 });
            assert.match(installed.headers().location ?? '', /\/prete$/, id);
        }
        await page.goto('/accueil');
        const nav = page.getByRole('navigation', { name: 'Navigation principale' });
        const purchases = nav.locator('[data-nav-section="achats-stocks"]');
        const stockMenu = purchases.locator('[data-nav-module="afree_inventory"]');
        const purchasesMenu = purchases.locator('[data-nav-module="afree_purchase"]');
        const finance = nav.locator('[data-nav-section="ventes-finances"]');
        const team = nav.locator('[data-nav-section="equipe"]');
        const clients = nav.locator('[data-nav-section="relation-client"]');
        const summary = disclosure => disclosure.locator(':scope > summary');
        const open = disclosure => disclosure.evaluate(el => el.open);
        for (const group of [purchases, finance, team, clients]) assert.equal(await open(group), false);
        const photos = nav.locator('img.afree-photo-icon');
        assert.ok(await photos.count() > 8, 'The sidebar keeps photographic thumbnails in groups and tabs.');
        await page.waitForFunction(() => {
            const images = Array.from(document.querySelectorAll('#afree-primary-navigation img.afree-photo-icon'));
            return images.length > 8 && images.every(image => image.complete && image.naturalWidth >= 96);
        });
        const overviewPhoto = nav.locator('.overview img');
        assert.equal(await overviewPhoto.evaluate(image => image.getBoundingClientRect().width), 29);
        assert.equal(await summary(purchases).locator('img').evaluate(image => image.getBoundingClientRect().width), 26);
        assert.equal(await nav.locator('[data-ui-menu="inventory.stock"]').count(), 1);
        assert.equal(await nav.locator('a[href$="/disponibilites"]').count(), 0, 'Old stock alias duplicates the real route.');
        assert.equal(await nav.locator('a[href$="/commandes-fournisseurs"]').count(), 0, 'Old purchase alias duplicates the real route.');
        await summary(purchases).focus();
        await page.keyboard.press('Enter');
        assert.equal(await open(purchases), true);
        assert.equal(await open(stockMenu), false);
        assert.equal(await open(purchasesMenu), false);
        await summary(stockMenu).focus();
        await page.keyboard.press('Space');
        assert.equal(await open(stockMenu), true);
        const stockLink = stockMenu.getByRole('link', { name: 'Stock disponible', exact: true });
        assert.equal(await stockLink.locator('img').evaluate(image => image.getBoundingClientRect().width), 24);
        await stockLink.click();
        await page.waitForURL(/\/afree_inventory\/niveaux$/);
        assert.equal(await open(purchases), true);
        assert.equal(await open(stockMenu), true);
        assert.equal(await open(purchasesMenu), false);
        assert.equal(await open(finance), false);
        assert.equal(await stockMenu.getByRole('link', { name: 'Stock disponible', exact: true }).getAttribute('aria-current'), 'page');
        await summary(stockMenu).click();
        assert.equal(await open(stockMenu), false);
        await summary(purchasesMenu).click();
        await purchasesMenu.getByRole('link', { name: 'Commandes fournisseurs', exact: true }).click();
        await page.waitForURL(/\/afree_purchase\/commandes$/);
        assert.equal(await open(purchasesMenu), true);
        assert.equal(await open(stockMenu), false);
        await purchasesMenu.getByRole('link', { name: 'Réceptions', exact: true }).click();
        await page.waitForURL(/\/afree_purchase\/receptions$/);
        assert.equal(await open(purchasesMenu), true);

        const mobile = await browser.newPage({
            baseURL: base.toString(), storageState: await page.context().storageState(),
            viewport: { width: 412, height: 850 }, isMobile: true, hasTouch: true,
        });
        mobile.setDefaultTimeout(9000);
        await mobile.goto('/accueil');
        const mobileNav = mobile.getByRole('navigation', { name: 'Navigation principale' });
        await mobile.getByRole('button', { name: 'Ouvrir le menu' }).tap();
        const mobileClients = mobileNav.locator('[data-nav-section="relation-client"]');
        await summary(mobileClients).tap();
        await mobileClients.getByRole('link', { name: 'Clients', exact: true }).tap();
        await mobile.waitForURL(/\/afree_partners\/clients$/);
        assert.equal(await open(mobileClients), true);
        assert.equal(await mobile.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await mobile.close();

        const noJs = await browser.newPage({
            baseURL: base.toString(), storageState: await page.context().storageState(), javaScriptEnabled: false,
        });
        noJs.setDefaultTimeout(9000);
        await noJs.goto('/accueil');
        const noJsClients = noJs.getByRole('navigation', { name: 'Navigation principale' }).locator('[data-nav-section="relation-client"]');
        await summary(noJsClients).click();
        await noJsClients.getByRole('link', { name: 'Clients', exact: true }).click();
        await noJs.waitForURL(/\/afree_partners\/clients$/);
        console.log('Sidebar: grouped modules, unique destinations, loaded photographic thumbnails, keyboard, touch and no-JS navigation all passed.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
