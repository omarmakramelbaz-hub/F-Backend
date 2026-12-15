'use strict';

// The dashboard knows a computer by one long-lived cookie (go_device): the owner approves each computer once. Signing
// in or out on the program clears the dashboard's stored data so no account carries over to the next person; that
// cookie names the computer, not the person, so it is put back, or every sign-in would ask the owner again.
// A copy of it is also kept in the program's own folder (encrypted for this Windows user), so an update, a crash or a
// lost browser store never makes the computer a new device: the copy puts the cookie back when it is missing.
const fs = require('fs');

const DEVICE_COOKIE = 'go_device';

const plain = { encrypt: (text) => Buffer.from(text, 'utf8').toString('base64'), decrypt: (data) => Buffer.from(data, 'base64').toString('utf8') };

function servedBy(cookie, origin) {
  const host = new URL(origin).hostname;
  const domain = String(cookie.domain || host).replace(/^\./, '');
  return host === domain || host.endsWith('.' + domain);
}

function usable(cookie) {
  return !!cookie && cookie.name === DEVICE_COOKIE && typeof cookie.value === 'string' && cookie.value.length > 0 && cookie.value.length < 4096;
}

/** The cookie as session.cookies.set takes it. */
function settable(origin, cookie) {
  const value = { url: origin, name: DEVICE_COOKIE, value: cookie.value, path: cookie.path || '/', secure: !!cookie.secure,
    httpOnly: !!cookie.httpOnly };
  if (cookie.expirationDate) value.expirationDate = cookie.expirationDate;
  if (cookie.sameSite && cookie.sameSite !== 'unspecified') value.sameSite = cookie.sameSite;
  return value;
}

/** The kept copy, or null. */
function readCopy(file, crypt = plain) {
  if (!file) return null;
  try {
    const saved = JSON.parse(fs.readFileSync(file, 'utf8'));
    const cookie = JSON.parse(crypt.decrypt(saved.data));
    return usable(cookie) ? cookie : null;
  } catch { return null; }
}

/** Keeps a copy of `cookie`; writes only when it changed. */
function writeCopy(file, cookie, crypt = plain) {
  if (!file || !usable(cookie)) return false;
  const kept = readCopy(file, crypt);
  if (kept && kept.value === cookie.value) return false;
  const fields = { name: DEVICE_COOKIE, value: cookie.value, path: cookie.path || '/', secure: !!cookie.secure, httpOnly: !!cookie.httpOnly,
    expirationDate: cookie.expirationDate || null, sameSite: cookie.sameSite || null };
  try {
    const temp = file + '.tmp';
    fs.writeFileSync(temp, JSON.stringify({ v: 1, data: crypt.encrypt(JSON.stringify(fields)) }), { mode: 0o600 });
    fs.renameSync(temp, file);
    return true;
  } catch { return false; }
}

async function current(session, origin) {
  try { return (await session.cookies.get({ url: origin, name: DEVICE_COOKIE })).filter(usable); } catch { return []; }
}

async function put(session, origin, cookies) {
  let set = 0;
  for (const cookie of cookies) {
    try { await session.cookies.set(settable(origin, cookie)); set++; } catch { /* the next visit asks for approval */ }
  }
  if (set) { try { await session.cookies.flushStore(); } catch { /* written on the next flush */ } }
  return set;
}

/** Clears everything `session` stores, keeping the device cookie of `origin` (from the kept copy when the store lost it). */
async function clearKeepingDevice(session, origin, file = null, crypt = plain) {
  let kept = await current(session, origin);
  if (!kept.length) { const copy = readCopy(file, crypt); if (copy) kept = [copy]; }
  await session.clearStorageData();
  await put(session, origin, kept);
  return kept.length;
}

/**
 * At start: a cookie in the store refreshes the copy; without one, the copy puts it back. 'kept', 'restored' or 'none'.
 */
async function restoreDevice(session, origin, file, crypt = plain) {
  const stored = await current(session, origin);
  if (stored.length) { writeCopy(file, stored[0], crypt); return 'kept'; }
  const copy = readCopy(file, crypt);
  if (!copy) return 'none';
  return (await put(session, origin, [copy])) ? 'restored' : 'none';
}

/** Copies the cookie whenever the dashboard sets it, and writes the store to disk at once. */
function watchDevice(session, origin, file, crypt = plain) {
  session.cookies.on('changed', (event, cookie, cause, removed) => {
    if (removed || !usable(cookie) || !servedBy(cookie, origin)) return;
    if (writeCopy(file, cookie, crypt)) session.cookies.flushStore().catch(() => {});
  });
}

module.exports = { DEVICE_COOKIE, clearKeepingDevice, restoreDevice, watchDevice, readCopy, writeCopy };
