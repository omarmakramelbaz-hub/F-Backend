{{-- Searchable wallet picker. The native <select> stays the submitted, required
     field (and keeps the withdraw page's change handler working); the list is
     only a richer way to choose from it. Users arrive sorted by balance. --}}
@php($t = fn ($ar, $en) => app()->getLocale() === 'ar' ? $ar : $en)
@php($money = fn ($v) => number_format((float) $v, fmod((float) $v, 1) == 0 ? 0 : 2, '.', ','))
@php($pickerUsers = collect($walletUsers))
@php($withBalance = $pickerUsers->filter(fn ($u) => (float) $u->balance > 0))
@php($negative = $pickerUsers->filter(fn ($u) => (float) $u->balance < 0))
<div class="wpk" data-wallet-picker>
    <select name="{{ $field }}" class="form-select wpk-native {{ $selectClass ?? '' }}" required tabindex="-1" aria-hidden="true">
        <option value="">@lang('main.choose')</option>
        @foreach($pickerUsers as $value)
            <option value="{{ $value->id }}" data-balance="{{ $value->balance }}" @if($value->id == old($field)) selected @endif>{{ $value->name }} / {{ $value->mobile }} / {{ $value->balance }}</option>
        @endforeach
    </select>

    <div class="wpk-stats">
        <div class="wpk-stat"><span>{{ $t('محافظ فيها رصيد', 'Wallets in credit') }}</span><b>{{ $withBalance->count() }}</b></div>
        <div class="wpk-stat"><span>{{ $t('إجمالي الأرصدة', 'Total credit') }}</span><b>{{ $money($withBalance->sum('balance')) }} <small>@lang('main.egp')</small></b></div>
        <div class="wpk-stat {{ $negative->isNotEmpty() ? 'is-neg' : '' }}"><span>{{ $t('محافظ بالسالب', 'Negative wallets') }}</span><b>{{ $negative->count() }}</b></div>
    </div>

    <div class="wpk-chosen" hidden>
        <div class="wpk-row is-chosen"></div>
        <button type="button" class="wpk-change">{{ $t('تغيير', 'Change') }}</button>
    </div>

    <div class="wpk-browse">
        <div class="wpk-tools">
            <input type="search" class="form-control wpk-search" placeholder="{{ $t('ابحث بالاسم أو رقم الموبايل', 'Search by name or mobile') }}" autocomplete="off">
            <div class="wpk-chips" role="tablist">
                <button type="button" class="wpk-chip is-on" data-filter="all">{{ $t('الكل', 'All') }} <i>{{ $pickerUsers->count() }}</i></button>
                <button type="button" class="wpk-chip" data-filter="pos">{{ $t('فيها رصيد', 'In credit') }} <i>{{ $withBalance->count() }}</i></button>
                <button type="button" class="wpk-chip" data-filter="neg">{{ $t('بالسالب', 'Negative') }} <i>{{ $negative->count() }}</i></button>
            </div>
        </div>
        <div class="wpk-list" role="listbox">
            @foreach($pickerUsers as $value)
                @php($b = (float) $value->balance)
                @php($label = trim((string) $value->name))
                <button type="button" role="option" class="wpk-row {{ $b > 0 ? 'is-pos' : ($b < 0 ? 'is-neg' : 'is-zero') }}"
                    data-id="{{ $value->id }}" data-sign="{{ $b > 0 ? 'pos' : ($b < 0 ? 'neg' : 'zero') }}"
                    data-q="{{ mb_strtolower($label.' '.$value->mobile) }}">
                    <span class="wpk-avatar">{{ $label !== '' ? mb_substr($label, 0, 1) : '؟' }}</span>
                    <span class="wpk-who">
                        <b>{{ $label !== '' ? $label : $t('بدون اسم', 'No name') }}</b>
                        <small><span dir="ltr">{{ $value->mobile }}</span> · {{ __('main.'.$value->account_type) }}</small>
                    </span>
                    <span class="wpk-bal" dir="ltr">{{ $money($b) }} <small>@lang('main.egp')</small></span>
                </button>
            @endforeach
            <p class="wpk-empty" hidden>{{ $t('لا توجد نتائج', 'No matches') }}</p>
        </div>
    </div>
</div>

@once
@push('custom-css')
<style>
.wpk{position:relative;--wpk-line:#e6e9ef;--wpk-pos:#0f8a5f;--wpk-neg:#c0392b;--wpk-muted:#7a8494}
.wpk-native{position:absolute!important;width:1px!important;height:1px!important;opacity:0;pointer-events:none}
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
.wpk-list{max-height:340px;overflow-y:auto;border:1px solid var(--wpk-line);border-radius:12px}
.wpk-row{display:flex;align-items:center;gap:10px;width:100%;padding:9px 12px;border:0;border-bottom:1px solid var(--wpk-line);background:#fff;text-align:start;cursor:pointer}
.wpk-list .wpk-row:last-of-type{border-bottom:0}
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
.wpk-empty{margin:0;padding:18px;text-align:center;color:var(--wpk-muted)}
.wpk-chosen{display:flex;align-items:center;gap:8px}
.wpk-chosen .wpk-row{flex:1;border:1px solid #1f2937;border-radius:12px;cursor:default}
.wpk-change{border:1px solid var(--wpk-line);background:#fff;border-radius:10px;padding:8px 14px}
.wpk.is-invalid .wpk-list{border-color:var(--wpk-neg)}
@media (max-width:575px){.wpk-stats{grid-template-columns:1fr 1fr}.wpk-stats .wpk-stat:first-child{grid-column:1/-1}.wpk-list{max-height:52vh}}
</style>
@endpush
@push('custom-js')
<script>
document.querySelectorAll('[data-wallet-picker]').forEach(function (root) {
    var select = root.querySelector('.wpk-native'), search = root.querySelector('.wpk-search');
    var rows = Array.prototype.slice.call(root.querySelectorAll('.wpk-list .wpk-row'));
    var chosen = root.querySelector('.wpk-chosen'), browse = root.querySelector('.wpk-browse');
    var empty = root.querySelector('.wpk-empty'), filter = 'all';
    function apply() {
        var q = search.value.trim().toLowerCase(), shown = 0;
        rows.forEach(function (row) {
            var ok = (filter === 'all' || row.dataset.sign === filter) && (!q || row.dataset.q.indexOf(q) !== -1);
            row.hidden = !ok; if (ok) shown++;
        });
        empty.hidden = shown > 0;
    }
    function choose(id) {
        var row = rows.filter(function (r) { return r.dataset.id === id; })[0];
        select.value = row ? id : '';
        select.dispatchEvent(new Event('change', {bubbles: true}));
        root.classList.remove('is-invalid');
        chosen.hidden = !row; browse.hidden = !!row;
        if (row) { var box = chosen.querySelector('.wpk-row'); box.className = row.className + ' is-chosen'; box.innerHTML = row.innerHTML; }
    }
    rows.forEach(function (row) { row.addEventListener('click', function () { choose(row.dataset.id); }); });
    root.querySelector('.wpk-change').addEventListener('click', function () { choose(''); search.focus(); });
    root.querySelectorAll('.wpk-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            root.querySelectorAll('.wpk-chip').forEach(function (c) { c.classList.toggle('is-on', c === chip); });
            filter = chip.dataset.filter; apply();
        });
    });
    search.addEventListener('input', apply);
    select.addEventListener('invalid', function () { root.classList.add('is-invalid'); root.scrollIntoView({block: 'center'}); });
    if (select.value) choose(select.value);
});
</script>
@endpush
@endonce
