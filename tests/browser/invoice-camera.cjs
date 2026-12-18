// Fresh disposable instance only. Chromium's media device streams real printable codes to ZXing.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { chromium } = require('playwright');
const url = new URL(process.env.ERP_URL);
assert.equal(url.hostname, '127.0.0.1');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1');

const barcode = process.env.ERP_EXPECTED_EAN ?? '4006381333931';
const newBarcode = '4006381333948';
const qr = 'https://catalogue.example.invalid/DORF-RIZ';
const base = { executablePath: process.env.ERP_CHROMIUM || undefined };
const viewport = { width: process.env.ERP_MOBILE === '1' ? 412 : 1280, height: 820 };
const tracked = '[data-invoice-scan]';
const width = 640, height = 480;

function y4m(directory, type, dark, blankFrames = 0) {
  const out = path.join(directory, type + '.y4m');
  const chroma = Buffer.alloc(width * height / 2, 128);
  const luminance = Buffer.alloc(width * height, 235);
  for (let i = 0; i < luminance.length; i++) if (dark(i % width, Math.floor(i / width))) luminance[i] = 16;
  const blank = Buffer.concat([Buffer.from('FRAME\n'), Buffer.alloc(width * height, 235), chroma]);
  const visible = Buffer.concat([Buffer.from('FRAME\n'), luminance, chroma]);
  fs.writeFileSync(out, Buffer.concat([Buffer.from('YUV4MPEG2 W640 H480 F15:1 Ip A1:1 C420jpeg\n'),
    ...Array(blankFrames).fill(blank), ...Array(blankFrames ? 24 : 1).fill(visible)]));
  return out;
}
function eanPattern(value = barcode) {
  const l = ['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'];
  const g = ['0100111','0110011','0011011','0100001','0011101','0111001','0000101','0010001','0001001','0010111'];
  const r = l.map(bits => bits.replace(/./g, b => b === '0' ? '1' : '0'));
  const parity = ['LLLLLL','LLGLGG','LLGGLG','LLGGGL','LGLLGG','LGGLLG','LGGGLL','LGLGLG','LGLGGL','LGGLGL'][Number(value[0])];
  const left = [...value.slice(1, 7)].map((n, i) => (parity[i] === 'L' ? l : g)[Number(n)]).join('');
  return '101' + left + '01010' + [...value.slice(7)].map(n => r[Number(n)]).join('') + '101';
}

