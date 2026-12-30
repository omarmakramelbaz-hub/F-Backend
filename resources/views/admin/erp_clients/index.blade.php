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
  $domainText = ['dns'=>'لسه مش موجّه للسيرفر. كمّل الخطوات في «دومين المطعم».', 'ipv6'=>'فيه سجل AAAA بيودّي لسيرفر تاني. امسحه من إعدادات الدومين.', 'certificate'=>'شهادة الأمان لسه ما طلعتش. هنجرب تاني لوحدنا كل ربع ساعة.', 'server'=>'حصلت مشكلة على السيرفر، والدومين ما اشتغلش.'];
  $errorsText = ['not_linked'=>'نسخة العميل لسه مش مربوطة بالكود', 'unreachable'=>'سيرفر العميل مش بيرد', 'wrong_server'=>'العنوان بيرد من سيرفر تاني'];
@endphp
<div class="content-wrapper erp-clients" dir="rtl">
  <section class="content">
    <div class="container-fluid pt-3">
      <h3 class="mb-1">ملاك ERP</h3>
      <p class="text-muted mb-3">كل أونر بيدخل من نفس صفحة الدخول، ويفتحله داشبورد مطعمه هو بس. الإيقاف بيقفل البرنامج عنده وبياناته بتفضل محفوظة.</p>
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
            <span class="badge-state {{ $client->stopped || $client->preparing ? 'state-off' : 'state-on' }}">{{ $client->preparing ? 'التجهيز ما كملش' : ($client->stopped ? ($client->status === 'suspended' ? 'متوقف' : 'انتهى الاشتراك') : 'شغال') }}</span>
          </div>
          <div class="client-meta">
            @if($client->hosted)بيدخل من هنا بـ: <bdi dir="ltr">{{ implode(' · ', array_filter([$client->owner_email, $client->owner_phone])) }}</bdi>
            @else<a href="https://{{ $client->domain }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ $client->domain }}</a> · الكود: <bdi dir="ltr">{{ $client->code }}</bdi>@endif
            @if($client->site_domain ?? null)<br>الدومين: @if($client->site_domain_ready_at)<a href="https://{{ $client->site_domain }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ $client->site_domain }}</a> شغال@else<bdi dir="ltr">{{ $client->site_domain }}</bdi> · {{ $domainText[$client->site_domain_error] ?? 'بنوصّله دلوقتي. حدّث الصفحة بعد دقيقتين.' }}@endif @endif
            @if($client->owner_name || $client->owner_phone)<br>الأونر: {{ $client->owner_name }} <bdi dir="ltr">{{ $client->owner_phone }}</bdi>@endif
            <br>الاشتراك: {{ number_format($client->yearly_fee) }} جنيه في السنة · مدفوع لحد <bdi dir="ltr">{{ $client->paid_until }}</bdi>
            ({{ $client->days_left >= 0 ? 'فاضل '.$client->days_left.' يوم' : 'متأخر '.abs($client->days_left).' يوم' }}) · سماح {{ $client->grace_days }} يوم
            @unless($client->hosted)<br>@if($client->delivered)آخر تحديث وصل لنسخة العميل.@else لسه ما وصلش لنسخة العميل{{ $client->delivery_error ? ': '.($errorsText[$client->delivery_error] ?? 'حصلت مشكلة في الإرسال') : '' }}.@endif @endunless
          </div>
          @if($client->preparing)
            <form method="POST" action="{{ route('erp-clients.prepare', $client->id) }}" class="fields" autocomplete="off" data-spa-off>@csrf
              <div><label for="prepare-{{ $client->id }}">كلمة سر الأونر</label><input id="prepare-{{ $client->id }}" class="form-control" type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
              <div class="align-self-end"><button class="btn btn-success btn-sm">كمّل التجهيز</button></div>
            </form>
          @endif
          <div class="client-actions">
            <form method="POST" action="{{ route('erp-clients.renew', $client->id) }}" onsubmit="return confirm('تجديد سنة كاملة للعميل ده؟')">@csrf<input type="hidden" name="paid_until" value="{{ $client->paid_until }}"><button class="btn btn-success btn-sm">دفع، جدّد سنة</button></form>
            @if($client->status === 'suspended')
              <form method="POST" action="{{ route('erp-clients.resume', $client->id) }}">@csrf<button class="btn btn-success btn-sm">تشغيل</button></form>
            @else
              <form method="POST" action="{{ route('erp-clients.suspend', $client->id) }}" onsubmit="return confirm('إيقاف العميل ده؟ البرنامج هيقفل عنده، وبياناته هتفضل محفوظة.')">@csrf<button class="btn btn-danger btn-sm">إيقاف</button></form>
            @endif
            @unless($client->hosted || $client->delivered)<form method="POST" action="{{ route('erp-clients.deliver', $client->id) }}">@csrf<button class="btn btn-outline-secondary btn-sm">ابعت تاني</button></form>@endunless
            @unless($client->hosted)<form method="POST" action="{{ route('erp-clients.relink', $client->id) }}" onsubmit="return confirm('كود ربط جديد؟ الكود القديم هيبطل، ولازم تكتب الجديد على سيرفر العميل.')">@csrf<button class="btn btn-outline-secondary btn-sm">كود ربط جديد</button></form>@endunless
          </div>
          <details class="mt-3"><summary>تعديل البيانات</summary>
            <form method="POST" action="{{ route('erp-clients.update', $client->id) }}">@csrf
              @include('admin.erp_clients.fields', ['client'=>$client])
              <button class="btn btn-success btn-sm mt-3">احفظ</button>
            </form>
          </details>
          @if($client->hosted && !$client->preparing)
            <details class="mt-3"><summary>لوجو الفواتير</summary>
              <p class="text-muted mt-2 mb-0">بيتطبع على فواتير المطعم أبيض وأسود. الأحسن لوجو غامق على خلفية بيضا أو شفافة.</p>
              @if($client->logo)<img src="{{ asset($client->logo) }}" alt="لوجو {{ $client->name }}" width="96" height="96" class="mt-2 border rounded">@endif
              <form method="POST" action="{{ route('erp-clients.logo', $client->id) }}" class="fields" enctype="multipart/form-data" data-spa-off>@csrf
                <div><label for="logo-{{ $client->id }}">{{ $client->logo ? 'لوجو جديد' : 'صورة اللوجو' }}</label><input id="logo-{{ $client->id }}" class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp" required></div>
                <div class="align-self-end"><button class="btn btn-success btn-sm">احفظ اللوجو</button></div>
              </form>
              @if($client->logo)<form method="POST" action="{{ route('erp-clients.logo', $client->id) }}" class="mt-2" data-spa-off onsubmit="return confirm('نشيل اللوجو ونرجّع لوجو GO على فواتير المطعم؟')">@csrf<input type="hidden" name="remove" value="1"><button class="btn btn-outline-secondary btn-sm">شيل اللوجو</button></form>@endif
            </details>
            <details class="mt-3" @if($errors->has('site_domain') || (($client->site_domain ?? null) && !$client->site_domain_ready_at)) open @endif><summary>دومين المطعم</summary>
              <p class="text-muted mt-2 mb-0">لو صاحب المطعم عنده دومين، موقعه للعملاء والداشبورد بتاعته يفتحوا منه، من غير سيرفر.</p>
              <form method="POST" action="{{ route('erp-clients.domain', $client->id) }}" class="fields" autocomplete="off" data-spa-off>@csrf
                <div><label for="domain-{{ $client->id }}">الدومين</label><input id="domain-{{ $client->id }}" class="form-control" dir="ltr" name="site_domain" value="{{ $client->site_domain ?? '' }}" maxlength="190" placeholder="sharkawy.com" spellcheck="false"></div>
                <div class="align-self-end"><button class="btn btn-success btn-sm">احفظ الدومين</button></div>
              </form>
              @if($client->site_domain ?? null)
                <ol class="mt-3 mb-2">
                  <li>افتح إعدادات الدومين (DNS) من الشركة اللي اشتراه منها.</li>
                  <li>ضيف سجل نوعه <bdi dir="ltr">A</bdi>، الاسم <bdi dir="ltr">@</bdi> (أو اسم الدومين الفرعي)، والقيمة <bdi dir="ltr"><strong>{{ config('client.server_ip') }}</strong></bdi>. لو فيه سجل <bdi dir="ltr">A</bdi> أو <bdi dir="ltr">AAAA</bdi> قديم بنفس الاسم، امسحه.</li>
                  <li>ضيف سجل <bdi dir="ltr">A</bdi> تاني اسمه <bdi dir="ltr">www</bdi> بنفس القيمة.</li>
                  <li>استنى. الدومين بيشتغل لوحده بشهادة أمان، غالبًا خلال ساعة من التعديل. الداشبورد من <bdi dir="ltr">https://{{ $client->site_domain }}/admin/login</bdi>.</li>
                </ol>
                <p class="text-muted mb-0">سجلات الإيميل (<bdi dir="ltr">MX</bdi>) ما تتغيرش. ولو الدومين على Cloudflare، خلّي السجل «DNS only».</p>
                <form method="POST" action="{{ route('erp-clients.domain', $client->id) }}" class="mt-2" data-spa-off onsubmit="return confirm('نشيل الدومين؟ المطعم هيفضل شغال من عنوانه الأساسي.')">@csrf<input type="hidden" name="site_domain" value=""><button class="btn btn-outline-secondary btn-sm">شيل الدومين</button></form>
              @endif
            </details>
            <details class="mt-3"><summary>كلمة سر جديدة للأونر</summary>
              <form method="POST" action="{{ route('erp-clients.password', $client->id) }}" class="fields" autocomplete="off" data-spa-off>@csrf
                <div><label for="password-{{ $client->id }}">كلمة السر الجديدة</label><input id="password-{{ $client->id }}" class="form-control" type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
                <div class="align-self-end"><button class="btn btn-success btn-sm">غيّرها</button></div>
              </form>
            </details>
          @endif
        </div>
      @empty
        <div class="alert alert-light">لسه مفيش عملاء.</div>
      @endforelse

      @if($canHost)
        <div class="client-card"><details @if(!$clients || $errors->any() && !$errors->has('code') && !$errors->has('domain')) open @endif><summary>إضافة أونر جديد</summary>
          <p class="text-muted mt-2 mb-0">بيتفتحله داشبورد فاضية باسم مطعمه، ويدخل بالإيميل أو الموبايل وكلمة السر دي من نفس صفحة الدخول. اكتب واحد منهم على الأقل. التجهيز بياخد أقل من دقيقة.</p>
          <form method="POST" action="{{ route('erp-clients.open') }}" autocomplete="off" data-spa-off onsubmit="if(!this.owner_email.value.trim()&&!this.owner_phone.value.trim()){this.owner_email.setCustomValidity('اكتب إيميل الأونر أو موبايله، علشان يدخل بيه');this.owner_email.reportValidity();return false}var b=this.querySelector('button');b.disabled=true;b.textContent='بنجهّز الداشبورد…'" oninput="this.owner_email.setCustomValidity('')">@csrf
            @include('admin.erp_clients.fields', ['client'=>null, 'hosted'=>true, 'prefix'=>'open'])
            <div class="fields">
              <div><label for="erp-open-email">إيميل الأونر (بيدخل بيه)</label><input id="erp-open-email" class="form-control" dir="ltr" type="email" name="owner_email" value="{{ old('owner_email') }}" maxlength="190" autocomplete="off"></div>
              <div><label for="erp-open-password">كلمة سر مؤقتة</label><input id="erp-open-password" class="form-control" dir="ltr" type="text" name="password" minlength="8" maxlength="72" autocomplete="off" spellcheck="false" required></div>
            </div>
            <button class="btn btn-success btn-sm mt-3">ضيف الأونر</button>
          </form>
        </details></div>
      @endif

      <div class="client-card"><details @if($errors->has('code') || $errors->has('domain')) open @endif><summary>عميل على سيرفر لوحده</summary>
        <form method="POST" action="{{ route('erp-clients.store') }}">@csrf
          <div class="fields"><div><label for="erp-code">الكود (إنجليزي، ما بيتغيرش)</label><input id="erp-code" class="form-control" dir="ltr" name="code" value="{{ old('code') }}" maxlength="40" required></div></div>
          @include('admin.erp_clients.fields', ['client'=>null])
          <button class="btn btn-success btn-sm mt-3">ضيف العميل</button>
        </form>
      </details></div>
    </div>
  </section>
</div>
@endsection
