'use strict';
// The dashboard's requests that wait too long for an answer. A line that hangs (the router is on but the internet behind
// it is dead or very weak) fails nothing: the page just waits. A request still unanswered after `after` ms makes the app
// check the dashboard, and again every `again` ms while it waits, without waiting for the next sync to fail. One heavy
// page is not a weak line: while the dashboard answers other requests quickly, nothing is reported.

const { GATEWAY } = require('./connection.cjs');

const HANDLED = new Set(['GET', 'HEAD']);

// The replies this device gives in place of the dashboard (offline/interceptor.cjs marks them) reach webRequest like any
// other answer; they say nothing about the line.
const fromDevice = (headers) => Object.keys(headers || {}).some((name) => name.toLowerCase() === 'x-go-erp-copy');

class WaitingRequests {
  /**
   * origin: the dashboard's address (only its requests make the app check it).
   * slow(url): a request of the dashboard has waited too long.
   */
  constructor({ origin, slow, after = 4000, again = 4000, quick = 2500, now = () => Date.now(), timers = { setTimeout, clearTimeout } }) {
    Object.assign(this, { origin, slow, after, again, quick, now, timers });
    this.quickAt = -Infinity; // when the dashboard last answered a request within `quick` ms
    this.waiting = new Map(); // request id -> { timer, since }
    this.loads = new Map(); // window (webContents id) -> the page it is loading: { url, method }
  }

  /** Follows a session's requests through Electron's webRequest. It never blocks or changes one. */
  watch(webRequest) {
    webRequest.onBeforeRequest((details, callback) => {
      callback({});
      this.started(details);
    });
    const ended = (details) => this.ended(details.id);
    webRequest.onResponseStarted((details) => {
      const held = this.waiting.get(details.id);
      if (held && !details.fromCache && !fromDevice(details.responseHeaders) && !GATEWAY.has(details.statusCode)
        && this.now() - held.since <= this.quick) this.quickAt = this.now();
      ended(details);
    });
    webRequest.onCompleted(ended);
    webRequest.onErrorOccurred(ended);
  }

  started({ id, url, method, resourceType, webContentsId, uploadData }) {
    if (resourceType === 'mainFrame' && webContentsId !== undefined) this.loads.set(webContentsId, { url, method });
    let same = false;
    try { same = new URL(url).origin === this.origin; } catch { return; }
    // Sending a file takes its time on a good line too.
    if (!same || (uploadData || []).some((part) => part.file || part.blobUUID)) return;
    this.ended(id);
    this.hold(id, url, this.after, this.now());
  }

  hold(id, url, delay, since) {
    const timer = this.timers.setTimeout(() => {
      this.hold(id, url, this.again, since);
      if (!this.answeredSince(this.now() - this.after)) this.slow(url);
    }, delay);
    this.waiting.set(id, { timer, since });
  }

  /** Whether the dashboard answered one of its pages' requests quickly since then. */
  answeredSince(time) {
    return this.quickAt >= time;
  }

  ended(id) {
    const held = this.waiting.get(id);
    if (held) this.timers.clearTimeout(held.timer);
    this.waiting.delete(id);
  }

  /** The window's page is there (or will not come). */
  loaded(webContentsId) {
    this.loads.delete(webContentsId);
  }

  /** The address of the page a window is still loading, when asking for it again is safe (a plain read), or null. */
  loading(webContentsId) {
    const load = this.loads.get(webContentsId);
    if (!load || !HANDLED.has(load.method)) return null;
    try { return new URL(load.url).origin === this.origin ? load.url : null; } catch { return null; }
  }
}

module.exports = { WaitingRequests };
