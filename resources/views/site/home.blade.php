<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- STOREFRONT_SEO_HEAD_START --}}
    @include('site.seo.head', ['seo' => \App\Services\Site\StorefrontSeo::homeMetadata()])
    <meta name="theme-color" content="#091320">
    {{-- STOREFRONT_SEO_HEAD_END --}}
    <link rel="icon" href="{{ asset('dashboard/branding/fasakhansta-logo-transparent.png') }}?v=20261017-3" type="image/png" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('dashboard/branding/fasakhansta-logo-transparent.png') }}?v=20261017-3">
    <link rel="preload" as="image" href="{{ asset('storefront/hero-motion-4k-poster.webp') }}">
    <link rel="stylesheet" href="{{ asset('dashboard/vendor/leaflet/leaflet.css') }}">
    <link rel="stylesheet" href="{{ asset('storefront/storefront.css') }}?v=20261017-6">
    <link rel="stylesheet" href="{{ asset('storefront/seo.css') }}?v=20261017-1">
    <script id="storefront-data" type="application/json">{!! json_encode(['branches'=>$storefrontBranches,'info'=>$storefrontInfo,'endpoints'=>['branches'=>route('storefront.branches'),'catalog'=>route('storefront.catalog'),'addresses'=>route('storefront.addresses'),'quote'=>route('storefront.quote'),'checkout'=>route('storefront.checkout')]], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <script src="{{ asset('dashboard/vendor/leaflet/leaflet.js') }}" defer></script>
    <script src="{{ asset('storefront/storefront.js') }}?v=20261228-1" defer></script>
    <link rel="stylesheet" href="{{ asset('storefront/motion.css') }}?v=20261111-1">
    <script src="{{ asset('storefront/motion.js') }}?v=20261111-menu-nav-1" defer></script>
</head>
<body id="fasakhansta-storefront-concept" class="storefront-motion" data-release="storefront-motion-20261111">
<a class="skip-link" href="#menu">انتقل للمينيو</a>
<div class="f-site">
@include('site.motion.header')
<main>
@include('site.motion.hero')
<div class="f-flavour-band" aria-label="أصناف فسخانستا"><span>فسيخ</span><b aria-hidden="true">✦</b><span>رنجة</span><b aria-hidden="true">✦</b><span>سردين</span><b aria-hidden="true">✦</b><span>بطارخ</span></div>
@include('site.motion.directory')
@include('site.motion.products')
<div class="motion-order-area">
@include('site.order.sections')
</div>
@include('site.motion.visit')
@include('site.motion.app')
@include('site.motion.contact')
</main>
@include('site.motion.footer')
</div>
@include('site.order.dialogs')
</body>
</html>
