@extends('trader.layout')
@php($customer = $kind === 'customer')
@section('title', $customer ? 'أرصدة العملاء' : 'أرصدة التجار')
@section('page')
@php($sum = array_sum(array_column($people, 'balance')) * ($customer ? -1 : 1))
@php($owe = -array_sum(array_filter(array_column($people, 'balance'), fn ($value) => $value < 0)))
@php($has = array_sum(array_filter(array_column($people, 'balance'), fn ($value) => $value > 0)))
@include('trader.head', ['title' => $customer ? 'كشف حساب العملاء' : 'كشف حساب التجار', 'sub' => count($people).' '.($customer ? 'عميل' : 'تاجر')])
@unless($viewer)
<div class="acts"><button class="btn main" data-dialog="add">@include('trader.icon', ['icon' => 'plus', 'size' => 20]){{ $customer ? 'إضافة عميل' : 'إضافة تاجر' }}</button><button class="btn" data-dialog="goods">@include('trader.icon', ['icon' => 'box', 'size' => 20])تسجيل بضاعة</button><button class="btn" data-dialog="money">@include('trader.icon', ['icon' => 'cash', 'size' => 20]){{ $customer ? 'تحصيل دفعة' : 'دفع لتاجر' }}</button></div>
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
<div class="stats">
  <div class="big"><small>{{ $customer ? ($sum < 0 ? 'إجمالي اللي للعملاء عندك' : 'إجمالي اللي ليك عند العملاء') : ($sum < 0 ? 'إجمالي اللي ليك عند التجار' : 'إجمالي اللي عليك للتجار') }}</small><strong>{{ $money($sum) }} ج</strong></div>
  <div><small>عليهم ليك</small><strong class="neg">{{ $money($owe) }}</strong></div>
  <div><small>ليهم عندك</small><strong class="pos">{{ $money($has) }}</strong></div>
</div>
@if($people)
<div class="tools"><label class="find">@include('trader.icon', ['icon' => 'search', 'size' => 20])<span class="hidden">بحث</span><input type="search" data-find placeholder="ابحث بالاسم أو الموبايل" autocomplete="off"></label>
  <div class="chips" role="group" aria-label="عرض"><button type="button" data-side="" aria-pressed="true">الكل</button><button type="button" data-side="owes" aria-pressed="false">عليه</button><button type="button" data-side="has" aria-pressed="false">ليه</button></div></div>
@endif
<div class="list">
  @forelse($people as $person)
  <a class="row" href="{{ $to('person', ['id' => $person->id]) }}" data-row="{{ $person->balance < 0 ? 'owes' : ($person->balance > 0 ? 'has' : 'clear') }}" data-text="{{ $person->name }} {{ $person->phone }}">@include('trader.face', ['name' => $person->name, 'tone' => $customer ? 'blue' : 'orange'])<span class="mid"><b>{{ $person->name }}</b>@if($person->phone)<small><bdi dir="ltr">{{ $person->phone }}</bdi></small>@endif</span><span class="r">{!! $signed($person->balance) !!}<span class="pill {{ $person->balance < 0 ? 'red' : ($person->balance > 0 ? 'green' : 'grey') }}">{{ $side($person->balance) }}</span></span><span class="go">@include('trader.icon', ['icon' => 'next', 'size' => 18])</span></a>
  @empty<div class="empty">{{ $customer ? 'لسه مفيش عملاء.' : 'لسه مفيش تجار.' }}</div>@endforelse
  <div class="empty" data-none hidden>مفيش اسم مطابق.</div>
</div>
@if($people)<p class="note">بالسالب يعني عليه فلوس ليك، وبالموجب يعني ليه فلوس عندك.</p>@endif
@endsection
