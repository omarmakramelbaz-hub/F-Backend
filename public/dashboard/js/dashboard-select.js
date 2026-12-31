/*
 * The dashboard's drop-down lists: a tap on any ordinary <select> opens one clear list, with a search box when it is
 * long, instead of the system's own. The <select> stays on the page as it is (its look, its name, its value), so every
 * screen and form works as before: choosing sends the same «input» and «change». Phones keep their own picker.
 */
(function () {
    'use strict';
    if (window.GoDashboardSelect || !document.addEventListener) return;
    var SEARCH_FROM = 8, GAP = 6, EDGE = 8, MAX_HEIGHT = 440;
    var ar = document.documentElement.lang !== 'en';
    var words = ar ? { search: 'ابحث بالاسم…', none: 'مفيش نتيجة بالاسم ده', empty: 'مفيش اختيارات لسه', clear: 'مسح البحث' } : { search: 'Search the list…', none: 'No match', empty: 'Nothing to choose yet', clear: 'Clear the search' };
    var phone = window.matchMedia ? window.matchMedia('(max-width: 767px) and (pointer: coarse)') : { matches: false };
    // iPhone and iPad open their own picker whatever the page does.
    var apple = /iPhone|iPad|iPod/.test(navigator.userAgent) || /Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1;
    var open = null, count = 0;

    function el(tag, className, content) { var node = document.createElement(tag); if (className) node.className = className; if (content !== undefined) node.textContent = content; return node; }
    function eligible(select) {
        return select instanceof HTMLSelectElement && !select.multiple && select.size <= 1 && !select.disabled && !select.matches(':disabled') && !phone.matches && !apple
            && !select.hasAttribute('data-native-select') && !select.classList.contains('selectize') && !select.classList.contains('selectized')
            && !select.classList.contains('select2-hidden-accessible') && !select.closest('.select2-container, .selectize-control');
    }
    // The same letter written in different ways finds the same item.
    function plain(value) {
        return String(value).toLowerCase().replace(/[\u064B-\u065F\u0640]/g, '').replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
            .replace(/[٠-٩]/g, function (digit) { return String(digit.charCodeAt(0) - 1632); }).replace(/\s+/g, ' ').trim();
    }
    function clean(value) { return String(value || '').replace(/\s+/g, ' ').trim(); }
    function split(text) { var at = text.lastIndexOf(' — '); return at > 0 ? [text.slice(0, at), text.slice(at + 3)] : [text, '']; }
    function dark(select) {
        for (var node = select; node && node.nodeType === 1; node = node.parentElement) {
            var parts = (getComputedStyle(node).backgroundColor.match(/[\d.]+/g) || []).map(Number);
            if (parts.length >= 3 && (parts.length < 4 || parts[3] > .5)) return parts[0] * .3 + parts[1] * .59 + parts[2] * .11 < 90;
        }
        return false;
    }
    function rows(select) {
        var list = [];
        Array.prototype.forEach.call(select.options, function (option) {
            if (option.hidden || option.style.display === 'none') return;
            var group = option.parentElement && option.parentElement.tagName === 'OPTGROUP' ? option.parentElement : null, text = clean(option.label || option.textContent);
            if (group && group.hidden) return;
            list.push({ option: option, text: text, parts: split(text), find: plain(text), group: group ? clean(group.label) : '', disabled: option.disabled || !!(group && group.disabled), empty: option.value === '' });
        });
        // «إيجار — فرع المنصورة، كهرباء — فرع المنصورة…»: what every item repeats is said once, above the list.
        var named = list.filter(function (row) { return !row.empty; }), same = named.length > 1 && named[0].parts[1];
        var shared = same && named.every(function (row) { return row.parts[1] === same; }) ? same : '';
        return { list: list, shared: shared };
    }

    function show(select) {
        close();
        var data = rows(select);
        var id = 'go-select-' + (++count), box = el('div', 'go-select-list' + (dark(select) ? ' is-dark' : '')), list = el('div', 'go-select-options');
        box.dir = getComputedStyle(select).direction; box.lang = document.documentElement.lang; list.id = id; list.setAttribute('role', 'listbox');
        var state = open = { select: select, box: box, list: list, rows: data.list, input: null, active: -1, expanded: select.getAttribute('aria-expanded'), timer: 0 };
        if (data.list.length >= SEARCH_FROM) {
            var search = el('div', 'go-select-search'), input = state.input = el('input'), clear = state.clear = el('button', 'go-select-clear', '×');
            input.type = 'text'; input.autocomplete = 'off'; input.spellcheck = false; input.placeholder = words.search; input.setAttribute('aria-label', words.search); input.setAttribute('aria-controls', id);
            clear.type = 'button'; clear.hidden = true; clear.tabIndex = -1; clear.setAttribute('aria-label', words.clear);
            input.addEventListener('input', function (event) { event.stopPropagation(); filter(); }); input.addEventListener('change', function (event) { event.stopPropagation(); });
            clear.addEventListener('click', function () { input.value = ''; filter(); });
            search.append(input, clear); box.appendChild(search);
        }
        if (data.shared) box.appendChild(el('div', 'go-select-shared', data.shared));
        var group = '';
        data.list.forEach(function (row, index) {
            if (row.group !== group) { group = row.group; if (group) { row.heading = el('div', 'go-select-group', group); list.appendChild(row.heading); } }
            var item = row.item = el('div', 'go-select-option' + (row.empty ? ' is-empty' : '')); item.id = id + '-' + index; item.setAttribute('role', 'option');
            var chosen = row.option === select.options[select.selectedIndex]; item.setAttribute('aria-selected', chosen ? 'true' : 'false');
            if (row.disabled) item.setAttribute('aria-disabled', 'true');
            item.appendChild(el('span', 'go-select-name', data.shared || row.parts[1] ? row.parts[0] : row.text || '—'));
            if (row.parts[1] && !data.shared) item.appendChild(el('small', '', row.parts[1]));
            item.addEventListener('click', function () { choose(index); }); item.addEventListener('pointermove', function () { if (open === state && state.active !== index) mark(index, false); });
            list.appendChild(item); if (chosen) state.active = index;
        });
        state.none = el('div', 'go-select-none', data.list.length ? words.none : words.empty); state.none.hidden = data.list.length > 0; state.none.setAttribute('role', 'status'); list.appendChild(state.none); box.appendChild(list);
        // The list never passes its touches on to the page (a click outside closes the page's own windows).
        ['pointerdown', 'mousedown', 'mouseup', 'click', 'touchstart'].forEach(function (name) {
            box.addEventListener(name, function (event) { event.stopPropagation(); if (name === 'mousedown' && event.target !== state.input) event.preventDefault(); });
        });
        (select.closest('dialog[open]') || document.body).appendChild(box);
        if (box.showPopover) { box.setAttribute('popover', 'manual'); try { box.showPopover(); } catch (_) { box.removeAttribute('popover'); } }
        select.classList.add('go-select-open'); select.setAttribute('aria-expanded', 'true');
        if (document.activeElement !== select) select.focus({ preventScroll: true });
        place(); mark(state.active, true);
        // With a mouse the search box is ready to type in; on a touch screen it waits for a tap, so no keyboard covers the list.
        if (state.input && !(window.matchMedia && window.matchMedia('(pointer: coarse)').matches)) state.input.focus({ preventScroll: true });
        state.timer = setInterval(function () { if (!select.isConnected || select.disabled || !select.getClientRects().length) close(); }, 300);
        return true;
    }
    function place() {
        var box = open.box, at = open.select.getBoundingClientRect(), width = document.documentElement.clientWidth, height = window.innerHeight;
        var wide = Math.min(420, width - 2 * EDGE); box.style.minWidth = Math.min(wide, Math.max(at.width, open.input ? 230 : 150)) + 'px'; box.style.maxWidth = Math.max(at.width, wide) + 'px'; box.style.maxHeight = 'none';
        var below = height - at.bottom - GAP - EDGE, above = at.top - GAP - EDGE, natural = Math.min(MAX_HEIGHT, box.offsetHeight), up = natural > below && above > below;
        box.style.maxHeight = Math.max(120, Math.min(MAX_HEIGHT, up ? above : below)) + 'px';
        var used = box.offsetWidth, left = box.dir === 'rtl' ? at.right - used : at.left; box.style.width = used + 'px';
        box.style.left = Math.max(EDGE, Math.min(left, width - used - EDGE)) + 'px'; box.classList.toggle('is-above', up);
        open.up = up; open.anchor = [at.top, at.left, at.bottom]; settle();
    }
    function settle() { var at = open.anchor; open.box.style.top = open.up ? 'auto' : at[2] + GAP + 'px'; open.box.style.bottom = open.up ? window.innerHeight - at[0] + GAP + 'px' : 'auto'; }
    function mark(index, scroll) {
        var old = open.rows[open.active]; if (old) old.item.classList.remove('is-active');
        open.active = index; var row = open.rows[index], holder = open.input || open.select;
        if (!row) { holder.removeAttribute('aria-activedescendant'); return; }
        row.item.classList.add('is-active'); holder.setAttribute('aria-activedescendant', row.item.id);
        if (scroll) { var top = row.item.offsetTop - open.list.offsetTop, view = open.list; if (top < view.scrollTop + 8) view.scrollTop = top - 8; else if (top + row.item.offsetHeight > view.scrollTop + view.clientHeight - 8) view.scrollTop = top + row.item.offsetHeight - view.clientHeight + 8; }
    }
    function usable(index) { var row = open.rows[index]; return row && !row.disabled && !row.item.hidden; }
    function step(from, by) { for (var index = from + by; index >= 0 && index < open.rows.length; index += by) if (usable(index)) { mark(index, true); return; } }
    function filter() {
        var wanted = plain(open.input.value).split(' ').filter(Boolean), first = -1, heading = null, any = false;
        open.rows.forEach(function (row, index) {
            var fits = !wanted.length || !row.empty && wanted.every(function (word) { return row.find.indexOf(word) >= 0; }); row.item.hidden = !fits;
            if (row.heading) { heading = row.heading; heading.hidden = true; } if (!row.group) heading = null;
            if (fits) { any = true; if (heading) heading.hidden = false; if (first < 0 && !row.disabled) first = index; }
        });
        open.none.hidden = any; open.clear.hidden = !open.input.value; open.list.scrollTop = 0; mark(first, true);
    }
    function choose(index) {
        if (!usable(index)) return;
        var select = open.select, option = open.rows[index].option; close(true);
        if (!select.isConnected || select.disabled || option.parentElement !== select && !select.contains(option)) return;
        if (select.options[select.selectedIndex] === option) return;
        option.selected = true;
        select.dispatchEvent(new Event('input', { bubbles: true, composed: true })); select.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function close(focus) {
        if (!open) return; var old = open; open = null; clearInterval(old.timer);
        var held = old.box.contains(document.activeElement); old.select.classList.remove('go-select-open'); old.select.removeAttribute('aria-activedescendant');
        if (old.expanded === null) old.select.removeAttribute('aria-expanded'); else old.select.setAttribute('aria-expanded', old.expanded);
        if ((focus || held) && old.select.isConnected && document.activeElement !== old.select) old.select.focus({ preventScroll: true });
        old.box.remove();
    }

    document.addEventListener('mousedown', function (event) {
        var select = event.target;
        if (open && !open.box.contains(select)) { var same = open.select === select; close(); if (same) { event.preventDefault(); return; } }
        if (event.button !== 0 || event.defaultPrevented || !eligible(select)) return;
        if (show(select)) event.preventDefault();
    }, true);
    window.addEventListener('keydown', function (event) {
        if (!open) {
            if ((event.key === ' ' || event.key === 'F4' || event.altKey && event.key === 'ArrowDown') && !event.ctrlKey && !event.metaKey && eligible(event.target) && show(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); }
            return;
        }
        var key = event.key, typing = open.input && document.activeElement === open.input; event.stopImmediatePropagation();
        if (key === 'Escape') { event.preventDefault(); close(true); }
        else if (key === 'Tab') close(true);
        else if (event.isComposing) return;
        else if (key === 'Enter' || key === ' ' && !typing && !(open.input && open.input.value)) { event.preventDefault(); if (open.active >= 0) choose(open.active); }
        else if (key === 'ArrowDown' || key === 'ArrowUp') { event.preventDefault(); step(key === 'ArrowUp' && open.active < 0 ? open.rows.length : open.active, key === 'ArrowDown' ? 1 : -1); }
        else if (key === 'PageDown' || key === 'PageUp') { event.preventDefault(); for (var turn = 0; turn < 8; turn++) step(open.active, key === 'PageDown' ? 1 : -1); }
        else if (!typing && (key === 'Home' || key === 'End')) { event.preventDefault(); step(key === 'Home' ? -1 : open.rows.length, key === 'Home' ? 1 : -1); }
        else if (!typing && !event.ctrlKey && !event.metaKey && !event.altKey && (key.length === 1 || key === 'Backspace')) {
            event.preventDefault();
            // Typing searches at once; the page's own field keeps the focus.
            if (open.input) { open.input.value = key === 'Backspace' ? open.input.value.slice(0, -1) : open.input.value + key; filter(); }
            else if (key !== 'Backspace') for (var index = 1; index <= open.rows.length; index++) { var next = (Math.max(0, open.active) + index) % open.rows.length; if (usable(next) && open.rows[next].find.indexOf(plain(key)) === 0) { mark(next, true); break; } }
        }
    }, true);
    window.addEventListener('keyup', function (event) { if (open) event.stopImmediatePropagation(); }, true);
    // A page window that holds the focus inside itself leaves the search box alone.
    window.addEventListener('focusin', function (event) { if (open && open.box.contains(event.target)) event.stopImmediatePropagation(); }, true);
    window.addEventListener('scroll', function (event) {
        if (!open || open.box.contains(event.target)) return;
        var at = open.select.getBoundingClientRect(); if (Math.abs(at.top - open.anchor[0]) > 2 || Math.abs(at.left - open.anchor[1]) > 2) close();
    }, true);
    window.addEventListener('resize', function () { close(); });
    window.addEventListener('blur', function () { close(); });
    window.addEventListener('popstate', function () { close(); });
    window.GoDashboardSelect = { open: function (select) { return eligible(select) && show(select); }, close: close };
})();