(async () => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'afree-pos-camera-'));
  let setupBrowser;
  try {
    setupBrowser = await chromium.launch(base);
    const context = await setupBrowser.newContext({ baseURL: url.toString() });
    const page = await context.newPage();
    page.setDefaultTimeout(12000);
    const csrf = () => page.locator('input[name="_token"]').first().inputValue();
    const json = async (endpoint, data, method='POST', code=201) => {
      const r = await page.request.fetch(endpoint, { method, data, maxRedirects: 0,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': await csrf() } });
      assert.equal(r.status(), code, endpoint + ': ' + await r.text());
      return r.json();
    };
    await page.goto('/premier-demarrage');
    const setup = await page.request.post('/premier-demarrage', { form: {
      _token: await csrf(), workspace: 'cameradorf', name: 'Dorf Super', email: 'cam@example.invalid',
      password: 'recette-jetable', password_confirmation: 'recette-jetable',
    }, maxRedirects: 0 });
    assert.match(setup.headers().location ?? '', /\/accueil$/);
    await page.goto('/accueil');
    for (const id of ['afree_partners', 'afree_catalog', 'afree_stock', 'afree_purchases', 'afree_sales', 'afree_billing']) {
      const res = await page.request.post('/modules/' + id + '/installer', { form: { _token: await csrf() }, maxRedirects: 0 });
      assert.match(res.headers().location ?? '', /\/prete$/, id);
    }
    await json('/api/v1/org/profile', { raison_sociale: 'Dorf Super', adresse: 'Rue de la Recette', devise: 'XAF' }, 'PUT', 200);
    const unit = await json('/api/v1/catalog/units', { code: 'UN', name: 'Unité' });
    for (const [code, sku, name] of [[barcode, 'BAR-1', 'Riz EAN'], [qr, 'QR-1', 'Riz QR']]) {
      await json('/api/v1/catalog/products', {
        sku, barcode: code, name, type: 'stockable', unit_id: unit.id, standard_price: '3500', currency: 'XAF',
      });
    }
    const login = await context.storageState();
    await page.addScriptTag({ url: '/vendor/zxing-0.21.3/zxing.min.js' });
    const qrCells = await page.evaluate(code => {
      const writer = new window.ZXing.BrowserQRCodeSvgWriter();
      const svg = writer.write(code, 360, 360);
      return Array.from(svg.querySelectorAll('rect')).map(rect => ['x','y','width','height']
        .map(key => Number(rect.getAttribute(key))));
    }, qr);
    assert(qrCells.length > 10);
    const qrPixels = new Uint8Array(width * height);
    for (const [x, y, w, h] of qrCells) {
      for (let j = 0; j < h; j++) qrPixels.fill(1, (y+j+60)*width+x+140, (y+j+60)*width+x+w+140);
    }
    await setupBrowser.close();
    setupBrowser = null;

    const pattern = eanPattern();
    const newPattern = eanPattern(newBarcode);
    // Two real, consecutive symbols in one camera session.
    const sequence = path.join(directory, 'suite.y4m');
    const firstFile = y4m(directory, 'suite-ean', (x,y) => y >= 150 && y < 330 && pattern[Math.floor((x - 82) / 5)] === '1');
    const secondFile = y4m(directory, 'suite-qr', (x,y) => qrPixels[y*width+x] === 1);
    const first = fs.readFileSync(firstFile);
    const second = fs.readFileSync(secondFile);
    const headerEnd = first.indexOf(10) + 1;
    fs.writeFileSync(sequence, Buffer.concat([first.subarray(0, headerEnd),
      ...Array(28).fill(first.subarray(headerEnd)), ...Array(28).fill(second.subarray(headerEnd))]));
    const feeds = [
      ['SUITE', sequence, null, null],
      ['EAN', y4m(directory, 'ean', (x,y) => y >= 150 && y < 330 && pattern[Math.floor((x - 82) / 5)] === '1'), 'Riz EAN', barcode],
      ['EAN-DECENTRE', y4m(directory, 'ean-decentre', (x,y) => y >= 55 && y < 105 && pattern[Math.floor((x - 126) / 4)] === '1'), 'Riz EAN', barcode],
      ['EAN-ROTATION', y4m(directory, 'ean-rotation', (x,y) => x >= 245 && x < 395 && pattern[Math.floor((y - 96) / 3)] === '1'), 'Riz EAN', barcode],
      ['QR', y4m(directory, 'qr', (x,y) => qrPixels[y*width+x] === 1), 'Riz QR', qr],
      ['INTROUVABLE', y4m(directory, 'code-non-enregistre', (x,y) => y >= 120 && y < 330 && newPattern[Math.floor((x - 126) / 4)] === '1'), null, newBarcode],
      ['CATALOGUE', y4m(directory, 'nouveau-produit', (x,y) => y >= 55 && y < 105 && newPattern[Math.floor((x - 126) / 4)] === '1', 18), null, newBarcode],
      ['RECHERCHE', path.join(directory, 'ean.y4m'), null, barcode],
      ...(process.env.ERP_CAMERA_TEST_LABEL ? [['ETIQUETTE-REELLE', process.env.ERP_CAMERA_TEST_LABEL, null, null]] : []),
      ['FERMER', y4m(directory, 'blank', () => false), null, null],
      ['MANUEL-VIDE', path.join(directory, 'blank.y4m'), null, null],
      ['CONTINU', path.join(directory, 'blank.y4m'), null, null],
      ['QUITTER', path.join(directory, 'blank.y4m'), null, null],
    ];
    for (const [type, file, article, expectedCode] of feeds) {
      const browser = await chromium.launch({ ...base, args: [
        '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream',
        '--use-file-for-fake-video-capture=' + file,
      ] });
      try {
        const context = await browser.newContext({ baseURL: url.toString(), storageState: login, viewport });
        await context.addInitScript(() => {
          window.cameraTest = { calls: 0, tracks: [], products: [], times: [] };
          const open = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
          navigator.mediaDevices.getUserMedia = async constraints => {
            window.cameraTest.calls++;
            const stream = await open(constraints);
            window.cameraTest.tracks.push(...stream.getTracks());
            window.cameraTest.openedAt = performance.now();
            return stream;
          };
          document.addEventListener('afree:invoice-catalog-product', e => {
            window.cameraTest.products.push(e.detail);
            window.cameraTest.times.push(Math.round(performance.now() - window.cameraTest.openedAt));
          });
        });
        if (type === 'CONTINU') {
          await context.addInitScript(() => {
            const timer = window.setTimeout.bind(window);
            window.setTimeout = (callback, delay, ...args) => timer(callback, delay === 45000 ? 2500 : delay, ...args);
          });
        }
        const page = await context.newPage();
        page.setDefaultTimeout(12000);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        const requests = [];
        page.on('request', r => { if (r.url().includes('code=') && r.url().includes('creer-facture')) requests.push(r); });
        const catalog = type === 'CATALOGUE' || type === 'RECHERCHE';
        await page.goto(type === 'CATALOGUE' ? '/espace/afree_catalog/nouveau-produit'
          : (type === 'RECHERCHE' ? '/espace/afree_catalog/produits' : '/espace/afree_billing/creer-facture'));
        const scanner = page.locator(tracked);
        const start = scanner.getByRole('button', { name: 'Scanner avec la caméra' });
        await start.waitFor();
        if (type === 'CATALOGUE') {
          const field = await page.locator('#catalog-create-barcode').boundingBox();
          const button = await start.boundingBox();
          assert(field.width >= 120, 'le champ reste large');
          assert(button.y >= field.y + field.height + 6, 'le bouton est sous le champ');
        }
        assert.equal(await scanner.locator('input').count(), 0);
        assert.equal(await page.evaluate(() => window.cameraTest.calls), 0);
        await start.click();
        if (type === 'CATALOGUE') {
          const codeField = page.locator('#catalog-create-barcode');
          const manual = scanner.getByRole('button', { name: 'Scanner maintenant' });
          await manual.click();
          await scanner.locator('[data-invoice-scan-dialog-status]').getByText('Lecture en cours…', { exact: false }).waitFor();
          await scanner.locator('[data-invoice-scan-status]').getByText('Code lu : ' + newBarcode, { exact: false }).waitFor();
          assert.equal(await codeField.inputValue(), newBarcode);
          assert.deepEqual(await page.evaluate(() => window.cameraTest.tracks.map(t => t.readyState)), ['ended']);
          assert.equal(await scanner.locator('[data-invoice-scan-dialog]').evaluate(d => d.open), false);
          await codeField.press('Enter');
          assert.match(page.url(), /nouveau-produit$/);
          await page.locator('#catalog-item-form input[name="name"]').fill('Article scanné');
          await page.locator('#catalog-item-form [name="unit_id"]').selectOption(unit.id);
          await page.locator('#catalog-item-form').getByRole('button', { name: 'Enregistrer', exact: true }).click();
          await page.getByRole('heading', { name: 'Article scanné' }).waitFor();
          assert.equal(await page.getByText(newBarcode, { exact: true }).count(), 1);
        } else if (type === 'RECHERCHE') {
          await scanner.locator('[data-invoice-scan-status]').getByText('Code détecté : ' + barcode, { exact: false }).waitFor();
          assert.equal(new URL(page.url()).search, '');
          assert.equal(await scanner.locator('[data-invoice-scan-dialog]').evaluate(d => d.open), false);
          await page.getByRole('button', { name: 'Rechercher', exact: true }).click();
          await page.waitForURL(url => url.searchParams.get('barcode') === barcode);
          assert.equal(await page.getByText('Riz EAN', { exact: true }).count(), 1);
          assert.equal(await page.getByText('Riz QR', { exact: true }).count(), 0);
        } else if (type === 'SUITE') {
          await scanner.locator('[data-invoice-scan-status]').getByText('Riz EAN ajouté à la facture.').waitFor();
          await page.waitForTimeout(2100);
          assert.deepEqual(await page.evaluate(() => window.cameraTest.products.map(p => p.name)), ['Riz EAN']);
          assert.equal(requests.length, 1);
          assert.equal(await page.locator('[data-pos-cart] li').count(), 1);
          assert.equal(await scanner.locator('[data-invoice-scan-dialog]').evaluate(d => d.open), false);
        } else if (type === 'INTROUVABLE') {
          await scanner.locator('[data-invoice-scan-dialog-status]').getByText('Code lu : ' + newBarcode, { exact: false }).waitFor();
          assert.equal(await scanner.locator('[data-invoice-scan-dialog]').evaluate(d => d.open), true);
          assert.deepEqual(await page.evaluate(() => window.cameraTest.tracks.map(t => t.readyState)), ['live']);
          assert.equal(await page.locator('[data-pos-cart] li').count(), 0);
          await scanner.getByRole('button', { name: 'Fermer la caméra' }).click();
        } else if (article) {
          try {
            await scanner.locator('[data-invoice-scan-status]').getByText(article + ' ajouté à la facture.').waitFor();
          } catch (error) {
            console.error(type, await scanner.locator('[data-invoice-scan-status]').textContent(),
              await scanner.locator('[data-invoice-scan-dialog-status]').textContent(),
              await page.evaluate(() => [window.cameraTest.calls, window.cameraTest.tracks.length]), errors);
            throw error;
          }
          assert.equal(await page.evaluate(() => window.cameraTest.products[0].name), article);
          assert.equal(await scanner.locator('[data-invoice-scan-dialog]').evaluate(d => d.open), false);
          if(type === 'EAN') {
            console.log('EAN : premier ajout en ' + await page.evaluate(() => window.cameraTest.times[0]) + ' ms après ouverture du flux de test');
            await page.waitForTimeout(1550);
          } // Holding the same product must not add it again.
          assert.equal(await page.evaluate(() => window.cameraTest.products.length), 1);
          assert.equal(await page.locator('[data-pos-cart] li').count(), 1);
          assert.match(await page.locator('[data-pos-cart]').innerText(), new RegExp(article));
          assert.match(await page.locator('[data-pos-total]').innerText(), /3\s+500/);
          assert.equal(requests.length, 1);
          assert.equal(new URL(requests[0].url()).searchParams.get('code'), expectedCode);
          assert.equal(new URL(requests[0].url()).searchParams.get('counter'), '1');
          assert.equal(requests[0].method(), 'GET');
          assert.equal(requests[0].postData(), null);
          assert.equal(url.origin, new URL(page.url()).origin);
        } else {
          await scanner.locator('[data-invoice-scan-video]').waitFor();
          if (type === 'FERMER') {
            await page.keyboard.press('Escape');
            await scanner.locator('[data-invoice-scan-status]').getByText('Caméra fermée.').waitFor();
          } else if (type === 'MANUEL-VIDE' || type === 'ETIQUETTE-REELLE') {
            const manual = scanner.getByRole('button', { name: 'Scanner maintenant' });
            const guide = scanner.locator('.invoice-scan-guide');
            assert((await guide.boundingBox()).width > 100);
            await manual.click();
            await scanner.locator('[data-invoice-scan-dialog-status]').getByText('Lecture en cours…', { exact: false }).waitFor();
            await scanner.locator('[data-invoice-scan-dialog-status]').getByText('Aucun nouveau code lu.', { exact: false }).waitFor();
            assert(await manual.isEnabled());
            assert.equal(await scanner.locator('[data-invoice-scan-preview]').getAttribute('data-scan-state'), 'miss');
            await scanner.getByRole('button', { name: 'Fermer la caméra' }).click();
          } else if (type === 'CONTINU') {
            await scanner.locator('[data-invoice-scan-dialog-status]').getByText('La caméra continue à chercher.', { exact: false }).waitFor();
            assert.equal(await scanner.locator('[data-invoice-scan-dialog]').evaluate(d => d.open), true);
            assert.deepEqual(await page.evaluate(() => window.cameraTest.tracks.map(t => t.readyState)), ['live']);
            await scanner.getByRole('button', { name: 'Fermer la caméra' }).click();
          } else {
            await page.evaluate(() => dispatchEvent(new PageTransitionEvent('pagehide')));
          }
          assert.equal(requests.length, 0);
          assert.equal(await page.evaluate(() => window.cameraTest.products.length), 0);
        }
        if (!catalog) {
          assert.equal(await page.evaluate(() => window.cameraTest.calls), 1);
          assert.deepEqual(await page.evaluate(() => window.cameraTest.tracks.map(t => t.readyState)), ['ended']);
        }
        if (!catalog) assert.equal(await scanner.locator('[data-invoice-scan-dialog]').evaluate(d => d.open), false);
        assert.deepEqual(errors, []);
        console.log(type + ' : flux caméra réel, ouverture explicite et libération vérifiées.');
      } finally { await browser.close(); }
    }
  } finally {
    if (setupBrowser) await setupBrowser.close();
    fs.rmSync(directory, { recursive: true, force: true });
  }
})().catch(err => { console.error(err); process.exitCode = 1; });
