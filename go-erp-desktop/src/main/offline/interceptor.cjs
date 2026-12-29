'use strict';
// Keeps the dashboard window working without the internet. It uses Chromium's own request interception (the DevTools
// protocol), so online everything (sign-in, cookies, uploads, redirects) behaves exactly as in a normal browser:
//   online:  every page and file the dashboard loads is saved on the device (pages under the signed-in account);
//            a request the network cannot deliver is answered from the device instead of failing;
//   offline: the same pages open from that copy, the requests of the cashier, dine-in, delivery, expenses and employees
//            pages are answered from the device's database,
//            and anything that needs the server gets the dashboard's usual error message asking for the internet.
const fs = require('node:fs');
const path = require('node:path');
const { missingSpaPage, nothingSavedPage, signedOutPage, NEEDS_INTERNET } = require('./pages.cjs');
const { currentLook, fromDevice, hologramFile, PREFIX: HOLOGRAM } = require('./hologram.cjs');
const { savedCounters } = require('./home.cjs');
const { cacheKey } = require('./cache.cjs');
const { deferral, keptAnswer } = require('./deferred.cjs');

// Shipped with the app: the receipt logos (the dashboard's print waits for every receipt picture to load).
const BUNDLED = {
  '/dashboard/branding/fasakhansta-logo-transparent.png': ['image/png', path.join(__dirname, 'files', 'fasakhansta-logo-transparent.png')],
  '/dashboard/branding/toscanini-logo-print.png': ['image/png', path.join(__dirname, 'files', 'toscanini-logo-print.png')],
  '/dashboard/branding/go-erp-icon.png': ['image/png', path.join(__dirname, 'files', 'go-erp-icon.png')],
};
// Another restaurant's own logo. Until its copy is on the device the GO one prints in its place, never Fasakhansta's.
const RESTAURANT_LOGO = /^\/storage\/restaurants\/[a-z0-9-]+\/branding\/[a-z0-9-]+\.png$/;
const shipped = (pathname) => BUNDLED[pathname] || (RESTAURANT_LOGO.test(pathname) ? BUNDLED['/dashboard/branding/go-erp-icon.png'] : null);

const STATIC_TYPES = new Set(['Stylesheet', 'Script', 'Font', 'Image', 'Media', 'Manifest']);
const STATIC_CONTENT = /^(text\/css|(application|text)\/(x-)?javascript|application\/ecmascript|font\/|application\/(font|x-font)|image\/|audio\/)/;
// Never kept: sign-in pages, one invoice's print or details, exports and private files.
const SKIP_PATH = /\/(adminLogout|logout|login|signin|signout|print|details|export|download|attachment|identity-image|media|report)(\/|$)|\/print-jobs|\/pusher/i;
// The network could not deliver the request (no response at all). Aborted and blocked requests are left alone.
const NETWORK_FAILURES = new Set(['Failed', 'TimedOut', 'ConnectionClosed', 'ConnectionReset', 'ConnectionRefused', 'ConnectionAborted',
  'ConnectionFailed', 'NameNotResolved', 'InternetDisconnected', 'AddressUnreachable']);
// Only a page or data request to the dashboard that clearly could not connect means the internet is down.
const SIGNAL_TYPES = new Set(['Document', 'XHR', 'Fetch']);
// Responses read online. Fonts are not among them: Chromium fails a font whose response is intercepted, so fonts are
// only watched at the request and downloaded a second time for the copy.
const READ_TYPES = ['Document', 'Stylesheet', 'Image', 'Media', 'Script', 'XHR', 'Fetch', 'Other'];
// An app order's print page on the app orders board.
const BOARD_PRINT = /^\/admin\/order-board\/(legacy|store|service|partner_service|website)\/[1-9][0-9]{0,18}\/print$/;
// The dashboard's own sign-out link (navbar: /admin/adminLogout).
const SIGN_OUT = /^\/admin\/(adminLogout|logout)\/?$/i;
// Pages saved for offline use as soon as an account opens the dashboard online (those in its own menu).
const WARM_PAGES = ['/admin/dashboard', '/admin/takeaway', '/admin/dining', '/admin/phone-orders', '/admin/branch-orders', '/admin/branch-expenses',
  '/admin/branch-shifts', '/admin/employees', '/admin/customers', '/admin/delivery-companies', '/admin/branch-stock', '/admin/print-settings',
  '/admin/desktop-dashboard'];
