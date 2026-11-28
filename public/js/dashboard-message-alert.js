(function () {
    'use strict';
    // New customer messages while the employee is on another dashboard page: a big red count on «رسائل ميتا»
    // in the sidebar and a short tone. Opening the messages page clears it. Loaded once by the layout.
    if (window.DashboardMessageAlert) return;
    var badge = document.querySelector('[data-msg-alert]');
    if (!badge) return;
    var SOURCES = ['/admin/whatsapp/conversations', '/admin/meta/conversations'];
    var KEY = 'dashboard.messageAlert.seen', INTERVAL = 20000;
    var lastAlerted = 0, timer = null, busy = false, audio = null, stopped = false;

    function now() { return Date.now(); }
    function read() { try { var v = Number(localStorage.getItem(KEY)); return v > 0 ? v : 0; } catch (e) { return 0; } }
    function write(value) { try { localStorage.setItem(KEY, String(value)); } catch (e) {} }
    var seen = read() || now();
    if (!read()) write(seen);

    function onMessagesPage() {
        var path = window.location.pathname.replace(/\/+$/, '');
        return /^\/admin\/(meta|whatsapp)(\/|$)/.test(path) && !/^\/admin\/meta\/comments/.test(path);
    }
    function show(count) {
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.hidden = count < 1;
    }
    // A short two-note chime, made in the page (no sound file to download).
    function chime() {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            if (audio.state === 'suspended') audio.resume();
            var start = audio.currentTime + 0.02;
            [[880, 0], [1320, 0.12]].forEach(function (note) {
                var osc = audio.createOscillator(), gain = audio.createGain();
                osc.type = 'sine'; osc.frequency.value = note[0];
                gain.gain.setValueAtTime(0.0001, start + note[1]);
                gain.gain.exponentialRampToValueAtTime(0.35, start + note[1] + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, start + note[1] + 0.22);
                osc.connect(gain); gain.connect(audio.destination);
                osc.start(start + note[1]); osc.stop(start + note[1] + 0.25);
            });
        } catch (e) {}
    }
    function unlock() { try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); if (audio.state === 'suspended') audio.resume(); } catch (e) {} }
    document.addEventListener('click', unlock, {passive: true});
    document.addEventListener('keydown', unlock, {passive: true});

    function fetchThreads(url) {
        return fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (response) {
                if (response.status === 401 || response.status === 403 || response.status === 404) { stopped = true; return []; }
                return response.ok ? response.json().then(function (data) { return data.conversations || []; }) : [];
            }).catch(function () { return []; });
    }
    function poll() {
        if (busy || stopped) return;
        busy = true;
        Promise.all(SOURCES.map(fetchThreads)).then(function (lists) {
            var threads = [].concat.apply([], lists), newest = 0, fresh = 0, newestInbound = 0;
            threads.forEach(function (thread) {
                var at = Date.parse(thread.last_message_at || '');
                if (!at) return;
                newest = Math.max(newest, at);
                if (thread.preview && thread.preview.direction === 'inbound' && at > seen) {
                    fresh++; newestInbound = Math.max(newestInbound, at);
                }
            });
            if (onMessagesPage()) {
                seen = Math.max(seen, newest, now() - 1000); write(seen); show(0); lastAlerted = seen; return;
            }
            seen = Math.max(seen, read());
            show(fresh);
            if (newestInbound > Math.max(lastAlerted, seen)) { lastAlerted = newestInbound; chime(); }
        }).finally(function () { busy = false; });
    }
    function schedule() { clearTimeout(timer); timer = setTimeout(function () { poll(); schedule(); }, INTERVAL); }
    // Page changes inside the dashboard (no reload): re-check at once.
    document.addEventListener('dashboard:page-mounted', function () { if (onMessagesPage()) show(0); poll(); });
    window.addEventListener('focus', poll);
    window.DashboardMessageAlert = {poll: poll};
    poll(); schedule();
}());
