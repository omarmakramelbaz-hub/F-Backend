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
