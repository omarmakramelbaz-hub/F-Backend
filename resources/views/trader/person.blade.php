@extends('trader.layout')
@php($customer = $kind === 'customer')
@section('title', $person->name)
@section('page')
@php($words = ['sale' => 'بضاعة', 'purchase' => 'بضاعة', 'collect' => 'دفعة منه', 'pay' => 'دفعة ليه', 'open_owes' => 'رصيد سابق', 'open_has' => 'رصيد سابق'])
@php($live = collect($rows)->whereNull('voided_at'))
@php($opening = $live->whereIn('kind', ['open_owes', 'open_has'])->sum('signed'))
@include('trader.head', ['title' => $person->name, 'sub' => $person->phone, 'back' => $to('people', ['kind' => $slug])])
<div class="stats">
  <div class="big"><small>الرصيد · {{ $side($balance) }}</small><strong>{!! $signed($balance) !!}</strong></div>
  <div><small>إجمالي البضاعة</small><strong>{{ $money($live->whereIn('kind', ['sale', 'purchase'])->sum('total_cents')) }}</strong></div>
  <div><small>إجمالي الدفعات</small><strong>{{ $money($live->whereIn('kind', ['collect', 'pay'])->sum('total_cents')) }}</strong></div>
  @if($opening)<div><small>رصيد سابق</small><strong>{!! $signed($opening) !!}</strong></div>@endif
</div>
@unless($viewer)
<div class="acts"><button class="btn main" data-dialog="goods">@include('trader.icon', ['icon' => 'box', 'size' => 20])تسجيل بضاعة</button><button class="btn" data-dialog="money">@include('trader.icon', ['icon' => 'cash', 'size' => 20]){{ $customer ? 'تحصيل دفعة' : 'دفع للتاجر' }}</button><button class="btn" data-dialog="edit">@include('trader.icon', ['icon' => 'edit', 'size' => 20])تعديل البيانات</button></div>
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
<h2>كل العمليات</h2>
<div class="list ops with-balance">
  @if(count($rows))<div class="cols" aria-hidden="true"><span>العملية</span><span>التاريخ والوقت</span><span>المبلغ</span><span>الرصيد بعدها</span></div>@endif
  @forelse($rows as $row)
  @php($isGoods = in_array($row->kind, ['sale', 'purchase'], true))
  @php($isMoney = in_array($row->kind, ['collect', 'pay'], true))
  @include('trader.op', ['icon' => $isGoods ? 'box' : ($isMoney ? 'cash' : 'clock'), 'tone' => $isGoods ? 'blue' : ($isMoney ? 'green' : 'grey'), 'title' => $words[$row->kind].($row->product ? ' · '.$row->product : ''),
    'detail' => trim(($isGoods ? $quantity($row->quantity_millis).' × '.$money($row->unit_price_cents).($row->discount_cents ? ' − خصم '.$money($row->discount_cents) : '') : '').' '.$row->note), 'amount' => $signed($row->signed), 'after' => $signed($row->after)])
  @empty<div class="empty">لسه مفيش عمليات.</div>@endforelse
</div>
@endsection
