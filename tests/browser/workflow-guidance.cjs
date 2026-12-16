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
    const warehouse = (await json('/api/v1/inventory/warehouses', { code: 'DEPOT', name: 'Dépôt Dorf Super', is_default: true })).data;
    const supplier = (await json('/espace/afree_partners/fournisseurs', { name: 'Maison du riz', kind: 'company', is_supplier: true })).data;
    const customer = (await json('/espace/afree_partners/clients', { name: 'Résidence Dorf', kind: 'company', is_customer: true })).data;
    const purchase = (await json('/api/v1/purchase/orders', {
      supplier_id: supplier.id, expected_delivery_date: new Date().toISOString().slice(0, 10),
      lines: [{ product_id: item.id, ordered_qty: '12', negotiated_unit_price: '3500' }],
    })).data;
    await page.goto('/espace/afree_purchase/commandes/' + purchase.id);
    await page.getByRole('region', { name: 'Suite de la commande' }).waitFor();
    await button('Soumettre à validation').click();
    if (process.env.ERP_CHECK_PRIORITIES === '1') {
      const purchaseUrl = page.url();
      await page.goto('/accueil');
      const priorities = page.getByRole('region', { name: 'À traiter maintenant' });
      await priorities.getByRole('link', { name: 'Ouvrir les réceptions', exact: true }).click();
      await page.waitForURL(/\/receptions(?:\?.*)?$/);
      assert.equal((await page.request.get(page.url())).status(), 200);
      await page.goto(purchaseUrl);
    }
    await link('Enregistrer une réception').click();
    assert.equal(new URL(page.url()).hash, '#purchase-receive');
    await page.locator('[name=warehouse_id]').selectOption(warehouse.id);
    await page.getByLabel('Quantité reçue').fill('8');
    await button('Valider la réception et mettre à jour le stock').click();
    await link('Enregistrer la prochaine réception').click();
    await page.getByLabel('Quantité reçue').fill('4');
    await button('Valider la réception et mettre à jour le stock').click();
    await visible('Toutes les quantités ont été reçues');
    assert.equal(await link('Enregistrer une réception').count(), 0);
    await link('Voir les réceptions et leurs mouvements de stock').click();
    await link('Voir le mouvement de stock').first().click();
    await page.waitForURL(/\/mouvements\?/);

    await page.goto('/accueil');
    if (process.env.ERP_CHECK_PRIORITIES === '1') {
      assert.equal(await page.locator('[data-home-priority="pending-receipts"]').count(), 0);
    }
    await link('Créer un devis').click();
    await page.locator('#quote-client').selectOption(customer.id);
    await page.locator('[data-product-select]').first().selectOption(item.id);
    await page.locator('[name="lines[0][quantity]"]').fill('10');
    await button('Enregistrer le brouillon').click();
    await visible('n’envoie aucun e-mail');
    const quoteUrl = page.url();
    await button('Marquer comme envoyé').click();
    await visible('Attendez la réponse du client');
    await button('Accepter').click();
    await button('Créer la commande').click();
    await page.getByRole('heading', { name: 'Suite de la commande' }).waitFor();
    const orderUrl = page.url();
    await page.goto(quoteUrl);
    const openOrder = page.getByRole('link', { name: /Ouvrir la commande/ });
    assert.equal(new URL(await openOrder.getAttribute('href'), base).toString(), orderUrl);
    await openOrder.click();
    await button('Valider et réserver le stock').click();
    await link('Préparer la livraison').click();
    await page.locator('[name^="quantities["]').first().fill('10');
    await button('Enregistrer le bon de livraison').click();
    await visible('Cette livraison a créé un brouillon');
    await link('Ouvrir le brouillon de facture').click();
    await visible('Ce brouillon n’a pas de numéro définitif');
    const invoiceUrl = page.url();
    await button('Émettre la facture').click();
    await visible('Reste à payer');
    await page.getByRole('region', { name: 'État et prochaine étape' }).getByRole('link', { name: 'Enregistrer un paiement', exact: true }).click();
    assert.equal(await page.locator('#customer_id').inputValue(), customer.id);
    assert.ok(await page.locator('tr[data-invoice-id]').count());
    const pay = async amount => {
      await page.locator('#amount').fill(amount);
      await page.locator('.bl-inv-id-input').first().locator('xpath=../..').locator('.bl-alloc-input').fill(amount);
      const response = page.waitForResponse(res => res.request().method() === 'POST' && res.url().endsWith('/afree_billing/paiements'));
      await button('Enregistrer le paiement').click();
      assert.equal((await response).status(), 302);
      await page.waitForURL(/\/paiements(?:\/[^/]+)?(?:\?.*)?$/);
      await page.goto(invoiceUrl);
    };
    await pay('20000');
    assert.match(await page.getByRole('region', { name: 'État et prochaine étape' }).innerText(), /30\s+000/);
    await page.getByRole('region', { name: 'État et prochaine étape' }).getByRole('link', { name: 'Enregistrer un paiement', exact: true }).click();
    await pay('30000');
    await visible('Aucun paiement supplémentaire n’est attendu');
    assert.equal(await page.getByRole('region', { name: 'État et prochaine étape' })
      .getByRole('link', { name: 'Enregistrer un paiement', exact: true }).count(), 0);
    assert.deepEqual(errors, []);
    console.log('Navigateur : réceptions 8 + 4, devis → commande → bon → facture → règlements de 20 000 et 30 000 FCFA.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
