@extends('admin.index')
@push('custom-css')
@include('admin.clients.style')
@endpush
@section('content')
<div class="content-wrapper client-setup" dir="rtl">
  <section class="content"><div class="container-fluid pt-3">
    <h3 class="mb-1">ربط الواتساب والسوشيال</h3>
    <p class="text-muted mb-3">الربط بيتم على حساب ميتا بتاع مطعمك، ورسايلك بتيجي على نسختك إنت بس.</p>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-warning" role="alert">{{ session('error') }}</div>@endif

    @if($channels['saved'])
    <div class="step">
      <h4>اختار اللي هيشتغل <span class="state {{ $channels['phone'] || $channels['chosen'] ? 'done' : '' }}">{{ $channels['phone'] || $channels['chosen'] ? 'مربوط' : 'لسه ما اشتغلش' }}</span></h4>
      <form method="POST" action="{{ route('channels.activate') }}" data-spa-off>@csrf
        @if($channels['phones'])
          <p class="mb-1">رقم الواتساب</p>
          @foreach($channels['phones'] as $phone)
            <label class="choice"><input type="radio" name="phone" value="{{ $phone['key'] }}" {{ $channels['phone'] === $phone['key'] || (!$channels['phone'] && $loop->first) ? 'checked' : '' }}>
              <strong dir="ltr">{{ $phone['number'] }}</strong><span class="text-muted">{{ $phone['name'] }}</span>
              @if($phone['status'] !== '' && $phone['status'] !== 'CONNECTED')<span class="state">الرقم لسه مش متفعّل عند ميتا</span>@endif</label>
          @endforeach
          <label class="choice"><input type="radio" name="phone" value=""> من غير واتساب</label>
        @endif
        @if($channels['pages'])
          <p class="mb-1 mt-3">صفحات فيسبوك وإنستجرام</p>
          @foreach($channels['pages'] as $page)
            <label class="choice"><input type="checkbox" name="pages[]" value="{{ $page['id'] }}" {{ in_array($page['id'], $channels['chosen'], true) ? 'checked' : '' }}>
              <strong>{{ $page['name'] }}</strong>@if($page['instagram'])<span class="text-muted">وإنستجرام <bdi dir="ltr">{{ '@'.$page['instagram'] }}</bdi></span>@endif</label>
          @endforeach
        @endif
        <button class="btn btn-success mt-2">شغّل الربط</button>
      </form>
      <form method="POST" action="{{ route('channels.disconnect') }}" class="mt-3" data-spa-off onsubmit="return confirm('الرسايل الجديدة هتقف لحد ما تربط تاني. تفصل الربط؟')">@csrf
        <button class="btn btn-outline-danger btn-sm">افصل الربط</button></form>
    </div>
    @endif

    <div class="step">
      <h4>{{ $channels['saved'] ? 'غيّر بيانات تطبيق ميتا' : 'بيانات تطبيق ميتا' }}</h4>
      <p>بتتكتب مرة واحدة، وبتتحفظ مشفّرة ومش بتظهر تاني لأي حد.</p>
      <form method="POST" action="{{ route('channels.connect') }}" autocomplete="off" data-spa-off>@csrf
        <div class="fields">
          <div><label for="app-id">رقم التطبيق (App ID)</label><input class="form-control" id="app-id" name="app_id" value="{{ $channels['app_id'] }}" inputmode="numeric" dir="ltr" required></div>
          <div><label for="app-secret">مفتاح التطبيق (App Secret)</label><input class="form-control" id="app-secret" name="app_secret" type="password" autocomplete="new-password" dir="ltr" required></div>
          <div><label for="access-token">رمز الدخول الدائم (Access Token)</label><input class="form-control" id="access-token" name="access_token" type="password" autocomplete="new-password" dir="ltr" required></div>
          <div><label for="waba-id">رقم حساب واتساب للأعمال (اختياري)</label><input class="form-control" id="waba-id" name="waba_id" inputmode="numeric" dir="ltr"></div>
        </div>
        <button class="btn btn-success">راجع البيانات</button>
      </form>
      <details class="mt-3" @if(!$channels['saved']) open @endif><summary>أجيبهم منين؟</summary>
        <ol>
          <li>افتح <bdi dir="ltr">developers.facebook.com</bdi> واعمل تطبيق نوعه Business على حساب مطعمك، وضيف له WhatsApp و Messenger.</li>
          <li>من App settings ثم Basic انسخ App ID و App Secret.</li>
          <li>من إعدادات النشاط التجاري (Business settings) اعمل «مستخدم نظام» بصلاحية Admin، وادّيه التطبيق وحساب الواتساب والصفحة.</li>
          <li>اعمل له رمز دخول من غير تاريخ انتهاء، وعلّم على صلاحيات:
            <bdi dir="ltr">whatsapp_business_management, whatsapp_business_messaging, pages_messaging, pages_manage_metadata, pages_show_list, pages_read_engagement, instagram_basic, instagram_manage_messages</bdi></li>
          <li>من App settings ثم Basic حط رابط سياسة الخصوصية ده: <bdi dir="ltr">{{ route('client-privacy') }}</bdi>، وبعدها حوّل التطبيق لوضع Live.</li>
        </ol>
        <p class="mb-0">الواتساب بيشتغل على طول. رسايل فيسبوك وإنستجرام من العملاء محتاجة موافقة ميتا على التطبيق (Advanced Access) وتوثيق النشاط التجاري.</p>
      </details>
    </div>
  </div></section>
</div>
@endsection
