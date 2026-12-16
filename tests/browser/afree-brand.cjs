// Use only a disposable instance (see the other browser recipes).
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = new URL(process.env.ERP_URL);
assert.equal(base.hostname, '127.0.0.1');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1');

(async () => {
  const browser = await chromium.launch(process.env.ERP_CHROMIUM ? { executablePath: process.env.ERP_CHROMIUM } : {});
  try {
    const width = process.env.ERP_MOBILE === '1' ? 412 : 1280;
    const page = await browser.newPage({ baseURL: base.toString(), viewport: { width, height: 860 } });
    const check = async (selector) => {
      const image = page.locator(selector + ' .afree-brand-mark img');
      await image.waitFor();
      await image.evaluate(img => img.decode());
      assert.equal(await image.getAttribute('alt'), '');
      const [natural, painted] = await image.evaluate(img => [img.naturalWidth, img.getBoundingClientRect().width]);
      assert.equal(natural, 160);
      assert.equal(painted, 28);
    };
    await page.goto('/premier-demarrage');
    await check('.login-wordmark');
    await check('.public-head');
    const icon = await page.locator('link[rel="icon"]').getAttribute('href');
    const res = await page.request.get(icon);
    assert.equal(res.status(), 200);
    assert.ok((await res.body()).length > 100);
    const token = await page.locator('input[name="_token"]').first().inputValue();
    const setup = await page.request.post('/premier-demarrage', { form: {
      _token: token, workspace: 'dorf-logo', name: 'Dorf Super', email: 'logo@example.invalid',
      password: 'recette-jetable', password_confirmation: 'recette-jetable',
    }, maxRedirects: 0 });
    assert.match(setup.headers().location ?? '', /\/accueil$/);
    await page.goto('/accueil');
    await check('.rail .brand');
    await page.locator('.rail .brand').screenshot({ path: '/tmp/afree-brand-' + width + '.png' });
    await page.evaluate(async () => {
      const f = document.querySelector('form[action$="/deconnexion"]');
      await fetch(f.action, { method: 'POST', body: new FormData(f) });
    });
    await page.goto('/connexion');
    await check('.login-wordmark');
    console.log('Logo chargé et lisible à 28 px sur accueil et connexion ; écran ' + width + ' px');
  } finally { await browser.close(); }
})().catch(err => { console.error(err); process.exitCode = 1; });
