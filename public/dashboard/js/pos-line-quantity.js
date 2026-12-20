/*
 * The quantity of an item already in an invoice (cashier, dine-in and delivery pages). A click or a touch selects it in its
 * own box; it is then changed from the page's number keys or the keyboard, and each valid quantity is applied on the way.
 * The box's change event carries it, so each page applies the value its own way (its checks, its pricing, its saving).
 * Typed quantities also accept the ways people write them: ".5", "0,5", "٫٥", "۰٫۵".
 */
(function () {
    'use strict';
    if (window.GoPosLineQuantity) return;

    var LINE = '[data-pos-line-quantity],[data-dining-line-quantity],[data-phone-line-quantity]';
    // The next item's quantity on the delivery page: a typed box too.
    var TYPED = LINE + ',[data-phone-quantity]';
    var ar = function () { return (document.documentElement.lang || 'ar').indexOf('en') !== 0; };
    var words = function (arabic, english) { return ar() ? arabic : english; };

    /** A typed quantity in the form the pages read: Western digits, a dot, a leading zero. Quantities only, never money. */
    function normalize(value) {
        var text = String(value === undefined || value === null ? '' : value).trim()
            .replace(/[٠-٩]/g, function (digit) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit)); })
            .replace(/[۰-۹]/g, function (digit) { return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)); })
            .replace(/[٫,،]/g, '.').replace(/\s+/g, '');
        if (/^\.[0-9]/.test(text)) text = '0' + text;
        if (/^[0-9]+\.$/.test(text)) text = text.slice(0, -1);
        return text;
    }

    var applyTimer = null, edited = false, rendering = false, applying = null;

    /** The page applies the box's value now; what is being typed stays as typed, with its caret. */
    function applyTyped(input) {
        var text = normalize(input.value);
        // Still being typed ("0", "0.", empty): wait for the rest.
        if (!/^[0-9]+(\.[0-9]{1,3})?$/.test(text) || !Number(text) || /[.٫,،]\s*$/.test(input.value)) return;
        applying = { value: input.value, start: input.selectionStart, end: input.selectionEnd };
        var kept = applying;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        applying = null;
        // Refused (the page put the old quantity back) or unchanged: only an accepted value keeps its typed form.
        if (input.isConnected && document.activeElement === input && Number(normalize(input.value)) === Number(text)) {
            input.value = kept.value;
            input.setSelectionRange(kept.start, kept.end);
        }
    }

    /** Called by a page around redrawing its lines: gives the box being typed in its text, focus and caret back. */
    function hold(list) {
        var input = document.activeElement;
        if (!input || !list.contains(input) || !input.matches(LINE)) return function () {};
        var name = ['data-pos-line-quantity', 'data-dining-line-quantity', 'data-phone-line-quantity'].find(function (key) { return input.hasAttribute(key); });
        var index = input.getAttribute(name);
        var kept = applying || { value: input.value, start: input.selectionStart, end: input.selectionEnd }, mode = input.inputMode;
        rendering = true;
        return function () {
            rendering = false;
            var next = list.querySelector('[' + name + '="' + index + '"]');
            if (!next || next.disabled) return;
            next.inputMode = mode;
            next.focus({ preventScroll: true });
            next.value = kept.value;
            next.setSelectionRange(kept.start, kept.end);
        };
    }

    document.addEventListener('input', function (event) {
        if (!event.target || !event.target.matches || !event.target.matches(LINE)) return;
        edited = true;
        clearTimeout(applyTimer);
        applyTimer = setTimeout(function () {
            var input = document.activeElement;
            if (input && input.matches(LINE) && !input.disabled) applyTyped(input);
        }, 350);
    });
    // Leaving the box applies what was typed last, when the browser did not already report the change.
    document.addEventListener('focusout', function (event) {
        var input = event.target;
        if (rendering || !input || !input.matches || !input.matches(LINE)) return;
        clearTimeout(applyTimer);
        if (!edited || input.disabled || !input.isConnected) return;
        edited = false;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    function typed(event) {
        var input = event.target;
        if (!input || !input.matches || !input.matches(TYPED)) return;
        if (event.type === 'change' && event.isTrusted) {
            // A box taken away by a redraw is not a change made by the cashier.
            if (rendering) { event.stopImmediatePropagation(); return; }
            edited = false;
            clearTimeout(applyTimer);
        }
        var value = normalize(input.value);
        if (value !== input.value) input.value = value;
    }
    // Before the page's own listeners (they listen on the page, these on the document while the event comes down).
    document.addEventListener('change', typed, true);
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter') return;
        typed(event);
        // Enter ends the edit: the digits pressed after it are the next product's quantity, not this line's.
        var line = activeLine();
        if (line && event.target === line) setTimeout(function () { if (activeLine()) document.activeElement.blur(); }, 0);
    }, true);

    /** A quantity key of the external keyboard ('0'–'9' or '.'), in any layout; '' for any other key. */
    function digit(event) {
        if (event.ctrlKey || event.altKey || event.metaKey) return '';
        if (event.code === 'NumpadDecimal' && event.key.length === 1) return '.';
        var key = /^[٠-٩۰-۹٫]$/.test(event.key) ? (event.key === '٫' ? '.' : normalize(event.key)) : event.key;
        return /^[0-9.]$/.test(key) ? key : '';
    }

    // The page's own number keys (on the side of the products) edit the chosen line while its box is active.
    var KEYS = '[data-pos-key],[data-dining-key],[data-phone-key]';

    function activeLine() {
        var input = document.activeElement;
        return input && input.matches && input.matches(LINE) && !input.disabled && !input.readOnly ? input : null;
    }

    /** The number keys are on the screen next to the invoice (they are above it on a phone). */
    function keysVisible() {
        return Array.prototype.some.call(document.querySelectorAll(KEYS), function (key) {
            var box = key.getBoundingClientRect();
            return box.width > 0 && box.top >= 0 && box.bottom <= window.innerHeight;
        });
    }

    function press(input, key) {
        if (key === 'confirm') { applyTyped(input); input.blur(); return; }
        var value = input.value, start = input.selectionStart, end = input.selectionEnd;
        if (key === 'clear') { value = ''; start = 0; }
        else if (key === 'backspace') { if (start === end && start > 0) start--; value = value.slice(0, start) + value.slice(end); }
        else if (/^[0-9.]$/.test(key)) {
            if (key === '.' && start === 0 && end === value.length) key = '0.';
            value = value.slice(0, start) + key + value.slice(end);
            if (value.length > 9 || !/^[0-9]*(\.[0-9]{0,3})?$/.test(normalize(value.replace(/\.$/, '')))) return;
            if ((value.match(/\./g) || []).length > 1) return;
            start += key.length;
        } else return;
        input.value = value;
        input.setSelectionRange(start, start);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    // Pressing a number key must not take the focus (and the caret) away from the chosen line.
    document.addEventListener('mousedown', function (event) {
        if (activeLine() && event.target.closest && event.target.closest(KEYS)) event.preventDefault();
    }, true);
    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest(KEYS), input = button && activeLine();
        if (!input || button.disabled) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        press(input, button.dataset.posKey || button.dataset.diningKey || button.dataset.phoneKey);
    }, true);

    // Choosing a line's quantity selects it, ready to be replaced from the number keys or the keyboard. On a touch screen
    // the device's own keyboard stays closed while the page's number keys are there to use.
    var alreadyTyping = false;
    document.addEventListener('pointerdown', function (event) {
        var input = event.target && event.target.closest && event.target.closest(LINE);
        if (!input || input.disabled) return;
        alreadyTyping = document.activeElement === input;
        if (event.pointerType !== 'mouse' && keysVisible()) input.inputMode = 'none';
    }, true);
    document.addEventListener('click', function (event) {
        var input = event.target && event.target.closest && event.target.closest(LINE);
        if (!input || input.disabled || alreadyTyping) return;
        input.focus();
        input.select();
    });

    var css = document.createElement('style');
    css.textContent = LINE.split(',').map(function (line) { return line + ':focus'; }).join(',')
        + '{outline:3px solid #fd7201!important;outline-offset:1px;background:#fff7ed!important}';
    document.head.appendChild(css);

    /** "نصف كيلو" for a line sold by its half choice (priced per half kilo, so its quantity counts halves); '' for others. */
    function portion(optionLabel) {
        var match = /^\s*(نصف|نص|half|ربع|quarter)(?=[\s/·]|$)/i.exec(String(optionLabel || ''));
        if (!match) return '';
        return /ربع|quarter/i.test(match[1]) ? words('ربع كيلو', 'quarter kilo') : words('نصف كيلو', 'half kilo');
    }

    /** A saved weight as it is read on an invoice: "نصف كيلو", "2 × نصف كيلو", "1.250 كجم". */
    function weightText(quantity, optionLabel, kilogram) {
        var part = portion(optionLabel), number = Number(quantity);
        if (part) return number === 1 ? part : number + ' × ' + part;
        return number === 0.5 ? words('نصف كيلو', 'half kilo') : number === 0.25 ? words('ربع كيلو', 'quarter kilo') : quantity + ' ' + kilogram;
    }

    window.GoPosLineQuantity = { normalize: normalize, hold: hold, digit: digit, portion: portion, weightText: weightText };
}());
