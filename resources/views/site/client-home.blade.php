{{-- The website of another restaurant: its name, colour, dishes and branches around the same ordering steps. --}}
@php
$name = \App\Support\Client::name('ar');
$logo = asset(\App\Support\Client::logo());
$look = $site->settings();
$dishes = $site->showcase();
$places = array_filter($site->branches(), fn ($branch) => in_array($branch->status, ['opened', 'busy', 'closed'], true));
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $name }} | المنيو والطلب أونلاين</title>
    <meta name="description" content="{{ $look['headline'] !== '' ? $look['headline'] : 'شوف منيو '.$name.' واطلب توصيل من أقرب فرع ليك.' }}">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="ar_EG">
    <meta property="og:title" content="{{ $name }}">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ $dishes[0]['image'] ?? $logo }}">
    <meta name="theme-color" content="{{ $look['color'] }}">
    <link rel="icon" href="{{ $logo }}">
    <link rel="stylesheet" href="{{ asset('dashboard/vendor/leaflet/leaflet.css') }}">
    <link rel="stylesheet" href="{{ asset('storefront/storefront.css') }}?v=20261017-6">
    <link rel="stylesheet" href="{{ asset('storefront/client.css') }}?v={{ filemtime(public_path('storefront/client.css')) }}">
    <style>:root{--orange:{{ $look['color'] }};--brand:{{ $look['color'] }}}</style>
    <script id="storefront-data" type="application/json">{!! json_encode(['branches' => [], 'info' => $info, 'brand' => ['name' => $name, 'logo' => $logo],
        'endpoints' => ['branches' => route('storefront.branches'), 'catalog' => route('storefront.catalog'), 'addresses' => route('storefront.addresses'),
            'quote' => route('storefront.quote'), 'checkout' => route('storefront.checkout')]], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <script src="{{ asset('dashboard/vendor/leaflet/leaflet.js') }}" defer></script>
    <script src="{{ route('storefront.client-script') }}?v={{ filemtime(public_path('storefront/storefront.js')) }}" defer></script>
</head>
<body class="client-site">
<a class="skip-link" href="#menu">انتقل للمنيو</a>
<header class="site-header">
    <a href="#top" class="brand"><img src="{{ $logo }}" alt=""><span>{{ $name }}</span></a>
    <div class="header-actions">
        <label id="saved-customer" class="saved-customer" hidden><span>عنوان التوصيل</span><select id="saved-address-select" aria-label="اختار عنوان التوصيل المحفوظ"></select></label>
        <button type="button" id="location-shortcut" class="branch-shortcut" data-action="choose-branch"><span aria-hidden="true">⌖</span><span id="header-branch">حدد عنوانك</span></button>
        <label class="branch-picker header-store-picker" data-action="choose-store"><span>الفرع</span><select id="branch-select" aria-label="اختار الفرع" disabled><option value="">حدد عنوانك الأول</option></select></label>
        <button type="button" class="cart-trigger" data-action="cart" aria-label="افتح سلة الطلب"><span class="cart-label">السلة</span><b id="cart-count">0</b></button>
    </div>
</header>
<main id="top">
    <section class="client-hero">
        <div class="section-wrap">
            <h1>{{ $name }}</h1>
            <p>{{ $look['headline'] !== '' ? $look['headline'] : 'اختار أكلتك، وأقرب فرع ليك يوصّلها.' }}</p>
            <a class="button client-start" href="#delivery" data-action="start-order">ابدأ طلبك</a>
        </div>
    </section>
    @if(count($dishes) >= 3)
    <section class="section-wrap client-dishes" aria-label="من المنيو">
        @foreach($dishes as $dish)<figure><img src="{{ $dish['image'] }}" alt="" width="360" height="270" loading="lazy"><figcaption>{{ $dish['name'] }}</figcaption></figure>@endforeach
    </section>
    @endif
{!! $site::words(view('site.order.sections')->render()) !!}
    <section class="section-wrap client-places" id="places">
        <h2>فروعنا</h2>
        <ul>
            @foreach($places as $place)
            <li><strong>{{ $place->name }}</strong>
                @if($place->address)<span>{{ $place->address }}</span>@endif
                <span class="client-place-links">
                    @if($place->resturant_phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $place->resturant_phone) }}"><bdi dir="ltr">{{ $place->resturant_phone }}</bdi></a>@endif
                    @if($place->pinned)<a href="https://www.google.com/maps/search/?api=1&amp;query={{ (float) $place->lat }},{{ (float) $place->lng }}" target="_blank" rel="noopener">اللوكيشن</a>@endif
                </span></li>
            @endforeach
        </ul>
    </section>
</main>
<footer class="client-footer">
    <div class="section-wrap">
        <strong>{{ $name }}</strong>
        <nav aria-label="روابط">
            @if($info['phone'] !== '')<a href="tel:{{ preg_replace('/[^0-9+]/', '', $info['phone']) }}"><bdi dir="ltr">{{ $info['phone'] }}</bdi></a>@endif
            @if($info['terms'] !== '')<button type="button" data-action="terms">الشروط والأحكام</button>@endif
            <a href="{{ route('client-privacy') }}">سياسة الخصوصية</a>
        </nav>
    </div>
</footer>
{!! $site::words(view('site.order.dialogs')->render()) !!}
</body>
</html>
