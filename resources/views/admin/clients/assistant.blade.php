@extends('admin.index')
@push('custom-css')
@include('admin.clients.style')
@endpush
@section('content')
<div class="content-wrapper client-setup" dir="rtl">
  <section class="content"><div class="container-fluid pt-3">
    <h3 class="mb-1">الذكاء الاصطناعي</h3>
    <p class="text-muted mb-3">بيقرا المحادثة ويطلّع منها الأوردر: الأصناف والكميات والاسم والعنوان. الموظف بيراجعه ويبعته للفرع، ومفيش رد بيتبعت للعميل لوحده.</p>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-warning" role="alert">{{ session('error') }}</div>@endif

    <div class="step">
      <h4>مفتاح حساب مطعمك <span class="state {{ $connected ? 'done' : '' }}">{{ $connected ? 'شغال' : 'لسه' }}</span></h4>
      <p>الاستخدام بيتحاسب على حسابك إنت عند Anthropic. المفتاح بيتحفظ مشفّر ومش بيظهر تاني لأي حد.</p>
      <form method="POST" action="{{ route('client-assistant.connect') }}" autocomplete="off" data-spa-off>@csrf
        <div class="fields"><div><label for="assistant-key">{{ $connected ? 'مفتاح جديد بدل الحالي' : 'المفتاح (API key)' }}</label>
          <input class="form-control" id="assistant-key" name="key" type="password" autocomplete="new-password" dir="ltr" placeholder="sk-ant-" required></div></div>
        <button class="btn btn-success">راجع المفتاح واحفظه</button>
      </form>
      @if($connected)
      <form method="POST" action="{{ route('client-assistant.disconnect') }}" class="mt-3" data-spa-off onsubmit="return confirm('قراية الأوردر من المحادثة هتقف. تشيل المفتاح؟')">@csrf
        <button class="btn btn-outline-danger btn-sm">شيل المفتاح</button></form>
      @endif
      <details class="mt-3" @if(!$connected) open @endif><summary>أجيبه منين؟</summary>
        <ol>
          <li>افتح <bdi dir="ltr">platform.claude.com</bdi> واعمل حساب باسم مطعمك.</li>
          <li>من Billing اشحن رصيد، وحدد حد شهري للصرف.</li>
          <li>من API keys اعمل مفتاح جديد، وانسخه هنا.</li>
        </ol>
      </details>
    </div>
  </div></section>
</div>
@endsection
