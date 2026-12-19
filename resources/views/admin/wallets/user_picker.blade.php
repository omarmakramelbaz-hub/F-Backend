{{-- Searchable wallet picker. There are 11k+ accounts, so the server sends one
     compact JSON list (id, name, mobile, type, balance — already sorted by
     balance) and the browser draws only the top matches. The list sits in a
     <template>, not a <script>: the dashboard removes every <script> from a page
     it swaps in without a reload. The hidden input is the submitted, required
     field; it fires "change" and carries data-balance for the withdraw maximum. --}}
@php
    $t = fn ($ar, $en) => app()->getLocale() === 'ar' ? $ar : $en;
    $money = fn ($v) => number_format((float) $v, fmod((float) $v, 1) == 0 ? 0 : 2, '.', ',');
    $pickerRows = []; $posCount = 0; $posSum = 0.0; $negCount = 0;
    foreach ($walletUsers as $value) {
        $b = (float) $value->balance;
        if ($b > 0) { $posCount++; $posSum += $b; } elseif ($b < 0) { $negCount++; }
        $pickerRows[] = [(int) $value->id, trim((string) $value->name), (string) $value->mobile, (string) $value->account_type, $b];
    }
    $pickerText = [
        'types' => ['user' => __('main.user'), 'vendor' => __('main.vendor'), 'delegate' => __('main.delegate')],
        'noName' => $t('بدون اسم', 'No name'), 'egp' => __('main.egp'),
        'more' => $t('يظهر أول :n — اكتب للبحث عن الباقي', 'Showing the first :n — type to find the rest'),
    ];
@endphp
<div class="wpk" data-wallet-picker data-old="{{ old($field) }}">
    <input type="text" name="{{ $field }}" class="wpk-native {{ $selectClass ?? '' }}" value="" required tabindex="-1" aria-hidden="true" autocomplete="off">
    <template class="wpk-data">@json($pickerRows)</template>
    <template class="wpk-text">@json($pickerText)</template>

    <div class="wpk-stats">
        <div class="wpk-stat"><span>{{ $t('محافظ فيها رصيد', 'Wallets in credit') }}</span><b>{{ $posCount }}</b></div>
        <div class="wpk-stat"><span>{{ $t('إجمالي الأرصدة', 'Total credit') }}</span><b>{{ $money($posSum) }} <small>@lang('main.egp')</small></b></div>
        <div class="wpk-stat {{ $negCount ? 'is-neg' : '' }}"><span>{{ $t('محافظ بالسالب', 'Negative wallets') }}</span><b>{{ $negCount }}</b></div>
    </div>

    <div class="wpk-chosen" hidden>
        <div class="wpk-row is-chosen"></div>
        <button type="button" class="wpk-change">{{ $t('تغيير', 'Change') }}</button>
    </div>

    <div class="wpk-browse">
        <div class="wpk-tools">
            <input type="search" class="form-control wpk-search" placeholder="{{ $t('ابحث بالاسم أو رقم الموبايل', 'Search by name or mobile') }}" autocomplete="off">
            <div class="wpk-chips" role="tablist">
                <button type="button" class="wpk-chip is-on" data-filter="all">{{ $t('الكل', 'All') }} <i>{{ count($pickerRows) }}</i></button>
                <button type="button" class="wpk-chip" data-filter="pos">{{ $t('فيها رصيد', 'In credit') }} <i>{{ $posCount }}</i></button>
                <button type="button" class="wpk-chip" data-filter="neg">{{ $t('بالسالب', 'Negative') }} <i>{{ $negCount }}</i></button>
            </div>
        </div>
        <div class="wpk-list" role="listbox"></div>
        <p class="wpk-more" hidden></p>
        <p class="wpk-empty" hidden>{{ $t('لا توجد نتائج', 'No matches') }}</p>
    </div>
</div>

