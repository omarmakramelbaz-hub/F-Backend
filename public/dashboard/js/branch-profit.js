/* Goods page, «صافي الربح» tab (owner only): packaging per order, each branch's rent and which expense items count. */
(function () {
    'use strict';
    var root = document.getElementById('branch-stock'), panel = root && root.querySelector('[data-profit-panel]');
    var bootNode = document.getElementById('branch-stock-bootstrap');
    if (!panel || !bootNode) return;
    var boot = JSON.parse(bootNode.textContent), urls = boot.urls || {};
    var form = panel.querySelector('[data-profit-form]'), message = panel.querySelector('[data-profit-message]');
    var branchRows = panel.querySelector('[data-profit-branches]'), expenseRows = panel.querySelector('[data-profit-expenses]');
    var save = panel.querySelector('[data-profit-save]'), packaging = panel.querySelector('[data-profit-packaging]');
    var adsMonth = panel.querySelector('[data-profit-ads-month]'), adsRows = panel.querySelector('[data-profit-ads]'), ads = {}, adsTouched = {}, adsBranches = [];
    var loaded = false, busy = false;

    function el(tag, text, cls) { var n = document.createElement(tag); if (text !== undefined) n.textContent = text; if (cls) n.className = cls; return n; }
    function note(text, ok) { message.hidden = !text; message.textContent = text || ''; message.classList.toggle('is-success', !!ok); }
    function money(value) { var n = Number(value); return isFinite(n) ? n.toLocaleString('ar-EG', {maximumFractionDigits: 2}) : value; }

    var monthName = new Intl.DateTimeFormat('ar-EG', {month: 'long', year: 'numeric', timeZone: 'UTC'});
    // One month at a time; what was typed for another month stays until it is saved.
    function renderAds() {
        adsRows.textContent = '';
        adsBranches.forEach(function (b) {
            var tr = el('tr'), input = el('input'), cell = el('td');
            input.type = 'text'; input.inputMode = 'decimal'; input.maxLength = 12; input.placeholder = '0'; input.autocomplete = 'off';
            input.value = (ads[adsMonth.value] || {})[b.value] || ''; input.setAttribute('aria-label', 'إعلانات ' + b.name);
            input.addEventListener('input', function () { var m = adsMonth.value; (ads[m] = ads[m] || {})[b.value] = input.value; (adsTouched[m] = adsTouched[m] || {})[b.value] = input.value; });
            cell.appendChild(input); tr.append(el('th', b.name), cell); adsRows.appendChild(tr);
        });
    }
    function loadAds(data) {
        var chosen = adsMonth.value; ads = {}; adsTouched = {}; adsBranches = data.branches || []; adsMonth.textContent = '';
        (data.ads || []).forEach(function (x) {
            ads[x.month] = Object.assign({}, x.branches);
            var option = el('option', monthName.format(new Date(x.month + '-01T00:00:00Z'))); option.value = x.month; adsMonth.appendChild(option);
        });
        if (chosen && ads[chosen]) adsMonth.value = chosen;
        renderAds();
    }
    adsMonth.addEventListener('change', renderAds);

    function render(data) {
        loadAds(data);
        packaging.value = data.packaging || '';
        branchRows.textContent = '';
        (data.branches || []).forEach(function (b) {
            var tr = el('tr'), input = el('input');
            input.type = 'text'; input.inputMode = 'decimal'; input.maxLength = 12; input.placeholder = '0'; input.autocomplete = 'off';
            input.value = b.rent || ''; input.dataset.branch = b.value; input.setAttribute('aria-label', 'إيجار ' + b.name);
            var rent = el('td'); rent.appendChild(input);
            var daily = el('td', '', 'bs-daily-rent'), days = Number(data.month_days) || 30;
            var showDaily = function () { var n = Number(String(input.value).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).replace(/[,،]/g, '').replace('٫', '.')); daily.textContent = isFinite(n) && n > 0 ? money(Math.round(n / days * 100) / 100) : '—'; };
            input.addEventListener('input', showDaily); showDaily();
            tr.append(el('th', b.name), rent, daily, el('td', money(b.salaries)));
            branchRows.appendChild(tr);
        });
        expenseRows.textContent = '';
        if (!(data.expenses || []).length) { var empty = el('tr'), td = el('td', 'مفيش مصروفات معتمدة في آخر 90 يوم.'); td.colSpan = 3; empty.appendChild(td); expenseRows.appendChild(empty); }
        (data.expenses || []).forEach(function (x) {
            var tr = el('tr'), box = el('input'), cell = el('td');
            box.type = 'checkbox'; box.checked = !!x.included; box.disabled = x.sales_transfer === true || x.goods_purchase === true || x.rent_paid === true; box.dataset.expense = x.key; box.setAttribute('aria-label', x.name);
            cell.appendChild(box);
            var name = el('td', x.name);
            if (x.sales_transfer === true) name.appendChild(el('small', ' (مبيعات فعلية، مش مصروف)'));
            else if (x.goods_purchase === true) name.appendChild(el('small', ' (بتتحسب في تكلفة البضاعة المباعة)'));
            else if (x.rent_paid === true) name.appendChild(el('small', ' (بيتحسب من إيجار الفرع اللي فوق)'));
            else if (x.included !== x.default_included) name.appendChild(el('small', x.default_included ? ' (متشال بإيدك)' : ' (مضاف بإيدك)'));
            tr.append(cell, name, el('td', money(x.month)));
            expenseRows.appendChild(tr);
        });
    }

    async function load() {
        if (busy) return; busy = true; note('جارٍ التحميل…');
        try {
            var response = await fetch(urls.profit, {credentials: 'same-origin', headers: {Accept: 'application/json'}, cache: 'no-store'});
            var data = await response.json();
            if (!response.ok || !data.success) throw Error(data.message || 'تعذر تحميل بيانات الربح.');
            render(data); loaded = true; note('');
        } catch (e) { note(e.message || 'تعذر تحميل بيانات الربح.'); }
        finally { busy = false; }
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault(); if (busy) return; busy = true; save.disabled = true; note('جارٍ الحفظ…');
        var body = {packaging: packaging.value, rents: {}, expenses: {}, ads: adsTouched};
        branchRows.querySelectorAll('input[data-branch]').forEach(function (i) { body.rents[i.dataset.branch] = i.value; });
        expenseRows.querySelectorAll('input[data-expense]').forEach(function (i) { body.expenses[i.dataset.expense] = i.checked; });
        try {
            var response = await fetch(urls.profit_save, {method: 'POST', credentials: 'same-origin', body: JSON.stringify(body),
                headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}});
            var data = await response.json();
            if (!response.ok || !data.success) {
                var first = data.errors ? Object.values(data.errors)[0] : null;
                throw Error((first && first[0]) || data.message || 'تعذر الحفظ.');
            }
            render(data); note('اتحفظ. الرئيسية هتحسب صافي الربح بالأرقام دي.', true);
        } catch (e) { note(e.message || 'تعذر الحفظ.'); }
        finally { busy = false; save.disabled = false; }
    });

    // Top of the tab: each branch's net profit or loss today and since the first of the month, the same figures as the home.
    var netBox = panel.querySelector('[data-branch-net]'), netList = panel.querySelector('[data-branch-net-list]'), netLoaded = false;
    function pounds(cents) { return Math.round(Math.abs(cents) / 100).toLocaleString('ar-EG') + ' ج'; }
    function netRow(label, cents, gross) {
        var row = el('p', undefined, 'bs-branch-net-row' + (cents < 0 ? ' is-loss' : ''));
        row.append(el('span', label), el('strong', (cents < 0 ? 'خسارة ' : 'ربح ') + pounds(cents)));
        if (gross > 0) row.append(el('em', Math.round(cents / gross * 100) + '%'));
        return row;
    }
    async function overview(period, from, to) {
        var url = new URL(urls.overview, location.href); url.searchParams.set('period', period);
        if (from) { url.searchParams.set('from', from); url.searchParams.set('to', to); }
        var response = await fetch(url.href, {credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
        var data = await response.json(); if (!response.ok || !data.success || !data.profit || !data.profit.ready) throw Error('overview'); return data;
    }
    // The whole month before the given first day of a month: [first day, last day].
    function monthBefore(first) {
        var year = +first.slice(0, 4), month = +first.slice(5, 7) - 1, iso = function (d) { return d.toISOString().slice(0, 10); };
        return [iso(new Date(Date.UTC(year, month - 1, 1))), iso(new Date(Date.UTC(year, month, 0)))];
    }
    // Last month closed, as a third row of each card, once its figures arrive.
    async function loadLastMonth(first, cards) {
        try {
            var range = monthBefore(first), last = await overview('custom', range[0], range[1]), label = monthName.format(new Date(range[0] + 'T00:00:00Z')).split(' ')[0];
            cards.forEach(function (c) {
                var figures = c.key ? (last.profit.branches || {})[c.key] : last.profit.total; if (!figures) return;
                c.rows.append(netRow(label, figures.net_cents || 0, figures.gross_cents || 0));
            });
        } catch (e) { /* today and this month stay as they are */ }
    }
    async function loadNet() {
        if (!netBox || !urls.overview || netLoaded) return; netLoaded = true;
        try {
            var both = await Promise.all([overview('today'), overview('month')]), day = both[0], month = both[1];
            var names = {}; (month.branches || []).concat(day.branches || []).forEach(function (b) { names[b.value] = b.name; });
            // A service branch (the barber shop) is its own business: it has a card, and the total leaves it out.
            var separate = month.profit.separate || [];
            var without = separate.length ? ' من غير ' + separate.map(function (key) { return names[key] || key; }).join(' و') : '';
            var cards = [{key: '', name: 'كل الفروع' + without, day: day.profit.total, month: month.profit.total}];
            Object.keys(month.profit.branches || {}).forEach(function (key) {
                var d = (day.profit.branches || {})[key] || {}, m = month.profit.branches[key];
                if (!m.gross_cents && !m.net_cents && !d.gross_cents && !d.net_cents) return;
                cards.push({key: key, name: names[key] || key, day: d, month: m});
            });
            netList.textContent = '';
            cards.forEach(function (c) {
                var card = el('article', undefined, 'bs-branch-net-card' + (c.key ? '' : ' is-total'));
                c.rows = el('div');
                c.rows.append(netRow('النهارده', c.day.net_cents || 0, c.day.gross_cents || 0), netRow('الشهر', c.month.net_cents || 0, c.month.gross_cents || 0));
                card.append(el('h3', c.name), c.rows);
                if (separate.indexOf(c.key) !== -1 && !c.month.salaries_cents && !c.month.rent_cents) card.append(el('small', 'الرواتب والإيجار مش مكتوبين، فالربح هنا أعلى من الحقيقي.'));
                netList.appendChild(card);
            });
            var stamp = panel.querySelector('[data-branch-net-day]'); if (stamp && month.filters) stamp.textContent = 'الشهر من ' + month.filters.from + ' لـ ' + month.filters.to;
            netBox.hidden = false;
            if (month.filters && /^\d{4}-\d{2}-\d{2}$/.test(month.filters.from)) loadLastMonth(month.filters.from, cards);
        } catch (e) { netLoaded = false; }
    }

    root.querySelectorAll('[data-inventory-tab="profit"]').forEach(function (b) { b.addEventListener('click', function () { if (!loaded) load(); loadNet(); }); });
    // «حساب صافي الربح» on the home opens this tab directly (…/branch-stock#profit).
    if (location.hash === '#profit') { var tab = root.querySelector('[data-inventory-tab="profit"]'); if (tab) setTimeout(function () { tab.click(); }, 0); }
})();
