@extends('trader.layout')
@php($customer = $kind === 'customer')
@php($words = ['sale' => 'بضاعة', 'purchase' => 'بضاعة', 'collect' => 'دفعة منه', 'pay' => 'دفعة ليه', 'open_owes' => 'رصيد سابق', 'open_has' => 'رصيد سابق'])
@section('title', $person->name)
@section('page')
@include('trader.head', ['title' => $person->name, 'back' => $to('people', ['kind' => $slug])])
<div class="sum"><span>الرصيد · {{ $side($balance) }}</span><strong>{!! $signed($balance) !!}</strong></div>
@unless($viewer)
<div class="acts"><button class="btn main" data-dialog="goods">تسجيل بضاعة</button><button class="btn" data-dialog="money">{{ $customer ? 'تحصيل دفعة' : 'دفع للتاجر' }}</button><button class="btn" data-dialog="edit">تعديل البيانات</button></div>
<dialog id="edit"><form method="POST" action="{{ route('trader.person.save', $person->id) }}">@csrf
  <h2>تعديل البيانات</h2>
  @include('trader.once', ['form' => 'edit'])
  <label>الاسم<input name="name" value="{{ old('name', $person->name) }}" maxlength="120" required></label>
  <label>رقم الهاتف<input name="phone" value="{{ old('phone', $person->phone) }}" type="tel" dir="ltr" maxlength="30"></label>
  @unless($opened)@include('trader.opening')@endunless
  @include('trader.foot')
</form></dialog>
@include('trader.forms')
@endunless
<div class="list">
  @forelse($rows as $row)
  <div class="row {{ $row->voided_at ? 'off' : '' }}"><span><b>{{ $words[$row->kind] }}</b>@if($row->product) · {{ $row->product }}<br><small>{{ $quantity($row->quantity_millis) }} × {{ $money($row->unit_price_cents) }}@if($row->discount_cents) − خصم {{ $money($row->discount_cents) }}@endif</small>@endif
    @if($row->note)<br><small>{{ $row->note }}</small>@endif<br><small>{{ $when($row->created_at) }}</small>@include('trader.cancel')</span>
    <span class="r">{!! $signed($row->signed) !!}@unless($row->voided_at)<small>الرصيد {!! $signed($row->after) !!}</small>@endunless</span></div>
  @empty<div class="empty">لسه مفيش عمليات.</div>@endforelse
</div>
@endsection
