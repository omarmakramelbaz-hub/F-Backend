@extends('trader.layout')
@section('title', 'الأرباح والخسائر')
@section('page')
@include('trader.head', ['title' => 'الأرباح والخسائر', 'back' => $to('home')])
@php($all = $profit['total'])
@if($profit['oversold'])<p class="say bad">فيه بضاعة اتباعت أكتر من اللي اتسجل شراه: {{ implode('، ', $profit['oversold']) }}. سجّل شراها علشان الربح يطلع مظبوط.</p>@endif
<div class="list">
  <div class="row"><span>مبيعات للعملاء</span><span class="r">{{ $money($all['sales']) }} ج</span></div>
  <div class="row"><span>تكلفة البضاعة اللي اتباعت</span><span class="r">− {{ $money($all['cost']) }} ج</span></div>
  <div class="row"><span>المصروفات</span><span class="r">− {{ $money($all['expenses']) }} ج</span></div>
  <div class="row"><b>{{ $all['net'] < 0 ? 'صافي الخسارة' : 'صافي الربح' }}</b><span class="r {{ $all['net'] < 0 ? 'neg' : 'pos' }}">{{ $money($all['net']) }} ج</span></div>
</div>
@if($profit['months'])
<h2>كل شهر لوحده</h2>
<div class="list">@foreach($profit['months'] as $key => $row)<div class="row"><span><b>{{ $monthName($key) }}</b><br><small>مبيعات {{ $money($row['sales']) }} · مصروفات {{ $money($row['expenses']) }}</small></span><span class="r {{ $row['net'] < 0 ? 'neg' : 'pos' }}">{{ $money($row['net']) }} ج<small>{{ $row['net'] < 0 ? 'خسارة' : 'ربح' }}</small></span></div>@endforeach</div>
@endif
@if($profit['stock'])
<h2>البضاعة اللي لسه عندك</h2>
<div class="list">@foreach($profit['stock'] as $row)<div class="row"><span>{{ $row['name'] }}<br><small>الكمية <bdi dir="ltr">{{ $quantity($row['left']) }}</bdi></small></span><span class="r">{{ $money($row['value']) }} ج</span></div>@endforeach
  <div class="row"><b>قيمتها بسعر الشرا</b><span class="r">{{ $money($profit['stock_value']) }} ج</span></div></div>
@endif
<p class="note">البضاعة اللي لسه ما اتباعتش مش محسوبة خسارة. والدفعات والأرصدة السابقة مش بتغيّر الربح.</p>
@endsection