@once
@push('custom-css')
<style>
.wpk{position:relative;--wpk-line:#e6e9ef;--wpk-pos:#0f8a5f;--wpk-neg:#c0392b;--wpk-muted:#7a8494}
.wpk-native{position:absolute!important;width:1px!important;height:1px!important;opacity:0;pointer-events:none;border:0;padding:0}
.wpk-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:10px}
.wpk-stat{border:1px solid var(--wpk-line);border-radius:10px;padding:8px 10px;background:#fafbfc}
.wpk-stat span{display:block;font-size:12px;color:var(--wpk-muted)}
.wpk-stat b{font-size:17px;font-variant-numeric:tabular-nums}
.wpk-stat small{font-size:11px;color:var(--wpk-muted);font-weight:500}
.wpk-stat.is-neg b{color:var(--wpk-neg)}
.wpk-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:8px}
.wpk-search{flex:1 1 220px}
.wpk-chips{display:flex;gap:6px}
.wpk-chip{border:1px solid var(--wpk-line);background:#fff;border-radius:999px;padding:4px 12px;font-size:13px;cursor:pointer}
.wpk-chip i{font-style:normal;color:var(--wpk-muted);margin-inline-start:4px}
.wpk-chip.is-on{background:#1f2937;border-color:#1f2937;color:#fff}
.wpk-chip.is-on i{color:#cbd5e1}
.wpk-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:8px;align-content:start;padding:8px;max-height:min(64vh,660px);overflow-y:auto;border:1px solid var(--wpk-line);border-radius:12px;background:#f7f9fb}
.wpk-list:empty{display:none}
.wpk-row{display:flex;align-items:center;gap:10px;width:100%;padding:9px 12px;border:0;border-bottom:1px solid var(--wpk-line);background:#fff;text-align:start;cursor:pointer}
.wpk-list .wpk-row{border:1px solid var(--wpk-line);border-radius:10px}
.wpk-list .wpk-row:hover,.wpk-list .wpk-row:focus-visible{background:#f4f7fb;outline:none}
.wpk-avatar{flex:0 0 34px;height:34px;border-radius:50%;display:grid;place-items:center;font-weight:700;background:#eef1f5;color:#4b5563}
.is-pos .wpk-avatar{background:#e3f5ee;color:var(--wpk-pos)}
.is-neg .wpk-avatar{background:#fbe9e7;color:var(--wpk-neg)}
.wpk-who{flex:1;min-width:0;display:flex;flex-direction:column}
.wpk-who b{font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wpk-who small{color:var(--wpk-muted);font-size:12px}
.wpk-bal{flex:0 0 auto;font-weight:700;font-variant-numeric:tabular-nums;color:var(--wpk-muted)}
.wpk-bal small{font-weight:500;font-size:11px}
.is-pos .wpk-bal{color:var(--wpk-pos)}
.is-neg .wpk-bal{color:var(--wpk-neg)}
.wpk-empty,.wpk-more{margin:6px 0 0;padding:6px;text-align:center;color:var(--wpk-muted);font-size:13px}
.wpk-chosen{display:flex;align-items:center;gap:8px}
.wpk-chosen .wpk-row{flex:1;border:1px solid #1f2937;border-radius:12px;cursor:default}
.wpk-change{border:1px solid var(--wpk-line);background:#fff;border-radius:10px;padding:8px 14px}
.wpk.is-invalid .wpk-list{border-color:var(--wpk-neg)}
@media (max-width:575px){.wpk-stats{grid-template-columns:1fr 1fr}.wpk-stats .wpk-stat:first-child{grid-column:1/-1}.wpk-list{max-height:56vh;padding:6px;gap:6px}}
</style>
@endpush
@push('custom-js')
<script>
document.querySelectorAll('[data-wallet-picker]').forEach(function (root) {
    if (root.dataset.wpkReady) return; root.dataset.wpkReady = '1';
    var LIMIT = 100;
    var data = JSON.parse(root.querySelector('.wpk-data').content.textContent);
    var text = JSON.parse(root.querySelector('.wpk-text').content.textContent);
    var input = root.querySelector('.wpk-native'), search = root.querySelector('.wpk-search');
    var list = root.querySelector('.wpk-list'), chosen = root.querySelector('.wpk-chosen'), browse = root.querySelector('.wpk-browse');
    var empty = root.querySelector('.wpk-empty'), more = root.querySelector('.wpk-more'), filter = 'all';
    function money(v) { var a = Math.abs(v), d = Number.isInteger(a) ? 0 : 2; return (v < 0 ? '-' : '') + a.toLocaleString('en-US', {minimumFractionDigits: d, maximumFractionDigits: d}); }
    var keys = data.map(function (u) { return (u[1] + ' ' + u[2]).toLowerCase(); });
    function sign(b) { return b > 0 ? 'pos' : (b < 0 ? 'neg' : 'zero'); }
    function el(tag, cls, txt) { var n = document.createElement(tag); if (cls) n.className = cls; if (txt != null) n.textContent = txt; return n; }
    function row(u) {
        var b = el('button', 'wpk-row is-' + sign(u[4])); b.type = 'button'; b.setAttribute('role', 'option'); b.dataset.id = u[0];
        b.appendChild(el('span', 'wpk-avatar', u[1] ? Array.from(u[1])[0] : '؟'));
        var who = el('span', 'wpk-who'); who.appendChild(el('b', null, u[1] || text.noName));
        var sm = el('small'); var ph = el('span', null, u[2]); ph.dir = 'ltr'; sm.appendChild(ph);
        sm.appendChild(document.createTextNode(' · ' + (text.types[u[3]] || u[3]))); who.appendChild(sm); b.appendChild(who);
        var bal = el('span', 'wpk-bal', money(u[4]) + ' '); bal.dir = 'ltr';
        bal.appendChild(el('small', null, text.egp)); b.appendChild(bal);
        return b;
    }
    function apply() {
        var q = search.value.trim().toLowerCase(), hits = 0, frag = document.createDocumentFragment();
        for (var i = 0; i < data.length; i++) {
            if (filter !== 'all' && sign(data[i][4]) !== filter) continue;
            if (q && keys[i].indexOf(q) === -1) continue;
            if (++hits <= LIMIT) frag.appendChild(row(data[i]));
        }
        list.replaceChildren(frag);
        empty.hidden = hits > 0;
        more.hidden = hits <= LIMIT; more.textContent = text.more.replace(':n', LIMIT);
    }
    function choose(id) {
        var u = null;
        for (var i = 0; i < data.length; i++) if (String(data[i][0]) === String(id)) { u = data[i]; break; }
        input.value = u ? u[0] : '';
        if (u) input.setAttribute('data-balance', u[4]); else input.removeAttribute('data-balance');
        input.dispatchEvent(new Event('change', {bubbles: true}));
        root.classList.remove('is-invalid');
        chosen.hidden = !u; browse.hidden = !!u;
        if (u) { var r = row(u); r.classList.add('is-chosen'); chosen.replaceChild(r, chosen.querySelector('.wpk-row')); }
        else apply();
    }
    list.addEventListener('click', function (e) { var b = e.target.closest('.wpk-row'); if (b) choose(b.dataset.id); });
    root.querySelector('.wpk-change').addEventListener('click', function () { choose(''); search.focus(); });
    root.querySelectorAll('.wpk-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            root.querySelectorAll('.wpk-chip').forEach(function (c) { c.classList.toggle('is-on', c === chip); });
            filter = chip.dataset.filter; apply();
        });
    });
    var timer; search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(apply, 120); });
    input.addEventListener('invalid', function () { root.classList.add('is-invalid'); root.scrollIntoView({block: 'center'}); });
    if (root.dataset.old) choose(root.dataset.old); else apply();
});
</script>
@endpush
@endonce
