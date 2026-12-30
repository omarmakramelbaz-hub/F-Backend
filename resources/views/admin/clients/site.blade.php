@extends('admin.index')
@push('custom-css')
@include('admin.clients.style')
<style>
  .client-setup .branch-map{height:280px;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;margin:10px 0}
  .client-setup .branch{border-top:1px solid #e5e7eb;padding:12px 0}
  .client-setup .branch summary .state{margin-inline-start:8px;font-weight:400}
  .client-setup input[type=color]{-webkit-appearance:auto;appearance:auto;height:42px;padding:4px;width:90px}
</style>
@endpush
@section('content')
@php($value = fn ($name) => old($name, $site[$name]))
<div class="content-wrapper client-setup" dir="rtl">
  <section class="content"><div class="container-fluid pt-3">
    <h3 class="mb-1">موقع العملاء</h3>
    <p class="text-muted mb-3">العميل بيفتحه، يحدد مكانه، ويطلب من أقرب فرع. الأصناف والأسعار بتيجي من منيو الفرع لوحدها.</p>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-warning" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <div class="step">
      <h4>1. مكان كل فرع وتوصيله</h4>
      <p>من غير الخطوة دي الفرع مش بيظهر للعملاء، والتوصيل مش بيتحسب.</p>
      @forelse($branches as $branch)
      <details class="branch" data-branch-place @if(!$branch->ready && $loop->first) open @endif>
        <summary>{{ $branch->name }}<span class="state {{ $branch->ready ? 'done' : '' }}">{{ $branch->ready ? 'جاهز، بيوصّل لحد '.($branch->radius + 0).' كم' : 'ناقص' }}</span></summary>
        <form method="POST" action="{{ route('client-site.branch', $branch->id) }}" data-spa-off>@csrf
          <div class="branch-map" data-map></div>
          <input type="hidden" name="lat" value="{{ $branch->pinned ? $branch->lat : '' }}"><input type="hidden" name="lng" value="{{ $branch->pinned ? $branch->lng : '' }}">
          <div class="fields">
            <div><label for="radius-{{ $branch->id }}">بيوصّل لحد كام كيلو</label><input class="form-control" id="radius-{{ $branch->id }}" name="radius" type="number" min="0.5" max="40" step="0.5" dir="ltr" value="{{ $branch->radius ?: 5 }}" required></div>
            <div><label for="km-{{ $branch->id }}">سعر الكيلو (جنيه)</label><input class="form-control" id="km-{{ $branch->id }}" name="km_price" type="number" min="0" max="1000" step="0.25" dir="ltr" value="{{ $branch->km_price !== null ? $branch->km_price + 0 : '' }}" required></div>
            <div><label for="near-{{ $branch->id }}">أقل سعر توصيل (اختياري)</label><input class="form-control" id="near-{{ $branch->id }}" name="min_delivery" type="number" min="0" max="3000" step="1" dir="ltr" value="{{ $branch->min_delivery !== null ? $branch->min_delivery + 0 : '' }}"></div>
            <div><label for="min-{{ $branch->id }}">أقل طلب (اختياري)</label><input class="form-control" id="min-{{ $branch->id }}" name="min_order_price" type="number" min="0" max="20000" step="1" dir="ltr" value="{{ $branch->min_order_price > 0 ? $branch->min_order_price + 0 : '' }}"></div>
          </div>
          <button class="btn btn-success btn-sm">احفظ {{ $branch->name }}</button>
        </form>
      </details>
      @empty
      <p>ضيف فرع الأول من <a href="{{ route('setup.index') }}">جهّز مطعمك</a>.</p>
      @endforelse
    </div>

    <div class="step">
      <h4>2. شكل الموقع <span class="state {{ $site['open'] ? 'done' : '' }}">{{ $site['open'] ? 'مفتوح للعملاء' : 'مقفول' }}</span></h4>
      <form method="POST" action="{{ route('client-site.update') }}" data-spa-off>@csrf
        <div class="fields">
          <div><label for="headline">جملة تحت اسم المطعم</label><input class="form-control" id="headline" name="headline" maxlength="120" value="{{ $value('headline') }}" placeholder="مثال: مشويات على الفحم من 1998"></div>
          <div><label for="color">لون المطعم</label><input class="form-control" id="color" name="color" type="color" value="{{ $value('color') }}"></div>
        </div>
        <label class="choice"><input type="checkbox" name="open" value="1" {{ $value('open') ? 'checked' : '' }}> الموقع مفتوح للعملاء <bdi dir="ltr" class="text-muted">{{ \App\Support\HostedRestaurant::website() }}</bdi></label>
        <label class="choice"><input type="checkbox" name="automatic_menu" value="1" {{ $value('automatic_menu') ? 'checked' : '' }}> ابعت المنيو لوحده للعميل أول ما يكتب في الشات
          <span class="text-muted">مرة واحدة، ومش بيتبعت لو حد من عندك رد خلال آخر ساعتين</span></label>
        <button class="btn btn-success mt-2">احفظ</button>
        @if($site['open'])<a class="btn btn-outline-secondary mt-2" href="{{ \App\Support\HostedRestaurant::website() }}" target="_blank" rel="noopener">افتح الموقع</a>@endif
      </form>
    </div>
  </div></section>
</div>
@endsection
@push('custom-js')
@include('admin.maps.assets')
<script>
(function(){
var key=@json(config('services.maps.browser_key')),tileUrl=@json(config('services.maps.tile_url')),pickers=[];
document.querySelectorAll('[data-branch-place]').forEach(function(place){
  var started=false,lat=place.querySelector('[name=lat]'),lng=place.querySelector('[name=lng]'),radius=place.querySelector('[name=radius]');
  function start(){
    if(!place.open||started)return;started=true;
    var picker=DashboardLocationPicker.create(place.querySelector('[data-map]'),{key:key,tileUrl:tileUrl,preferOpenMap:true,latitude:lat.value,longitude:lng.value,
      radius:Number(radius.value||0)*1000,change:function(a,b){lat.value=a;lng.value=b;}});
    pickers.push(picker);radius.addEventListener('input',function(){picker.radius(Math.max(0,Number(radius.value)||0)*1000);});
  }
  place.addEventListener('toggle',start);start();
});
if(window.DashboardSPA)DashboardSPA.onCleanup(function(){pickers.forEach(function(picker){picker.destroy();});});
}());
</script>
@endpush
