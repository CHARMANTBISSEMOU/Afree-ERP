// Against a fresh disposable installation only. See docs/recette-priorites.md.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = new URL(process.env.ERP_URL);
assert.equal(base.hostname, '127.0.0.1');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1');

(async () => {
  const browser = await chromium.launch(process.env.ERP_CHROMIUM ? { executablePath: process.env.ERP_CHROMIUM } : {});
  try {
    const page = await browser.newPage({
      baseURL: base.toString(),
      viewport: { width: process.env.ERP_MOBILE === '1' ? 412 : 1280, height: 850 },
    });
    page.setDefaultTimeout(9000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const csrf = () => page.locator('input[name="_token"]').first().inputValue();
    const json = async (path, data, method = 'POST', code = 201) => {
      const res = await page.request.fetch(path, {
        method, data, maxRedirects: 0, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': await csrf() },
      });
      assert.equal(res.status(), code, path + ' : ' + await res.text());
      return res.json();
    };
    const button = (name) => page.getByRole('button', { name, exact: true });
    const link = (name) => page.getByRole('link', { name, exact: true });
    const visible = (text) => page.getByText(text, { exact: false }).first().waitFor();
    await page.goto('/premier-demarrage');
    assert.match(page.url(), /\/premier-demarrage$/);
    const setup = await page.request.post('/premier-demarrage', { form: {
      _token: await csrf(), workspace: 'dorf-parcours', name: 'Dorf Super', email: 'parcours@example.invalid',
      password: 'recette-jetable', password_confirmation: 'recette-jetable',
    }, maxRedirects: 0 });
    assert.match(setup.headers().location ?? '', /\/accueil$/);
    await page.goto('/accueil');
    for (const id of ['afree_partners','afree_catalog','afree_stock','afree_purchases','afree_sales','afree_billing']) {
      const installed = await page.request.post('/modules/' + id + '/installer', { form: { _token: await csrf() }, maxRedirects: 0 });
      assert.match(installed.headers().location ?? '', /\/prete$/, id);
    }
    await json('/api/v1/org/profile', {
      raison_sociale: 'Dorf Super', numero_identification: 'NIU-DORF', adresse: 'Rue de la Recette',
      ville: 'Douala', pays: 'Cameroun', devise: 'XAF',
    }, 'PUT', 200);
    const unit = await json('/api/v1/catalog/units', { code: 'SAC', name: 'Sac' });
    const item = await json('/api/v1/catalog/products', {
      sku: 'RIZ-DORF', name: 'Riz Dorf Super', type: 'stockable', unit_id: unit.id, standard_price: '5000', currency: 'XAF',
    });

    const supplier = (await json('/espace/afree_partners/fournisseurs', { name: 'Maison du riz', kind: 'company', is_supplier: true })).data;
    const createUrl = '/espace/afree_purchase/commandes/creer';
    await page.goto(createUrl);
    const rows = page.locator('[data-purchase-line]');
    assert.equal(await rows.count(), 1);
    await page.locator('#supplier_id').selectOption(supplier.id);
    await rows.first().locator('[data-purchase-article]').selectOption(item.id);
    const qty = row => row.locator('input[name$="[ordered_qty]"]');
    const price = row => row.locator('input[name$="[negotiated_unit_price]"]');
    const tax = row => row.locator('input[name$="[tax_rate]"]');
    await qty(rows.first()).fill('2,5');
    await price(rows.first()).fill('3500');
    await tax(rows.first()).fill('19.25');
    for (let i = 1; i < 6; i++) {
      await button('Ajouter un autre produit').click();
      assert.equal(await rows.count(), i + 1);
      assert.equal(await rows.nth(i).locator('[data-purchase-article]').inputValue(), '');
      await rows.nth(i).locator('[data-purchase-article]').selectOption(item.id);
      await qty(rows.nth(i)).fill('1');
      await price(rows.nth(i)).fill('100');
    }
    await button('Ajouter un autre produit').click();
    await button('Retirer le produit 7').click();
    assert.equal(await rows.count(), 6);
    await rows.last().getByRole('button', { name: 'Créer un article', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Créer un article stockable' });
    await dialog.getByLabel('Nom de l’article').fill('Article acheté en cours de saisie');
    await dialog.getByLabel('Référence interne').fill('ACHAT-DIRECT');
    await dialog.getByRole('combobox').selectOption(unit.id);
    await dialog.getByRole('button', { name: 'Créer et sélectionner' }).click();
    await dialog.waitFor({ state:'hidden' });
    const direct = await rows.last().locator('[data-purchase-article]').inputValue();
    assert.notEqual(direct, item.id);
    await button('Ajouter un autre produit').click();
    assert.equal(await rows.last().locator('option[value="' + direct + '"]').count(), 1);
    await button('Retirer le produit 7').click();

    for (const [field, value] of [[qty(rows.first()), '2,5'], [price(rows.first()), '3500'], [tax(rows.first()), '19.25']]) {
      await field.scrollIntoViewIfNeeded();
      await field.focus();
      await field.hover();
      const before = await page.evaluate(() => scrollY);
      await page.mouse.wheel(0, 240);
      await page.waitForFunction(y => scrollY > y, before);
      assert.equal(await field.inputValue(), value);
      assert.ok(await field.evaluate(el => document.activeElement === el));
    }

    await qty(rows.last()).fill('0');
    await button('Enregistrer le brouillon').click();
    await visible('La quantité commandée doit être strictement positive.');
    assert.equal(await rows.count(), 6);
    assert.equal(await rows.last().locator('[data-purchase-article]').inputValue(), direct);
    assert.equal(await qty(rows.first()).inputValue(), '2,5');
    assert.equal(await tax(rows.first()).inputValue(), '19.25');
    await qty(rows.last()).fill('1');
    await button('Enregistrer le brouillon').click();
    await page.waitForURL(/\/commandes$/);
    await page.locator('.purchase-orders-table').getByRole('link', {name:/Consulter la commande/}).click();
    const table = page.getByRole('table').first();
    assert.equal(await table.locator('tbody tr').count(), 6);
    assert.match(await table.locator('tbody').innerText(), /ACHAT-DIRECT/);
    assert.deepEqual(errors, []);
    console.log('Commande : molette sans modifier la saisie, ajout/retrait, création Catalogue en ligne, six produits conservés après erreur et enregistrés.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
