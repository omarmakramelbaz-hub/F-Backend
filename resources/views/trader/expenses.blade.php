@extends('trader.layout')
@section('title', 'المصروفات')
@section('page')
@include('trader.head', ['title' => 'المصروفات', 'back' => $to('home')])
@unless($viewer)
<form class="form" method="POST" action="{{ route('trader.expense.add') }}">@csrf<input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
  <label>البيان<input name="note" value="{{ old('note') }}" maxlength="190" placeholder="مثلًا: إيجار المخزن" required></label>
  <label>المبلغ<input name="amount" value="{{ old('amount') }}" inputmode="decimal" autocomplete="off" required></label>
  <button class="btn main">حفظ</button>
</form>
@endunless
<nav class="months" aria-label="الشهر"><a class="btn" href="{{ $to('expenses', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}">الشهر اللي قبله</a>@if($month->copy()->addMonth()->lte(now()))<a class="btn" href="{{ $to('expenses', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}">الشهر اللي بعده</a>@endif</nav>
<div class="sum"><span>مصروفات {{ $monthName($month->format('Y-m')) }}</span><strong>{{ $money($total) }} ج</strong></div>
<div class="list">
  @forelse($rows as $row)
  <div class="row {{ $row->voided_at ? 'off' : '' }}"><span><b>{{ $row->note }}</b><br><small>{{ $when($row->created_at) }}</small>@include('trader.cancel')</span><span class="r">{{ $money($row->total_cents) }} ج</span></div>
  @empty<div class="empty">مفيش مصروفات في الشهر ده.</div>@endforelse
</div>
@endsection