// The dashboard's lists the offline pages start from (their numbers), read again with the sync while online.
const REFRESHED_DATA = /^\/admin\/(dashboard\/overview|branch-stock\/data|branch-expenses\/(data|pending-count)|branch-shifts\/data|employees\/(data|entries))$/;

function header(headers, name) {
  if (!headers) return '';
  if (Array.isArray(headers)) {
    const found = headers.find((item) => item.name.toLowerCase() === name);
    return found ? found.value : '';
  }
  const found = Object.keys(headers).find((item) => item.toLowerCase() === name);
  return found ? headers[found] : '';
}

/** What a page sent: JSON, or a form's fields (CDP gives the body as text, or as base64 parts in newer versions). */
function requestBody(request) {
  let text = request.postData;
  if (text === undefined && Array.isArray(request.postDataEntries)) {
    text = Buffer.concat(request.postDataEntries.map((entry) => Buffer.from(entry.bytes || '', 'base64'))).toString('utf8');
  }
  if (!text) return null;
  const type = header(request.headers, 'content-type');
  const boundary = /boundary=(?:"([^"]+)"|([^;\s]+))/i.exec(type);
  if (/multipart\/form-data/i.test(type) && boundary) return formFields(text, boundary[1] || boundary[2]);
  if (/application\/x-www-form-urlencoded/i.test(type)) return Object.fromEntries(new URLSearchParams(text));
  try { return JSON.parse(text); } catch { return null; }
}

/** A multipart form's text fields; attached files are only listed (they need the internet). */
function formFields(text, boundary) {
  const fields = { __files: [] };
  for (const part of text.split('--' + boundary)) {
    const split = part.indexOf('\r\n\r\n');
    if (split < 0) continue;
    const head = part.slice(0, split);
    let value = part.slice(split + 4);
    if (value.endsWith('\r\n')) value = value.slice(0, -2);
    const name = /name="([^"]*)"/i.exec(head);
    if (!name) continue;
    const file = /filename="([^"]*)"/i.exec(head);
    if (file) { if (file[1]) fields.__files.push({ field: name[1], name: file[1] }); continue; }
    fields[name[1]] = value;
  }
  return fields;
}

const wantsJson = (request) => /json/i.test(header(request.headers, 'accept')) || header(request.headers, 'x-requested-with') === 'XMLHttpRequest';

/**
 * The delivery page offline: its map needs the internet, so it opens in the dashboard's own no-map mode (the customer's
 * saved address or the coordinates of their location, then "تأكيد موقع العميل").
 */
function withoutMap(body) {
  const html = body.toString('utf8');
  const script = /<script[^>]*dashboard\/js\/phone-orders\.js/;
  if (!script.test(html)) return body;
  // The same texts the dashboard shows in this mode (resources/views/admin/phone_orders/index.blade.php, saved addresses only).
  const saved = 'الاقتراحات من عناوين محفوظة لهذا الفرع فقط.';
  return Buffer.from(html
    .replace(/(<button type="button" data-phone-locate>)[^<]*(<\/button>)/, '$1بحث في العناوين المحفوظة$2')
    .replace(/(<p data-phone-location-status role="status">)[^<]*(<\/p>)/, `$1${saved} راجع إحداثيات العميل ثم أكد موقعه.$2`)
    .replace(/(<p class="ph-map-legend">)[\s\S]*?(<\/p>)/, `$1${saved} إذا لم تجد عنوانًا مطابقًا، أدخل إحداثيات العميل ثم أكد موقعه.$2`)
    .replace(/(data-phone-confirm-location>)[^<]*(<\/button>)/, '$1تأكيد موقع العميل$2')
    .replace(script, (tag) => '<style>[data-phone-map]{display:none!important}</style>' + "<script>document.body.dataset.dashboardLocal='1';</script>" + tag));
}

