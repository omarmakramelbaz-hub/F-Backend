'use strict';
// Whether the dashboard is really out of reach. The app works from the device only then: one request that failed or took
// too long, a sync cut short or Windows saying the network is gone are not enough on their own.

// Answers of the site's gateway when the dashboard behind it does not answer.
const GATEWAY = new Set([502, 503, 504]);

/**
 * Asks the dashboard (probe() resolves true when it answers) up to `tries` times, `pause` ms apart, and says whether it
 * never answered in time. It stops as soon as it answers, or when stop() says the question no longer matters.
 */
async function unreachable(probe, { tries = 2, pause = 1000, wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms)), stop = () => false } = {}) {
  for (let attempt = 0; attempt < tries; attempt++) {
    if (attempt) await wait(pause);
    if (stop()) return false;
    let answered = false;
    try { answered = await probe(); } catch { answered = false; }
    if (answered) return false;
  }
  return true;
}

/**
 * Online or offline. The app works from the device only while the dashboard cannot be reached, or answers so slowly that
 * its pages would hang (answers() gives it a short time): a request that failed or waits too long, a sync cut short or
 * Windows saying the network is gone each make it ask the dashboard twice, `pause` ms apart (suspect), and only when
 * neither answers in time does it switch. While offline it asks again every `every` ms; once the dashboard answers
 * `steady` times in a row, `settle` ms apart, it runs a sync, which switches it back (synced). A line that drops again
 * within `relapse` ms of coming back has to answer twice as many times, so a weak one does not switch it back and forth.
 *   answers():            resolves true when the dashboard answers in time
 *   changed(value, why):  the switch happened (what the program does online or offline)
 *   stillOnline(why):     a suspicion the dashboard disproved
 *   runSync():            a sync now (after going offline, and when the dashboard answers steadily again)
 */
class ConnectionWatch {
  constructor({ answers, changed = () => {}, stillOnline = () => {}, runSync = () => {}, pause = 1000, every = 10000,
    steady = 3, settle = 2000, relapse = 2 * 60 * 1000, now = () => Date.now(),
    wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms)), timers = { setInterval, clearInterval } }) {
    Object.assign(this, { answers, changed, stillOnline, runSync, pause, every, steady, settle, relapse, now, wait, timers });
    this.offline = false;
    this.steadyNow = false; // offline, and the dashboard answers steadily: the next sync switches the app back
    this.backAt = -Infinity;
    this.needed = steady;
    this.suspecting = null;
    this.recovering = false;
    this.recoveryTimer = null;
  }

  /** Switches online or offline; false when it already was. */
  set(value, reason = '') {
    if (this.offline === value) return false;
    this.timers.clearInterval(this.recoveryTimer);
    this.recoveryTimer = value ? this.timers.setInterval(() => this.recover(), this.every) : null;
    this.offline = value;
    this.steadyNow = false;
    if (value) this.needed = this.now() - this.backAt < this.relapse ? this.steady * 2 : this.steady;
    else this.backAt = this.now();
    this.changed(value, reason);
    return true;
  }

  /** Asks the dashboard twice; switches offline only when it never answers in time. Calls at the same time share one check. */
  suspect(reason) {
    if (this.offline || this.suspecting) return this.suspecting;
    this.suspecting = (async () => {
      try {
        if (!(await unreachable(this.answers, { pause: this.pause, wait: this.wait, stop: () => this.offline }))) {
          if (!this.offline) this.stillOnline(reason);
          return;
        }
        this.set(true, reason);
        this.runSync();
      } finally {
        this.suspecting = null;
      }
    })();
    return this.suspecting;
  }

  /** Offline: once the dashboard answers steadily, a sync brings the app back to it. */
  async recover() {
    if (!this.offline || this.recovering) return;
    this.recovering = true;
    this.steadyNow = false;
    try {
      for (let count = 0; count < this.needed; count++) {
        if (count) await this.wait(this.settle);
        let answered = false;
        try { answered = await this.answers(); } catch { answered = false; }
        if (!answered || !this.offline) return;
      }
      this.steadyNow = true;
      this.runSync();
    } finally {
      this.recovering = false;
    }
  }

  /**
   * A sync went through: whether the app is online now. One that got through a weak line is not enough: the app stays on
   * the device until the dashboard answers steadily.
   */
  synced(reason = 'sync') {
    if (this.offline && !this.steadyNow) { this.recover(); return false; }
    this.set(false, reason);
    return true;
  }

  /**
   * Offline, and the person asks for something the device does not have: when the dashboard answers in time now, a sync
   * brings the app back at once instead of after the steady answers. Whether the app is online now.
   */
  async backNow(limit = 5000) {
    if (!this.offline) return true;
    let answered = false;
    try { answered = await this.answers(); } catch { answered = false; }
    if (!this.offline) return true;
    if (!answered) return false;
    this.steadyNow = true;
    await Promise.race([this.runSync(), this.wait(limit)]);
    if (this.offline) this.steadyNow = false;
    return !this.offline;
  }
}

module.exports = { unreachable, ConnectionWatch, GATEWAY };
