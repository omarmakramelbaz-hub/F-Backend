<section id="delivery" class="delivery-section section-wrap" aria-labelledby="delivery-title">
        <div class="delivery-card">
            <div class="delivery-intro"><span class="eyebrow">اللمة تبدأ من عنوانك</span><h2 id="delivery-title">نوصّل لك فين؟</h2><p>حدد موقعك واكتب عنوانك ورقمك، علشان نعرض لك أقرب متاجر {{ \App\Support\Client::name('ar') }} اللي بتخدم مكانك.</p><div class="delivery-steps"><span><b>١</b> حدد موقعك</span><span><b>٢</b> اختار متجرك</span><span><b>٣</b> جهّز طلبك</span></div></div>
            <form id="delivery-form" class="delivery-form">
                <div class="checkout-fields">
                    <label class="full">اسمك<input name="customer_name" autocomplete="name" required minlength="2" maxlength="100" placeholder="الاسم بالكامل"></label>
                    <label class="full">رقم الموبايل<input name="customer_phone" type="tel" autocomplete="tel" inputmode="tel" dir="ltr" required maxlength="30" placeholder="01xxxxxxxxx"></label>
                    <label class="full">المنطقة أو أقرب معلم<input name="area" autocomplete="address-level2" required minlength="2" maxlength="150" placeholder="ابحث عن منطقتك أو مكان قريب"><span id="address-suggestions" class="address-suggestions"></span></label>
                    <label class="full">عنوان التوصيل بالتفصيل<input name="address" autocomplete="street-address" required minlength="8" maxlength="500" placeholder="الشارع، رقم العمارة، الدور والشقة"></label>
                </div>
                <div class="location-heading"><strong>موقع التوصيل على الخريطة</strong><button type="button" class="text-link" id="geolocate">⌖ حدّث موقعي الحالي</button></div>
                <div id="delivery-map" class="delivery-map" aria-label="خريطة تحديد عنوان التوصيل"></div>
                <p id="location-help" class="muted" role="status" aria-live="polite">بنحدد موقعك تلقائيًا. اسمح باستخدام الموقع من المتصفح أول مرة.</p>
                <label class="confirm-location"><input name="location_confirmed" type="checkbox" required> الدبوس في مكان التوصيل الصحيح</label>
                <p class="privacy-note">بنحفظ اسمك ورقمك وعناوينك على الجهاز ده للطلبات الجاية، وبنستخدم بياناتك لتجهيز الطلب والتواصل معاك بخصوصه.</p>
                <button type="button" id="forget-customer" class="text-link" hidden>امسح بياناتي من الجهاز ده</button>
                <div id="delivery-error" class="form-error" role="alert"></div>
                <button id="find-stores" type="submit" class="button primary wide">اعرض المتاجر اللي بتخدمني <span aria-hidden="true">←</span></button>
            </form>
            <div id="delivery-summary" class="delivery-summary" hidden><span class="delivery-summary-icon" aria-hidden="true">⌖</span><div><strong>عنوان التوصيل المختار</strong><p id="delivery-address"></p><span id="delivery-phone" dir="ltr"></span><p id="saved-address-status" role="status" aria-live="polite"></p><button type="button" id="retry-saved-address" class="text-link" data-action="retry-address" hidden>حاول تحميل المتاجر تاني</button></div><button type="button" class="button secondary" data-action="edit-location">تعديل بيانات العنوان</button></div>
        </div>
    </section>
<section id="menu" class="menu-section section-wrap" aria-labelledby="menu-title">
        <div class="section-top"><div><span class="eyebrow">كل مزاج وليه اختياره</span><h2 id="menu-title">المنيو اللي يجمعنا.</h2></div></div>
        <div class="menu-tools"><div id="categories" class="categories" aria-label="أقسام المنيو"></div><label class="search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><input id="search" type="search" placeholder="بتدور على إيه؟" aria-label="ابحث عن منتج"></label></div>
        <div id="menu-status" class="menu-status" role="status"><span class="empty-symbol" aria-hidden="true">⌖</span><h3>حدد مكان التوصيل الأول</h3><p>بعد تأكيد موقعك وعنوانك ورقمك، هتظهر المتاجر اللي تقدر تخدمك.</p><a class="button secondary" href="#delivery">حدد عنوانك ←</a></div>
        <div id="product-grid" class="product-grid"></div>
        <button id="show-more" class="button secondary show-more" hidden>عرض أصناف أكتر</button>
        <p class="menu-footnote">الأسعار بالجنيه المصري. التوصيل وأي ضريبة مطبقة بيظهروا بالتفصيل قبل تأكيد الطلب.</p>
    </section>
<section id="branches" class="branches-section section-wrap"><div class="section-top"><div><span class="eyebrow">{{ \App\Support\Client::name('ar') }} أقرب ليك</span><h2>المتاجر اللي بتخدم عنوانك.</h2></div><span class="muted">حسب نطاقات التوصيل المسجلة في التطبيق</span></div><div class="store-tools" id="store-tools" hidden>@if(\App\Support\Client::isHome())<div class="store-filters" aria-label="تصنيف المتاجر"><button class="store-filter active" data-action="store-filter" data-filter="all" aria-pressed="true">كل المتاجر</button><button class="store-filter" data-action="store-filter" data-filter="branches" aria-pressed="false">فروع {{ \App\Support\Client::name('ar') }}</button><button class="store-filter" data-action="store-filter" data-filter="stores" aria-pressed="false">متاجر المناطق</button></div>@endif<label class="search store-search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><input id="store-search" type="search" placeholder="اسم المتجر أو المنطقة" aria-label="ابحث عن متجر أو منطقة"></label></div><p id="store-count" class="store-count" role="status"></p><div id="branch-cards" class="branch-cards"></div><button id="show-more-stores" class="button secondary store-show-more" hidden>عرض متاجر أكتر</button></section>