class DashboardOffline {
  /**
   * origin: the dashboard's address. cache: PageCache. pages: the offline answers of the dashboard pages that work
   * without the internet (the cashier page, expenses...). user(): the signed-in account (from the device database)
   * or null. Callbacks: onNetworkFailure(reason), onMissing(url) when a page was never saved, onFromCopy/onLive(contents)
   * for the window's current page, onSignOut(now) when the dashboard's own sign-out is asked for (now: without the
   * internet, where the app signs out right away).
   */
  constructor({ origin, cache, pages, user, onNetworkFailure = () => {}, onMissing = () => {}, onFromCopy = () => {}, onLive = () => {}, onDefer = null,
    onSignOut = () => {}, earlyScript = '' }) {
    this.earlyScript = earlyScript; // runs in every page before the page's own scripts
    this.origin = origin;
    this.cache = cache;
    this.pages = pages;
    this.user = user;
    this.onNetworkFailure = onNetworkFailure;
    // onDefer(user, request): keeps a page operation for the dashboard (deferred.cjs) and returns it as kept.
    this.onDefer = onDefer;
    this.onMissing = onMissing;
    this.onFromCopy = onFromCopy;
    this.onLive = onLive;
    this.onSignOut = onSignOut;
    this.offline = false;
    this.attached = new Set();
    this.fonts = new Set();
  }

  scope(user) {
    return 'u:' + user.id;
  }

  /** Whether this account opened the dashboard online on this device before (its pages are saved). */
  hasCopy(user) {
    return !!user && this.cache.count(this.scope(user), 'page') > 0;
  }

  /** Whether this account's copy of one page is saved on the device. */
  hasPage(user, pagePath) {
    return !!user && this.cache.has(this.scope(user), 'page', pagePath);
  }

  /** Where the window opens offline: the cashier page, the home page, or the last saved page. */
  landing(user) {
    const scope = this.scope(user);
    const order = user.can_checkout ? ['/admin/takeaway', '/admin/dashboard'] : ['/admin/dashboard', '/admin/takeaway'];
    return order.find((path) => this.cache.has(scope, 'page', path)) || this.cache.latest(scope, 'page');
  }

  patterns() {
    if (this.offline) return [{ urlPattern: '*', requestStage: 'Request' }];
    // Online: responses (to save them, or to answer a failed one from the device), fonts, and invoices saved on this device.
    return [...READ_TYPES.map((resourceType) => ({ urlPattern: '*', resourceType, requestStage: 'Response' })),
      { urlPattern: '*', resourceType: 'Font', requestStage: 'Request' },
      // The dashboard's sign-out, before the page's in-place navigation fetches it: the app signs out with it.
      { urlPattern: this.origin + '/admin/adminLogout*', requestStage: 'Request' },
      { urlPattern: this.origin + '/admin/logout*', requestStage: 'Request' },
      // The GO opening's files shipped with the app (pages saved before the dashboard got it open with them).
      { urlPattern: this.origin + HOLOGRAM + '*', requestStage: 'Request' },
      { urlPattern: this.origin + '/admin/takeaway/receipts/9*', requestStage: 'Request' },
      { urlPattern: this.origin + '/admin/branch-expenses/8*', requestStage: 'Request' },
      // Dine-in orders opened on this device while offline, and the kitchen tickets printed here.
      { urlPattern: this.origin + '/admin/dining/tickets/7*', requestStage: 'Request' },
      { urlPattern: this.origin + '/admin/dining/kitchen/6*', requestStage: 'Request' },
      { urlPattern: this.origin + '/admin/phone-orders/kitchen/6*', requestStage: 'Request' },
      { urlPattern: this.origin + '/admin/phone-orders/tickets/7*', requestStage: 'Request' },
      { urlPattern: this.origin + '/admin/phone-orders/batches/5*', requestStage: 'Request' }];
  }

