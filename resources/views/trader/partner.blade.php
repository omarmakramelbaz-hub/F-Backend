@extends('trader.layout')
@section('title', $partner->name)
@section('page')
@include('trader.head', ['title' => $partner->name, 'sub' => 'نسبته '.($partner->share_bp / 100).'%', 'back' => $to('partners')])
<div class="stats"><div class="big"><small>الرصيد</small><strong>{!! $signed($partner->balance) !!}</strong></div><div><small>نصيبه من الربح والخسارة</small><strong>{!! $signed($partner->share) !!}</strong></div><div><small>إجمالي المسحوبات</small><strong>{{ $money($partner->taken) }}</strong></div></div>
@unless($viewer)
<div class="acts"><button class="btn main" data-dialog="draw">@include('trader.icon', ['icon' => 'cash', 'size' => 20])تسجيل سحب</button><button class="btn" data-dialog="edit">@include('trader.icon', ['icon' => 'edit', 'size' => 20])تعديل البيانات والنسبة</button></div>
<dialog id="draw"><form method="POST" action="{{ route('trader.withdraw') }}">@csrf<h2>تسجيل سحب</h2>
  @include('trader.once', ['form' => 'draw'])
  <input type="hidden" name="partner" value="{{ $partner->id }}"><p class="for">{{ $partner->name }}</p>
  <label>المبلغ<input name="amount" value="{{ old('amount') }}" inputmode="decimal" autocomplete="off" required></label>
  @include('trader.foot')
</form></dialog>
<dialog id="edit"><form method="POST" action="{{ route('trader.partner.save', $partner->id) }}">@csrf<h2>تعديل البيانات والنسبة</h2>
  @include('trader.once', ['form' => 'edit'])
  @include('trader.partner_fields')
  @include('trader.foot')
</form></dialog>
@endunless
<h2>المسحوبات</h2>
<div class="list ops">@if(count($withdrawals))<div class="cols" aria-hidden="true"><span>العملية</span><span>التاريخ والوقت</span><span>المبلغ</span></div>@endif
  @forelse($withdrawals as $row)@include('trader.op', ['icon' => 'cash', 'tone' => 'purple', 'title' => 'سحب', 'detail' => '', 'amount' => $signed(-$row->total_cents)])@empty<div class="empty">ما سحبش حاجة.</div>@endforelse</div>
<div class="pair"><section><h2>نصيبه من الربح والخسارة</h2>
<div class="list">@forelse($partner->months as $key => $value)<div class="line"><span>{{ $monthName($key) }}</span><b>{!! $signed($value) !!}</b></div>@empty<div class="empty">لسه مفيش أرباح من يوم ما نسبته بدأت.</div>@endforelse</div></section>
<section><h2>نسبته</h2>
<div class="list">@foreach(array_reverse($partner->rates, true) as $day => $rate)<div class="line"><span>من يوم {{ \Illuminate\Support\Carbon::parse($day)->format('d/m/Y') }}</span><b>{{ $rate / 100 }}%</b></div>@endforeach</div></section></div>
@endsection
