@extends('trader.layout')
@php($customer = $kind === 'customer')
@section('title', $customer ? 'أرصدة العملاء' : 'أرصدة التجار')
@section('page')
@include('trader.head', ['title' => $customer ? 'كشف حساب العملاء' : 'كشف حساب التجار', 'back' => $to('home')])
@unless($viewer)
<div class="acts"><button class="btn main" data-dialog="add">{{ $customer ? 'إضافة عميل' : 'إضافة تاجر' }}</button><button class="btn" data-dialog="goods">تسجيل بضاعة</button><button class="btn" data-dialog="money">{{ $customer ? 'تحصيل دفعة' : 'دفع لتاجر' }}</button></div>
<dialog id="add"><form method="POST" action="{{ route('trader.person.add', $slug) }}">@csrf
  <h2>{{ $customer ? 'عميل جديد' : 'تاجر جديد' }}</h2>
  @include('trader.once', ['form' => 'add'])
  <label>{{ $customer ? 'اسم العميل' : 'اسم التاجر' }}<input name="name" value="{{ old('name') }}" maxlength="120" required></label>
  <label>رقم الهاتف<input name="phone" value="{{ old('phone') }}" type="tel" dir="ltr" maxlength="30"></label>
  @include('trader.opening')
  @include('trader.foot')
</form></dialog>
@include('trader.forms')
@endunless
@php($sum = array_sum(array_column($people, 'balance')) * ($customer ? -1 : 1))
<div class="sum"><span>{{ $customer ? ($sum < 0 ? 'إجمالي اللي للعملاء عندك' : 'إجمالي اللي ليك عند العملاء') : ($sum < 0 ? 'إجمالي اللي ليك عند التجار' : 'إجمالي اللي عليك للتجار') }}</span><strong>{{ $money($sum) }} ج</strong></div>
<div class="list">
  @forelse($people as $person)
  <a class="row" href="{{ $to('person', ['id' => $person->id]) }}"><span><b>{{ $person->name }}</b>@if($person->phone)<br><small><bdi dir="ltr">{{ $person->phone }}</bdi></small>@endif</span><span class="r">{!! $signed($person->balance) !!}<small>{{ $side($person->balance) }}</small></span></a>
  @empty<div class="empty">{{ $customer ? 'لسه مفيش عملاء.' : 'لسه مفيش تجار.' }}</div>@endforelse
</div>
@if($people)<p class="note">بالسالب يعني عليه فلوس ليك، وبالموجب يعني ليه فلوس عندك. دوس على الاسم تشوف كل عملياته.</p>@endif
@endsection