  async attach(contents) {
    if (this.attached.has(contents) || contents.isDestroyed()) return;
    const debug = contents.debugger;
    try {
      if (!debug.isAttached()) debug.attach('1.3');
    } catch {
      return; // another tool holds the window; it still works online
    }
    this.attached.add(contents);
    debug.on('message', (event, method, params) => {
      if (method === 'Fetch.requestPaused') this.paused(contents, params).catch(() => {});
    });
    debug.on('detach', () => {
      this.attached.delete(contents);
      if (!contents.isDestroyed()) setTimeout(() => this.attach(contents).catch(() => {}), 500);
    });
    contents.once('destroyed', () => this.attached.delete(contents));
    if (this.earlyScript) {
      this.send(contents, 'Page.enable');
      this.send(contents, 'Page.addScriptToEvaluateOnNewDocument', { source: this.earlyScript });
    }
    // The window works online even if Chromium refuses the interception; only the offline copy would be missing.
    await debug.sendCommand('Fetch.enable', { patterns: this.patterns() }).catch((error) => console.error('[goerp] interception:', error.message));
  }

  async setOffline(value) {
    if (this.offline === value) return;
    this.offline = value;
    for (const contents of [...this.attached]) {
      if (contents.isDestroyed()) { this.attached.delete(contents); continue; }
      await this.send(contents, 'Fetch.enable', { patterns: this.patterns() });
    }
  }

  send(contents, method, params) {
    if (contents.isDestroyed() || !contents.debugger.isAttached()) return Promise.resolve(null);
    return contents.debugger.sendCommand(method, params).catch(() => null);
  }

  /**
   * The dashboard's sign-out, however the page asks for it: its link opened as a page, or fetched by the page's in-place
   * navigation. Online the dashboard signs out and the app follows once the sign-in page opens; without the internet
   * (or when the request cannot reach the dashboard) the app signs out right away and answers the request itself.
   */
  isSignOut(address) {
    try {
      const url = new URL(address);
      return url.origin === this.origin && SIGN_OUT.test(url.pathname);
    } catch {
      return false;
    }
  }

  async paused(contents, params) {
    try {
      if (params.responseErrorReason) return await this.failed(contents, params);
      if (params.responseStatusCode !== undefined) return await this.responded(contents, params);
      if (this.isSignOut(params.request.url)) {
        this.onSignOut(this.offline);
        if (this.offline) return await this.fulfill(contents, params.requestId, { status: 200, html: signedOutPage() });
      }
      const reply = await this.answer(contents, params, this.offline);
      if (reply) return await this.fulfill(contents, params.requestId, reply);
      if (this.offline) return await this.send(contents, 'Fetch.failRequest', { requestId: params.requestId, errorReason: 'InternetDisconnected' });
      if (params.resourceType === 'Font') this.keepFont(contents, params.request);
      return await this.send(contents, 'Fetch.continueRequest', { requestId: params.requestId });
    } catch (error) {
      // Never leave a request waiting: it goes on as if the app were not there.
      console.error('[goerp] interception:', error && error.message);
      const { requestId } = params;
      if (params.responseErrorReason) return this.send(contents, 'Fetch.failRequest', { requestId, errorReason: params.responseErrorReason });
      if (params.responseStatusCode !== undefined) return this.send(contents, 'Fetch.continueResponse', { requestId });
      return this.send(contents, this.offline ? 'Fetch.failRequest' : 'Fetch.continueRequest',
        this.offline ? { requestId, errorReason: 'InternetDisconnected' } : { requestId });
    }
  }

  /** A font the dashboard uses, downloaded once more by the app itself for the device's copy. */
  keepFont(contents, request) {
    const url = request.url;
    if (request.method !== 'GET' || this.fonts.has(url) || !/^https?:/.test(url) || this.cache.hasUrl('shared', 'file', url)) return;
    this.fonts.add(url);
    contents.session.fetch(url).then(async (response) => {
      if (!response.ok) return;
      const body = Buffer.from(await response.arrayBuffer());
      if (body.length && body.length <= 10 * 1024 * 1024) this.cache.put('shared', 'file', url, response.headers.get('content-type') || 'font/woff2', body);
    }).catch(() => {}).finally(() => this.fonts.delete(url));
  }

