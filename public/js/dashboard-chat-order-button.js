(function () {
    'use strict';
    // «Analyze and send the order to the branch» beside the reply box: opens this chat's order drawer
    // and runs its analysis, so the employee only reviews the filled order and presses send.
    // The dashboard never reloads between pages: a newer copy replaces an older one already listening.
    var VERSION = 8, previous = window.DashboardChatOrderButton;
    if (previous && previous.version >= VERSION) return;
    if (previous) {
        if (previous.click) document.removeEventListener('click', previous.click);
        if (previous.sendMenu) document.removeEventListener('click', previous.sendMenu);
    }
    function drawerFor(button) {
        for (var node = button.parentElement; node; node = node.parentElement) {
            var drawer = node.querySelector('[data-wa-order-drawer]');
            if (drawer) return drawer;
        }
        return null;
    }
    // Scroll only the chat panel that holds the drawer; scrolling the page itself slid the whole dashboard up.
    function reveal(element) {
        for (var node = element.parentElement; node && node !== document.body && node !== document.documentElement; node = node.parentElement) {
            var overflow = window.getComputedStyle(node).overflowY;
            if ((overflow === 'auto' || overflow === 'scroll') && node.scrollHeight > node.clientHeight) {
                var top = element.getBoundingClientRect().top - node.getBoundingClientRect().top + node.scrollTop - 8;
                if (typeof node.scrollTo === 'function') node.scrollTo({top: top, behavior: 'smooth'}); else node.scrollTop = top;
                return;
            }
        }
    }
    function click(event) {
        var button = event.target.closest && event.target.closest('[data-chat-order-analyze]');
        if (!button || button.disabled) return;
        var drawer = drawerFor(button); if (!drawer) return;
        drawer.open = true;
        reveal(drawer);
        button.disabled = true;
        var started = Date.now();
        // The drawer loads this conversation's order state first; analyze as soon as its button is ready.
        (function attempt() {
            var orders = drawer.querySelector('[data-wa-orders]'), analyze = drawer.querySelector('[data-wa-order-analyze]');
            if (orders && !orders.hidden && analyze && !analyze.disabled) { analyze.click(); button.disabled = false; return; }
            if (Date.now() - started > 8000) { button.disabled = false; return; }
            setTimeout(attempt, 250);
        }());
    }
    // «إرسال المنيو»: sends this chat's customer a message with a «اطلب من المنيو» button that opens the menu.
    function sendMenu(event) {
        var button = event.target.closest && event.target.closest('[data-chat-menu-send]');
        if (!button || button.disabled) return;
        var meta = Boolean(button.closest('#meta-social-inbox'));
        var inbox = meta ? window.DashboardMetaInbox : window.DashboardWhatsAppInbox;
        var conversation = inbox && typeof inbox.selection === 'function' ? inbox.selection() : 0;
        var replies = button.closest('section, form, [data-wa-replies]') || document;
        var status = replies.querySelector('[data-wa-reply-status]');
        function say(text) { if (status) { status.hidden = false; status.textContent = text; } else button.title = text; }
        if (!conversation) return;
        var token = document.querySelector('meta[name="csrf-token"]');
        button.disabled = true; say('⏳ جاري الإرسال…');
        fetch(button.getAttribute('data-chat-menu-url'), {method: 'POST', credentials: 'same-origin',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token ? token.content : ''},
            body: JSON.stringify({channel: meta ? 'meta' : 'whatsapp', conversation: conversation})})
            .then(function (response) { return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok || data.success !== true) throw new Error(data.message || 'معرفناش نبعت الرسالة، جرّب تاني.');
                return data;
            }); })
            .then(function (data) {
                say(data.message || 'اتبعت للعميل ✓');
                // The platform's copy of the sent message lands 1-3 seconds after it accepts it: refresh the chat
                // right away and a few more times so the message shows the moment it lands, not on the next poll.
                var panel = button.closest('#meta-social-inbox') || document;
                function refresh() { var control = panel.querySelector('[data-wa-refresh]'); if (control && !control.disabled) control.click(); }
                [0, 1000, 2000, 3000, 4500, 6500].forEach(function (wait) { setTimeout(refresh, wait); });
            })
            .catch(function (error) { say(error.message); })
            .finally(function () { button.disabled = false; });
    }
    // The chat stores the menu message as its text; draw the «اطلب من المنيو» button the customer sees under it.
    var CHIPS = {'منيو فسخانستا 🐟': 'اطلب من المنيو', 'روابط فسخانستا 🐟': 'جميع المعلومات',
        'أهلًا بحضرتك في فسخانستا 🐟': 'جميع المعلومات'}, scheduled = false;
    // Our own menu message only: *…* on one line is bold to the customer, so the employee reads it the same way.
    function showBold(text) {
        var parts = (text.textContent || '').split(/\*([^*\n]+)\*/);
        if (parts.length < 3) return;
        text.textContent = '';
        parts.forEach(function (part, index) {
            if (!part) return;
            var piece = index % 2 ? document.createElement('strong') : null;
            if (piece) piece.textContent = part;
            text.appendChild(piece || document.createTextNode(part));
        });
    }
    function markMenus() {
        scheduled = false;
        document.querySelectorAll('.wa-inbox-message-text').forEach(function (text) {
            if (text.dataset.chatMenuMarked) return;
            // The bold title starts with WhatsApp's star.
            var body = (text.textContent || '').trim().replace(/^\*/, ''), label = null;
            Object.keys(CHIPS).forEach(function (title) { if (body.indexOf(title) === 0) label = CHIPS[title]; });
            // Another restaurant's own name in the same two messages (App\Services\Site\ChatMenu).
            if (!label && /^منيو [^\n]{1,80} 🍽/.test(body)) label = 'اطلب من المنيو';
            if (!label && /^أهلًا بحضرتك في [^\n]{1,80} 🍽/.test(body)) label = 'افتح الموقع';
            if (!label) return;
            text.dataset.chatMenuMarked = '1'; showBold(text);
            var chip = document.createElement('span');
            chip.className = 'chat-menu-chip'; chip.textContent = label;
            text.insertAdjacentElement('afterend', chip);
        });
    }
    if (previous && previous.observer) previous.observer.disconnect();
    var observer = typeof MutationObserver === 'function' ? new MutationObserver(function () {
        if (!scheduled) { scheduled = true; (window.requestAnimationFrame || setTimeout)(markMenus); }
    }) : null;
    if (observer && document.body) observer.observe(document.body, {childList: true, subtree: true});
    markMenus();
    document.addEventListener('click', click);
    document.addEventListener('click', sendMenu);
    window.DashboardChatOrderButton = {version: VERSION, click: click, sendMenu: sendMenu, observer: observer};
}());
