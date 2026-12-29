'use strict';
// GO ERP desktop: works on its own database and syncs with the dashboard every 30 seconds while online.
const path = require('node:path');
const { app, BrowserWindow, WebContentsView, ipcMain, safeStorage, shell, Menu, session } = require('electron');
const db = require('./db.cjs');
const { Store } = require('./store.cjs');
const { Api } = require('./api.cjs');
const { SyncEngine } = require('./sync.cjs');
const auth = require('./auth.cjs');
const printing = require('./printing.cjs');
const connection = require('./connection.cjs');
const { WaitingRequests } = require('./waiting.cjs');
const { replayScript: deferredReplayScript } = require('./offline/deferred.cjs');
const rules = require('./rules.cjs');
const money = require('./money.cjs');
const { startUpdates } = require('./updater.cjs');
const { posHandlers } = require('./handlers/pos.cjs');
const { clearKeepingDevice, restoreDevice, watchDevice } = require('./device-cookie.cjs');

/** The device cookie's copy, encrypted for this Windows user when the system allows it (device-cookie.cjs). */
function deviceCopy() {
  const file = path.join(app.getPath('userData'), 'device-cookie.json');
  let crypt;
  try {
    if (safeStorage.isEncryptionAvailable()) crypt = { encrypt: (text) => safeStorage.encryptString(text).toString('base64'),
      decrypt: (data) => safeStorage.decryptString(Buffer.from(data, 'base64')) };
  } catch { /* plain copy */ }
  return { file, crypt };
}
const { PageCache } = require('./offline/cache.cjs');
const { DashboardOffline, warmUpScript, WARM_PAGES, REFRESHED_DATA } = require('./offline/interceptor.cjs');
const { HomeOffline } = require('./offline/home.cjs');
const { OrdersBoardOffline, replayScript } = require('./offline/orders.cjs');
const { TakeawayOffline } = require('./offline/takeaway.cjs');
const { ExpensesOffline } = require('./offline/expenses.cjs');
const { EmployeesOffline } = require('./offline/employees.cjs');
const { StockOffline } = require('./offline/stock.cjs');
const { ShiftsOffline } = require('./offline/shifts.cjs');
const { ServiceOffline } = require('./offline/service.cjs');
const { DeliveryOffline } = require('./offline/delivery.cjs');

const SERVER = process.env.GOERP_SERVER || 'https://faskhansta.com';
// Lets the automatic tests run the app on a separate data folder.
if (process.env.GOERP_USER_DATA) app.setPath('userData', process.env.GOERP_USER_DATA);
const RENDERER = path.join(__dirname, '..', '..', 'dist', 'renderer', 'index.html');

if (!app.requestSingleInstanceLock()) app.quit();

let store;
let api;
let sync;
let pageCache; // the dashboard pages and files saved on this device
let boardPage; // the app orders board offline (actions taken without the internet)
let offline; // answers the dashboard window from the device while the internet is down
let mainWindow = null;
let current = null; // { user, branch } of the signed-in account
// What the signed-in person typed, kept in memory only, to sign the online dashboard window in as the same account.
let dashboardLogin = null;
let dashboardTarget = null;
// A cashier PC's clock is often wrong. Sales and the working day use the server's time from the last sync.
let clockOffset = 0;
const now = () => new Date(Date.now() + clockOffset);

function sealToken(token) {
  if (safeStorage.isEncryptionAvailable()) return { sealed: safeStorage.encryptString(token).toString('base64') };
  return { plain: token };
}

function openToken(device) {
  if (device.token && device.token.sealed) return safeStorage.decryptString(Buffer.from(device.token.sealed, 'base64'));
  return device.token && device.token.plain;
}

function publicDevice() {
  const device = store.device();
  return device ? { id: device.id, name: device.name, code: device.code, server: device.server } : null;
}

/**
 * «تذكرني» on the sign-in screen: the account's sign-in is kept on this device for the next time, the password sealed
 * by the operating system (as the device's own key) and never kept in the clear. Signing in without it forgets it.
 */
function rememberSignIn(values) {
  if (!values || !values.remember) {
    store.set('remembered_sign_in', null);
    return;
  }
  const login = String(values.login || '').trim().slice(0, 200);
  const password = String(values.password || '');
  store.set('remembered_sign_in', safeStorage.isEncryptionAvailable()
    ? { login, sealed: safeStorage.encryptString(password).toString('base64') } : { login });
}

function rememberedSignIn() {
  const saved = store.get('remembered_sign_in');
  if (!saved || !saved.login) return { remember: false, login: '', password: '' };
  let password = '';
  if (saved.sealed) {
    try { password = safeStorage.decryptString(Buffer.from(saved.sealed, 'base64')); } catch { password = ''; }
  }
  return { remember: true, login: saved.login, password };
}

function requireSession() {
  if (!current) throw new Error('سجّل الدخول أولًا.');
  // Permissions are re-read from the latest synced accounts on every action.
  const user = store.user(current.user.id);
  if (!user || !user.branches.includes(current.branch)) {
    current = null;
    dashboardLogin = null;
    resetDashboard();
    throw new Error('تغيرت صلاحيات الحساب. سجّل الدخول مرة أخرى.');
  }
  current.user = user;
  return current;
}

function printSettings() {
  return { printer: '', width: 72, kitchen_printer: '', auto_print: true, kitchen_auto: false, ...store.get('print', {}) };
}

function autostart() {
  try { return app.getLoginItemSettings().openAtLogin; } catch { return false; }
}

/** A copy of the device database once a day, kept for a week, next to the database itself. */
function backupDatabase() {
  try { db.backup(store.db, path.join(app.getPath('userData'), 'backups'), rules.operatingDay(now())); } catch { /* the next run tries again */ }
}

function branchInfo(value) {
  const branch = store.branches().find((each) => each.value === value) || { value, name: '', address: '', phone: '' };
  // The device's own receipts name another restaurant too, as the dashboard's do.
  const restaurant = store.get('restaurant');
  return restaurant && restaurant.name && restaurant.name !== branch.name ? { ...branch, name: [restaurant.name, branch.name].filter(Boolean).join(' - ') } : branch;
}

function sessionUser() {
  return current ? store.user(current.user.id) : null;
}

