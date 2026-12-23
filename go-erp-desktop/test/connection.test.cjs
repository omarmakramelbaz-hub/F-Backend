'use strict';
// The app works from the device only when the dashboard is really out of reach.
const test = require('node:test');
const assert = require('node:assert/strict');
const { unreachable, ConnectionWatch, GATEWAY } = require('../src/main/connection.cjs');

const probes = (answers) => {
  const asked = [];
  return { asked, probe: async () => { asked.push(true); const next = answers.shift(); if (next instanceof Error) throw next; return next; } };
};
const instant = { wait: async () => {} };

test('one failure is not enough: the dashboard is asked again before the app works from the device', async () => {
  const once = probes([false, true]);
  assert.equal(await unreachable(once.probe, instant), false, 'It answered the second time: still online');
  assert.equal(once.asked.length, 2);
  const never = probes([false, new Error('ERR_CONNECTION_REFUSED')]);
  assert.equal(await unreachable(never.probe, instant), true, 'No answer twice: offline');
  const answers = probes([true]);
  assert.equal(await unreachable(answers.probe, instant), false);
  assert.equal(answers.asked.length, 1, 'Asked once when it answers');
});

test('the check waits between the two questions and stops when it no longer matters', async () => {
  const waited = [];
  const slow = probes([false, false]);
  assert.equal(await unreachable(slow.probe, { pause: 5000, wait: async (ms) => { waited.push(ms); } }), true);
  assert.deepEqual(waited, [5000]);
  let stopped = false;
  const stopping = probes([false, false]);
  assert.equal(await unreachable(stopping.probe, { wait: async () => { stopped = true; }, stop: () => stopped }), false);
  assert.equal(stopping.asked.length, 1);
  assert.deepEqual([...GATEWAY], [502, 503, 504]);
});

/** A watch with a dashboard that answers or not, no waiting, and the recovery timer held for the test to fire. */
function watchWith(answers, options = {}) {
  const log = [];
  const timer = { fn: null, every: 0, cleared: 0 };
  const watch = new ConnectionWatch({
    answers: async () => { log.push('ask'); return answers.shift(); },
    changed: (value, reason) => log.push(`${value ? 'offline' : 'online'}:${reason}`),
    stillOnline: (reason) => log.push(`still:${reason}`),
    runSync: () => log.push('sync'),
    every: 10000, wait: async () => {},
    timers: { setInterval: (fn, every) => { timer.fn = fn; timer.every = every; return 1; }, clearInterval: (id) => { if (id) timer.cleared++; } },
    ...options,
  });
  return { watch, log, timer };
}

test('one unanswered question is not enough: the dashboard is asked again and a single answer keeps the app online', async () => {
  const { watch, log, timer } = watchWith([false, true]);
  await watch.suspect('timeout');
  assert.equal(watch.offline, false);
  assert.deepEqual(log, ['ask', 'ask', 'still:timeout']);
  assert.equal(timer.fn, null, 'No recovery check online');
});

test('offline only when the dashboard never answers; then a sync, and a check every 10 seconds', async () => {
  const { watch, log, timer } = watchWith([false, false]);
  await watch.suspect('sync failed');
  assert.equal(watch.offline, true);
  assert.deepEqual(log, ['ask', 'ask', 'offline:sync failed', 'sync']);
  assert.equal(timer.every, 10000);
  // Offline, a new suspicion asks nothing.
  assert.equal(await watch.suspect('again'), null);
  assert.equal(log.length, 4);
});

test('suspicions at the same time share one check', async () => {
  const { watch, log } = watchWith([false, false]);
  const first = watch.suspect('a');
  assert.equal(watch.suspect('b'), first);
  await first;
  assert.deepEqual(log, ['ask', 'ask', 'offline:a', 'sync']);
});

test('offline, the dashboard answering steadily brings a sync, which switches the app back online once', async () => {
  const { watch, log, timer } = watchWith([false, true, true, true]);
  assert.equal(watch.set(true, 'network'), true);
  assert.equal(watch.set(true, 'network'), false, 'Already offline');
  await timer.fn();
  assert.deepEqual(log, ['offline:network', 'ask'], 'Not answering: still offline, no sync');
  await timer.fn();
  assert.deepEqual(log, ['offline:network', 'ask', 'ask', 'ask', 'ask', 'sync']);
  assert.equal(watch.synced(), true);
  assert.equal(timer.cleared, 1, 'The recovery check stops online');
  assert.equal(watch.offline, false);
  await watch.recover();
  assert.deepEqual(log.slice(-1), ['online:sync'], 'Online, recovery asks nothing');
});

test('a weak line keeps the app on the device: neither one quick answer nor a sync that got through is enough', async () => {
  const { watch, log, timer } = watchWith([true, true, false, false]);
  watch.set(true, 'slow');
  await timer.fn();
  assert.deepEqual(log, ['offline:slow', 'ask', 'ask', 'ask'], 'The third answer came too late: no sync');
  assert.equal(watch.synced(), false);
  assert.equal(watch.offline, true);
  assert.equal(log.filter((line) => line === 'ask').length, 4, 'The sync makes it ask again at once');
});

test('a line that drops again right after coming back has to answer twice as many times', async () => {
  let clock = 0;
  const { watch, log, timer } = watchWith(Array(20).fill(true), { now: () => clock });
  const asked = async () => { log.length = 0; await timer.fn(); return log.filter((line) => line === 'ask').length; };
  watch.set(true, 'first');
  assert.equal(await asked(), 3);
  watch.synced();
  clock += 60000;
  watch.set(true, 'again');
  assert.equal(await asked(), 6);
  watch.synced();
  clock += 10 * 60000;
  watch.set(true, 'much later');
  assert.equal(await asked(), 3);
});

test('asked for a page the device does not have, the app goes back at once only when the dashboard answers and syncs', async () => {
  const { watch, log } = watchWith([false, true, true]);
  watch.set(true, 'network');
  assert.equal(await watch.backNow(), false, 'Not answering: stays on the device');
  assert.equal(log.includes('sync'), false);
  assert.equal(await watch.backNow(), false, 'It answers but the sync did not go through');
  assert.equal(watch.steadyNow, false);
  watch.runSync = async () => { watch.synced(); };
  assert.equal(await watch.backNow(), true);
  assert.equal(watch.offline, false);
});
