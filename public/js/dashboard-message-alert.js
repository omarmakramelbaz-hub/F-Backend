(function () {
    'use strict';
    // New customer messages while the employee is on another dashboard page: a tone and a big red count on
    // «رسائل ميتا» in the sidebar. The messages page itself stays silent and clears the count.
    // Times are the server's own message times, never this PC's clock (a fast clock silenced the tone).
    var VERSION = 2, previous = window.DashboardMessageAlert;
    if (previous && previous.version >= VERSION) return;
    if (previous && previous.stop) previous.stop();
    var badge = document.querySelector('[data-msg-alert]');
    var SOURCES = ['/admin/whatsapp/conversations', '/admin/meta/conversations'];
    var SEEN = 'dashboard.messageAlert.seenAt', RANG = 'dashboard.messageAlert.rangAt', INTERVAL = 15000;
    var timer = null, busy = false, audio = null, stopped = false;

    function read(key) { try { var v = Number(localStorage.getItem(key)); return v > 0 ? v : 0; } catch (e) { return 0; } }
    function write(key, value) { try { localStorage.setItem(key, String(value)); } catch (e) {} }
    var seen = read(SEEN), rang = read(RANG);

    function onMessagesPage() {
        var path = window.location.pathname.replace(/\/+$/, '');
        return /^\/admin\/(meta|whatsapp)(\/|$)/.test(path) && !/^\/admin\/meta\/comments/.test(path);
    }
    function show(count) {
        if (!badge) return;
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.hidden = count < 1;
    }
    function context() {
        audio = audio || new (window.AudioContext || window.webkitAudioContext)();
        if (audio.state === 'suspended') audio.resume();
        return audio;
    }
    // A short, clear three-note tone made in the page (no sound file to download).
    function chime() {
        try {
            var ctx = context(), start = ctx.currentTime + 0.03;
            [[1046.5, 0], [1568, 0.12], [1318.5, 0.26]].forEach(function (note) {
                var osc = ctx.createOscillator(), gain = ctx.createGain(), at = start + note[1];
                osc.type = 'triangle'; osc.frequency.value = note[0];
                gain.gain.setValueAtTime(0.0001, at);
                gain.gain.exponentialRampToValueAtTime(0.7, at + 0.015);
                gain.gain.exponentialRampToValueAtTime(0.0001, at + 0.28);
                osc.connect(gain); gain.connect(ctx.destination);
                osc.start(at); osc.stop(at + 0.3);
            });
        } catch (e) {}
    }
    // Browsers allow sound only after the page was clicked once; any click or key unlocks it.
    function unlock() { try { context(); } catch (e) {} }
    document.addEventListener('pointerdown', unlock, {passive: true});
    document.addEventListener('keydown', unlock, {passive: true});

    function fetchThreads(url) {
        return fetch(url, {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (response) {
                if (response.status === 401 || response.status === 403) { stopped = true; return []; }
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
                if (at) newest = Math.max(newest, at);
            });
            if (!newest) return;
            // First run on this PC: what is already there is not new.
            if (!seen) { seen = newest; rang = newest; write(SEEN, seen); write(RANG, rang); show(0); return; }
            seen = Math.max(seen, read(SEEN)); rang = Math.max(rang, read(RANG));
            threads.forEach(function (thread) {
                var at = Date.parse(thread.last_message_at || '');
                if (at > seen && thread.preview && thread.preview.direction === 'inbound') { fresh++; newestInbound = Math.max(newestInbound, at); }
            });
            // On the messages page the chats are in front of the employee: no tone there.
            if (newestInbound > rang) { rang = newestInbound; write(RANG, rang); if (!onMessagesPage()) chime(); }
            if (onMessagesPage()) { seen = Math.max(seen, newest); write(SEEN, seen); show(0); }
            else show(fresh);
        }).finally(function () { busy = false; });
    }
    function schedule() { clearTimeout(timer); timer = setTimeout(function () { poll(); schedule(); }, INTERVAL); }
    function onPage() { if (onMessagesPage()) show(0); poll(); }
    // Page changes inside the dashboard (no reload): re-check at once.
    document.addEventListener('dashboard:page-mounted', onPage);
    window.addEventListener('focus', poll);
    window.DashboardMessageAlert = {version: VERSION, poll: poll, chime: chime, stop: function () {
        stopped = true; clearTimeout(timer);
        document.removeEventListener('dashboard:page-mounted', onPage); window.removeEventListener('focus', poll);
    }};
    poll(); schedule();
}());