const handlers = {
  'app:info': () => ({ version: app.getVersion(), server: SERVER, device: publicDevice(), branches: store.branches(),
    session: current, sync: sync.status(), print: printSettings(), autostart: autostart(), embed: EMBED, dashboard_shown: dashboardShown,
    offline_mode: watch.offline, dashboard_copy: current ? offline.hasCopy(sessionUser()) : false }),

  // The person's computer says the network is gone: the app checks the dashboard before working from the device
  // (Windows sometimes says so while the internet works).
  'app:network': (values) => {
    if (values.online === false) {
      suspectOffline('the computer reports no network');
    } else {
      sync.kick();
    }
    return watch.offline;
  },

  'app:autostart': (values) => {
    requireSession();
    if (app.isPackaged) app.setLoginItemSettings({ openAtLogin: !!values.enabled });
    return autostart();
  },

  'customers:lookup': (values) => {
    requireSession();
    return store.customer(values.phone);
  },

  'setup:enroll': async (values) => {
    if (store.device()) throw new Error('هذا الجهاز مجهز بالفعل.');
    let result;
    try {
      result = await api.enroll({ login: values.login, password: values.password, device_name: values.device_name,
        branches: values.branches || undefined });
    } catch (error) {
      if (error.status === 0) throw new Error('لا يوجد اتصال بالإنترنت. تجهيز الجهاز أول مرة يحتاج إنترنت.');
      throw error;
    }
    if (result.choose_branches) return { choose: result.branches };
    const code = result.device.id.replace(/[^a-f0-9]/gi, '').slice(-3).toUpperCase();
    store.saveDevice({ id: result.device.id, name: values.device_name || 'GO ERP', code, server: SERVER,
      token: sealToken(result.token), enrolled_at: new Date().toISOString() }, result.device.branches);
    sync.state.device_revoked = false;
    await sync.run({ refresh: true });
    return { done: true, users: store.userCount() };
  },

  // Only a device the server stopped can be set up again; its saved invoices stay on the device.
  'setup:reset': () => {
    if (!sync.state.device_revoked) throw new Error('الجهاز يعمل بشكل طبيعي.');
    store.forgetDevice();
    pageCache.forgetAll();
    warmedAt.clear(); // the next sign-in saves the pages for offline use again
    current = null;
    dashboardLogin = null;
    resetDashboard();
    sync.state.device_revoked = false;
    return true;
  },

  /**
   * The person sets this device up again, e.g. with another account (another branch, or the owner's). Everything
   * recorded here goes to the dashboard first; with anything still unsent, or an order still open here, nothing
   * changes. Then the server stops the old setup and the app shows the setup screen.
   */
  'setup:release': async (values) => {
    const session = requireSession();
    if (!auth.verifyPassword(String((values && values.password) || ''), store.passwordHash(session.user.id))) {
      throw new Error('كلمة المرور غير صحيحة.');
    }
    const device = store.device();
    if (!device) throw new Error('الجهاز غير مجهز.');
    const offline = new Error('إعادة تجهيز الجهاز محتاجة إنترنت عشان الجهاز يبعت كل عملياته للداشبورد الأول. اتصل بالإنترنت وحاول تاني.');
    // Open dine-in and delivery orders move to the dashboard on one pass and are sent on the next.
    for (let pass = 0; pass < 4; pass++) {
      await sync.run();
      if (sync.state.device_revoked) break;
      if (sync.state.online === false) throw offline;
      const left = store.releaseBlockers();
      if (!left.pending && !left.open) break;
    }
    const left = store.releaseBlockers();
    if (left.open) {
      throw new Error(`فيه ${left.open === 1 ? 'طلب لسه مفتوح' : `${left.open} طلبات لسه مفتوحة`} على الجهاز (تحت). حصّله من مكانه أو ألغيه من هنا، `
        + 'وبعدين اضغط «إلغاء التجهيز الحالي» تاني، عشان مفيش حاجة تضيع.');
    }
    if (left.pending) {
      throw new Error(`فيه ${left.pending} عملية لسه ما اتبعتتش للداشبورد. استنى المزامنة (كل ٣٠ ثانية) وأعد المحاولة، عشان مفيش حاجة تضيع.`);
    }
    if (sync.state.device_revoked) {
      console.log('[goerp] set up again: the server had already stopped this device');
    } else {
      try {
        await api.release(device, openToken(device));
        console.log('[goerp] set up again: the server stopped the old setup');
      } catch (error) {
        console.log(`[goerp] set up again: the server answered ${error.status}`);
        if (error.status === 0) throw offline;
        if (error.status === 404) throw new Error('إعادة تجهيز الجهاز محتاجة تحديث السرفر الأول. لم يتغير أي شيء على الجهاز.');
        if (error.status !== 401) throw error; // 401: the server had already stopped it
      }
    }
    store.forgetDevice();
    pageCache.forgetAll();
    warmedAt.clear(); // the next sign-in saves the pages for offline use again
    current = null;
    dashboardLogin = null;
    await resetDashboard();
    sync.state.device_revoked = false;
    return { done: true };
  },

  // «تذكرني»: what the sign-in screen starts with.
  'auth:remembered': () => rememberedSignIn(),

  'auth:login': async (values) => {
    const user = auth.login(store, values.login, values.password);
    rememberSignIn(values);
    const usable = user.branches.filter((value) => store.catalog(value));
    const branch = usable.includes(values.branch) ? values.branch : (usable[0] || user.branches[0]);
    // A previous account's dashboard session never carries over to the next person.
    await resetDashboard();
    current = { user, branch };
    // The dashboard finds an account by email, or by its mobile typed with one extra leading zero.
    dashboardLogin = { login: user.email ? String(user.email) : '0' + String(user.mobile), password: String(values.password || '') };
    return current;
  },

  // The orders still open on this device (they hold back setting it up again), and cancelling one of them.
  'setup:open-orders': () => {
    requireSession();
    return store.openOrders();
  },

  'setup:cancel-order': (values) => {
    const session = requireSession();
    const done = store.dropOpenOrder(session.user, String((values && values.id) || ''));
    if (done) console.log('[goerp] an open order was cancelled before setting the device up again');
    return done;
  },

  'auth:logout': async () => {
    current = null;
    dashboardLogin = null;
    await resetDashboard();
    return true;
  },

  'auth:branch': (values) => {
    const session = requireSession();
    if (!session.user.branches.includes(values.branch)) throw new Error('الفرع غير متاح لهذا الحساب.');
    session.branch = values.branch;
    return session;
  },

  ...posHandlers({ get store() { return store; }, get sync() { return sync; }, requireSession, printSettings, branchInfo, now }),

  'print:printers': async () => {
    const list = mainWindow ? await mainWindow.webContents.getPrintersAsync() : [];
    return list.map((printer) => ({ name: printer.name, label: printer.displayName || printer.name, default: !!printer.isDefault }));
  },

  'print:settings': (values) => {
    if (values && Object.keys(values).length) {
      const name = (value) => String(value || '').slice(0, 200);
      store.set('print', { printer: name(values.printer), kitchen_printer: name(values.kitchen_printer),
        width: Number(values.width) === 58 ? 58 : 72, auto_print: values.auto_print !== false, kitchen_auto: values.kitchen_auto === true });
      if (dashboardView) installDirectPrint(dashboardView.webContents);
    }
    return printSettings();
  },

  'print:test': async () => {
    const session = requireSession();
    const branch = branchInfo(session.branch);
    const html = printing.receipt({ local_number: 'تجربة', paid_at: now().toISOString(), actor_name: session.user.name, channel: 'takeaway',
      data: { customer_phone: '-', customer_name: '', notes: 'طباعة تجريبية' },
      totals: { items: [{ name: 'صنف تجريبي', option_label: '', quantity_mode: 'piece', quantity_millis: 1000, unit_price_cents: 100, total_cents: 100 }],
        subtotal_cents: 100, discount_cents: 0, service_cents: 0, delivery_cents: 0, tax_cents: 0, total_cents: 100, cash_received_cents: 100, change_cents: 0 } },
    branch, printSettings());
    return printing.print(BrowserWindow, html, printSettings());
  },

  'sync:status': () => ({ ...sync.status(), rejected_list: store.rejectedOperations() }),

  'sync:now': async () => { await sync.run({ refresh: true }); return sync.status(); },

  // The live dashboard, signed in as the same account, fills the window while online: the same pages,
  // menus and permissions as on the server.
  'dashboard:open': (values) => {
    requireSession();
    return showDashboard(values.page);
  },

  // The device's own screens: used while offline, or whenever the person picks them.
  'dashboard:hide': () => {
    hideDashboard();
    return true;
  },

  // The dashboard fills the window; the status bar takes its strip only while the internet is off or a message waits.
  'dashboard:bar': (values) => {
    barShown = values.visible === true;
    layoutDashboard();
    return barShown;
  },
};

