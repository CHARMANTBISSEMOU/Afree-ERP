// Only for a fresh disposable instance. The separate invoice-camera test exercises the live decoder.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = new URL(process.env.ERP_URL);
assert.equal(base.hostname, '127.0.0.1');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1');

(async () => {
    const browser = await chromium.launch(process.env.ERP_CHROMIUM ? { executablePath: process.env.ERP_CHROMIUM } : {});
    const width = process.env.ERP_MOBILE === '1' ? 412 : 1280;
    try {
        const page = await browser.newPage({ baseURL: base.toString(), viewport: { width, height: 850 } });
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.setDefaultTimeout(12000);
        const button = name => page.getByRole('button', { name, exact: true });
        const csrf = () => page.locator('input[name="_token"]').first().inputValue();
        const json = async (path, data, method = 'POST', code = 201) => {
            const r = await page.request.fetch(path, { method, data, maxRedirects: 0,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': await csrf() },
            });
            assert.equal(r.status(), code, path + ': ' + await r.text());
            return r.json();
        };
        await page.goto('/premier-demarrage');
        const setup = await page.request.post('/premier-demarrage', { form: {
            _token: await csrf(), workspace: 'dorf-caisse', name: 'Dorf Super', email: 'caisse@example.invalid',
            password: 'recette-jetable', password_confirmation: 'recette-jetable',
        }, maxRedirects: 0 });
        assert.match(setup.headers().location ?? '', /\/accueil$/);
        await page.goto('/accueil');
        for (const id of ['afree_partners', 'afree_catalog', 'afree_stock', 'afree_purchases', 'afree_sales', 'afree_billing']) {
            const r = await page.request.post('/modules/' + id + '/installer', { form: { _token: await csrf() }, maxRedirects: 0 });
            assert.match(r.headers().location ?? '', /\/prete$/, id);
        }
        await json('/api/v1/org/profile', { raison_sociale: 'Dorf Super', adresse: 'Rue de la Recette', devise: 'XAF' }, 'PUT', 200);
        const unit = await json('/api/v1/catalog/units', { code: 'UN', name: 'Unité' });
        const cereal = await json('/api/v1/catalog/categories', { name: 'Céréales' });
        const house = await json('/api/v1/catalog/categories', { name: 'Maison' });
        const names = ['Riz Dorf', 'Maïs Dorf', 'Pâtes Dorf', 'Savon Dorf', 'Éponge Dorf', 'Balai Dorf'];
        let rice;
        for (const [i, name] of names.entries()) {
            const p = await json('/api/v1/catalog/products', {
                sku: 'DORF-' + i, name, type: 'stockable', unit_id: unit.id, category_id: (i < 3 ? cereal : house).id,
                standard_price: i === 0 ? '3500' : '1000', currency: 'XAF',
            });
            if (i === 0) rice = p;
        }
        const customer = (await json('/espace/afree_partners/clients', { name: 'Maison du Lac', kind: 'company', is_customer: true })).data;

        const enter = async () => {
            await page.goto('/espace/afree_billing/creer-facture');
            await page.getByRole('heading', { name: 'Nouvelle facture' }).waitFor();
            await button('Ajouter Riz Dorf').waitFor();
            await button('Scanner avec la caméra').waitFor();
            assert.equal(await page.locator('[data-pos-form] input[type=file]').count(), 0);
            assert.equal(await page.locator('[data-pos-form] input[name$="[unit_price]"]:not([type=hidden])').count(), 0);
            assert.equal(await page.locator('#customer_id').inputValue(), 'passage');
        };
        const cart = page.locator('[data-pos-cart]');
        const total = () => page.locator('[data-pos-total]').innerText();
        const lines = () => cart.locator('li').count();
        await enter();
        await button('Céréales').click();
        await page.waitForFunction(() => document.querySelectorAll('[data-pos-products] li').length === 3);
        assert.equal(await button('Ajouter Savon Dorf').count(), 0);
        assert.equal(await button('Céréales').getAttribute('aria-pressed'), 'true');
        await button('Ajouter Riz Dorf').click();
        assert.match(await total(), /3\s+500/);
        await button('Ajouter Riz Dorf').click();
        assert.equal(await lines(), 1);
        const riceQty = page.getByRole('textbox', { name: 'Quantité de Riz Dorf', exact: true });
        assert.equal(await riceQty.inputValue(), '2');
        assert.match(await total(), /7\s+000/);
        await riceQty.fill('2,5');
        assert.match(await total(), /8\s+750/);
        await riceQty.fill('0');
        assert.equal(await button('Enregistrer le brouillon').isDisabled(), true);
        await riceQty.fill('2');
        await button('Ajouter Maïs Dorf').click();
        await button('Ajouter Pâtes Dorf').click();
        await button('Maison').click();
        await button('Ajouter Savon Dorf').waitFor();
        assert.equal(await button('Ajouter Riz Dorf').count(), 0);
        for (const name of names.slice(3)) await button('Ajouter ' + name).click();
        assert.equal(await lines(), 6);
        assert.match(await total(), /12\s+000/);
        await button('Retirer Balai Dorf du panier').click();
        assert.match(await total(), /11\s+000/);
        await button('Ajouter Balai Dorf').click();
        assert.equal(await lines(), 6);
        assert.match(await total(), /12\s+000/);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
        await page.screenshot({ path: '/tmp/afree-caisse-' + width + '.png', fullPage: true });
        await button('Enregistrer le brouillon').click();
        await page.waitForURL(/\/factures\/[0-9a-f-]+$/i);
        await page.getByText('Client de passage', { exact: false }).first().waitFor();
        for (const name of names) assert.equal(await page.getByText(name, { exact: true }).count(), 1);
        await button('Émettre la facture').click();
        await page.getByRole('region', { name: 'État et prochaine étape' }).getByRole('link', { name: 'Enregistrer un paiement', exact: true }).click();
        await page.locator('#amount').fill('12000');
        await page.locator('.bl-alloc-input').first().fill('12000');
        await button('Enregistrer le paiement').click();
        await page.waitForURL(/\/paiements(?:\/[^/]+)?(?:\?.*)?$/);

        await enter();
        await page.locator('#customer_id').selectOption(customer.id);
        await button('Ajouter Riz Dorf').click();
        assert.match(await total(), /3\s+500/);
        await json('/api/v1/catalog/products/' + rice.id, { standard_price: '3600' }, 'PATCH', 200);
        await button('Enregistrer le brouillon').click();
        await page.getByRole('alert').getByText(/Le brouillon n’a pas été enregistré/).waitFor();
        assert.equal(await page.locator('#customer_id').inputValue(), customer.id);
        assert.equal(await lines(), 1);
        assert.match(await total(), /3\s+600/);
        await button('Enregistrer le brouillon').click();
        await page.waitForURL(/\/factures\/[0-9a-f-]+$/i);
        await page.getByText('Client : Maison du Lac', { exact: true }).first().waitFor();
        assert.deepEqual(errors, []);
        console.log('Caisse ' + width + ' px : catégories, 6 articles, quantités et TTC exacts, tarif Catalogue non modifiable, contrôle de changement de prix et règlement.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
