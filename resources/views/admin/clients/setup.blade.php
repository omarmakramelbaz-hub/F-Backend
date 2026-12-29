@extends('admin.index')
@push('custom-css')
@include('admin.clients.style')
@endpush
@section('content')
@php($first = $branches[0] ?? null)
<div class="content-wrapper client-setup" dir="rtl">
  <section class="content"><div class="container-fluid pt-3">
    <h3 class="mb-1">جهّز مطعمك</h3>
    <p class="text-muted mb-3">خطوات تشغيل {{ \App\Support\Client::name('ar') }} على البرنامج. تقدر ترجع للصفحة دي في أي وقت.</p>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-warning">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <div class="step">
      <h4>1. الفروع <span class="state {{ $branches ? 'done' : '' }}">{{ $branches ? count($branches).' فرع' : 'ابدأ من هنا' }}</span></h4>
      <p>كل فرع له حساب بيدخل بيه الكاشير، وبيشوف شغل فرعه بس.</p>
      @foreach($branches as $branch)
        <div class="choice"><strong>{{ $branch->name }}</strong><span class="text-muted">الدخول: <bdi dir="ltr">0{{ ltrim((string) $branch->mobile, '0') }}</bdi></span><span class="text-muted">{{ $branch->items }} صنف</span>
          <a class="mr-auto" href="{{ route('resturants.show', $branch->id) }}">افتح الفرع</a></div>
      @endforeach
      @if($first)<div class="choice"><span>أول ما الفرع يدخل من كمبيوتر أو موبايل جديد، الجهاز بيستنى موافقتك.</span>
        <a class="mr-auto" href="{{ route('dashboard-devices.index') }}">أجهزة الدخول @if($devices)<span class="state">{{ $devices }} مستني موافقتك</span>@endif</a></div>@endif
      <form method="POST" action="{{ route('setup.branch') }}" data-spa-off>@csrf
        <div class="fields">
          <div><label for="branch-name">اسم الفرع</label><input class="form-control" id="branch-name" name="name" value="{{ old('name') }}" maxlength="100" required></div>
          <div><label for="branch-mobile">موبايل الفرع</label><input class="form-control" id="branch-mobile" name="mobile" value="{{ old('mobile') }}" inputmode="tel" dir="ltr" placeholder="01xxxxxxxxx" required></div>
          <div><label for="branch-password">كلمة سر الفرع</label><input class="form-control" id="branch-password" name="password" type="password" minlength="8" maxlength="20" autocomplete="new-password" required></div>
          <div><label for="branch-address">العنوان (اختياري)</label><input class="form-control" id="branch-address" name="address" value="{{ old('address') }}" maxlength="255"></div>
        </div>
        <button class="btn btn-success">ضيف الفرع</button>
      </form>
    </div>

    <div class="step">
      <h4>2. المنيو <span class="state {{ $counts['products'] ? 'done' : '' }}">{{ $counts['products'] ? $counts['products'].' صنف في الفروع' : 'لسه' }}</span></h4>
      <p>ضيف الأقسام، وبعدها الأصناف، وبعدها افتح الفرع وحط سعر كل صنف فيه.</p>
      <div class="links">
        <a class="btn btn-outline-secondary btn-sm" href="{{ url('admin/categorys/create?parent=parent') }}">ضيف قسم</a>
        <a class="btn btn-outline-secondary btn-sm" href="{{ url('admin/products/create') }}">ضيف صنف</a>
        @if($first)<a class="btn btn-outline-secondary btn-sm" href="{{ route('resturants.show', $first->id) }}">أسعار {{ $first->name }}</a>@endif
      </div>
    </div>

    <div class="step">
      <h4>3. الموظفين <span class="state {{ $counts['employees'] ? 'done' : '' }}">{{ $counts['employees'] ? $counts['employees'].' موظف' : 'لسه' }}</span></h4>
      <p>المرتبات والحضور والسلف لكل موظف في فرعه. ولو محتاج حد يدخل الداشبورد، اعمله حساب أدمن وحدد صلاحياته.</p>
      <div class="links">
        @if($first)<a class="btn btn-outline-secondary btn-sm" href="{{ route('employees.index') }}">الموظفون والرواتب</a>@endif
        <a class="btn btn-outline-secondary btn-sm" href="{{ url('admin/users/create?account_type=admin') }}">حساب أدمن جديد</a>
        <a class="btn btn-outline-secondary btn-sm" href="{{ url('admin/roles') }}">الصلاحيات</a>
      </div>
    </div>

    @unless(\App\Support\HostedRestaurant::active())
    <div class="step">
      <h4>4. الواتساب والسوشيال <span class="state {{ $connected ? 'done' : '' }}">{{ $connected ? 'مربوط' : 'لسه' }}</span></h4>
      <p>رسايل العملاء تيجي على الداشبورد وترد منها، من حسابات مطعمك إنت.</p>
      <div class="links"><a class="btn btn-outline-secondary btn-sm" href="{{ route('channels.index') }}">ربط الحسابات</a>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('client-assistant.index') }}">قراية الأوردر بالذكاء الاصطناعي</a></div>
    </div>
    @endunless

    <div class="step">
      <h4>{{ \App\Support\HostedRestaurant::active() ? 4 : 5 }}. الطباعة وأول فاتورة <span class="state {{ $counts['sales'] ? 'done' : '' }}">{{ $counts['sales'] ? 'شغال' : 'لسه' }}</span></h4>
      <p>جهّز الطابعة على كمبيوتر الفرع، واعمل فاتورة تيك أواي تجربة.</p>
      <div class="links">
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('print-settings.index') }}">إعداد الطباعة</a>
        @if($first)<a class="btn btn-outline-secondary btn-sm" href="{{ route('takeaway.index') }}">طلبات التيك أواي</a>@endif
      </div>
    </div>

    @unless(\App\Support\HostedRestaurant::active())
    <div class="step">
      <h4>6. موقع العملاء <span class="state {{ $site ? 'done' : '' }}">{{ $site ? 'مفتوح' : 'لسه مقفول' }}</span></h4>
      <p>موقع باسم مطعمك ولونه، والعميل يطلب منه توصيل. ومن نفس الصفحة بتحدد توصيل كل فرع لمنيو الشات.</p>
      <div class="links"><a class="btn btn-outline-secondary btn-sm" href="{{ route('client-site.index') }}">جهّز الموقع والتوصيل</a></div>
    </div>
    @endunless
  </div></section>
</div>
@endsection
