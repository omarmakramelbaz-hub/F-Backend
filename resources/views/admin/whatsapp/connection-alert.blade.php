@php($waConnection = app(\App\Services\Dashboard\WhatsAppConnectionHealth::class)->banner())
@if($waConnection)
<div class="alert alert-danger" role="alert" dir="rtl" style="margin: 0 0 12px; text-align: right;">
    <strong><i class="fab fa-whatsapp" aria-hidden="true"></i>
        {{ $waConnection['problem'] === 'silent' ? 'مفيش رسايل واتساب بتوصل للداشبورد.' : 'الواتساب مفصول عن الداشبورد.' }}</strong>
    الرسائل الجديدة ممكن ما تظهرش هنا@if($waConnection['since']) (من {{ $waConnection['since'] }})@endif.
    ردّوا من تطبيق واتساب بيزنس على الموبايل أو واتساب ويب لحد ما يتحل.
</div>
@endif