  /** Another restaurant's logo, kept as soon as a sync names it: its receipts print it without the internet. */
  async keepLogo(restaurant, fetchImpl) {
    if (!restaurant || !RESTAURANT_LOGO.test(restaurant.logo)) return;
    const url = this.origin + restaurant.logo;
    if (this.fonts.has(url) || this.cache.hasUrl('shared', 'file', url)) return;
    this.fonts.add(url);
    try {
      const response = await fetchImpl(url);
      const type = response.headers.get('content-type') || '';
      const body = response.ok && type.startsWith('image/') ? Buffer.from(await response.arrayBuffer()) : null;
      if (body && body.length && body.length <= 256 * 1024) this.cache.put('shared', 'file', url, type, body);
    } catch { /* the next sync tries again */ } finally { this.fonts.delete(url); }
  }

  /** The network gave no answer: answer from the device when it can (the dashboard dedupes a resent sale). */
  async failed(contents, params) {
    const reason = params.responseErrorReason;
    if (NETWORK_FAILURES.has(reason) && this.isSignOut(params.request.url)) {
      this.onSignOut(true);
      return this.fulfill(contents, params.requestId, { status: 200, html: signedOutPage() });
    }
    let reply = null;
    if (NETWORK_FAILURES.has(reason)) {
      const signal = reason !== 'Failed' && SIGNAL_TYPES.has(params.resourceType) && new URL(params.request.url).origin === this.origin;
      if (signal) this.onNetworkFailure(reason, params.request.url);
      reply = await this.answer(contents, params, true, true);
    }
    if (reply) return this.fulfill(contents, params.requestId, reply);
    return this.send(contents, 'Fetch.failRequest', { requestId: params.requestId, errorReason: reason });
  }

