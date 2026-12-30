@extends('trader.layout')
@section('title', $partner->name)
@section('page')
@include('trader.head', ['title' => $partner->name, 'back' => $to('partners')])
<div class="sum"><span>الرصيد · نسبته {{ $partner->share_bp / 100 }}%</span><strong>{!! $signed($partner->balance) !!}</strong></div>
@unless($viewer)
<div class="acts"><button class="btn main" data-dialog="draw">تسجيل سحب</button><button class="btn" data-dialog="edit">تعديل البيانات والنسبة</button></div>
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
<div class="list">@forelse($withdrawals as $row)<div class="row {{ $row->voided_at ? 'off' : '' }}"><span><b>سحب</b><br><small>{{ $when($row->created_at) }}</small>@include('trader.cancel')</span><span class="r">{!! $signed(-$row->total_cents) !!}</span></div>@empty<div class="empty">ما سحبش حاجة.</div>@endforelse</div>
<h2>نصيبه من الربح والخسارة</h2>
<div class="list">@forelse($partner->months as $key => $value)<div class="row"><b>{{ $monthName($key) }}</b><span class="r">{!! $signed($value) !!}</span></div>@empty<div class="empty">لسه مفيش أرباح من يوم ما نسبته بدأت.</div>@endforelse</div>
<h2>نسبته</h2>
<div class="list">@foreach(array_reverse($partner->rates, true) as $day => $rate)<div class="row"><span>من يوم {{ \Illuminate\Support\Carbon::parse($day)->format('d/m/Y') }}</span><span class="r">{{ $rate / 100 }}%</span></div>@endforeach</div>
@endsection
