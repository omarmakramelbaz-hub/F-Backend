@extends('trader.layout')
@section('title', 'الرئيسية')
@section('page')
@php($net = $profit['total']['net'])
@php($words = ['sale' => 'بيع لـ ', 'purchase' => 'شرا من ', 'collect' => 'تحصيل من ', 'pay' => 'دفع لـ ', 'expense' => 'مصروف', 'withdraw' => 'سحب ', 'open_owes' => 'رصيد سابق على ', 'open_has' => 'رصيد سابق لـ '])
@php($looks = ['sale' => ['box', 'blue'], 'purchase' => ['truck', 'orange'], 'collect' => ['cash', 'green'], 'pay' => ['cash', 'orange'], 'expense' => ['bill', 'purple'], 'withdraw' => ['partners', 'purple'], 'open_owes' => ['clock', 'grey'], 'open_has' => ['clock', 'grey']])
<div class="hero"><div><h1>{{ $account->name }}</h1><p>ملخص الحسابات يوم {{ now()->format('d/m/Y') }}</p></div>
  @unless($viewer)<div class="quick"><a href="{{ $to('people', ['kind' => 'customers']) }}#goods">@include('trader.icon', ['icon' => 'box'])<span>بيع بضاعة</span></a><a href="{{ $to('people', ['kind' => 'customers']) }}#money">@include('trader.icon', ['icon' => 'cash'])<span>تحصيل دفعة</span></a><a href="{{ $to('people', ['kind' => 'suppliers']) }}#goods">@include('trader.icon', ['icon' => 'truck'])<span>شرا بضاعة</span></a><a href="{{ $to('expenses') }}">@include('trader.icon', ['icon' => 'bill'])<span>مصروف</span></a></div>@endunless
</div>
<div class="tiles">
  <a class="tile" href="{{ $to('people', ['kind' => 'customers']) }}"><span class="ic blue">@include('trader.icon', ['icon' => 'people'])</span><span class="t">أرصدة العملاء</span><span class="n">{{ $money($customers) }} <small>ج</small></span><span class="s">{{ $customers < 0 ? 'للعملاء عندك' : 'ليك عند العملاء' }}</span></a>
  <a class="tile" href="{{ $to('people', ['kind' => 'suppliers']) }}"><span class="ic orange">@include('trader.icon', ['icon' => 'truck'])</span><span class="t">أرصدة التجار</span><span class="n">{{ $money($suppliers) }} <small>ج</small></span><span class="s">{{ $suppliers < 0 ? 'ليك عند التجار' : 'عليك للتجار' }}</span></a>
  <a class="tile" href="{{ $to('expenses') }}"><span class="ic purple">@include('trader.icon', ['icon' => 'bill'])</span><span class="t">مصروفات العمل</span><span class="n">{{ $money($expenses) }} <small>ج</small></span><span class="s">خلال شهر {{ $months[now()->month] }}</span></a>
  <a class="tile" href="{{ $to('profit') }}"><span class="ic {{ $net < 0 ? 'red' : 'green' }}">@include('trader.icon', ['icon' => 'chart'])</span><span class="t">الأرباح والخسائر</span><span class="n {{ $net < 0 ? 'neg' : 'pos' }}">{{ $money($net) }} <small>ج</small></span><span class="s">{{ $net < 0 ? 'صافي خسارة' : 'صافي ربح' }}</span></a>
</div>
@if($recent)
<h2>آخر العمليات</h2>
<div class="list ops">
  @foreach($recent as $row)@include('trader.op', ['viewer' => true, 'icon' => $looks[$row->kind][0], 'tone' => $looks[$row->kind][1], 'title' => $words[$row->kind].$row->name, 'detail' => trim(implode(' · ', array_filter([$row->product, $row->note]))), 'amount' => $money($row->total_cents).' ج'])@endforeach
</div>
@endif
<h2>الشركاء</h2>
<div class="partners">
  @foreach($partners as $partner)
  <a class="partner" href="{{ $to('partners') }}"><span class="who">@include('trader.face', ['name' => $partner->name, 'tone' => 'purple'])<b>{{ $partner->name }}</b><span class="pill">{{ $partner->share_bp / 100 }}%</span></span><span class="n {{ $partner->share < 0 ? 'neg' : 'pos' }}">{{ $money($partner->share) }} <small>ج</small></span><span class="s">{{ $partner->share < 0 ? 'نصيبه من الخسارة' : 'نصيبه من الربح' }}</span></a>
  @endforeach
  @if(!$partners)<a class="partner" href="{{ $to('partners') }}"><b>{{ $viewer ? 'لسه مفيش شركاء' : 'ضيف الشركاء' }}</b><span class="s">كل شريك بنسبته</span></a>@endif
</div>
@endsection
