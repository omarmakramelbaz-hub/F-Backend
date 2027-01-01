(function () {
    'use strict';
    if (window.DashboardBranchPrinter) return;
    var node = document.getElementById('branch-print-bootstrap');
    if (!node) return;
    var boot = JSON.parse(node.textContent), stopped = false, timer, latest = null, incoming = new Set();
    var state = { status: boot.labels.ready, latest: null, soundReady: false };
    var soundScript = document.querySelector('script[data-sound-actor]');
    var receivedKey = 'branch-delivery-received:' + (boot.actor_id || soundScript && soundScript.dataset.soundActor || 'dashboard') + ':' + boot.branch;
    var receivedIds = new Set();
    try { receivedIds = new Set(JSON.parse(sessionStorage.getItem(receivedKey) || '[]').map(Number).filter(validId)); } catch (_) {}
    window.DashboardBranchPrinter = state;
    function validId(id) { return Number.isSafeInteger(id) && id > 0; }
    // One window of this account and branch asks the server (the PC program's windows share it); every 8 seconds
    // for delivery orders, every 32 for shift receipts and app orders.
    var leadKey = 'branch-print-lead:' + (boot.actor_id || 'dashboard') + ':' + boot.branch, tab = Date.now() + ':' + Math.random(), cycle = 0;
    function leads() {
        var owner = null, now = Date.now(); try { owner = JSON.parse(localStorage.getItem(leadKey) || 'null'); } catch (_) {}
        if (owner && owner.tab !== tab && owner.until > now && owner.until <= now + 50000) return false;
        try { localStorage.setItem(leadKey, JSON.stringify({ tab: tab, until: now + 40000 })); } catch (_) {}
        return true;
    }
    function saveReceived() { try { sessionStorage.setItem(receivedKey, JSON.stringify(Array.from(receivedIds).slice(-200))); } catch (_) {} }
    function address(value) { var url = new URL(value, location.href); if (url.origin !== location.origin) throw new Error('Invalid print origin'); return url.href; }
    async function request(url, values) {
        var controller = new AbortController(), timeout = setTimeout(function () { controller.abort(); }, 15000);
        var options = { credentials: 'same-origin', signal: controller.signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };
        if (values) {
            options.method = 'POST'; options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
            options.body = JSON.stringify(values);
        }
        try { var response = await (window.GoPulse ? window.GoPulse.fetch : fetch)(address(url), options); var result = await response.json(); if (!response.ok || !result.success) { var error = new Error('Print request failed'); error.status = response.status; throw error; } return result; }
        finally { clearTimeout(timeout); }
    }
    function report(status) {
        var alerts = window.DashboardOrderAlerts;
        state.soundReady = !!(alerts && alerts.isReady && alerts.isReady());
        state.status = status; document.dispatchEvent(new CustomEvent('dashboard:branch-print', { detail: { status: status, latest: state.latest, soundReady: state.soundReady } }));
    }
    function updateBanner() { var banner = document.querySelector('[data-branch-order-alert]'); if (banner) banner.hidden = !incoming.size; }
    function engineChanged(event) {
        if (stopped || !event.detail || !Array.isArray(event.detail.pending)) return;
        var current = new Set(event.detail.pending), changed = false;
        Array.from(incoming).forEach(function (key) {
            if (!current.has(key)) { incoming.delete(key); receivedIds.add(Number(key.slice(6))); changed = true; }
        });
        if (changed) saveReceived();
        updateBanner(); report(state.status);
    }
    document.addEventListener('dashboard:order-alert-state', engineChanged);
    function alertOrder(ticketId) {
        ticketId = Number(ticketId);
        if (!validId(ticketId) || receivedIds.has(ticketId) || incoming.has('phone:' + ticketId)) return;
        incoming.add('phone:' + ticketId);
        if (window.DashboardOrderAlerts) window.DashboardOrderAlerts.notify('phone:' + ticketId, 'phone-receiver');
        var banner = document.querySelector('[data-branch-order-alert]');
        if (!banner) {
            banner = document.createElement('div'); banner.dataset.branchOrderAlert = ''; banner.setAttribute('role', 'status');
            banner.style.cssText = 'position:fixed;top:90px;left:20px;z-index:1080;padding:14px 20px;background:#f57800;color:white;border-radius:10px;box-shadow:0 4px 20px #0003;font-weight:bold';
            var link = document.createElement('a'); link.href = address(boot.orders) + '?view=orders'; link.style.color = 'inherit'; link.textContent = boot.labels.incoming + ' · عرض الطلب'; banner.appendChild(link);
            var received = document.createElement('button'); received.type = 'button'; received.textContent = 'تم استلام كل الطلبات'; received.style.cssText = 'margin-inline-start:12px;border:1px solid white;border-radius:6px;background:transparent;color:white;padding:6px';
            received.addEventListener('click', function () {
                Array.from(incoming).forEach(function (key) {
                    incoming.delete(key); receivedIds.add(Number(key.slice(6)));
                    if (window.DashboardOrderAlerts) window.DashboardOrderAlerts.acknowledge(key);
                });
                saveReceived(); banner.hidden = true;
            });
            banner.appendChild(received); document.body.appendChild(banner);
        }
        banner.hidden = false;
    }
    function goPace(normal, slow) { var idle = window.GODashboardIdle; return idle && typeof idle.every === 'function' ? idle.every(normal, slow) : normal; }
    var polling = false;
    async function poll() {
        if (stopped || polling) return;
        polling = true;
        try {
            // The native supervisor owns local burn/outcome persistence even if
            // this page leaves. Do not mix its effects with browser queue claims.
            if (window.FasakhanstaDesktop && typeof window.FasakhanstaDesktop.printPending === 'function') {
                var native = await window.FasakhanstaDesktop.printPending();
                if (native && native.local) { report(native.attention ? boot.labels.attention : boot.labels.ready); return; }
            }
            if (!leads()) { report(boot.labels.ready); return; }
            cycle++;
            var url = new URL(address(boot.jobs)); url.searchParams.set('branch',boot.branch);
            // The shift closings' and the store orders' lists (every 4th round) are asked together with this one, so they
            // travel in the same pulse; they print in the same order as before, after this list's jobs.
            var also = cycle % 4 === 1, shiftList = null, appList = null;
            if (also && boot.shifts) { var shiftUrl = new URL(address(boot.shifts.jobs)); shiftUrl.searchParams.set('branch', boot.branch); shiftList = request(shiftUrl.href); shiftList.catch(function () {}); }
            if (also && boot.apps) { var appUrl = new URL(address(boot.apps.jobs)); appUrl.searchParams.set('branch', boot.branch); appList = request(appUrl.href); appList.catch(function () {}); }
            var result = await request(url.href);
            if (stopped) return;
            state.latest = result.latest_ticket_id;
            if (Array.isArray(result.incoming_ticket_ids)) {
                var active = new Set(result.incoming_ticket_ids.map(Number).filter(validId));
                // This scoped call-center list excludes cancelled/completed orders and local drafts.
                Array.from(incoming).forEach(function (key) {
                    if (active.has(Number(key.slice(6)))) return;
                    incoming.delete(key);
                    if (window.DashboardOrderAlerts) window.DashboardOrderAlerts.acknowledge(key);
                });
                Array.from(receivedIds).forEach(function (id) { if (!active.has(id)) receivedIds.delete(id); });
                saveReceived(); active.forEach(alertOrder); updateBanner();
            } else {
                // Compatibility with branches whose print feed predates the incoming list.
                if (latest === null) (result.jobs || []).forEach(function (job) { alertOrder(job.ticket_id); });
                else if (state.latest > latest) alertOrder(state.latest);
            }
            latest = state.latest;
            report(result.attention ? boot.labels.attention : boot.labels.ready);
            await processJobs(result.jobs || [],boot);
            if(shiftList){var shifts=await shiftList;if(shifts.attention)report(boot.labels.attention);await processJobs(shifts.jobs || [],boot.shifts);}
            if(appList){var apps=await appList;if(apps.attention)report(boot.labels.attention);await processJobs(apps.jobs || [],boot.apps);}
        } catch (_) { if (!stopped) report(boot.labels.offline); }
        finally { polling = false; if (!stopped) timer = setTimeout(poll, goPace(8000, 30000)); } // server load: 8 s, 30 s on an untouched device
    }
    function rest(ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); }
    // A failed preparation never reached the printer, so it is tried again: no order can come out twice.
    async function printClaimed(url) {
        for (var attempt = 1; ; attempt++) {
            try { if (!window.DashboardPrint) throw new Error('Printer unavailable'); await window.DashboardPrint.print(url); return true; }
            catch (error) {
                if (error && error.code === 'dashboard-print-cancelled') return null; // the page is closing: letGo decides
                if (holding && !stopped && holding.print === sameJob(url)) holding.result = 'released'; // the printer refused it
                if (stopped || attempt === 3) return false;
                await rest(3000); if (stopped) return false;
            }
        }
    }
    var unprinted = [];
    // The branch sees at once that a paper did not come out, and prints it from the same place.
    function showUnprinted() {
        var banner = document.querySelector('[data-branch-print-failed]');
        if (!unprinted.length) { if (banner) banner.remove(); return; }
        if (!banner) {
            banner = document.createElement('div'); banner.dataset.branchPrintFailed = ''; banner.setAttribute('role', 'alert');
            banner.style.cssText = 'position:fixed;top:150px;left:20px;z-index:1081;max-width:calc(100vw - 40px);display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:14px 18px;background:#b3261e;color:#fff;border-radius:10px;box-shadow:0 4px 20px #0005;font-weight:bold';
            var label = document.createElement('span'); label.dataset.printFailedText = '';
            var again = document.createElement('button'); again.type = 'button'; again.textContent = boot.labels.print_again || 'اطبع تاني'; again.dataset.printAgain = '';
            var hide = document.createElement('button'); hide.type = 'button'; hide.textContent = boot.labels.print_hide || 'إخفاء';
            again.style.cssText = 'min-height:40px;border:0;border-radius:7px;background:#fff;color:#b3261e;font-weight:bold;padding:6px 16px';
            hide.style.cssText = 'min-height:40px;border:1px solid #fff;border-radius:7px;background:transparent;color:#fff;padding:6px 12px';
            again.addEventListener('click', async function () {
                again.disabled = true;
                for (var url of unprinted.slice()) if (await printClaimed(url)) unprinted.splice(unprinted.indexOf(url), 1);
                again.disabled = false; showUnprinted();
            });
            hide.addEventListener('click', function () { unprinted = []; showUnprinted(); });
            banner.append(label, again, hide); document.body.appendChild(banner);
        }
        banner.querySelector('[data-print-failed-text]').textContent = (boot.labels.print_failed || 'فيه ورق ما اتطبعش في الفرع') + ' (' + unprinted.length + ')';
    }
    var holding = null; // the claimed paper, until the server knows what became of it
    function sameJob(value) { var url = new URL(value, location.href); url.searchParams.delete('dashboard_print'); return url.href; }
    document.addEventListener('dashboard:print-handed', function (event) {
        if (holding && holding.print && event.detail && sameJob(event.detail.url) === holding.print) holding.result = 'invoked';
    });
    async function processJobs(jobs,queue){
            for (var job of jobs) {
                if (stopped) break;
                var values = { branch: boot.branch, job_id: job.id, claim_token: crypto.randomUUID() }, claim;
                holding = { url: queue.complete, values: values, result: 'released' }; state.printing = true;
                try { claim = await request(queue.claim,values); }
                catch (error) { if (!stopped) { holding = null; state.printing = false; } if (error.status === 409) continue; throw error; }
                if (stopped) break;
                holding.print = sameJob(claim.print_url);
                var out = await printClaimed(address(claim.print_url)), printed = out ? 'invoked' : 'failed';
                if (stopped || out === null) break;
                holding.result = printed;
                if (printed === 'failed') { report(boot.labels.attention); unprinted.push(address(claim.print_url)); showUnprinted(); }
                try { await request(queue.complete,Object.assign({},values,{result:printed})); }
                finally { if (!stopped) { holding = null; state.printing = false; } }
            }
    }
    // The page closes with a paper in hand: one that never reached the printer goes back to the queue and prints when the
    // page opens again; one that did is recorded, so it never prints twice.
    function letGo() {
        if (!holding || holding.result === 'released' && window.FasakhanstaDesktop && typeof window.FasakhanstaDesktop.printReceipt === 'function') return;
        try {
            fetch(address(holding.url), { method: 'POST', keepalive: true, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify(Object.assign({}, holding.values, { result: holding.result })) }).catch(function () {});
        } catch (_) {}
    }
    window.addEventListener('pagehide', function () { stopped = true; letGo(); clearTimeout(timer); try { var owner = JSON.parse(localStorage.getItem(leadKey) || 'null'); if (owner && owner.tab === tab) localStorage.removeItem(leadKey); } catch (_) {} document.removeEventListener('dashboard:order-alert-state', engineChanged); });
    if (window.DashboardOrderAlerts) window.DashboardOrderAlerts.state().pending.forEach(function (key) {
        if (!/^phone:[1-9][0-9]*$/.test(key)) return;
        if (receivedIds.has(Number(key.slice(6)))) window.DashboardOrderAlerts.acknowledge(key);
        else alertOrder(Number(key.slice(6)));
    });
    window.addEventListener('go:dashboard-awake', function () { if (!stopped && !polling) { clearTimeout(timer); timer = setTimeout(poll, 300); } });
    timer = setTimeout(poll,500);
}());
