// Run only against a disposable installation: bash ../run-erp-ux3-test.sh tests/browser/quote-document.cjs
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { mkdtemp, readFile } = require('node:fs/promises');
const { tmpdir } = require('node:os');
const { join } = require('node:path');
const { chromium } = require('playwright');

const base = new URL(process.env.ERP_URL);
assert.equal(base.hostname, '127.0.0.1');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1');
const logo = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAABgAAAAMCAIAAAD3UuoiAAAAIUlEQVR4nGP8//8/AyHAyEhQCQMTYSXEgVGDRg0angYBAGdhAxdjc+YrAAAAAElFTkSuQmCC', 'base64');

(async () => {
  const browser = await chromium.launch(process.env.ERP_CHROMIUM ? { executablePath: process.env.ERP_CHROMIUM } : {});
  const width = process.env.ERP_MOBILE === '1' ? 412 : 1280;
  const page = await browser.newPage({ baseURL: base.toString(), viewport: { width, height: 830 }, acceptDownloads: true });
  const output = await mkdtemp(join(tmpdir(), 'afree-devis-'));
  page.setDefaultTimeout(9000);
  try {
    const csrf = () => page.locator('input[name="_token"]').first().inputValue();
    const json = async (path, data) => {
      const res = await page.request.post(path, { data, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': await csrf() } });
      assert.equal(res.status(), 201, path + ': ' + await res.text());
      return res.json();
    };
    await page.goto('/premier-demarrage');
    await page.getByRole('heading', { name: 'Premier démarrage' }).waitFor();
    const setup = await page.request.post('/premier-demarrage', { form: {
      _token: await csrf(), workspace: 'dorf-devis', name: 'Dorf Super', email: 'devis@example.invalid',
      password: 'recette-jetable', password_confirmation: 'recette-jetable',
    }, maxRedirects: 0 });
    assert.match(setup.headers().location ?? '', /\/accueil$/);
    await page.goto('/accueil');
    for (const id of ['afree_partners', 'afree_catalog', 'afree_stock', 'afree_purchases', 'afree_sales', 'afree_billing']) {
      const installed = await page.request.post('/modules/' + id + '/installer', { form: { _token: await csrf() }, maxRedirects: 0 });
      assert.match(installed.headers().location ?? '', /\/prete$/, id);
    }
    await page.goto('/organisation/profil');
    assert.equal((await page.request.post('/organisation/profil', { multipart: {
      _token: await csrf(), _method: 'PUT', raison_sociale: 'Dorf Super', devise: 'XAF', adresse: 'Rue de la Recette',
      logo: { name: 'dorf.png', mimeType: 'image/png', buffer: logo },
    }, maxRedirects: 0 })).status(), 302);
    assert.equal((await page.request.get('/organisation/logo')).status(), 200);
    const unit = await json('/api/v1/catalog/units', { code: 'UN', name: 'Unité' });
    const product = await json('/api/v1/catalog/products', {
     sku: 'BIC-DORF', name: 'Stylo BIC', type: 'stockable', unit_id: unit.id, standard_price: '0', currency: 'XAF',
    });
    const customer = (await json('/espace/afree_partners/clients', {
      name: 'Auberge Nuit de Jasmin', kind: 'company', is_customer: true,
    })).data;

    await page.goto('/espace/afree_sales/devis/nouveau');
    await page.locator('#quote-client').selectOption(customer.id);
    await page.locator('[data-product-select]').first().selectOption(product.id);
    await page.locator('input[name$="[quantity]"]').first().fill('1000');
    await page.locator('[data-unit-price]').first().fill('125');
    await page.getByRole('button', { name: 'Enregistrer le brouillon', exact: true }).click();
    await page.getByRole('heading', { name: /^Devis DEV-\d{4}-001$/ }).waitFor();
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
    const edit = page.getByRole('link', { name: 'Modifier', exact: true });
    await edit.click();
    assert.match(await page.locator('[data-unit-price]').first().inputValue(), /^125(?:[.,]0+)?$/);
    await page.locator('[data-unit-price]').first().fill('150');
    await page.getByRole('button', { name: 'Enregistrer le brouillon', exact: true }).click();
    await page.getByRole('heading', { name: /^Devis DEV-\d{4}-001$/ }).waitFor();
    const downloadEvent = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Télécharger le devis PDF', exact: true }).click();
    const download = await downloadEvent;
    assert.match(download.suggestedFilename(), /^DEV-\d{4}-001\.pdf$/);
    const file = join(output, 'devis.pdf');
    await download.saveAs(file);
    assert.equal((await readFile(file)).subarray(0, 5).toString(), '%PDF-');
    const printed = execFileSync('pdftotext', ['-layout', file, '-'], { encoding: 'utf8' });
    for (const value of [/Dorf Super/, /Auberge Nuit de Jasmin/, /Stylo BIC/, /150\s+000\s+XAF/]) assert.match(printed, value);
    assert.match(execFileSync('pdfimages', ['-list', file], { encoding: 'utf8' }), /image\s+24\s+12\s+gray/);
    await page.screenshot({ path: join(output, 'devis-ui.png'), fullPage: true });
    console.log('Prix modifié et conservé, référence courte, PDF avec logo en niveaux de gris, largeur ' + width + ' : ' + output);
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
