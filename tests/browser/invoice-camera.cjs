// Fresh disposable instance only. Chromium's media device streams real printable codes to ZXing.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { chromium } = require('playwright');
const url = new URL(process.env.ERP_URL);
assert.equal(url.hostname, '127.0.0.1');
assert.equal(process.env.ERP_DISPOSABLE_DB, '1');

const barcode = '4006381333931';
const qr = 'https://catalogue.example.invalid/DORF-RIZ';
const base = { executablePath: process.env.ERP_CHROMIUM || undefined };
const viewport = { width: process.env.ERP_MOBILE === '1' ? 412 : 1280, height: 820 };
const tracked = '[data-invoice-scan]';
const width = 640, height = 480;

function y4m(directory, type, dark) {
  const out = path.join(directory, type + '.y4m');
  const chroma = Buffer.alloc(width * height / 2, 128);
  const luminance = Buffer.alloc(width * height, 235);
  for (let i = 0; i < luminance.length; i++) if (dark(i % width, Math.floor(i / width))) luminance[i] = 16;
  fs.writeFileSync(out, Buffer.concat([Buffer.from('YUV4MPEG2 W640 H480 F15:1 Ip A1:1 C420jpeg\n'),
    Buffer.from('FRAME\n'), luminance, chroma]));
  return out;
}
function eanPattern() {
  const l = ['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'];
  const g = ['0100111','0110011','0011011','0100001','0011101','0111001','0000101','0010001','0001001','0010111'];
  const r = l.map(bits => bits.replace(/./g, b => b === '0' ? '1' : '0'));
  const left = [...barcode.slice(1, 7)].map((n, i) => ('LGLLGG'[i] === 'L' ? l : g)[Number(n)]).join('');
  return '101' + left + '01010' + [...barcode.slice(7)].map(n => r[Number(n)]).join('') + '101';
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
    const feeds = [
      ['EAN', y4m(directory, 'ean', (x,y) => y >= 150 && y < 330 && pattern[Math.floor((x - 82) / 5)] === '1'), 'Riz EAN', barcode],
      ['QR', y4m(directory, 'qr', (x,y) => qrPixels[y*width+x] === 1), 'Riz QR', qr],
      ['FERMER', y4m(directory, 'blank', () => false), null, null],
      ['EXPIRER', path.join(directory, 'blank.y4m'), null, null],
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
          window.cameraTest = { calls: 0, tracks: [], products: [] };
          const open = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
          navigator.mediaDevices.getUserMedia = async constraints => {
            window.cameraTest.calls++;
            const stream = await open(constraints);
            window.cameraTest.tracks.push(...stream.getTracks());
            return stream;
          };
          document.addEventListener('afree:invoice-catalog-product', e => {
            window.cameraTest.products.push(e.detail);
          });
        });
        if (type === 'EXPIRER') {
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
        await page.goto('/espace/afree_billing/creer-facture');
        const scanner = page.locator(tracked);
        const start = scanner.getByRole('button', { name: 'Scanner avec la caméra' });
        await start.waitFor();
        assert.equal(await scanner.locator('input').count(), 0);
        assert.equal(await page.evaluate(() => window.cameraTest.calls), 0);
        await start.click();
        if (article) {
          await scanner.locator('[data-invoice-scan-status]').getByText(article + ' ajouté à la facture.').waitFor();
          assert.equal(await page.evaluate(() => window.cameraTest.products[0].name), article);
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
          } else if (type === 'EXPIRER') {
            await scanner.locator('[data-invoice-scan-status]').getByText('Le scan a expiré.', { exact: false }).waitFor();
          } else {
            await page.evaluate(() => dispatchEvent(new PageTransitionEvent('pagehide')));
          }
          assert.equal(requests.length, 0);
          assert.equal(await page.evaluate(() => window.cameraTest.products.length), 0);
        }
        assert.equal(await page.evaluate(() => window.cameraTest.calls), 1);
        assert.deepEqual(await page.evaluate(() => window.cameraTest.tracks.map(t => t.readyState)), ['ended']);
        assert.equal(await scanner.locator('[data-invoice-scan-dialog]').evaluate(d => d.open), false);
        assert.deepEqual(errors, []);
        console.log(type + ' : flux caméra réel, ouverture explicite et libération vérifiées.');
      } finally { await browser.close(); }
    }
  } finally {
    if (setupBrowser) await setupBrowser.close();
    fs.rmSync(directory, { recursive: true, force: true });
  }
})().catch(err => { console.error(err); process.exitCode = 1; });