// The dashboard's «برنامج الكمبيوتر» page: inside the app it also shows this device's part (setup, orders, printers).
const PROGRAM_PAGE = '/admin/desktop-dashboard';
const DASHBOARD_PAGES = { home: '/admin/dashboard', shifts: '/admin/branch-shifts', expenses: '/admin/branch-expenses', program: PROGRAM_PAGE };
const BAR_HEIGHT = 34; // the app's status bar, under the dashboard only while it has something to say
let barShown = false;
const EMBED = process.env.GOERP_DASHBOARD_VIEW !== 'off';
let dashboardView = null;
let dashboardShown = false;
let dashboardSignedIn = false; // a dashboard page loaded after signing in
let dashboardLoggingOut = false; // the person used the dashboard's own sign-out
let dashboardLastAutoLogin = 0;
const dashboardPopups = new Set();

function notifyDashboard(event) {
  if (mainWindow && !mainWindow.isDestroyed()) mainWindow.webContents.send('dashboard:event', event);
}

function sameServer(url) {
  try { return new URL(url).origin === new URL(SERVER).origin; } catch { return false; }
}

function layoutDashboard() {
  if (!dashboardView || !mainWindow || mainWindow.isDestroyed()) return;
  const [width, height] = mainWindow.getContentSize();
  dashboardView.setBounds({ x: 0, y: 0, width, height: Math.max(0, height - (barShown ? BAR_HEIGHT : 0)) });
}

/** What the program does when it switches (the watch below decides when). */
function connectionChanged(value, reason) {
  console.log(`[goerp] ${new Date().toISOString().slice(11, 19)} ${value ? 'offline' : 'online'}${reason ? ': ' + reason : ''}`);
  // Offline: once the device answers, the dashboard pages send again what still waits on a line that hangs (see
  // resendScript), so a sale started just before the switch is saved and printed from the device.
  offline.setOffline(value).catch(() => {}).then(() => { if (value) resendWaiting(); });
  notifyDashboard({ type: 'connection', online: !value });
  sendDeviceBranches();
  if (!value) {
    refreshSince = Date.now();
    refreshWhenIdle();
    // Back online: everything saved is read again from the dashboard (what changed while the device was offline), from
    // whatever page is shown (one shown from the device's copy reloads only once it is idle, which may be never).
    warmedAt.clear();
    const contents = dashboardView && dashboardView.webContents;
    copyLog(`back online (signed in: ${dashboardSignedIn}, page from the copy: ${!!contents && fromCopy.has(contents)})`);
    if (contents && dashboardSignedIn) warmUp(contents, { soon: true });
  }
}

/**
 * The app works from the device only while the dashboard cannot be reached, or answers too slowly to work on: one request
 * that failed or took too long, a sync cut short or Windows saying the network is gone are not enough. Each makes the
 * app ask the dashboard for a small file twice, a second apart; only when neither answer comes within PROBE_TIMEOUT does
 * it switch to the device's copy. While it works from the device it asks again every few seconds and goes back to the
 * dashboard once it answers steadily.
 */
const PROBE_TIMEOUT = 2500;
const PROBE_PAUSE = Number(process.env.GOERP_PROBE_PAUSE_MS) || 1000;
const RECOVERY_EVERY = Number(process.env.GOERP_RECOVERY_MS) || 10000;

async function dashboardAnswers() {
  const asked = Date.now();
  try {
    const response = await require('electron').net.fetch(`${SERVER}/robots.txt?goerp=${Date.now()}`,
      { cache: 'no-store', signal: AbortSignal.timeout(PROBE_TIMEOUT) });
    // Any answer of the site (not its gateway answering for it) means the internet and the dashboard work.
    return !connection.GATEWAY.has(response.status);
  } catch {
    // A line busy with the pages' own files may hold this one back: it works as long as the pages get quick answers.
    return waitingRequests.answeredSince(asked);
  }
}

const watch = new connection.ConnectionWatch({
  answers: dashboardAnswers, pause: PROBE_PAUSE, every: RECOVERY_EVERY, changed: connectionChanged,
  runSync: () => sync.restart().catch(() => {}),
  stillOnline: (reason) => {
    console.log(`[goerp] ${new Date().toISOString().slice(11, 19)} still online (${reason})`);
    // A page the device showed in place of that one failed load goes back to the dashboard's own once it is idle.
    refreshSince = Date.now();
    refreshWhenIdle();
  },
});

function suspectOffline(reason) {
  return watch.suspect(reason);
}

// The dashboard windows' requests that hang: the app checks the dashboard a few seconds after the click, instead of when
// the next sync fails.
let slowCheckedAt = 0;
const waitingRequests = new WaitingRequests({ origin: new URL(SERVER).origin,
  slow: (url) => {
    // A page waits with many requests at once: one check every few seconds answers for all of them.
    if (watch.offline || Date.now() - slowCheckedAt < 4000) return;
    slowCheckedAt = Date.now();
    suspectOffline('no answer yet ' + new URL(url).pathname);
  } });

// Windows whose current page came from the device's copy: reloaded from the dashboard once it is idle online.
const fromCopy = new WeakSet();
let refreshTimer = null;
let refreshSince = 0;

function refreshWhenIdle() {
  clearTimeout(refreshTimer);
  const contents = dashboardView && dashboardView.webContents;
  if (watch.offline || !contents || contents.isDestroyed() || !fromCopy.has(contents)) return;
  // Dine-in orders opened offline move to the dashboard first (a few seconds), so the reloaded floor shows them on their
  // tables and nobody seats a table that is already taken. Never more than a minute.
  if (store.waitingMoves() > 0 && Date.now() - refreshSince < 60000) { refreshTimer = setTimeout(refreshWhenIdle, 2000); return; }
  contents.executeJavaScript('!window.DashboardSPA || window.DashboardSPA.isIdle()').then((idle) => {
    if (watch.offline || contents.isDestroyed()) return;
    copyLog(idle ? 'the page from the copy reloads from the dashboard' : 'the page from the copy waits until it is idle');
    if (!idle) { refreshTimer = setTimeout(refreshWhenIdle, 15000); return; }
    dashboardTarget = contents.getURL();
    contents.reload();
  }).catch((error) => { copyLog('the page from the copy could not be checked: ' + (error && error.message)); refreshTimer = setTimeout(refreshWhenIdle, 15000); });
}