  /**
   * What the device answers for this request, or null to leave it to the network. attempted: the request went out and
   * its answer was lost (it may have reached the dashboard).
   */
  async answer(contents, { request, resourceType }, offline, attempted = false) {
    let url;
    try { url = new URL(request.url); } catch { return null; }
    const same = url.origin === this.origin;
    if (same && ['GET', 'HEAD'].includes(request.method)) {
      const shipped = hologramFile(url.pathname);
      if (shipped) return { status: 200, body: shipped.body, contentType: shipped.contentType };
    }
    const user = this.user();
    if (same && user) {
      for (const page of this.pages) {
        const route = page.match(request.method, url.pathname);
        if (!route) continue;
        if (offline || route.always) {
          const reply = await page.answer(route, { user, url, body: requestBody(request) });
          if (reply) return reply;
        }
        break;
      }
    }
    if (!offline) return null;
    if (same && /^\/admin\/(adminLogout|logout)\/?$/i.test(url.pathname)) return { status: 302, location: this.origin + '/admin/login' };
    if (same && /^\/admin\/login\/?$/i.test(url.pathname)) return { status: 200, html: signedOutPage() };
    // A write no offline page answers: one never sent with the page's operation number is kept on the device and goes to
    // the dashboard once it answers (see deferred.cjs). Otherwise: never sent, so the page shows why and stays usable
    // (422); sent but unanswered, it may have been done (503: the page keeps it pending and checks again once online).
    if (!['GET', 'HEAD'].includes(request.method)) {
      if (!same) return null;
      if (!attempted && user && this.onDefer) {
        const decided = deferral(request, url, requestBody(request));
        if (decided && decided.refuse) return { status: 422, json: { success: false, message: decided.refuse } };
        if (decided && decided.keep) {
          try {
            return keptAnswer(this.onDefer(user, decided.keep));
          } catch (error) {
            return { status: error && error.status ? error.status : 422, json: { success: false, message: error && error.message ? error.message : NEEDS_INTERNET } };
          }
        }
      }
      return { status: attempted ? 503 : 422, json: { success: false, message: NEEDS_INTERNET } };
    }
    const document = resourceType === 'Document';
    const spa = header(request.headers, 'x-dashboard-spa') === '1';
    if (same && user) {
      const scope = this.scope(user);
      let copy = null;
      let kind = null;
      for (const each of document ? ['page'] : spa ? ['spa', 'page'] : ['data', 'page']) {
        if (each === 'page' && !document && !spa && !/text\/html/i.test(header(request.headers, 'accept'))) continue;
        const found = this.cache.get(scope, each, url.href, { pathOnly: each !== 'data' });
        if (!found) continue;
        // An in-place page switch takes the newer of its own copy and the whole page's (both carry the page's part), so
        // a page read again with the sync is the one shown; a copy of this very address (its filters) first.
        found.exact = found.url === cacheKey(url.href);
        if (copy && (copy.exact && !found.exact || (copy.exact === found.exact && Date.parse(found.storedAt) <= Date.parse(copy.storedAt)))) continue;
        copy = found;
        kind = each;
        if (!spa) break;
      }
      if (copy) {
        if (document) this.onFromCopy(contents);
        if (kind === 'data') return { status: 200, body: copy.body, contentType: copy.contentType };
        // A page saved before the dashboard's current look opens in that look (the GO opening and sidebar).
        let page = fromDevice(currentLook(copy.body, { origin: this.origin, name: user.name, counters: () => savedCounters(this.cache, scope, this.origin) }));
        // A page whose orders this device acted on shows them as it left them (the app orders board).
        for (const each of this.pages) if (typeof each.overlay === 'function') page = each.overlay(user, url, page, copy.storedAt);
        return { status: 200, body: withoutMap(page), contentType: copy.contentType };
      }
    }
    const file = this.copyOf(url.href);
    if (file) return { status: 200, body: file.body, contentType: file.contentType };
    if (!same || !user) return null;
    if (document) {
      const landing = this.landing(user);
      if (landing && landing !== url.pathname.replace(/\/+$/, '')) {
        this.onMissing(url.href);
        return { status: 302, location: this.origin + landing };
      }
      return { status: 200, html: nothingSavedPage() };
    }
    if (spa) {
      this.onMissing(url.href);
      const scope = this.scope(user);
      const links = [['/admin/takeaway', 'الكاشير'], ['/admin/dashboard', 'الرئيسية']].filter(([path]) => this.cache.has(scope, 'page', path))
        .map(([href, label]) => ({ href, label }));
      return { status: 200, html: missingSpaPage(user, links) };
    }
    if (wantsJson(request)) return { status: 503, json: { success: false, message: NEEDS_INTERNET } };
    return null;
  }

  /**
   * A picture to embed in a receipt before printing: the small logo shipped with the app, or a saved picture of at
   * most 256 KB (a printed page is opened from its text, which Chromium limits to 2 MB).
   */
  printCopyOf(address) {
    let url;
    try { url = new URL(address); } catch { return null; }
    const saved = RESTAURANT_LOGO.test(url.pathname) ? this.cache.get('shared', 'file', address) : null;
    if (saved && saved.body.length <= 256 * 1024) return saved;
    const bundled = url.origin === this.origin && shipped(url.pathname);
    if (bundled) return { contentType: bundled[0], body: fs.readFileSync(bundled[1]) };
    const file = this.cache.get('shared', 'file', address);
    return file && file.body.length <= 256 * 1024 ? file : null;
  }

  /** A public file of the dashboard from the device's copy, or shipped with the app. */
  copyOf(address) {
    const file = this.cache.get('shared', 'file', address);
    if (file) return file;
    let url;
    try { url = new URL(address); } catch { return null; }
    const bundled = url.origin === this.origin && shipped(url.pathname);
    return bundled ? { contentType: bundled[0], body: fs.readFileSync(bundled[1]) } : null;
  }

