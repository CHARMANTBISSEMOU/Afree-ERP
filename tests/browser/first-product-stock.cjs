// Run against a fresh, disposable Afree-ERP installation only. See docs/recette-premier-produit.md.
const assert = require('node:assert/strict');
const { chromium } = require(process.env.ERP_PLAYWRIGHT || 'playwright');

const url = new URL(process.env.ERP_URL);
assert.equal(url.hostname, '127.0.0.1', 'Le test doit utiliser un serveur local de test.');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1', 'Utilisez une base jetable, jamais votre base de travail.');

(async () => {
  const browser = await chromium.launch({
    ...(process.env.ERP_CHROMIUM ? { executablePath: process.env.ERP_CHROMIUM } : {}),
  });
  try {
    const page = await browser.newPage({
      baseURL: url.toString(),
      viewport: { width: process.env.ERP_MOBILE === '1' ? 412 : 1280, height: 850 },
    });
    page.setDefaultTimeout(9000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/premier-demarrage');
    assert.match(page.url(), /\/premier-demarrage$/);
    const csrf = () => page.locator('input[name="_token"]').first().inputValue();
    const setup = await page.request.post('/premier-demarrage', { form: {
      _token: await csrf(), workspace: 'dorf-guide', name: 'Dorf Super',
      email: 'dorf-guide@example.invalid', password: 'recette-jetable-1',
      password_confirmation: 'recette-jetable-1',
    }, maxRedirects: 0 });
    assert.match(setup.headers().location ?? '', /\/accueil$/);
    await page.goto('/accueil');
    for (const extension of ['afree_catalog', 'afree_stock']) {
      const install = await page.request.post('/modules/' + extension + '/installer', {
        form: { _token: await csrf() }, maxRedirects: 0,
      });
      assert.match(install.headers().location ?? '', /\/prete$/);
    }
    await page.goto('/accueil');
    const shortcut = page.getByRole('link', { name: 'Ajouter un produit', exact: true }).first();
    if (process.env.ERP_CHECK_HOME === '1' || await shortcut.count()) await shortcut.click();
    else await page.goto('/espace/afree_catalog/nouveau-produit');
    const form = page.locator('#catalog-item-form');
    await form.getByLabel('Nom de l’article').fill('Riz Dorf Super 5 kg');
    await form.getByLabel('Référence interne').fill('GUIDE-RIZ-5');
    await form.getByRole('button', { name: 'Ajouter une unité' }).click();
    const unit = page.getByRole('dialog', { name: 'Ajouter une unité' });
    await unit.getByLabel('Nom', { exact: true }).fill('Sac');
    await unit.getByLabel('Code court').fill('SAC');
    await unit.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await unit.waitFor({ state: 'hidden' });
    assert.match(await form.locator('[name=unit_id] option:checked').textContent(), /Sac/);
    assert.equal(await form.getByLabel('Référence interne').inputValue(), 'GUIDE-RIZ-5');
    await form.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await page.getByRole('heading', { name: 'Produit enregistré' }).waitFor();
    await page.getByRole('link', { name: 'Enregistrer le stock initial', exact: true }).click();
    await page.getByRole('heading', { name: 'Enregistrer le stock initial' }).waitFor();
    const product = new URL(page.url()).searchParams.get('initial_product');
    assert.ok(product);
    const snapshot = () => page.request.get('/api/v1/inventory/stock?product=' + product, { headers: { Accept: 'application/json' } });
    assert.equal((await (await snapshot()).json()).summary.total_physical, '0.000');
    await page.getByRole('link', { name: 'Créer un entrepôt et revenir à la saisie' }).click();
    await page.getByLabel('Code *', { exact: true }).fill('DEPOT-DORF');
    await page.getByLabel('Nom *', { exact: true }).fill('Dépôt Dorf Super');
    await page.getByRole('button', { name: 'Créer l’entrepôt', exact: true }).click();
    await page.getByRole('heading', { name: 'Enregistrer le stock initial' }).waitFor();
    assert.equal(await page.locator('[name=product_id]').inputValue(), product);
    assert.equal((await (await snapshot()).json()).summary.total_physical, '0.000');
    await page.getByLabel('Quantité présente').fill('12');
    const key = await page.locator('[name=idempotency_key]').inputValue();
    const warehouse = await page.locator('[name=warehouse_id]').inputValue();
    const token = await csrf();
    await page.getByRole('button', { name: 'Confirmer le stock initial' }).click();
    await page.waitForURL(/\/niveaux\?/);
    await page.getByText('Entrée enregistrée.', { exact: true }).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('product'), product);
    assert.equal((await (await snapshot()).json()).summary.total_physical, '12.000');
    const replay = await page.request.post('/espace/afree_inventory/entrees', { form: {
      _token: token, product_id: product, initial_product: product, warehouse_id: warehouse,
      quantity: '12', reason: 'Stock initial', idempotency_key: key,
    }, maxRedirects: 0 });
    assert.equal(replay.status(), 302);
    await page.goto(replay.headers().location);
    await page.getByText('rien n’a été ajouté une deuxième fois', { exact: false }).or(
      page.getByText("rien n'a été ajouté une deuxième fois", { exact: false }),
    ).waitFor();
    assert.equal((await (await snapshot()).json()).summary.total_physical, '12.000');
    assert.deepEqual(errors, []);
    console.log('Navigateur : produit, unité à la volée, entrepôt, stock à 12 après confirmation seulement, aucun doublon.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