// The device's copy of the dashboard follows the sync, so offline the program shows what the dashboard showed at the
// last sync (after the dashboard's numbers were set back to zero, zero), with this device's own work added on top:
//   - after a sync, at most every 5 minutes: the home page with its numbers, and the lists the offline pages start
//     from (stock, expenses, shift, employees) that this account opened lately;
//   - every 30 minutes, when the account opens the dashboard and as soon as the internet is back: every page of its
//     menu too (a new look or page on the dashboard reaches the device that way).
const NUMBERS_EVERY = 5 * 60 * 1000;
const copyLog = (text) => { if (process.env.GOERP_DEBUG_SYNC) console.log(`[goerp] ${new Date().toISOString().slice(11, 19)} copy: ${text}`); };
const PAGES_EVERY = 30 * 60 * 1000;
const warmedAt = new Map(); // account id -> { numbers, pages }: when they were last read from the dashboard
const warming = new Map(); // account id -> the reading going on now (a new page load ends it)

function warmUp(contents, { soon = false } = {}) {
  const user = sessionUser();
  if (!user || watch.offline || !contents || contents.isDestroyed() || warming.has(user.id)) {
    if (soon || !warmedAt.has(user && user.id)) copyLog(`not now (${!user ? 'no account' : watch.offline ? 'offline' : !contents || contents.isDestroyed() ? 'no window' : 'already reading'})`);
    return;
  }
  const now = Date.now();
  const last = warmedAt.get(user.id) || { numbers: 0, pages: 0 };
  if (now - last.numbers < NUMBERS_EVERY) return;
  const all = now - last.pages >= PAGES_EVERY;
  const week = new Date(now - 7 * 24 * 3600 * 1000);
  // A list not opened for a week is not kept (offline its page starts from the list the saved page came with); the
  // others are read again below.
  pageCache.forgetOlder('u:' + user.id, 'data', week);
  const lists = pageCache.recent('u:' + user.id, 'data', { since: week, limit: 200 })
    .filter((address) => { try { return REFRESHED_DATA.test(new URL(address).pathname); } catch { return false; } }).slice(0, 20);
  // The print pages of the app orders on the board, so «مندوب الفرع» prints them offline too.
  const prints = boardPage ? boardPage.printPages(user) : [];
  const reading = {};
  warming.set(user.id, reading);
  const done = () => { if (warming.get(user.id) === reading) warming.delete(user.id); };
  setTimeout(() => {
    if (warming.get(user.id) !== reading) return copyLog('replaced by a newer reading'); // the page changed: its load reads the copy
    if (contents.isDestroyed() || watch.offline || !current || current.user.id !== user.id) {
      copyLog('stopped before reading');
      return done();
    }
    copyLog(`reading ${all ? 'every page' : 'the home page'} and ${lists.length} lists`);
    const started = Date.now();
    const stuck = setTimeout(done, 5 * 60 * 1000);
    // Recorded once read: a reading cut short (the page reloaded, the internet dropped) is done again with the next sync.
    contents.executeJavaScript(warmUpScript({ pages: all ? WARM_PAGES : [DASHBOARD_PAGES.home], data: lists, prints }))
      .then(() => { copyLog('read'); if (!watch.offline) warmedAt.set(user.id, { numbers: started, pages: all ? started : last.pages }); })
      .catch((error) => copyLog('cut short: ' + (error && error.message)))
      .finally(() => { clearTimeout(stuck); done(); });
  }, soon ? 1500 : 4000);
}

// Actions on app orders taken offline go to the board's own action once the dashboard answers again, in their order and
// as the account that took them (the dashboard's session is that account's).
let replaying = false;

function replayBoard() {
  const user = sessionUser();
  const contents = dashboardView && dashboardView.webContents;
  if (replaying || !user || watch.offline || !dashboardSignedIn || !contents || contents.isDestroyed() || contents.isLoading()) return;
  const commands = store.pendingBoardCommands(user.id);
  if (!commands.length) return;
  replaying = true;
  contents.executeJavaScript(replayScript(commands.slice(0, 20)))
    .then((results) => {
      for (const result of Array.isArray(results) ? results : []) {
        if (!result || !result.id) continue;
        if (result.done) store.finishBoardCommand(result.id, 'done');
        else if (result.rejected) store.finishBoardCommand(result.id, 'rejected', result.message || 'الداشبورد رفض الإجراء على الطلب.');
        else store.retryBoardCommand(result.id, result.error || null);
      }
      console.log(`[goerp] app order actions sent: ${(results || []).filter((result) => result && result.done).length} of ${commands.length}`);
      if (mainWindow && !mainWindow.isDestroyed()) mainWindow.webContents.send('sync:status', sync.status());
    })
    .catch(() => {})
    .finally(() => { replaying = false; });
}

// The pages' other operations done offline go to the dashboard as the account that did them (the dashboard's session is
// that account's), in their order, once it answers.
let replayingDeferred = false;

function replayDeferred() {
  const user = sessionUser();
  const contents = dashboardView && dashboardView.webContents;
  if (replayingDeferred || !user || watch.offline || !dashboardSignedIn || !contents || contents.isDestroyed() || contents.isLoading()) return;
  const requests = store.pendingDeferred(user.id);
  if (!requests.length) return;
  replayingDeferred = true;
  contents.executeJavaScript(deferredReplayScript(requests.slice(0, 20)))
    .then((results) => {
      for (const result of Array.isArray(results) ? results : []) {
        if (!result || !result.id) continue;
        if (result.done) store.finishDeferred(result.id, 'done');
        else if (result.rejected) store.finishDeferred(result.id, 'rejected', result.message || 'الداشبورد رفض العملية.');
        else store.retryDeferred(result.id, result.error || null);
      }
      console.log(`[goerp] operations done offline sent: ${(results || []).filter((result) => result && result.done).length} of ${requests.length}`);
      if (mainWindow && !mainWindow.isDestroyed()) mainWindow.webContents.send('sync:status', sync.status());
    })
    .catch(() => {})
    .finally(() => { replayingDeferred = false; });
}

/** Pictures of a receipt (the logo) from the device's copy, so it prints the same with the internet down. */
function inlineImages(html, base) {
  return html.replace(/(<img\b[^>]*?\bsrc=")([^"]+)(")/gi, (match, start, src, end) => {
    let url;
    try { url = new URL(src.replace(/&amp;/g, '&'), base).href; } catch { return match; }
    if (url.startsWith('data:')) return match;
    const copy = offline.printCopyOf(url);
    return copy ? `${start}data:${copy.contentType};base64,${copy.body.toString('base64')}${end}` : match;
  });
}

