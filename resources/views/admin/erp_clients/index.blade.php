@extends('admin.index')
@push('custom-css')
<style>
  .erp-clients .client-card{padding:16px;border:1px solid #e5e7eb;border-radius:12px;margin-bottom:12px;background:#fff;color:#111827}
  .erp-clients .client-card.stopped{border-color:#dc2626;background:#fef2f2}
  .erp-clients .client-card.ending{border-color:#f59e0b;background:#fffbeb}
  .erp-clients .client-head{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}
  .erp-clients .client-name{font-weight:700;font-size:17px}
  .erp-clients .client-meta{color:#4b5563;font-size:13px;line-height:1.9}
  .erp-clients .badge-state{padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700}
  .erp-clients .state-on{background:#dcfce7;color:#166534}.erp-clients .state-off{background:#fee2e2;color:#991b1b}
  .erp-clients .client-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
  .erp-clients .client-actions form{display:inline}
  .erp-clients .fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-top:12px}
  .erp-clients .fields label{font-size:13px;margin-bottom:4px}
  .erp-clients summary{cursor:pointer;font-weight:700}
  .erp-clients .link-code{direction:ltr;text-align:left;word-break:break-all;font-family:monospace;background:#fff;color:#111827;padding:10px;border-radius:8px;user-select:all}
</style>
@endpush
@section('content')
@php
  $errorsText = ['not_linked'=>'نسخة العميل لسه مش مربوطة بالكود', 'unreachable'=>'سيرفر العميل مش بيرد', 'wrong_server'=>'العنوان بيرد من سيرفر تاني'];
@endphp
<div class="content-wrapper erp-clients" dir="rtl">
  <section class="content">
    <div class="container-fluid pt-3">
      <h3 class="mb-1">عملاء GO ERP</h3>
      <p class="text-muted mb-3">كل مطعم بيشتغل على نسخة لوحده. الإيقاف بيقفل البرنامج عنده وبيانات المطعم بتفضل محفوظة.</p>
      @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
      @if(session('error'))<div class="alert alert-warning">{{ session('error') }}</div>@endif
      @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
      @if(session('erp_link_code'))
        <div class="alert alert-info"><strong>كود الربط</strong><div class="link-code my-2">{{ session('erp_link_code') }}</div>
          بيتكتب مرة واحدة على سيرفر العميل بأمر <bdi dir="ltr">php artisan erp:link</bdi>.</div>
      @endif

      @forelse($clients as $client)
        <div class="client-card {{ $client->stopped ? 'stopped' : ($client->days_left <= 30 ? 'ending' : '') }}">
          <div class="client-head">
            <div class="client-name">{{ $client->name }}</div>
            <span class="badge-state {{ $client->stopped ? 'state-off' : 'state-on' }}">{{ $client->stopped ? ($client->status === 'suspended' ? 'متوقف' : 'انتهى الاشتراك') : 'شغال' }}</span>
          </div>
          <div class="client-meta">
            <a href="https://{{ $client->domain }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ $client->domain }}</a> · الكود: <bdi dir="ltr">{{ $client->code }}</bdi>
            @if($client->owner_name || $client->owner_phone)<br>الأونر: {{ $client->owner_name }} <bdi dir="ltr">{{ $client->owner_phone }}</bdi>@endif
            <br>الاشتراك: {{ number_format($client->yearly_fee) }} جنيه في السنة · مدفوع لحد <bdi dir="ltr">{{ $client->paid_until }}</bdi>
            ({{ $client->days_left >= 0 ? 'فاضل '.$client->days_left.' يوم' : 'متأخر '.abs($client->days_left).' يوم' }}) · سماح {{ $client->grace_days }} يوم
            <br>@if($client->delivered)آخر تحديث وصل لنسخة العميل.@else لسه ما وصلش لنسخة العميل{{ $client->delivery_error ? ': '.($errorsText[$client->delivery_error] ?? 'حصلت مشكلة في الإرسال') : '' }}.@endif
          </div>
          <div class="client-actions">
            <form method="POST" action="{{ route('erp-clients.renew', $client->id) }}" onsubmit="return confirm('تجديد سنة كاملة للعميل ده؟')">@csrf<input type="hidden" name="paid_until" value="{{ $client->paid_until }}"><button class="btn btn-success btn-sm">دفع، جدّد سنة</button></form>
            @if($client->status === 'suspended')
              <form method="POST" action="{{ route('erp-clients.resume', $client->id) }}">@csrf<button class="btn btn-success btn-sm">تشغيل</button></form>
            @else
              <form method="POST" action="{{ route('erp-clients.suspend', $client->id) }}" onsubmit="return confirm('إيقاف العميل ده؟ البرنامج هيقفل عنده، وبياناته هتفضل محفوظة.')">@csrf<button class="btn btn-danger btn-sm">إيقاف</button></form>
            @endif
            @unless($client->delivered)<form method="POST" action="{{ route('erp-clients.deliver', $client->id) }}">@csrf<button class="btn btn-outline-secondary btn-sm">ابعت تاني</button></form>@endunless
            <form method="POST" action="{{ route('erp-clients.relink', $client->id) }}" onsubmit="return confirm('كود ربط جديد؟ الكود القديم هيبطل، ولازم تكتب الجديد على سيرفر العميل.')">@csrf<button class="btn btn-outline-secondary btn-sm">كود ربط جديد</button></form>
          </div>
          <details class="mt-3"><summary>تعديل البيانات</summary>
            <form method="POST" action="{{ route('erp-clients.update', $client->id) }}">@csrf
              @include('admin.erp_clients.fields', ['client'=>$client])
              <button class="btn btn-primary btn-sm mt-3">احفظ</button>
            </form>
          </details>
        </div>
      @empty
        <div class="alert alert-light">لسه مفيش عملاء.</div>
      @endforelse

      <div class="client-card"><details @if(!$clients || $errors->has('code')) open @endif><summary>إضافة عميل</summary>
        <form method="POST" action="{{ route('erp-clients.store') }}">@csrf
          <div class="fields"><div><label for="erp-code">الكود (إنجليزي، ما بيتغيرش)</label><input id="erp-code" class="form-control" dir="ltr" name="code" value="{{ old('code') }}" maxlength="40" required></div></div>
          @include('admin.erp_clients.fields', ['client'=>null])
          <button class="btn btn-primary btn-sm mt-3">ضيف العميل</button>
        </form>
      </details></div>
    </div>
  </section>
</div>
@endsection
