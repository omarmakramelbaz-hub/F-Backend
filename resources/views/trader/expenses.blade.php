@extends('trader.layout')
@section('title', 'المصروفات')
@section('page')
@include('trader.head', ['title' => 'المصروفات'])
@unless($viewer)
<form class="form" method="POST" action="{{ route('trader.expense.add') }}">@csrf<input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
  <label>البيان<input name="note" value="{{ old('note') }}" maxlength="190" placeholder="مثلًا: إيجار المخزن" required></label>
  <label>المبلغ<input name="amount" value="{{ old('amount') }}" inputmode="decimal" autocomplete="off" placeholder="0" required></label>
  <button class="btn main">حفظ المصروف</button>
</form>
@endunless
<div class="month">
  <a class="back" href="{{ $to('expenses', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" aria-label="الشهر اللي قبله">@include('trader.icon', ['icon' => 'back'])</a>
  <div><small>مصروفات {{ $monthName($month->format('Y-m')) }}</small><strong>{{ $money($total) }} ج</strong></div>
  @if($month->copy()->addMonth()->lte(now()))<a class="back" href="{{ $to('expenses', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" aria-label="الشهر اللي بعده">@include('trader.icon', ['icon' => 'next'])</a>@else<span class="back none"></span>@endif
</div>
<div class="list ops">
  @if(count($rows))<div class="cols" aria-hidden="true"><span>البيان</span><span>التاريخ والوقت</span><span>المبلغ</span></div>@endif
  @forelse($rows as $row)@include('trader.op', ['icon' => 'bill', 'tone' => 'purple', 'title' => $row->note, 'detail' => '', 'amount' => $money($row->total_cents).' ج'])
  @empty<div class="empty">مفيش مصروفات في الشهر ده.</div>@endforelse
</div>
@endsection