function createDashboardView() {
  const dashboardSession = session.fromPartition('persist:dashboard');
  const allowed = new Set(['notifications', 'geolocation', 'clipboard-sanitized-write', 'fullscreen']);
  waitingRequests.watch(dashboardSession.webRequest);
  dashboardSession.setPermissionRequestHandler((webContents, permission, callback) => callback(allowed.has(permission)));
  // backgroundThrottling off: new-order alerts keep sounding while the device's screens are in front.
  // The GO opening greets the person after signing in, as in a browser: the app signs the dashboard in itself, without a
  // click inside it, so its sound may play without one.
  const dashboardPreferences = { partition: 'persist:dashboard', sandbox: true, contextIsolation: true, backgroundThrottling: false,
    autoplayPolicy: 'no-user-gesture-required', preload: path.join(__dirname, 'dashboard-preload.cjs') };
  dashboardView = new WebContentsView({ webPreferences: dashboardPreferences });
  dashboardView.setBackgroundColor('#091320'); // the dashboard's own dark background, never a white flash
  dashboardSignedIn = false;
  dashboardLoggingOut = false;
  dashboardLastAutoLogin = 0;
  const contents = dashboardView.webContents;
  fullScreenKey(contents);
  contents.setWindowOpenHandler(({ url }) => {
    // Print views and other dashboard pop-ups open as app windows with the same session; other sites open in the browser.
    if (sameServer(url)) {
      return { action: 'allow', overrideBrowserWindowOptions: { autoHideMenuBar: true, webPreferences: dashboardPreferences } };
    }
    if (/^https?:\/\//.test(url)) shell.openExternal(url);
    return { action: 'deny' };
  });
  contents.on('did-create-window', (popup) => {
    offline.attach(popup.webContents).catch(() => {});
    dashboardPopups.add(popup);
    popup.on('closed', () => dashboardPopups.delete(popup));
    popup.webContents.on('dom-ready', () => installDirectPrint(popup.webContents));
  });
  contents.on('dom-ready', () => installDirectPrint(contents));
  // The dashboard's own sign-out link (navbar: /admin/adminLogout).
  contents.on('will-navigate', (event, url) => {
    if (sameServer(url) && /^\/admin\/(adminLogout|logout)\/?$/i.test(new URL(url).pathname)) {
      if (!dashboardLoggingOut) console.log('[goerp] the dashboard\'s own sign-out');
      dashboardLoggingOut = true;
      coverForSignOut();
    }
  });
  contents.on('did-finish-load', () => onDashboardLoad(contents));
  contents.on('did-fail-load', (event, code, description, url, mainFrame) => {
    if (!mainFrame || code === -3) return; // -3: replaced by another load
    // Neither the dashboard nor a saved copy could show the page: the app's own screens take over.
    clearTimeout(dashboardWaiting);
    dashboardWaiting = null;
    notifyDashboard({ type: 'unavailable' });
  });
}

/**
 * The dashboard prints a receipt from a hidden frame (DashboardPrint) or from a print page. With a printer chosen
 * in the app's settings, that receipt goes straight to the printer, as the branches' direct-print Chrome launcher
 * did; without one, the usual print window opens.
 */
function directPrintScript() {
  return `(() => {
    window.__goerpDirectPrint = ${!!printSettings().printer};
    if (window.__goerpPrintHook) return;
    window.__goerpPrintHook = true;
    const send = (doc) => window.postMessage({ goerp: 'print-receipt', html: '<!doctype html>\\n' + doc.documentElement.outerHTML, base: doc.baseURI }, '*');
    const install = (frame) => {
      let child;
      try { child = frame.contentWindow; } catch (_) { return; }
      if (!child || child.__goerpHooked) return;
      child.__goerpHooked = true;
      const original = child.print.bind(child);
      child.print = function () {
        if (!window.__goerpDirectPrint) return original();
        try { send(child.document); } catch (_) { return original(); }
        // The dashboard finishes its print job as after a closed print window.
        setTimeout(() => { try { child.dispatchEvent(new Event('afterprint')); window.dispatchEvent(new Event('afterprint')); } catch (_) {} }, 0);
      };
    };
    // Capture runs before the dashboard's own load handler, so the frame is ready before it prints.
    document.addEventListener('load', (event) => { if (event.target && event.target.tagName === 'IFRAME') install(event.target); }, true);
    const ownPrint = window.print.bind(window);
    window.print = function () {
      if (!window.__goerpDirectPrint) return ownPrint();
      send(document);
      setTimeout(() => window.dispatchEvent(new Event('afterprint')), 0);
    };
  })()`;
}

function installDirectPrint(contents) {
  if (contents && !contents.isDestroyed()) waitingRequests.loaded(contents.id);
  if (contents && !contents.isDestroyed() && sameServer(contents.getURL())) {
    contents.executeJavaScript(directPrintScript()).catch(() => {});
    contents.executeJavaScript(resendScript()).catch(() => {});
  }
}

/**
 * A weak line often hangs instead of failing: a request the page sent just before the app switched to the device (the
 * invoice's price, the sale itself) would wait for minutes and the cashier could neither finish nor print. The page's
 * own requests to the dashboard are kept, and when the app switches offline each one still waiting is sent again, now
 * answered from the device. Sales carry their operation number, so one that did reach the dashboard is not counted twice.
 * It runs before the page's own scripts (interceptor.cjs), so the dashboard's in-place page switch goes through it too.
 */
function resendScript() {
  return `(() => {
    if (window.__goerpResend || window !== window.top) return;
    window.__goerpResend = true;
    const original = window.fetch.bind(window);
    const waiting = new Set();
    window.addEventListener('goerp-offline', () => { for (const entry of [...waiting]) entry.again(); });
    window.fetch = function (input, init) {
      let url;
      try { url = new URL(typeof input === 'string' || input instanceof URL ? String(input) : '', location.href); } catch (_) { return original(input, init); }
      const body = init && init.body;
      const repeatable = body == null || typeof body === 'string' || body instanceof URLSearchParams || body instanceof FormData;
      // A plain form of the dashboard (its page switch sends it) carries no operation number: sent once only.
      const plainForm = !/^(GET|HEAD)$/i.test((init && init.method) || 'GET') && new Headers((init && init.headers) || {}).has('X-Dashboard-SPA');
      if (url.origin !== location.origin || !repeatable || plainForm) return original(input, init);
      const caller = init && init.signal;
      return new Promise((resolve, reject) => {
        let done = false, controller = null;
        const entry = {};
        const finish = (settle, value) => { if (done) return; done = true; waiting.delete(entry); settle(value); };
        const send = () => {
          const mine = new AbortController();
          controller = mine;
          if (caller) {
            if (caller.aborted) mine.abort(caller.reason);
            else caller.addEventListener('abort', () => mine.abort(caller.reason), { once: true });
          }
          original(input, Object.assign({}, init, { signal: mine.signal })).then(
            (response) => { if (mine === controller) finish(resolve, response); },
            (error) => { if (mine === controller) finish(reject, error); });
        };
        entry.again = () => {
          if (done || (caller && caller.aborted)) return;
          const previous = controller;
          send();
          previous.abort();
        };
        waiting.add(entry);
        send();
      });
    };
  })()`;
}

/**
 * The app switched offline: the dashboard windows send again what still waits (resendScript), and a page still loading is
 * asked for again, from the device.
 */
function resendWaiting() {
  const windows = [dashboardView && dashboardView.webContents, ...[...dashboardPopups].map((popup) => !popup.isDestroyed() && popup.webContents)];
  for (const contents of windows) {
    if (!contents || contents.isDestroyed()) continue;
    const page = contents.isLoadingMainFrame() && waitingRequests.loading(contents.id);
    if (page) contents.loadURL(page).catch(() => {});
    else contents.executeJavaScript("window.dispatchEvent(new Event('goerp-offline'))").catch(() => {});
  }
}

async function showDashboard(page) {
  if (!EMBED || !current || !mainWindow) return false;
  const user = sessionUser();
  let path = DASHBOARD_PAGES[page] || DASHBOARD_PAGES.home;
  if (watch.offline) {
    // Offline the dashboard opens from this account's saved pages; without any, the app's own screens are used.
    // (unless the internet is just back and the dashboard answers now).
    const saved = offline.hasCopy(user) && (page !== 'program' || offline.hasPage(user, PROGRAM_PAGE));
    if (!saved && !(await watch.backNow())) return false;
    if (!current || !mainWindow) return false;
    if (watch.offline && (!page || page === 'home')) path = offline.landing(user) || path;
  }
  const target = SERVER + path;
  dashboardTarget = page && page !== 'home' ? target : null;
  if (!dashboardView) {
    createDashboardView();
    await offline.attach(dashboardView.webContents);
    dashboardView.webContents.loadURL(target);
  } else if (page || dashboardView.webContents.getURL() === '') {
    dashboardView.webContents.loadURL(target);
  }
  if (!current || !mainWindow || mainWindow.isDestroyed() || !dashboardView) return false;
  if (!dashboardShown && !dashboardSignedIn) {
    // Shown once its first page is there: the app signs the dashboard in first, so neither an empty window nor the
    // dashboard's sign-in page shows in between. Never more than 15 seconds.
    notifyDashboard({ type: 'opening' });
    clearTimeout(dashboardWaiting);
    dashboardWaiting = setTimeout(attachDashboard, 15000);
    return true;
  }
  return attachDashboard();
}

let dashboardWaiting = null; // a dashboard window opening, not shown yet

function attachDashboard() {
  clearTimeout(dashboardWaiting);
  dashboardWaiting = null;
  if (!current || !mainWindow || mainWindow.isDestroyed() || !dashboardView) return false;
  if (!dashboardShown) {
    mainWindow.contentView.addChildView(dashboardView);
    dashboardShown = true;
  }
  layoutDashboard();
  dashboardView.webContents.focus();
  notifyDashboard({ type: 'shown' });
  return true;
}

// The dashboard's own sign-out (its navbar link): the app's sign-out screen covers the dashboard at once, so the
// dashboard's sign-in page (where its sign-out ends) never shows in the app; the app's own sign-in screen follows.
let signOutTimer = null;

function coverForSignOut() {
  clearTimeout(dashboardWaiting);
  dashboardWaiting = null;
  if (dashboardView && dashboardShown && mainWindow && !mainWindow.isDestroyed()) mainWindow.contentView.removeChildView(dashboardView);
  dashboardShown = false;
  notifyDashboard({ type: 'signing-out' });
  // A dashboard that never answers the sign-out does not keep the app waiting: it signs out anyway.
  clearTimeout(signOutTimer);
  signOutTimer = setTimeout(() => {
    if (!dashboardLoggingOut) return;
    console.log('[goerp] signed out of the app (the dashboard did not finish its sign-out)');
    signedOutWithDashboard();
  }, 15000);
}

function signedOutWithDashboard() {
  clearTimeout(signOutTimer);
  dashboardLoggingOut = false;
  notifyDashboard({ type: 'signed-out' });
}

function hideDashboard() {
  clearTimeout(dashboardWaiting);
  dashboardWaiting = null;
  if (dashboardView && dashboardShown && mainWindow && !mainWindow.isDestroyed()) mainWindow.contentView.removeChildView(dashboardView);
  dashboardShown = false;
  notifyDashboard({ type: 'hidden' });
}

let signInAgain = null; // the dashboard's sign-in tried again once its minute is over

/** Signs the dashboard in as the app's account; a sign-out chosen inside the dashboard signs out of the app too. */
async function onDashboardLoad(contents) {
  let url;
  try { url = new URL(contents.getURL()); } catch { return; }
  if (!sameServer(url.href)) return;
  // The app answered the sign-out itself (no internet) and is already signing out.
  if (/^\/admin\/(adminLogout|logout)\/?$/i.test(url.pathname)) return;
  if (url.pathname.replace(/\/+$/, '') === '/admin/login') {
    if (dashboardLoggingOut) {
      console.log('[goerp] signed out of the app with the dashboard');
      signedOutWithDashboard();
      return;
    }
    if (watch.offline) {
      // No signing in without the internet: back to a saved page; the dashboard signs in again once online.
      const landing = offline.landing(sessionUser() || { id: 0, can_checkout: false });
      if (landing) contents.loadURL(SERVER + landing);
      return;
    }
    // First sign-in, or the dashboard session expired: sign in again, at most once a minute. Back on the sign-in page
    // sooner (the last try did not go through): tried again once the minute is over, if the page is still there.
    if (!dashboardLogin) return;
    const wait = 60000 - (Date.now() - dashboardLastAutoLogin);
    if (wait > 0) {
      clearTimeout(signInAgain);
      signInAgain = setTimeout(() => {
        if (contents.isDestroyed() || contents.isLoading()) return;
        try { if (new URL(contents.getURL()).pathname.replace(/\/+$/, '') === '/admin/login') onDashboardLoad(contents); } catch { /* left the page */ }
      }, wait + 500);
      return;
    }
    clearTimeout(signInAgain);
    dashboardLastAutoLogin = Date.now();
    const { login, password } = dashboardLogin;
    await contents.executeJavaScript(`(() => {
      const form = document.querySelector('[data-dashboard-login]') || document.querySelector('form[action*="signin"]');
      if (!form) return false;
      form.querySelector('[name="email"]').value = ${JSON.stringify(login)};
      form.querySelector('[name="password"]').value = ${JSON.stringify(password)};
      if (form.requestSubmit) form.requestSubmit(); else form.submit();
      return true;
    })()`).catch(() => {});
    return;
  }
  dashboardSignedIn = true;
  notifyDashboard({ type: 'loaded' });
  // A reading going on in the page before this one ended with it.
  warming.clear();
  warmUp(contents);
  setTimeout(replayBoard, 2000);
  if (dashboardTarget && !url.href.startsWith(dashboardTarget)) {
    const target = dashboardTarget;
    dashboardTarget = null;
    contents.loadURL(target);
    return;
  }
  dashboardTarget = null;
  if (dashboardWaiting && dashboardView && contents === dashboardView.webContents) attachDashboard();
}

async function resetDashboard() {
  clearTimeout(dashboardWaiting);
  dashboardWaiting = null;
  for (const popup of dashboardPopups) if (!popup.isDestroyed()) popup.destroy();
  dashboardPopups.clear();
  if (dashboardView) {
    if (dashboardShown && mainWindow && !mainWindow.isDestroyed()) mainWindow.contentView.removeChildView(dashboardView);
    if (!dashboardView.webContents.isDestroyed()) dashboardView.webContents.close();
  }
  dashboardView = null;
  dashboardShown = false;
  dashboardSignedIn = false;
  dashboardTarget = null;
  const copy = deviceCopy();
  try { await clearKeepingDevice(session.fromPartition('persist:dashboard'), new URL(SERVER).origin, copy.file, copy.crypt); } catch { /* nothing stored yet */ }
}

// The button on the "nothing saved for this account yet" page.
ipcMain.on('dashboard:device-screens', (event) => {
  if (!dashboardView || event.sender !== dashboardView.webContents) return;
  hideDashboard();
});

/**
 * Without the internet the dashboard pages run from this device, which has only the branches it was set up for: the
 * dashboard preload marks the other branches in the pages' branch lists as not set up here.
 */
function deviceBranches() {
  return { offline: watch.offline, branches: store.device() ? store.branches().map((branch) => branch.value) : [] };
}

function sendDeviceBranches() {
  const contents = dashboardView && dashboardView.webContents;
  if (contents && !contents.isDestroyed()) contents.send('goerp:branches', deviceBranches());
}

ipcMain.handle('dashboard:branches', (event) => {
  if (!dashboardView || event.sender !== dashboardView.webContents) return { offline: false, branches: [] };
  return deviceBranches();
});

/**
 * This device's part of the «برنامج الكمبيوتر» page, drawn there by the dashboard preload: only from that page in
 * the app's dashboard window, and only these actions.
 */
const DEVICE_ACTIONS = {
  state: () => {
    const session = requireSession();
    const status = sync.status();
    return { version: app.getVersion(), device: publicDevice(), branches: store.branches().map((branch) => ({ value: branch.value, name: branch.name })),
      user: { id: session.user.id, name: session.user.name }, sync: { online: status.online, last_sync_at: status.last_sync_at, pending: status.pending || 0,
        rejected: status.rejected || 0, last_error: status.last_error || '' }, rejected: store.rejectedOperations(), orders: store.openOrders(),
      print: printSettings(), autostart: autostart() };
  },
  sync: () => handlers['sync:now'](),
  'cancel-order': (values) => handlers['setup:cancel-order'](values),
  release: async (values) => {
    const result = await handlers['setup:release'](values);
    notifyDashboard({ type: 'device-reset' });
    return result;
  },
  printers: () => handlers['print:printers'](),
  'print-settings': (values) => { requireSession(); return handlers['print:settings'](values); },
  'print-test': () => handlers['print:test'](),
  autostart: (values) => handlers['app:autostart'](values),
};

ipcMain.handle('dashboard:device', async (event, request) => {
  const refused = { ok: false, error: 'طلب غير مسموح.' };
  if (!dashboardView || event.sender !== dashboardView.webContents || !event.senderFrame || event.senderFrame.parent) return refused;
  let url;
  try { url = new URL(event.senderFrame.url); } catch { return refused; }
  if (!sameServer(url.href) || url.pathname.replace(/\/+$/, '') !== PROGRAM_PAGE) return refused;
  const action = DEVICE_ACTIONS[String((request && request.action) || '')];
  if (!action) return { ok: false, error: 'طلب غير معروف.' };
  try {
    return { ok: true, value: await action((request && request.values) || {}) };
  } catch (error) {
    return { ok: false, error: error && error.message ? error.message : 'حدث خطأ غير متوقع.' };
  }
});

ipcMain.on('dashboard:print-receipt', async (event, values) => {
  const sender = event.sender;
  const fromDashboard = (dashboardView && sender === dashboardView.webContents)
    || [...dashboardPopups].some((popup) => !popup.isDestroyed() && popup.webContents === sender);
  if (!fromDashboard || !values || !sameServer(values.base) || typeof values.html !== 'string') return;
  const settings = printSettings();
  if (process.env.GOERP_DEBUG_SYNC) console.log('[goerp] print request, printer:', settings.printer || '(none)');
  if (!settings.printer) return;
  const html = inlineImages(values.html.replace(/<script\b[\s\S]*?<\/script\s*>/gi, ''), values.base);
  const result = await printing.print(BrowserWindow, html, settings, { partition: 'persist:dashboard', baseURL: values.base });
  if (!result.ok && result.error) notifyDashboard({ type: 'print-error', error: result.error });
});

function registerHandlers() {
  for (const [channel, handler] of Object.entries(handlers)) {
    ipcMain.handle(channel, async (event, values) => {
      if (event.senderFrame.url !== mainWindow.webContents.getURL()) return { ok: false, error: 'طلب غير مسموح.' };
      try {
        return { ok: true, value: await handler(values || {}) };
      } catch (error) {
        return { ok: false, error: error && error.message ? error.message : 'حدث خطأ غير متوقع.' };
      }
    });
  }
}

/**
 * F11 switches full screen on and off wherever the keyboard is (the dashboard or the app's own screens); F9 shows or
 * hides the status bar under the dashboard (its settings and sign-out buttons).
 */
function fullScreenKey(contents) {
  contents.on('before-input-event', (event, input) => {
    if (input.type !== 'keyDown' || (input.key !== 'F11' && input.key !== 'F9')) return;
    event.preventDefault();
    if (input.isAutoRepeat || !mainWindow || mainWindow.isDestroyed()) return;
    if (input.key === 'F9') notifyDashboard({ type: 'toggle-bar' });
    else mainWindow.setFullScreen(!mainWindow.isFullScreen());
  });
}

function createWindow() {
  mainWindow = new BrowserWindow({ width: 1366, height: 860, minWidth: 1024, minHeight: 680, title: 'GO ERP', autoHideMenuBar: true,
    backgroundColor: '#091320', show: false, fullscreen: true,
    webPreferences: { preload: path.join(__dirname, 'preload.cjs'), contextIsolation: true, sandbox: true, nodeIntegration: false } });
  // Opens full screen straight away; F11 leaves it (to the maximized window) and goes back to it.
  mainWindow.once('ready-to-show', () => mainWindow.show());
  mainWindow.on('leave-full-screen', () => { if (!mainWindow.isMaximized()) mainWindow.maximize(); });
  fullScreenKey(mainWindow.webContents);
  for (const event of ['resize', 'maximize', 'unmaximize', 'enter-full-screen', 'leave-full-screen']) mainWindow.on(event, layoutDashboard);
  mainWindow.webContents.setWindowOpenHandler(({ url }) => { if (/^https:\/\//.test(url)) shell.openExternal(url); return { action: 'deny' }; });
  mainWindow.webContents.on('will-navigate', (event) => event.preventDefault());
  mainWindow.loadFile(RENDERER);
}

// Right-click cut / copy / paste in text boxes and copy on selected text, in every window and dashboard view.
app.on('web-contents-created', (_event, contents) => {
  contents.on('context-menu', (_menuEvent, params) => {
    const can = params.editFlags || {}, items = [];
    if (params.isEditable) {
      items.push({ label: 'قص', role: 'cut', enabled: Boolean(can.canCut) }, { label: 'نسخ', role: 'copy', enabled: Boolean(can.canCopy) },
        { label: 'لصق', role: 'paste', enabled: Boolean(can.canPaste) }, { type: 'separator' }, { label: 'تحديد الكل', role: 'selectAll' });
    } else if (params.selectionText && params.selectionText.trim()) {
      items.push({ label: 'نسخ', role: 'copy' });
    }
    if (!items.length) return;
    const owner = BrowserWindow.fromWebContents(contents) || BrowserWindow.getFocusedWindow() || undefined;
    Menu.buildFromTemplate(items).popup(owner ? { window: owner } : {});
  });
});

app.whenReady().then(async () => {
  Menu.setApplicationMenu(null);
  // Before the dashboard opens: the computer keeps its approved device cookie across updates (device-cookie.cjs).
  try {
    const copy = deviceCopy();
    const dashboardSession = session.fromPartition('persist:dashboard');
    watchDevice(dashboardSession, new URL(SERVER).origin, copy.file, copy.crypt);
    const device = await restoreDevice(dashboardSession, new URL(SERVER).origin, copy.file, copy.crypt);
    if (device === 'restored') console.log('[goerp] device cookie put back from its copy');
  } catch { /* the dashboard asks for approval as before */ }
  session.defaultSession.setPermissionRequestHandler((webContents, permission, callback) => callback(false));
  store = new Store(db.open(path.join(app.getPath('userData'), 'goerp.sqlite')), { now });
  const readOffset = () => { const value = Number(store.get('server_offset_ms')); clockOffset = Number.isFinite(value) ? value : 0; };
  readOffset();
  backupDatabase();
  setInterval(backupDatabase, 6 * 60 * 60 * 1000);
  api = new Api({ baseUrl: SERVER, fetchImpl: (url, init) => require('electron').net.fetch(url, init) });
  sync = new SyncEngine({ store, api, token: () => openToken(store.device()),
    mayMove: () => !watch.offline || watch.steadyNow });
  const origin = new URL(SERVER).origin;
  pageCache = new PageCache(path.join(app.getPath('userData'), 'dashboard-copy.sqlite'), { now });
  const stockPage = new StockOffline({ store, cache: pageCache, origin, now, kick: () => sync.kick() });
  const dinePage = new ServiceOffline({ store, origin, now, kick: () => sync.kick(), channel: 'dine' });
  const deliveryPage = new DeliveryOffline({ store, origin, now, kick: () => sync.kick() });
  // A closing made offline prints its device report on this device's receipt printer (the print window without one).
  const shiftsPage = new ShiftsOffline({ store, cache: pageCache, origin, now, kick: () => sync.kick(), services: [dinePage, deliveryPage],
    print: (html) => printing.print(BrowserWindow, html, printSettings(), { partition: 'persist:dashboard', baseURL: origin }) });
  boardPage = new OrdersBoardOffline({ store, cache: pageCache, origin, now });
  offline = new DashboardOffline({ origin, cache: pageCache, user: sessionUser, earlyScript: resendScript(),
    pages: [new TakeawayOffline({ store, origin, now, kick: () => sync.kick() }),
      new ExpensesOffline({ store, cache: pageCache, origin, now, kick: () => sync.kick() }),
      stockPage,
      new EmployeesOffline({ store, cache: pageCache, origin, now, kick: () => sync.kick(), recoverers: [(entry, user) => stockPage.recovered(entry, user)] }),
      dinePage, deliveryPage, shiftsPage, new HomeOffline({ cache: pageCache, origin }), boardPage],
    // That one request is answered from the device; the whole app moves to it only if the dashboard stays unreachable.
    onNetworkFailure: (reason, url) => { suspectOffline(`${reason} ${url}`); },
    // Any other page operation done offline waits on the device and goes to the dashboard as this account (replayDeferred).
    onDefer: (user, request) => store.deferRequest(store.user(user.id) || user, request),
    onSignOut: (now) => {
      if (!dashboardLoggingOut) console.log('[goerp] the dashboard\'s own sign-out');
      dashboardLoggingOut = true;
      coverForSignOut();
      if (!now) return; // online: once the sign-in page opens
      // Without the internet the sign-in page never opens: the app signs out right away.
      console.log('[goerp] signed out of the app with the dashboard (without the internet)');
      signedOutWithDashboard();
    },
    onMissing: (url) => notifyDashboard({ type: 'missing-page', url }),
    onFromCopy: (contents) => fromCopy.add(contents),
    onLive: (contents) => fromCopy.delete(contents) });
  sync.on('status', (status) => {
    readOffset();
    // Only a finished sync says whether the dashboard answers (a starting one still carries the previous result).
    if (!status.running) {
      if (status.online === false) suspectOffline('sync: ' + (status.last_error || ''));
      if (status.online === true) offline.keepLogo(store.get('restaurant'), (url) => require('electron').net.fetch(url));
      if (status.online === true && watch.synced()) {
        // The saved pages and numbers follow the dashboard with the sync (see warmUp); actions on app orders taken
        // offline reach the dashboard with it (see replayBoard).
        if (dashboardView && dashboardSignedIn) warmUp(dashboardView.webContents);
        replayBoard();
        replayDeferred();
      }
      // Saved pages of accounts no longer on this device are removed.
      if (store.userCount()) {
        for (const scope of pageCache.scopes()) if (scope.startsWith('u:') && !store.user(Number(scope.slice(2)))) pageCache.forgetScope(scope);
      }
    }
    if (mainWindow && !mainWindow.isDestroyed()) mainWindow.webContents.send('sync:status', status);
  });
  registerHandlers();
  createWindow();
  sync.start();
  if (app.isPackaged) checkForUpdates();
});

/** New versions download and install themselves when the device is quiet (updater.cjs). */
function checkForUpdates() {
  let updater;
  try { updater = require('electron-updater').autoUpdater; } catch { return; }
  startUpdates({ updater, signedIn: () => !!current, pending: () => sync && sync.status().pending,
    idle: () => require('electron').powerMonitor.getSystemIdleTime(), stopSync: () => {
      sync && sync.stop();
      session.fromPartition('persist:dashboard').cookies.flushStore().catch(() => {});
    } });
}

app.on('second-instance', () => { if (mainWindow) { if (mainWindow.isMinimized()) mainWindow.restore(); mainWindow.focus(); } });
app.on('window-all-closed', () => { sync && sync.stop(); app.quit(); });

module.exports = { handlers, money };
