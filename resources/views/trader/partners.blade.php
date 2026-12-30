@extends('trader.layout')
@section('title', 'حسابات الشركاء')
@section('page')
@include('trader.head', ['title' => 'حسابات الشركاء', 'back' => $to('home')])
@unless($viewer)
<div class="acts"><button class="btn main" data-dialog="add">إضافة شريك</button><button class="btn" data-dialog="draw">مسحوبات الشركاء</button></div>
<dialog id="add"><form method="POST" action="{{ route('trader.partner.add') }}">@csrf<h2>شريك جديد</h2>
  @include('trader.once', ['form' => 'add'])
  @include('trader.partner_fields', ['partner' => null])
  @include('trader.foot')
</form></dialog>
<dialog id="draw"><form method="POST" action="{{ route('trader.withdraw') }}">@csrf<h2>مسحوبات الشركاء</h2>
  @include('trader.once', ['form' => 'draw'])
  <label>الشريك<select name="partner" required><option value="">{{ $partners ? 'اختار الشريك' : 'ضيف الشريك الأول' }}</option>@foreach($partners as $partner)<option value="{{ $partner->id }}" @if((string) old('partner') === (string) $partner->id) selected @endif>{{ $partner->name }}</option>@endforeach</select></label>
  <label>المبلغ<input name="amount" value="{{ old('amount') }}" inputmode="decimal" autocomplete="off" required></label>
  @include('trader.foot')
</form></dialog>
@endunless
<div class="list">
  @forelse($partners as $partner)
  <a class="row" href="{{ $to('partner', ['id' => $partner->id]) }}"><span><b>{{ $partner->name }}</b><br><small>نسبته {{ $partner->share_bp / 100 }}%</small></span><span class="r">{!! $signed($partner->balance) !!}<small>الرصيد</small></span></a>
  @empty<div class="empty">لسه مفيش شركاء.</div>@endforelse
</div>
@php($free = 100 - array_sum(array_column($partners, 'share_bp')) / 100)
@if($partners)<p class="note">{{ $free > 0 ? 'باقي '.$free.'% من غير شريك.' : 'النسب متوزعة كلها 100%.' }} الرصيد = نصيبه من الربح والخسارة ناقص اللي سحبه.</p>@endif
@endsection
