// Quote creation and editing, on a disposable installation only.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = new URL(process.env.ERP_URL);
assert.equal(base.hostname, '127.0.0.1');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1');

(async () => {
  const browser = await chromium.launch(process.env.ERP_CHROMIUM ? { executablePath: process.env.ERP_CHROMIUM } : {});
  try {
    const page = await browser.newPage({ baseURL: base.toString(),
      viewport: { width: process.env.ERP_MOBILE === '1' ? 412 : 1280, height: 850 } });
    page.setDefaultTimeout(10000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const csrf = () => page.locator('input[name="_token"]').first().inputValue();
    const json = async (path, data) => {
      const res = await page.request.post(path, {
        data, maxRedirects: 0, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': await csrf() },
      });
      assert.equal(res.status(), 201, path + ' : ' + await res.text());
      return res.json();
    };
    await page.goto('/premier-demarrage');
    const setup = await page.request.post('/premier-demarrage', { form: {
      _token: await csrf(), workspace: 'dorf-devis', name: 'Dorf Super', email: 'devis@example.invalid',
      password: 'recette-jetable', password_confirmation: 'recette-jetable',
    }, maxRedirects: 0 });
    assert.match(setup.headers().location ?? '', /\/accueil$/);
    await page.goto('/accueil');
    for (const id of ['afree_partners', 'afree_catalog', 'afree_stock', 'afree_purchases', 'afree_sales']) {
      const installed = await page.request.post('/modules/' + id + '/installer', { form: { _token: await csrf() }, maxRedirects: 0 });
      assert.match(installed.headers().location ?? '', /\/prete$/, id);
    }
    const unit = await json('/api/v1/catalog/units', { code: 'PC', name: 'Pièce' });
    const item = await json('/api/v1/catalog/products', {
      sku: 'BIC', name: 'BIC bleu', type: 'stockable', unit_id: unit.id, standard_price: '0', currency: 'XAF',
    });
    const alternate = await json('/api/v1/catalog/products', {
      sku: 'CRAYON', name: 'Crayon', type: 'stockable', unit_id: unit.id, standard_price: '50', currency: 'XAF',
    });
    const customer = (await json('/espace/afree_partners/clients', { name: 'Auberge Nuit de Jasmin', kind: 'company', is_customer: true })).data;
    await page.goto('/espace/afree_sales/devis/nouveau');
    await page.locator('#quote-client').selectOption(customer.id);
    const rows = page.locator('#quote-lines > fieldset');
    const product = row => row.locator('[data-product-select]');
    const price = row => row.locator('[data-unit-price]');
    await product(rows.first()).selectOption(item.id);
    await rows.first().locator('input[name$="[quantity]"]').fill('1000');
    await price(rows.first()).fill('150');
    const add = page.getByRole('button', { name: 'Ajouter un article', exact: true });
    await add.click();
    await product(rows.last()).selectOption(alternate.id);
    assert.equal(await price(rows.last()).inputValue(), '');
    await page.getByRole('button', { name: 'Enregistrer le brouillon' }).click();
    await page.waitForURL(/\/devis\/[a-f0-9-]+$/);
    assert.match(await page.locator('.quote-totals').innerText(), /150050 XAF/);
    assert.ok(await page.getByRole('button', { name: 'Marquer comme envoyé' }).isVisible());
    assert.equal(await page.locator('.quote-header').getByRole('link', { name: 'Modifier' }).count(), 1);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);

    await page.getByRole('link', { name: 'Modifier', exact: true }).click();
    assert.equal(await price(rows.first()).inputValue(), '150');
    await product(rows.first()).selectOption(alternate.id);
    assert.equal(await price(rows.first()).inputValue(), '');
    await product(rows.first()).selectOption(item.id);
    await price(rows.first()).fill('175');
    await page.getByRole('button', { name: 'Enregistrer le brouillon' }).click();
    await page.waitForURL(/\/devis\/[a-f0-9-]+$/);
    assert.match(await page.locator('.quote-totals').innerText(), /175050 XAF/);
    assert.deepEqual(errors, []);
    console.log('Devis : prix manuel sur un article à 0, tarif catalogue en complément, prix mémorisé et modifiable, actions visibles et page sans débordement.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
