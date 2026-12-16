// Run only against a disposable local instance of Afree-ERP.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = new URL(process.env.ERP_URL);
assert.equal(base.hostname, '127.0.0.1');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1');

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.ERP_CHROMIUM || undefined });
    const path = '/espace/afree_purchase/commandes';
    try {
        const desktop = await browser.newPage({ baseURL: base.toString(), viewport: { width: 1440, height: 900 } });
        desktop.setDefaultTimeout(9000);
        const csrf = () => desktop.locator('input[name="_token"]').first().inputValue();
        await desktop.goto('/premier-demarrage');
        const start = await desktop.request.post('/premier-demarrage', { form: {
            _token: await csrf(), workspace: 'dorf-achats', name: 'Dorf Super',
            email: 'achats-layout@example.invalid', password: 'recette-jetable',
            password_confirmation: 'recette-jetable',
        }, maxRedirects: 0 });
        assert.match(start.headers().location ?? '', /\/accueil$/);
        await desktop.goto('/accueil');
        for (const id of ['afree_partners', 'afree_catalog', 'afree_stock', 'afree_purchases']) {
            const installed = await desktop.request.post('/modules/' + id + '/installer', {
                form: { _token: await csrf() }, maxRedirects: 0,
            });
            assert.match(installed.headers().location ?? '', /\/prete$/, id);
        }
        const pageUrl = new RegExp(path + '$');
        assert.equal((await desktop.goto(path)).status(), 200);
        const content = desktop.locator('.purchase-orders-page');
        assert.ok(await content.getByRole('heading', { name: 'Commandes fournisseurs', exact: true }).isVisible());
        const related = content.getByRole('navigation', { name: 'Autres activités d’achat' });
        assert.equal(await related.getByRole('link').count(), 5);
        await related.getByRole('link', { name: 'Réceptions' }).click();
        await desktop.waitForURL(/\/afree_purchase\/receptions$/);
        await desktop.goto(path);
        await content.getByRole('link', { name: 'Créer une commande' }).click();
        await desktop.waitForURL(/\/afree_purchase\/commandes\/creer$/);
        await desktop.goto(path);
        await content.getByRole('link', { name: 'Importer des commandes CSV' }).click();
        await desktop.waitForURL(/\/afree_purchase\/commandes\/importer$/);
        await desktop.goto(path);
        const download = desktop.waitForEvent('download');
        await content.getByRole('link', { name: 'Exporter les commandes CSV' }).click();
        assert.match((await download).suggestedFilename(), /\.csv$/);
        await content.locator('select[name="status"]').selectOption('draft');
        await content.getByRole('button', { name: 'Filtrer', exact: true }).click();
        await content.getByRole('heading', { name: 'Aucune commande ne correspond aux filtres' }).waitFor();
        assert.equal(new URL(desktop.url()).searchParams.get('status'), 'draft');
        await content.getByRole('link', { name: 'Effacer' }).click();
        await desktop.waitForURL(pageUrl);
        const a = await content.locator('select[name="supplier_id"]').boundingBox();
        const b = await content.locator('select[name="status"]').boundingBox();
        assert.equal(a.y, b.y);
        assert.ok(b.x > a.x + a.width);
        if (process.env.ERP_PURCHASE_SCREENSHOT) await desktop.screenshot({path: process.env.ERP_PURCHASE_SCREENSHOT, fullPage:true});

        const mobile = await browser.newPage({ baseURL: base.toString(), viewport: {width:412, height:860},
            isMobile: true, hasTouch: true, storageState: await desktop.context().storageState() });
        assert.equal((await mobile.goto(path)).status(), 200);
        assert.equal(await mobile.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        const mobileContent = mobile.locator('.purchase-orders-page');
        const am = await mobileContent.locator('select[name="supplier_id"]').boundingBox();
        const bm = await mobileContent.locator('select[name="status"]').boundingBox();
        assert.ok(bm.y > am.y);
        assert.ok(await mobileContent.getByRole('link', {name:'Créer une commande'}).isVisible());
        console.log('Commandes fournisseurs : affichage ordinateur/mobile, filtres, réception, création, import et téléchargement CSV vérifiés.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
