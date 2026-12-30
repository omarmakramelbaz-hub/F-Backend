<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#0b1220">
  <title>@yield('title') · {{ $account->name }}</title>
  <link rel="icon" type="image/png" href="{{ asset('dashboard/branding/go-erp-icon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@400;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('trader-files/trader.css') }}?v={{ filemtime(public_path('trader-files/trader.css')) }}">
</head>
<body>
<header class="top"><div>
  <img src="{{ asset('dashboard/branding/go-erp-icon.png') }}" alt="GO ERP" width="38" height="38">
  <b>{{ $account->name }}</b>
  @if($viewer)<a href="{{ route('traders.index') }}">رجوع لحسابات التجار</a>
  @else<a href="{{ route('trader.account') }}">حسابي</a><form method="POST" action="{{ route('trader.logout') }}">@csrf<button>خروج</button></form>@endif
</div></header>
<main>
  @if($viewer)<p class="look">بتطّلع على حساب التاجر. مفيش حاجة بتتغير من هنا.</p>@endif
  @if(session('success'))<p class="say" role="status">{{ session('success') }}</p>@endif
  @if($errors->any() && !old('_form'))<div class="say bad" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
  @yield('page')
</main>
@unless($viewer)<script src="{{ asset('trader-files/trader.js') }}?v={{ filemtime(public_path('trader-files/trader.js')) }}" defer></script>@endunless
</body>
</html>