  /** A response arrived online: keep a copy for offline use, then let it through unchanged. */
  async responded(contents, { requestId, request, resourceType, responseStatusCode, responseHeaders }) {
    try {
      if (resourceType === 'Document' && new URL(request.url).origin === this.origin) this.onLive(contents);
      const plan = responseStatusCode === 200 && request.method === 'GET' ? this.plan(request, resourceType, responseHeaders || []) : null;
      if (plan) {
        const result = await contents.debugger.sendCommand('Fetch.getResponseBody', { requestId });
        const body = Buffer.from(result.body, result.base64Encoded ? 'base64' : 'utf8');
        if (body.length && body.length <= plan.max && plan.accept(body)) this.cache.put(plan.scope, plan.kind, request.url, plan.contentType, body);
      }
    } catch { /* not saved this time */ }
    const done = await this.send(contents, 'Fetch.continueResponse', { requestId });
    if (done === null && !contents.isDestroyed()) await this.send(contents, 'Fetch.continueRequest', { requestId });
  }

  /** Whether and where to save a response. */
  plan(request, resourceType, headers) {
    const url = new URL(request.url);
    const contentType = (header(headers, 'content-type') || '').toLowerCase();
    if (/attachment/i.test(header(headers, 'content-disposition'))) return null;
    const same = url.origin === this.origin;
    if (STATIC_TYPES.has(resourceType) || STATIC_CONTENT.test(contentType)) {
      // The dashboard's private files (under /admin) are never shared between accounts.
      if (same && url.pathname.startsWith('/admin')) return null;
      // Versioned files do not change; others are refreshed once a day.
      if (this.cache.fresh('shared', 'file', request.url, 24 * 3600 * 1000)) return null;
      return { scope: 'shared', kind: 'file', contentType: contentType || 'application/octet-stream', max: 10 * 1024 * 1024, accept: () => true };
    }
    const user = this.user();
    // An app order's print page, so «مندوب الفرع» prints it without the internet too (it is the receipt, not a page).
    if (same && user && BOARD_PRINT.test(url.pathname) && contentType.startsWith('text/html')) {
      return { scope: this.scope(user), kind: 'page', contentType, max: 2 * 1024 * 1024, accept: (body) => body.toString('utf8').includes('data-app-invoice') };
    }
    if (!same || !url.pathname.startsWith('/admin') || SKIP_PATH.test(url.pathname)) return null;
    // What the device answers by itself offline is not kept; lists it adds its own records to are.
    if (!user || this.pages.some((page) => { const route = page.match('GET', url.pathname); return route && !route.keepOnline; })) return null;
    const scope = this.scope(user);
    if (contentType.startsWith('text/html')) {
      // Only a page of this very account (the dashboard marks each page with its account).
      const actor = new RegExp(`data-dashboard-actor="${user.id}:`);
      return { scope, kind: header(request.headers, 'x-dashboard-spa') === '1' ? 'spa' : 'page', contentType, max: 6 * 1024 * 1024,
        accept: (body) => actor.test(body.toString('utf8')) };
    }
    if (contentType.includes('json')) return { scope, kind: 'data', contentType, max: 3 * 1024 * 1024, accept: () => true };
    return null;
  }

  fulfill(contents, requestId, reply) {
    const headers = [{ name: 'Cache-Control', value: 'no-store' }, { name: 'X-GO-ERP-Copy', value: 'device' }];
    let body = Buffer.alloc(0);
    if (reply.location) {
      headers.push({ name: 'Location', value: reply.location });
    } else if (reply.json !== undefined) {
      headers.push({ name: 'Content-Type', value: 'application/json' });
      body = Buffer.from(JSON.stringify(reply.json));
    } else if (reply.html !== undefined) {
      headers.push({ name: 'Content-Type', value: 'text/html; charset=UTF-8' });
      body = Buffer.from(reply.html);
    } else {
      headers.push({ name: 'Content-Type', value: reply.contentType || 'application/octet-stream' });
      body = reply.body;
    }
    return this.send(contents, 'Fetch.fulfillRequest', { requestId, responseCode: reply.status || 200, responseHeaders: headers, body: body.toString('base64') });
  }
}

/**
 * Runs inside the signed-in dashboard: saves the pages of its own menu among `pages` with the styles and scripts they
 * use, the home page's numbers as the page asks for them when it opens, and the dashboard's lists in `data`, so they
 * open offline as the dashboard has them now. Plain page reads, one after another.
 */
