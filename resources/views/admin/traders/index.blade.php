@extends('admin.index')
@push('custom-css')
<style>
  .traders .trader-card{padding:16px;border:1px solid #dce4ee;border-radius:12px;margin-bottom:12px;background:#fff;color:#182b43}
  .traders .trader-card.stopped{border-color:#dc2626;background:#fef2f2}
  .traders .trader-head{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}
  .traders .trader-name{font-weight:700;font-size:17px}.traders .trader-meta{color:#52667f;font-size:14px;line-height:1.9}
  .traders a.trader-open,.traders a.trader-open:hover{background:#182b43!important;border-color:#182b43!important;color:#fff!important}
  .traders .trader-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
  .traders .fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-top:12px;align-items:end}
  .traders .fields label{font-size:13px;margin-bottom:4px}.traders summary{cursor:pointer;font-weight:700}
</style>
@endpush
@section('content')
<div class="content-wrapper traders" dir="rtl"><section class="content"><div class="container-fluid pt-3">
  <h3 class="mb-1">حسابات التجار</h3>
  <p class="text-muted mb-3">كل تاجر بيدخل من نفس صفحة الدخول برقم موبايله، ويشوف حسابه هو بس: العملاء والتجار والمصروفات والأرباح والشركاء.</p>
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
  <div class="trader-card"><details @if($traders->isEmpty() || $errors->any()) open @endif><summary>إضافة تاجر</summary>
    <form method="POST" action="{{ route('traders.store') }}" class="fields" autocomplete="off" data-spa-off>@csrf
      <div><label for="trader-name">اسم التاجر أو نشاطه</label><input id="trader-name" class="form-control" name="name" value="{{ old('name') }}" maxlength="120" required></div>
      <div><label for="trader-mobile">الموبايل (بيدخل بيه)</label><input id="trader-mobile" class="form-control" dir="ltr" type="tel" name="mobile" value="{{ old('mobile') }}" maxlength="30" placeholder="01012345678" required></div>
      <div><label for="trader-password">كلمة السر</label><input id="trader-password" class="form-control" dir="ltr" type="text" name="password" minlength="8" maxlength="72" autocomplete="off" spellcheck="false" required></div>
      <div><button class="btn btn-success">ضيف التاجر</button></div>
    </form>
  </details></div>
  @foreach($traders as $trader)
  <div class="trader-card {{ $trader->active ? '' : 'stopped' }}">
    <div class="trader-head"><div class="trader-name">{{ $trader->name }}</div><span class="badge {{ $trader->active ? 'badge-success' : 'badge-danger' }}">{{ $trader->active ? 'شغال' : 'متوقف' }}</span></div>
    <div class="trader-meta">بيدخل بـ <bdi dir="ltr">0{{ $trader->mobile }}</bdi><br>{{ isset($last[$trader->id]) ? 'آخر عملية '.\Illuminate\Support\Carbon::parse($last[$trader->id])->format('d/m/Y') : 'لسه ما سجّلش عمليات' }}</div>
    <div class="trader-actions">
      <a class="btn btn-sm trader-open" href="{{ route('traders.books.home', $trader->id) }}" data-spa-off>افتح حسابه</a>
      <form method="POST" action="{{ route('traders.active', $trader->id) }}" data-spa-off @if($trader->active) onsubmit="return confirm('نوقف حساب التاجر ده؟ مش هيقدر يدخل، وبياناته هتفضل محفوظة.')" @endif>@csrf<input type="hidden" name="active" value="{{ $trader->active ? 0 : 1 }}"><button class="btn btn-sm {{ $trader->active ? 'btn-outline-danger' : 'btn-success' }}">{{ $trader->active ? 'إيقاف' : 'تشغيل' }}</button></form>
    </div>
    <details class="mt-3"><summary>تعديل البيانات</summary><form method="POST" action="{{ route('traders.update', $trader->id) }}" class="fields" data-spa-off>@csrf
      <div><label for="name-{{ $trader->id }}">الاسم</label><input id="name-{{ $trader->id }}" class="form-control" name="name" value="{{ $trader->name }}" maxlength="120" required></div>
      <div><label for="mobile-{{ $trader->id }}">الموبايل</label><input id="mobile-{{ $trader->id }}" class="form-control" dir="ltr" type="tel" name="mobile" value="0{{ $trader->mobile }}" maxlength="30" required></div>
      <div><button class="btn btn-success btn-sm">احفظ</button></div></form></details>
    <details class="mt-2"><summary>كلمة سر جديدة</summary><form method="POST" action="{{ route('traders.password', $trader->id) }}" class="fields" autocomplete="off" data-spa-off>@csrf
      <div><label for="password-{{ $trader->id }}">كلمة السر الجديدة</label><input id="password-{{ $trader->id }}" class="form-control" type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
      <div><button class="btn btn-success btn-sm">غيّرها</button></div></form></details>
  </div>
  @endforeach
</div></section></div>
@endsection
