{{-- One operation: a card on a phone, a line of the table on a computer. --}}
<div class="op {{ $row->voided_at ? 'off' : '' }}">
  <span class="ic {{ $tone }}">@include('trader.icon', ['icon' => $icon, 'size' => 20])</span>
  <div class="what"><b>{{ $title }}</b>@if(!empty($detail))<small>{{ $detail }}</small>@endif @if($row->voided_at)<span class="pill grey">ملغية {{ $when($row->voided_at) }}</span>@endif</div>
  <time>{{ $when($row->created_at) }}</time>
  <div class="amt">{!! $amount !!}</div>
  @isset($after)<div class="bal">@unless($row->voided_at)<small>الرصيد</small> {!! $after !!}@endunless</div>@endisset
  <div class="act">@include('trader.cancel')</div>
</div>