function warmUpScript({ pages = WARM_PAGES, data = [], prints = [] } = {}) {
  return `(async () => {
    const wanted = ${JSON.stringify(pages)};
    const lists = ${JSON.stringify(data)};
    const prints = ${JSON.stringify(prints)};
    const menu = new Set(Array.from(document.querySelectorAll('#dashboard-sidebar a[href]')).map((link) => {
      try { const url = new URL(link.href, location.href); return url.origin === location.origin ? url.pathname.replace(/\\/+$/, '') : null; } catch (_) { return null; }
    }).filter(Boolean));
    const chosen = wanted.filter((page) => page === '/admin/dashboard' || menu.has(page));
    const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
    const done = new Set();
    const keep = async (files) => {
      for (const file of files) {
        if (done.has(file)) continue;
        done.add(file);
        try {
          const same = new URL(file).origin === location.origin;
          await (await fetch(file, same ? { credentials: 'same-origin' } : { mode: 'no-cors', credentials: 'omit' })).arrayBuffer();
        } catch (_) {}
      }
    };
    // The home page's numbers, read the way the page itself reads them when it opens (home-overview.js, branch-home.js,
    // home-hud.js), so the saved answers are the ones it asks for offline.
    const homeData = (copy) => {
      const node = copy.getElementById('home-overview-bootstrap') || copy.getElementById('branch-home-bootstrap');
      let boot = null;
      try { boot = node && JSON.parse(node.textContent); } catch (_) {}
      if (!boot) return [];
      const found = [];
      const at = (base, fill) => {
        try { const url = new URL(base, location.origin); if (url.origin !== location.origin) return; fill(url); found.push(url.href); } catch (_) {}
      };
      const filters = (boot.initial && boot.initial.filters) || {};
      if (boot.url) {
        if (node.id === 'branch-home-bootstrap') {
          at(boot.url, (url) => { url.searchParams.set('period', 'today'); if (filters.branch) url.searchParams.set('branch', filters.branch); else url.searchParams.delete('branch'); });
        } else {
          at(boot.url, (url) => {
            url.searchParams.set('branch', filters.branch || ''); url.searchParams.set('period', filters.period || 'today');
            if (filters.period === 'custom') { url.searchParams.set('from', filters.from); url.searchParams.set('to', filters.to); }
          });
        }
        at(boot.url, (url) => { url.search = ''; url.searchParams.set('section', 'hologram'); });
      }
      if (boot.drawer_url && boot.initial && boot.initial.owner_drawer) {
        at(boot.drawer_url, (url) => Object.keys(filters).forEach((key) => url.searchParams.set(key, filters[key])));
      }
      return found;
    };
    await keep([location.origin + '/dashboard/branding/fasakhansta-logo-transparent.png']);
    const numbers = [];
    // Each page with its own styles and scripts right after it, so every saved page is complete.
    for (const page of chosen) {
      try {
        const response = await fetch(page, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' } });
        if (!response.ok || response.redirected) continue;
        const copy = new DOMParser().parseFromString(await response.text(), 'text/html');
        const files = [];
        copy.querySelectorAll('link[rel="stylesheet"][href], script[src]').forEach((node) => {
          try { files.push(new URL(node.getAttribute('href') || node.getAttribute('src'), location.origin + page).href); } catch (_) {}
        });
        await keep(files);
        if (page === '/admin/dashboard') numbers.push(...homeData(copy));
      } catch (_) {}
      await pause(500);
    }
    for (const address of numbers.concat(lists)) {
      if (done.has(address)) continue;
      done.add(address);
      try {
        await (await fetch(address, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).arrayBuffer();
      } catch (_) {}
      await pause(250);
    }
    // Pages printed from the device offline (an app order's print page): read like the print does.
    for (const address of prints) {
      if (done.has(address)) continue;
      done.add(address);
      try { await (await fetch(address, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' } })).arrayBuffer(); } catch (_) {}
      await pause(250);
    }
    return chosen.length;
  })()`;
}

module.exports = { DashboardOffline, warmUpScript, WARM_PAGES, REFRESHED_DATA, NETWORK_FAILURES, NEEDS_INTERNET, requestBody };
