(function () {
'use strict';
// The customer's address on an order opens a map from the branch to the customer, with the distance.
if (window.DashboardOrderRoute) return;
var dialog, map, controller, opener;
function element(tag, className, text) { var node = document.createElement(tag); if (className) node.className = className; if (text) node.textContent = text; return node; }
function part(name) { return dialog.querySelector('[data-order-route-' + name + ']'); }
function close() {
    if (controller) { controller.abort(); controller = null; }
    if (map) { map.remove(); map = null; }
    if (!dialog) return;
    if (dialog.open) dialog.close();
    dialog.remove(); dialog = null;
    if (opener && opener.isConnected) opener.focus();
    opener = null;
}
function build(address) {
    dialog = element('dialog', 'order-route-dialog'); dialog.dir = 'rtl'; dialog.setAttribute('aria-labelledby', 'order-route-title');
    var head = element('header'), title = element('h3', '', 'الطريق للعميل'), shut = element('button', 'order-route-close', '×');
    title.id = 'order-route-title'; shut.type = 'button'; shut.setAttribute('aria-label', 'إغلاق'); shut.addEventListener('click', close);
    head.append(title, shut);
    var line = element('p', 'order-route-address', address), distance = element('p', 'order-route-distance', 'جاري تحميل الخريطة…'),
        note = element('p', 'order-route-note'), canvas = element('div', 'order-route-map'), link = element('a', 'order-route-google', 'افتح الطريق في خرائط جوجل');
    var fee = element('p', 'order-route-fee'); fee.dataset.orderRouteFee = ''; fee.hidden = true;
    distance.setAttribute('role', 'status'); distance.dataset.orderRouteDistance = ''; note.dataset.orderRouteNote = ''; note.hidden = true;
    canvas.dataset.orderRouteCanvas = ''; canvas.hidden = true; link.dataset.orderRouteLink = ''; link.hidden = true; link.target = '_blank'; link.rel = 'noopener noreferrer';
    dialog.append(head, line, distance, fee, note, canvas, link);
    dialog.addEventListener('cancel', function (event) { event.preventDefault(); close(); });
    dialog.addEventListener('click', function (event) { if (event.target === dialog) close(); });
    document.body.appendChild(dialog); dialog.showModal();
}
async function read(address, road, signal) {
    var url = new URL(address, window.location.href); if (road) url.searchParams.set('road', '1');
    var response = await fetch(url.href, { credentials: 'same-origin', signal: signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    var data = null; try { data = await response.json(); } catch (error) { if (error.name === 'AbortError') throw error; }
    if (!response.ok || !data || !data.success) throw Error(data && data.message || 'تعذر تحميل موقع العميل. أعد المحاولة.');
    return data;
}
function pin(point, label, color) {
    // Built as elements: a branch's name is shown as text, never read as HTML.
    var text = element('span', '', label);
    L.circleMarker([point.latitude, point.longitude], { radius: 9, color: '#fff', weight: 3, fillColor: color, fillOpacity: 1 }).addTo(map).bindTooltip(text, { permanent: true, direction: 'top', offset: [0, -8] });
}
function draw(data) {
    var from = [data.branch.latitude, data.branch.longitude], to = [data.customer.latitude, data.customer.longitude];
    part('canvas').hidden = false;
    if (!window.L) { part('canvas').hidden = true; return null; }
    map = L.map(part('canvas'), { scrollWheelZoom: true });
    L.tileLayer(data.tile_url || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, referrerPolicy: 'strict-origin-when-cross-origin',
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>' }).addTo(map);
    map.fitBounds([from, to], { padding: [45, 45], maxZoom: 16 });
    pin(data.branch, data.branch.name || 'الفرع', '#173e70'); pin(data.customer, 'العميل', '#d9480f');
    return L.polyline([from, to], { color: '#d9480f', weight: 4, opacity: .85, dashArray: '8 8', interactive: false }).addTo(map);
}
function say(text) { part('note').textContent = text; part('note').hidden = !text; }
async function open(button) {
    close(); opener = button; build(button.title || button.textContent.trim());
    var own = controller = new AbortController();
    if (window.DashboardSPA) window.DashboardSPA.onCleanup(close);
    var current = function () { return dialog && controller === own; };
    try {
        var data = await read(button.dataset.orderRoute, false, own.signal); if (!current()) return;
        if (data.address) dialog.querySelector('.order-route-address').textContent = data.address;
        if (data.delivery_fee != null) { part('fee').textContent = 'سعر التوصيل: ' + Number(data.delivery_fee).toLocaleString('en-US') + ' ج.م'; part('fee').hidden = false; }
        var link = part('link');
        if (!data.customer) {
            part('distance').textContent = 'العميل ما حددش مكانه على الخريطة في الطلب ده.';
            if (data.address) { link.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(data.address); link.textContent = 'ابحث عن العنوان في خرائط جوجل'; link.hidden = false; }
            return;
        }
        if (!data.branch) {
            part('distance').textContent = 'مكان الفرع مش محدد على الخريطة. حدده من بيانات الفرع عشان المسافة تظهر.';
            link.href = 'https://www.google.com/maps/search/?api=1&query=' + data.customer.latitude + ',' + data.customer.longitude; link.textContent = 'افتح مكان العميل في خرائط جوجل'; link.hidden = false;
            return;
        }
        link.href = 'https://www.google.com/maps/dir/?api=1&travelmode=driving&origin=' + data.branch.latitude + ',' + data.branch.longitude + '&destination=' + data.customer.latitude + ',' + data.customer.longitude; link.hidden = false;
        var name = data.branch.name || 'الفرع', straight = 'المسافة من ' + name + ': ' + data.direct_km + ' كم في خط مستقيم';
        part('distance').textContent = straight;
        var priced = data.priced ? 'التوصيل محسوب من ' + (data.priced.name || 'الفرع') + ': ' + data.priced.km + ' كم.' : '';
        say(priced);
        var line = draw(data);
        if (!data.road_available) return;
        part('distance').textContent = straight + ' · جاري حساب الطريق…';
        try {
            var road = await read(button.dataset.orderRoute, true, own.signal); if (!current()) return;
            part('distance').textContent = 'المسافة من ' + name + ': ' + road.road_km + ' كم بالطريق';
            say(['في خط مستقيم ' + data.direct_km + ' كم.', priced].filter(Boolean).join(' '));
            if (line && road.path && road.path.length > 1) { line.setLatLngs(road.path).setStyle({ dashArray: null }); map.fitBounds(line.getBounds(), { padding: [45, 45], maxZoom: 16 }); }
        } catch (error) { if (current() && error.name !== 'AbortError') part('distance').textContent = straight; }
    } catch (error) { if (current() && error.name !== 'AbortError') part('distance').textContent = error.message || 'تعذر تحميل موقع العميل. أعد المحاولة.'; }
}
document.addEventListener('click', function (event) {
    var button = event.target.closest && event.target.closest('[data-order-route]');
    if (button && !button.disabled) { event.preventDefault(); open(button); }
});
window.DashboardOrderRoute = { close: close };
}());
