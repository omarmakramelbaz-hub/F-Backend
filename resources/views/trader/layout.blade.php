@php
  $here = \Illuminate\Support\Str::afterLast((string) request()->route()->getName(), '.');
  $here = ['people' => $slug ?? '', 'person' => $slug ?? '', 'partner' => 'partners'][$here] ?? $here;
  $menu = [['home', 'الرئيسية', 'home', $to('home')], ['customers', 'العملاء', 'people', $to('people', ['kind' => 'customers'])], ['suppliers', 'التجار', 'truck', $to('people', ['kind' => 'suppliers'])],
      ['expenses', 'المصروفات', 'bill', $to('expenses')], ['partners', 'الشركاء', 'partners', $to('partners')], ['profit', 'الأرباح', 'chart', $to('profit')]];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#0b1220">
  <title>@yield('title') · {{ $account->name }}</title>
  <link rel="icon" type="image/png" href="{{ asset('dashboard/branding/go-erp-icon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@400;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('trader-files/trader.css') }}?v={{ filemtime(public_path('trader-files/trader.css')) }}">
  <link rel="stylesheet" href="{{ asset('dashboard/css/dashboard-select.css') }}?v={{ filemtime(public_path('dashboard/css/dashboard-select.css')) }}">
</head>
<body>
<aside class="side">
  <div class="brand"><img src="{{ asset('dashboard/branding/go-erp-icon.png') }}" alt="GO ERP" width="42" height="42"><b>{{ $account->name }}</b></div>
  <nav aria-label="القايمة">@foreach($menu as [$key, $label, $icon, $link])<a href="{{ $link }}" @if($here === $key) aria-current="page" @endif>@include('trader.icon', ['icon' => $icon])<span>{{ $label }}</span></a>@endforeach</nav>
  <div class="end">
    @if($viewer)<a href="{{ route('traders.index') }}">@include('trader.icon', ['icon' => 'back'])<span>حسابات التجار</span></a>
    @else<a href="{{ route('trader.account') }}" @if($here === 'account') aria-current="page" @endif>@include('trader.icon', ['icon' => 'user'])<span>حسابي</span></a>
    <form method="POST" action="{{ route('trader.logout') }}">@csrf<button>@include('trader.icon', ['icon' => 'exit'])<span>خروج</span></button></form>@endif
  </div>
</aside>
<header class="top">
  <img src="{{ asset('dashboard/branding/go-erp-icon.png') }}" alt="GO ERP" width="36" height="36"><b>{{ $account->name }}</b>
  @if($viewer)<a href="{{ route('traders.index') }}">حسابات التجار</a>
  @else<a class="round" href="{{ route('trader.account') }}" aria-label="حسابي">@include('trader.icon', ['icon' => 'user'])</a><form method="POST" action="{{ route('trader.logout') }}">@csrf<button class="round" aria-label="خروج">@include('trader.icon', ['icon' => 'exit'])</button></form>@endif
</header>
<main>
  @if($viewer)<p class="look">بتطّلع على حساب التاجر. مفيش حاجة بتتغير من هنا.</p>@endif
  @if(session('success'))<p class="say" role="status">{{ session('success') }}</p>@endif
  @if($errors->any() && !old('_form'))<div class="say bad" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
  @yield('page')
</main>
<nav class="tabs" aria-label="القايمة">@foreach(array_slice($menu, 0, 5) as [$key, $label, $icon, $link])<a href="{{ $link }}" @if($here === $key) aria-current="page" @endif>@include('trader.icon', ['icon' => $icon])<span>{{ $label }}</span></a>@endforeach</nav>
@unless($viewer)<dialog id="sure"><h2>تأكيد</h2><p></p><div class="foot"><button class="btn danger" type="button" data-yes>إلغاء العملية</button><button class="btn" type="button" data-close>رجوع</button></div></dialog>@endunless
<script src="{{ asset('trader-files/trader.js') }}?v={{ filemtime(public_path('trader-files/trader.js')) }}" defer></script>
<script src="{{ asset('dashboard/js/dashboard-select.js') }}?v={{ filemtime(public_path('dashboard/js/dashboard-select.js')) }}" defer></script>
</body>
</html>
