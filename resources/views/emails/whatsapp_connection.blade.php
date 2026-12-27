@php
    $problemText = [
        'disconnected' => 'ميتا فصلت رقم الواتساب عن الداشبورد (الحالة: '.($state['graph_status'] ?? '-').'). الرسائل الجديدة مش هتظهر في الداشبورد.',
        'token_invalid' => 'مفتاح ربط الواتساب (التوكن) انتهى أو اتلغى، فالداشبورد مش قادر يكلم ميتا.',
        'silent' => 'مفيش أي رسالة واتساب وصلت للداشبورد من أكتر من ساعتين في وقت الشغل.',
    ];
    $fmt = function ($iso) { return $iso ? \Carbon\CarbonImmutable::parse($iso)->setTimezone('Africa/Cairo')->format('Y-m-d H:i') : '-'; };
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<body style="font-family: Tahoma, Arial, sans-serif; direction: rtl; text-align: right; color: #1f2933;">
@if($kind === 'recovered')
    <h2 style="color: #15803d;">الواتساب رجع يوصل للداشبورد</h2>
    <p>المشكلة اللي بدأت {{ $fmt($state['since'] ?? null) }} اتحلت، والرسائل الجديدة بتوصل تاني.</p>
@else
    <h2 style="color: #b91c1c;">تنبيه: الواتساب مش بيوصل للداشبورد</h2>
    <p>{{ $problemText[$state['problem']] ?? 'في مشكلة في ربط الواتساب بالداشبورد.' }}</p>
    <p>بدأت: {{ $fmt($state['since'] ?? null) }} (بتوقيت القاهرة)</p>
    <p>آخر رسالة وصلت للداشبورد: {{ $fmt($state['last_event_at'] ?? null) }}</p>
    <p>لحد ما يتحل: الموظفين يردّوا من تطبيق واتساب بيزنس على الموبايل أو واتساب ويب. لو المشكلة استمرت هيوصلك تذكير كل 6 ساعات.</p>
@endif
<p style="color: #6b7280; font-size: 12px;">رسالة آلية من داشبورد {{ \App\Support\Client::name('ar') }} (فحص كل 10 دقايق).</p>
</body>
</html>
