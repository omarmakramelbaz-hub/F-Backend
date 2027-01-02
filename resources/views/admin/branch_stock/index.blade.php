@extends('admin.index')
@push('custom-css')
<link rel="stylesheet" href="{{ asset('dashboard/css/branch-stock.css') }}?v={{ filemtime(public_path('dashboard/css/branch-stock.css')) }}">
@endpush
@section('content')
<div class="content-wrapper branch-stock-wrapper"><main id="branch-stock" dir="rtl" data-inventory-tab="goods">
<header class="bs-heading"><div><h1><i class="fas fa-boxes" aria-hidden="true"></i> إضافة بضاعة</h1><p>توريد البضاعة وربط أصناف البيع بوصفات المكونات</p></div>
<nav class="bs-tabs" aria-label="المخزون والوصفات"><button type="button" data-inventory-tab="goods" aria-pressed="true">البضاعة والأرصدة</button><button type="button" data-inventory-tab="recipes" aria-pressed="false">وصفات المينيو</button>@if(!empty($boot['can_profit']))<button type="button" data-inventory-tab="profit" aria-pressed="false">صافي الربح</button>@endif</nav>
<label>الفرع<select data-stock-branch @if(count($boot['branches'])===1 && empty($boot['can_all'])) disabled @endif>@if(!empty($boot['can_all']))<option value="all" @if($boot['branch']==='all') selected @endif>جميع الفروع</option>@endif
@foreach($boot['branches'] as $b)<option value="{{ $b['value'] }}" @if($boot['branch']===$b['value']) selected @endif>{{ $b['name'] }}</option>@endforeach</select></label></header>
<p class="bs-note bs-guidance" data-stock-guidance></p>
<div data-inventory-panel="goods"><div class="bs-layout"><section class="bs-panel bs-entry"><header><h2>تسجيل بضاعة واردة</h2><span>إضافة جديدة</span></header>
<form data-stock-form data-own-busy><label class="bs-search-field">البحث عن صنف البضاعة<input data-stock-search type="search" maxlength="100" placeholder="اكتب اسم الصنف لتصفية القائمة"></label><label class="bs-product-field">الصنف<select name="ingredient_id" data-stock-product required><option value="">اختر صنف البضاعة</option></select></label>
<div class="bs-current"><span>الكمية الحالية في الفرع</span><strong data-stock-current>اختر الصنف</strong></div>
<div class="bs-pair"><label>الكمية المضافة<input name="quantity" type="text" inputmode="decimal" maxlength="16" required placeholder="0.000" autocomplete="off"></label><label>الوحدة الأساسية<select name="unit"><option value="kg">كيلو</option><option value="piece">قطعة</option></select></label></div>
<label class="bs-supplier-field">المورّد <small>اختياري</small><input name="supplier" maxlength="150" placeholder="اسم مورّد البضاعة"></label><label class="bs-notes-field">ملاحظات <small>اختياري</small><textarea name="notes" maxlength="500" rows="2" placeholder="رقم إذن التوريد أو ملاحظة الاستلام"></textarea></label>
<p class="bs-note bs-entry-help">بالكيلو أي وزن: نص كيلو 0.5، ربع كيلو 0.25، 100 جرام 0.1. القطع أعداد صحيحة. سجّل تكلفة الشراء في صفحة المصروفات.</p>
<button class="bs-primary" type="submit" data-stock-save><i class="fas fa-plus" aria-hidden="true"></i> إضافة البضاعة لرصيد الفرع</button></form></section>
<div class="bs-overview"><div class="bs-message" data-stock-message role="status" hidden></div><button class="bs-button" type="button" data-stock-retry hidden>التحقق من آخر إضافة وإعادة المحاولة</button>
<section class="bs-panel bs-balances"><header><div><h2>أرصدة البضاعة</h2><p>تخصم المبيعات عند إنهاء الفاتورة أو طلب التطبيق</p><p class="bs-stock-value" data-stock-value hidden></p></div><button class="bs-button" type="button" data-stock-refresh><i class="fas fa-sync-alt" aria-hidden="true"></i> تحديث</button></header><div class="bs-table-wrap" tabindex="0" aria-label="جدول أرصدة البضاعة"><table><thead><tr><th>الصنف</th><th>الوحدة</th><th>الرصيد الحالي</th><th>الحد الأدنى</th><th>نوع الصنف</th><th data-price-col hidden>سعر التكلفة</th><th data-price-col hidden>سعر البيع</th><th data-price-col hidden>نسبة الربح</th></tr></thead><tbody data-stock-rows></tbody></table></div><footer class="bs-pagination"><button class="bs-button" type="button" data-stock-previous>السابق</button><span data-stock-page></span><button class="bs-button" type="button" data-stock-next>التالي</button></footer><p class="bs-note">الحد الأدنى مستقل لكل صنف وفرع، بنفس وحدة الرصيد. يظهر الصنف بالأحمر ويُرسل تنبيه للأونر عند الوصول للحد أو أقل. اترك الحد فارغًا لإيقاف التنبيه. تُخصم المكونات حسب الوصفة المسجلة.</p></section>
<details class="bs-panel bs-menu-costs" data-menu-costs hidden open><summary><span>تكلفة أصناف المينيو</span><small data-menu-costs-count></small></summary><p class="bs-note" data-menu-costs-note>السندوتشات والوجبات والسلطات مالهاش رصيد؛ بتتعمل من مكوناتها. التكلفة = مقادير الوصفة × سعر تكلفة كل مكوّن، وسعر البيع من المينيو.</p><div class="bs-table-wrap" tabindex="0" aria-label="جدول تكلفة أصناف المينيو"><table><thead><tr><th>الصنف</th><th>الحجم</th><th>سعر البيع</th><th>تكلفة الوصفة</th><th>نسبة الربح</th><th>المتاح بالمكونات</th></tr></thead><tbody data-menu-costs-rows></tbody></table></div></details><details class="bs-panel bs-history"><summary><span>آخر حركات البضاعة</span><small>30 حركة</small></summary><div class="bs-table-wrap" tabindex="0" aria-label="جدول حركات البضاعة"><table><thead><tr><th>التاريخ</th><th>الصنف</th><th>الحركة</th><th>الكمية</th><th>الرصيد بعدها</th><th>المسجّل</th><th>المورّد / الملاحظات</th></tr></thead><tbody data-stock-history></tbody></table></div></details>
<details class="bs-panel bs-legacy" data-stock-legacy hidden><summary>أرصدة النظام السابق للمراجعة</summary><p class="bs-note">هذه الأرصدة محفوظة كما هي، ولم نحولها إلى مكونات بالتخمين. راجع الرصيد الفعلي للبضاعة قبل تسجيله في القائمة الجديدة.</p><div class="bs-table-wrap"><table><thead><tr><th>الصنف السابق</th><th>الرصيد</th><th>الوحدة</th></tr></thead><tbody data-stock-legacy-rows></tbody></table></div></details>
<div class="bs-message" data-stock-unmapped hidden></div>
</div></div></div>
<section data-inventory-panel="recipes" data-recipe-panel hidden>
<header class="bs-recipe-heading"><div><h2>وصفات أصناف المينيو</h2><p>حدد ما يُستهلك عند بيع وحدة واحدة أو كيلو واحد من الصنف. لكل حجم وصفة مستقلة.</p></div><button type="button" class="bs-button bs-basic-button" data-basic-preview hidden>استخدم الوصفة الأساسية</button></header>
<div class="bs-message" data-recipe-message role="status" hidden></div><button type="button" class="bs-button" data-recipe-retry hidden>التحقق من حفظ الوصفة وإعادة المحاولة</button>
<div class="bs-message is-success" data-basic-result role="status" hidden><p data-basic-result-summary></p><ul data-basic-result-skipped></ul></div>
<dialog class="bs-basic-dialog" data-basic-dialog aria-labelledby="bs-basic-title"><h2 id="bs-basic-title">استخدم الوصفة الأساسية</h2><p>تُستبدل وصفات الأصناف المتطابقة في الفرع المختار بالنسخة الأساسية المحفوظة من فرع المحلة. تبقى أرصدة البضاعة وأسعار البيع كما هي.</p><p data-basic-summary></p><ul data-basic-skipped></ul><div class="bs-basic-actions"><button type="button" class="bs-button bs-basic-button" data-basic-confirm>تطبيق على هذا الفرع</button><button type="button" class="bs-button" data-basic-cancel>رجوع</button></div></dialog>
<div class="bs-recipe-layout"><section class="bs-panel"><header><h2>أصناف البيع</h2><button class="bs-button" type="button" data-recipe-refresh>تحديث</button></header><label class="bs-recipe-search">بحث في المينيو<input type="search" maxlength="100" data-recipe-search placeholder="وجبة، ساندوتش، سلطة أو صنف مباشر"></label><div class="bs-recipe-list" data-recipe-products></div><footer class="bs-pagination"><button type="button" class="bs-button" data-recipe-prev>السابق</button><span data-recipe-page></span><button type="button" class="bs-button" data-recipe-next>التالي</button></footer></section>
<section class="bs-panel"><header><div><h2 data-recipe-title>اختر صنفًا لتسجيل وصفته</h2><p data-recipe-revision></p></div></header><form data-recipe-form data-own-busy hidden>
<div class="bs-pair"><label>حجم الصنف<select name="feature_id" data-recipe-feature></select></label><label>المقادير لكل<select name="unit"><option value="piece">وحدة واحدة / طبق / وجبة / ساندوتش</option><option value="kg">كيلو واحد مباع</option></select></label></div>
<p class="bs-note">اختر الخامة والكمية لكل مكوّن. الصنف المباشر مثل علبة أو مشروب يحتاج ربطه بالبضاعة المقابلة أيضًا. خيارات التنظيف والتغليف تستخدم وصفة نفس الحجم.</p>
<div class="bs-component-head"><span>المكوّن</span><span>المقدار</span><span>الوحدة</span><span></span></div><div data-recipe-components></div>
<button class="bs-button" type="button" data-recipe-add><i class="fas fa-plus" aria-hidden="true"></i> إضافة مكوّن</button>
<p class="bs-note">المقادير تُسجّل بمعرفة الإدارة. يُخصم إجمالي المكونات مرة واحدة عند إنهاء البيع، وتبقى وصفة الفاتورة المحفوظة ثابتة حتى تحصيلها.</p>
<button class="bs-primary" type="submit" data-recipe-save>حفظ وصفة الصنف</button>
</form><p class="bs-note" data-recipe-empty>اختر الصنف من القائمة. لن تُفترض مقادير لأي وصفة.</p></section></div>
</section>
@if(!empty($boot['can_profit']))
<section data-inventory-panel="profit" data-profit-panel hidden>
<section class="bs-panel bs-branch-net" data-branch-net hidden><header><h2>صافي الربح لكل فرع</h2><small data-branch-net-day></small></header><div class="bs-branch-net-list" data-branch-net-list></div></section>
<header class="bs-recipe-heading"><div><h2>حساب صافي الربح</h2><p>صافي الربح = المبيعات (بعد خدمة التوصيل) − تكلفة البضاعة المباعة − الرواتب − الإيجار − الإعلانات − المصروفات − التغليف. تكلفة البضاعة = مقادير وصفة كل صنف اتباع × سعر تكلفة مكوناته، فبنود المشتريات مش بتتخصم تاني. الضرايب مش بتتخصم.</p></div></header>
<div class="bs-message" data-profit-message role="status" hidden></div>
<form data-profit-form data-own-busy class="bs-profit-layout">
<section class="bs-panel"><header><h2>التغليف</h2></header>
<label class="bs-profit-packaging">تكلفة التغليف لكل أوردر (جنيه)<input name="packaging" type="text" inputmode="decimal" maxlength="12" placeholder="مثلاً 5" autocomplete="off" data-profit-packaging></label>
<p class="bs-note">التغليف = عدد الأوردرات × القيمة دي، لكل الفروع.</p></section>
<section class="bs-panel"><header><h2>الإيجار والرواتب لكل فرع</h2></header>
<div class="bs-table-wrap"><table><thead><tr><th>الفرع</th><th>الإيجار الشهري (جنيه)</th><th>إيجار اليوم</th><th>رواتب الشهر لحد النهارده</th></tr></thead><tbody data-profit-branches></tbody></table></div>
<p class="bs-note">الإيجار بيتحسب يومي: الإيجار الشهري ÷ أيام الشهر، لكل يوم في الفترة. الرواتب يومية من كشف رواتب الموظفين: أجر كل يوم شغل + مكافآته − خصوماته.</p></section>
<section class="bs-panel"><header><h2>الإعلانات لكل فرع</h2></header>
<label class="bs-profit-packaging">الشهر<select data-profit-ads-month></select></label>
<div class="bs-table-wrap"><table><thead><tr><th>الفرع</th><th>إعلانات الشهر كله (جنيه)</th></tr></thead><tbody data-profit-ads></tbody></table></div>
<p class="bs-note">اكتب المصروف على إعلانات فيسبوك وإنستجرام بالضريبة. بيتقسم على أيام الشهر، فللشهر الحالي اكتب المتوقع للشهر كله. لو إعلان متسجل في المصروفات، ماتكتبوش هنا تاني.</p></section>
<section class="bs-panel bs-profit-expenses"><header><h2>بنود المصروفات</h2><span>آخر 30 يوم</span></header>
<div class="bs-table-wrap"><table><thead><tr><th>يدخل في الربح</th><th>البند</th><th>آخر 30 يوم (جنيه)</th></tr></thead><tbody data-profit-expenses></tbody></table></div>
<p class="bs-note">البنود اللي مش متعلّمة مش بتتخصم من الربح عشان ما تتحسبش مرتين: الرواتب والسلف (محسوبة من الرواتب)، الإيجار والتغليف (قيم ثابتة)، والفلوس اللي الفرع بيحصّلها بس زي أوردرات التطبيقات المدفوعة. تقدر تغيّر أي بند.</p></section>
<button class="bs-primary" type="submit" data-profit-save>حفظ</button>
</form>
</section>
@endif
</main></div>
@endsection
@push('custom-js')
@php
    $boot['urls']['minimum_save'] = route('branch-stock.minimum-save');
@endphp
<script type="application/json" id="branch-stock-bootstrap">@json($boot)</script>
<script src="{{ asset('dashboard/js/branch-stock.js') }}?v={{ filemtime(public_path('dashboard/js/branch-stock.js')) }}"></script>
<script src="{{ asset('dashboard/js/branch-recipes.js') }}?v={{ filemtime(public_path('dashboard/js/branch-recipes.js')) }}"></script>
@if(!empty($boot['can_profit']))<script src="{{ asset('dashboard/js/branch-profit.js') }}?v={{ filemtime(public_path('dashboard/js/branch-profit.js')) }}"></script>@endif
@endpush
