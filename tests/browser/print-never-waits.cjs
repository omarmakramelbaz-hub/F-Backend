// A delivery order always prints: a logo that never arrives, a page that gets no answer, and a printer page that fails.
const fs = require('node:fs'), path = require('node:path'), http = require('node:http'), assert = require('node:assert/strict');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE_PATH || 'playwright');
const js = (name) => fs.readFileSync(path.join(__dirname, '../../public/dashboard/js', name));
const logo = fs.readFileSync(path.join(__dirname, '../../public/dashboard/branding/fasakhansta-logo-transparent.png'));
const state = { logo: 'hang', silent: 0, broken: 0, jobs: [], done: [], kitchen: 0 };
const boot = { branch: 'f:1', actor_id: 7, jobs: '/jobs', claim: '/claim', complete: '/complete', orders: '/orders', labels: { ready: 'r', offline: 'o', attention: 'a', incoming: 'i' } };
const server = http.createServer((req, res) => {
  const url = req.url.split('?')[0], json = (value) => { res.setHeader('content-type', 'application/json'); res.end(JSON.stringify({ success: true, ...value })); };
  if (url === '/logo.png') { if (state.logo === 'hang') return; if (state.logo === 'gone') { res.statusCode = 404; return res.end(); } res.setHeader('content-type', 'image/png'); return res.end(logo); }
  if (url.startsWith('/kitchen')) {
    state.kitchen++; if (state.silent) { state.silent--; return; } if (state.broken) { state.broken--; res.statusCode = 500; return res.end('x'); }
    res.setHeader('content-type', 'text/html; charset=utf-8'); return res.end('<!doctype html><html data-dashboard-receipt="k"><head></head><body><img src="/logo.png" width="100"><p>أوردر</p></body></html>');
  }
  if (url === '/jobs') { const jobs = state.jobs.splice(0); return json({ jobs, attention: 0, latest_ticket_id: 1, incoming_ticket_ids: [] }); }
  if (url === '/claim') return json({ print_url: '/kitchen/' + state.done.length });
  if (url === '/complete') { let body = ''; req.on('data', (part) => { body += part; }); return req.on('end', () => { state.done.push(JSON.parse(body).result); json({}); }); }
  if (url.endsWith('.js')) { res.setHeader('content-type', 'text/javascript'); return res.end(js(url.slice(1))); }
  res.setHeader('content-type', 'text/html; charset=utf-8');
  res.end('<!doctype html><html lang="ar"><head><meta name="csrf-token" content="x"></head><body>' + (url === '/till' ? '<script type="application/json" id="branch-print-bootstrap">' + JSON.stringify(boot) + '</script>' : '')
    + '<script src="/dashboard-print.js"></script>' + (url === '/till' ? '<script src="/branch-print-receiver.js"></script>' : '') + '</body></html>');
});
(async () => {
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve)); const at = 'http://127.0.0.1:' + server.address().port; let browser;
  try {
    browser = await chromium.launch({ headless: true, channel: process.env.BROWSER_CHANNEL || undefined }); const page = await browser.newPage();
    await page.addInitScript(() => { window.papers = []; document.addEventListener('load', (event) => { if (event.target.tagName !== 'IFRAME') return; const child = event.target.contentWindow;
      child.print = () => { window.papers.push([...child.document.images].map((image) => image.src.slice(0, 15) + (image.style.visibility || '')).join()); setTimeout(() => child.dispatchEvent(new Event('afterprint')), 0); }; }, true); });
    const print = (name) => page.evaluate(async (url) => { const start = performance.now(); await DashboardPrint.print(url); return { took: performance.now() - start, paper: window.papers.at(-1) }; }, '/kitchen/' + name);
    await page.goto(at + '/');
    let out = await print('a'); assert.ok(out.took < 8000, 'the logo held the order for ' + out.took); assert.match(out.paper, /^data:image\/gif.*hidden$/);
    await page.evaluate(() => { window.__goerpDirectPrint = true; }); out = await print('program'); assert.match(out.paper, /^http:/, 'the PC program embeds its own logo');
    await page.evaluate(() => { window.__goerpDirectPrint = false; });
    state.logo = 'ok'; out = await print('b'); assert.match(out.paper, /^data:image\/png;$/); assert.ok(out.took < 3000);
    state.logo = 'gone'; await page.reload(); out = await print('c'); assert.match(out.paper, /^data:image\/png;$/, 'the kept logo');
    state.silent = 1; out = await print('d'); assert.ok(out.took > 8000 && out.took < 14000, 'asked for again'); assert.equal((await page.evaluate(() => window.papers.length)), 2);
    // The branch receiver: a failed preparation is tried again, and what stays unprinted is shown with its button.
    state.logo = 'ok'; state.broken = 1; state.jobs = [{ id: 1, ticket_id: 1 }]; await page.goto(at + '/till');
    await page.waitForFunction(() => window.papers.length === 1, null, { timeout: 12000 }); await page.waitForTimeout(300); assert.deepEqual(state.done, ['invoked']);
    assert.equal(await page.locator('[data-branch-print-failed]').count(), 0);
    state.broken = 3; state.jobs = [{ id: 2, ticket_id: 2 }]; await page.locator('[data-branch-print-failed]').waitFor({ timeout: 25000 });
    if (process.env.SHOT) await page.screenshot({ path: process.env.SHOT });
    assert.equal(await page.evaluate(() => window.papers.length), 1); await page.locator('[data-print-again]').click();
    await page.waitForFunction(() => window.papers.length === 2 && !document.querySelector('[data-branch-print-failed]')); assert.deepEqual(state.done, ['invoked', 'failed']);
    // The page reloads itself after an update: it waits for the paper; closed in the middle, the paper goes back to the queue.
    state.done = []; state.silent = 1; state.jobs = [{ id: 3, ticket_id: 3 }]; await page.reload(); await page.waitForFunction(() => window.DashboardPrint.printing(), null, { timeout: 9000 });
    const waited = await page.evaluate(async () => { const start = performance.now(); await DashboardPrint.finished(20000); return [performance.now() - start, window.papers.length]; });
    assert.ok(waited[0] > 5000); assert.equal(waited[1], 1); await page.waitForTimeout(400); assert.deepEqual(state.done, ['invoked']);
    state.done = []; state.silent = 1; state.jobs = [{ id: 4, ticket_id: 4 }]; await page.reload(); await page.waitForFunction(() => window.DashboardPrint.printing(), null, { timeout: 9000 }); await page.waitForTimeout(500);
    await page.goto(at + '/'); await page.waitForTimeout(500); assert.deepEqual(state.done, ['released']);
    // Closed while the printer already has it: it is recorded, never printed twice.
    state.done = []; state.jobs = [{ id: 5, ticket_id: 5 }]; await page.goto(at + '/till');
    await page.evaluate(() => document.addEventListener('dashboard:print-handed', () => window.dispatchEvent(new Event('pagehide'))));
    await page.waitForFunction(() => window.papers.length === 1, null, { timeout: 9000 }); await page.waitForTimeout(600);
    assert.ok(state.done.length && state.done.every((result) => result === 'invoked'), state.done.join());
    console.log('PASS an order prints without waiting for its logo, is asked for again, retried once claimed, and shown when it did not print');
  } finally { if (browser) await browser.close(); server.closeAllConnections(); server.close(); }
})().catch((error) => { console.error(error); process.exitCode = 1; });
