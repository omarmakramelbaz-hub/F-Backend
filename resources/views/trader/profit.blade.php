@extends('trader.layout')
@section('title', 'الأرباح والخسائر')
@section('page')
@php($all = $profit['total'])
@include('trader.head', ['title' => 'الأرباح والخسائر'])
@if($profit['oversold'])<p class="say bad">فيه بضاعة اتباعت أكتر من اللي اتسجل شراه: {{ implode('، ', $profit['oversold']) }}. سجّل شراها علشان الربح يطلع مظبوط.</p>@endif
<div class="list sheet">
  <div class="line"><span>مبيعات للعملاء</span><b>{{ $money($all['sales']) }}</b></div>
  <div class="line"><span>تكلفة البضاعة اللي اتباعت</span><b><bdi dir="ltr">− {{ $money($all['cost']) }}</bdi></b></div>
  <div class="line"><span>المصروفات</span><b><bdi dir="ltr">− {{ $money($all['expenses']) }}</bdi></b></div>
  @if($all['opening'])<div class="line"><span>أرصدة سابقة <small>{{ $all['opening'] < 0 ? 'ليهم عندك' : 'ليك عندهم' }}</small></span><b>{!! $all['opening'] < 0 ? '<bdi dir="ltr">− '.$money($all['opening']).'</bdi>' : $money($all['opening']) !!}</b></div>@endif
  <div class="line net {{ $all['net'] < 0 ? 'neg' : 'pos' }}"><span>{{ $all['net'] < 0 ? 'صافي الخسارة' : 'صافي الربح' }}</span><b>{{ $money($all['net']) }} ج</b></div>
</div>
@if($profit['months'])
<h2>كل شهر لوحده</h2>
<div class="list wide"><table><thead><tr><th>الشهر</th><th>مبيعات</th><th>مصروفات</th><th>الصافي</th></tr></thead><tbody>@foreach($profit['months'] as $key => $row)<tr><td>{{ $monthName($key) }}</td><td>{{ $money($row['sales']) }}</td><td>{{ $money($row['expenses']) }}</td><td>{!! $signed($row['net']) !!}</td></tr>@endforeach</tbody></table></div>
@endif
@if($profit['stock'])
<h2>البضاعة اللي لسه عندك</h2>
<div class="list wide"><table><thead><tr><th>المنتج</th><th>الكمية</th><th>قيمتها بسعر الشرا</th></tr></thead><tbody>@foreach($profit['stock'] as $row)<tr><td>{{ $row['name'] }}</td><td><bdi dir="ltr">{{ $quantity($row['left']) }}</bdi></td><td>{{ $money($row['value']) }}</td></tr>@endforeach</tbody><tfoot><tr><td colspan="2">الإجمالي</td><td>{{ $money($profit['stock_value']) }} ج</td></tr></tfoot></table></div>
@endif
<p class="note">البضاعة اللي لسه ما اتباعتش مش محسوبة خسارة. والدفعات مش بتغيّر الربح. الرصيد السابق محسوب في الربح يوم ما اتسجل: اللي ليك بيزوّده، واللي عليك بينقّصه.</p>
@endsection
