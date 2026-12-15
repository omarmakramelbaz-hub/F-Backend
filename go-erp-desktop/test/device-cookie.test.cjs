'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { clearKeepingDevice } = require('../src/main/device-cookie.cjs');

function fakeSession(cookies) {
  const calls = [];
  let store = cookies.slice();
  return {
    calls,
    get store() { return store; },
    cookies: {
      get: async ({ url, name }) => store.filter((c) => c.name === name && url.includes(c.domain)),
      set: async (value) => { calls.push(['set', value]); store.push({ ...value, domain: new URL(value.url).hostname }); },
    },
    clearStorageData: async () => { calls.push(['clear']); store = []; },
  };
}

test('sign-in clears the account but keeps the device cookie', async () => {
  const session = fakeSession([
    { name: 'go_device', value: 'abc', domain: 'faskhansta.com', path: '/', secure: true, httpOnly: true, expirationDate: 1950000000, sameSite: 'lax' },
    { name: 'laravel_session', value: 'secret', domain: 'faskhansta.com', path: '/' },
  ]);
  const kept = await clearKeepingDevice(session, 'https://faskhansta.com');
  assert.strictEqual(kept, 1);
  assert.deepStrictEqual(session.calls[0], ['clear']);
  assert.deepStrictEqual(session.store.map((c) => c.name), ['go_device']);
  const set = session.calls[1][1];
  assert.strictEqual(set.value, 'abc');
  assert.strictEqual(set.expirationDate, 1950000000);
  assert.strictEqual(set.httpOnly, true);
  assert.strictEqual(set.sameSite, 'lax');
});

test('a computer without a device cookie is just cleared', async () => {
  const session = fakeSession([{ name: 'laravel_session', value: 'x', domain: 'faskhansta.com', path: '/' }]);
  assert.strictEqual(await clearKeepingDevice(session, 'https://faskhansta.com'), 0);
  assert.deepStrictEqual(session.store, []);
});

const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { restoreDevice, watchDevice, readCopy } = require('../src/main/device-cookie.cjs');

function copyFile() { return path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'goerp-device-')), 'device-cookie.json'); }
const device = { name: 'go_device', value: 'approved-token', domain: 'faskhansta.com', path: '/', secure: true, httpOnly: true,
  expirationDate: 1950000000, sameSite: 'lax' };

test('an update that lost the cookie gets it back from the copy', async () => {
  const file = copyFile();
  assert.strictEqual(await restoreDevice(fakeSession([device]), 'https://faskhansta.com', file), 'kept');
  assert.strictEqual(readCopy(file).value, 'approved-token');
  const afterUpdate = fakeSession([]);
  assert.strictEqual(await restoreDevice(afterUpdate, 'https://faskhansta.com', file), 'restored');
  assert.deepStrictEqual(afterUpdate.store.map((c) => [c.name, c.value]), [['go_device', 'approved-token']]);
});

test('a computer never approved has nothing to restore', async () => {
  assert.strictEqual(await restoreDevice(fakeSession([]), 'https://faskhansta.com', copyFile()), 'none');
});

test('signing out keeps the device from the copy when the store lost it', async () => {
  const file = copyFile();
  await restoreDevice(fakeSession([device]), 'https://faskhansta.com', file);
  const session = fakeSession([{ name: 'laravel_session', value: 'x', domain: 'faskhansta.com', path: '/' }]);
  assert.strictEqual(await clearKeepingDevice(session, 'https://faskhansta.com', file), 1);
  assert.deepStrictEqual(session.store.map((c) => c.value), ['approved-token']);
});

test('the copy follows the cookie the dashboard sets, and is encrypted with the given crypt', async () => {
  const file = copyFile();
  let listener;
  const session = { cookies: { on: (name, fn) => { listener = fn; }, flushStore: async () => {} } };
  const crypt = { encrypt: (t) => Buffer.from(t).toString('hex'), decrypt: (d) => Buffer.from(d, 'hex').toString() };
  watchDevice(session, 'https://faskhansta.com', file, crypt);
  listener({}, { ...device, value: 'new-token' }, 'explicit', false);
  listener({}, { ...device, value: 'removed' }, 'explicit', true);
  listener({}, { ...device, domain: 'other.com', value: 'other' }, 'explicit', false);
  assert.strictEqual(readCopy(file, crypt).value, 'new-token');
  assert.ok(!fs.readFileSync(file, 'utf8').includes('new-token'));
});
