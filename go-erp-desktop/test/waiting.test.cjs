'use strict';
// A dashboard request that hangs makes the app check the line, without waiting for the next sync to fail.
const test = require('node:test');
const assert = require('node:assert/strict');
const { WaitingRequests } = require('../src/main/waiting.cjs');

const ORIGIN = 'https://dashboard.test';

function fixture() {
  const slow = [];
  const timers = new Map();
  let next = 0;
  const clock = { now: 100000 };
  const listeners = {};
  const requests = new WaitingRequests({ origin: ORIGIN, slow: (url) => slow.push(url), after: 4000, again: 8000, now: () => clock.now,
    timers: { setTimeout: (fn, ms) => { timers.set(++next, { fn, ms }); return next; }, clearTimeout: (id) => timers.delete(id) } });
  requests.watch(Object.fromEntries(['onBeforeRequest', 'onResponseStarted', 'onCompleted', 'onErrorOccurred'].map((name) => [name, (fn) => { listeners[name] = fn; }])));
  let passed = 0;
  const start = (details) => listeners.onBeforeRequest({ method: 'GET', resourceType: 'xhr', webContentsId: 1, ...details },
    (answer) => { assert.deepEqual(answer, {}); passed++; });
  const fire = () => { const [id, timer] = [...timers][0]; timers.delete(id); timer.fn(); return timer.ms; };
  return { clock, requests, slow, timers, listeners, start, fire, passed: () => passed };
}

test('a request still unanswered after a few seconds is reported, and again while it waits', () => {
  const { slow, timers, listeners, start, fire, passed } = fixture();
  start({ id: 1, url: ORIGIN + '/admin/takeaway' });
  assert.equal(passed(), 1, 'It always goes on');
  assert.equal(fire(), 4000);
  assert.equal(fire(), 8000);
  assert.deepEqual(slow, [ORIGIN + '/admin/takeaway', ORIGIN + '/admin/takeaway']);
  listeners.onErrorOccurred({ id: 1 });
  assert.equal(timers.size, 0);
});

test('an answered request, another site and a file being sent are never reported', () => {
  const { timers, listeners, start } = fixture();
  start({ id: 1, url: ORIGIN + '/admin/dashboard' });
  listeners.onResponseStarted({ id: 1 });
  start({ id: 2, url: 'https://cdn.test/x.js', resourceType: 'script' });
  start({ id: 3, url: ORIGIN + '/admin/upload', method: 'POST', uploadData: [{ file: 'photo.jpg' }] });
  assert.equal(timers.size, 0);
});

test('the page a window is loading is known until it is there, and only a plain read is asked for again', () => {
  const { requests, listeners, start } = fixture();
  start({ id: 1, url: ORIGIN + '/admin/dining', resourceType: 'mainFrame', webContentsId: 7 });
  listeners.onResponseStarted({ id: 1 });
  assert.equal(requests.loading(7), ORIGIN + '/admin/dining', 'Its scripts may still hang');
  requests.loaded(7);
  assert.equal(requests.loading(7), null);
  start({ id: 2, url: ORIGIN + '/admin/save', method: 'POST', resourceType: 'mainFrame', webContentsId: 7 });
  assert.equal(requests.loading(7), null);
  start({ id: 3, url: 'https://other.test/', resourceType: 'mainFrame', webContentsId: 7 });
  assert.equal(requests.loading(7), null);
});

test('one heavy page is not a weak line: while other answers come quickly nothing is reported', () => {
  const { clock, slow, listeners, start, fire } = fixture();
  start({ id: 1, url: ORIGIN + '/admin/reports' });
  clock.now += 2000;
  start({ id: 2, url: ORIGIN + '/admin/orders/count' });
  clock.now += 500;
  listeners.onResponseStarted({ id: 2, statusCode: 200 });
  clock.now += 1500;
  fire();
  assert.deepEqual(slow, []);
  // Answers that take long, come from the browser's own copy or from the site's gateway prove nothing.
  start({ id: 3, url: ORIGIN + '/admin/a' });
  clock.now += 6000;
  listeners.onResponseStarted({ id: 3, statusCode: 200 });
  start({ id: 4, url: ORIGIN + '/dashboard/x.js' });
  listeners.onResponseStarted({ id: 4, statusCode: 200, fromCache: true });
  start({ id: 5, url: ORIGIN + '/admin/b' });
  listeners.onResponseStarted({ id: 5, statusCode: 504 });
  fire();
  assert.deepEqual(slow, [ORIGIN + '/admin/reports']);
});

test('a page this device answers is not an answer of the dashboard', () => {
  const { clock, requests, listeners, start } = fixture();
  const asked = clock.now;
  start({ id: 1, url: ORIGIN + '/admin/takeaway', resourceType: 'mainFrame' });
  listeners.onResponseStarted({ id: 1, statusCode: 200, responseHeaders: { 'X-GO-ERP-Copy': ['device'] } });
  assert.equal(requests.answeredSince(asked), false, 'The line may be dead: the app must be able to go offline');
  start({ id: 2, url: ORIGIN + '/admin/takeaway', resourceType: 'mainFrame' });
  listeners.onResponseStarted({ id: 2, statusCode: 200, responseHeaders: { 'Content-Type': ['text/html'] } });
  assert.equal(requests.answeredSince(asked), true);
});
