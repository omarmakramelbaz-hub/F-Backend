@extends('trader.layout')
@section('title', 'الرئيسية')
@section('page')
@php($net = $profit['total']['net'])
<h1 class="hidden">الرئيسية</h1>
<div class="tiles">
  <a class="tile blue" href="{{ $to('people', ['kind' => 'customers']) }}"><span class="ic">@include('trader.icon', ['icon' => 'people'])</span><span class="t">أرصدة العملاء</span><span class="n">{{ $money($customers) }} <small>ج {{ $customers < 0 ? 'للعملاء عندك' : 'ليك عند العملاء' }}</small></span></a>
  <a class="tile orange" href="{{ $to('people', ['kind' => 'suppliers']) }}"><span class="ic">@include('trader.icon', ['icon' => 'truck'])</span><span class="t">أرصدة التجار</span><span class="n">{{ $money($suppliers) }} <small>ج {{ $suppliers < 0 ? 'ليك عند التجار' : 'عليك للتجار' }}</small></span></a>
  <a class="tile purple" href="{{ $to('expenses') }}"><span class="ic">@include('trader.icon', ['icon' => 'bill'])</span><span class="t">مصروفات العمل</span><span class="n">{{ $money($expenses) }} <small>ج خلال شهر {{ $months[now()->month] }}</small></span></a>
  <a class="tile green" href="{{ $to('profit') }}"><span class="ic">@include('trader.icon', ['icon' => 'chart'])</span><span class="t">الأرباح والخسائر</span><span class="n"><span class="{{ $net < 0 ? 'neg' : 'pos' }}">{{ $money($net) }}</span> <small>ج {{ $net < 0 ? 'خسارة' : 'ربح' }}</small></span></a>
</div>
<h2>الشركاء</h2>
<div class="partners">
  @foreach($partners as $partner)
  <a class="partner" href="{{ $to('partners') }}"><b>{{ $partner->name }} <small>{{ $partner->share_bp / 100 }}%</small></b><strong class="{{ $partner->share < 0 ? 'neg' : 'pos' }}">{{ $money($partner->share) }} ج</strong><small>{{ $partner->share < 0 ? 'نصيبه من الخسارة' : 'نصيبه من الربح' }}</small></a>
  @endforeach
  @if(!$partners)<a class="partner" href="{{ $to('partners') }}"><b>{{ $viewer ? 'لسه مفيش شركاء' : 'ضيف الشركاء' }}</b><small>كل شريك بنسبته</small></a>@endif
</div>
@endsection
