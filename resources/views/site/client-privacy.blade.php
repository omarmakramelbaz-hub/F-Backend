@php($name = \App\Support\Client::name('ar'))
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>سياسة الخصوصية | {{ $name }}</title>
    <link rel="icon" href="{{ asset(\App\Support\Client::logo()) }}">
    <style>body{margin:0;background:#fff;color:#1f2937;font:17px/2 Tajawal,Tahoma,Arial,sans-serif}main{max-width:680px;margin:auto;padding:40px 20px 70px}h1{font-size:28px;line-height:1.5}h2{font-size:19px;margin:28px 0 4px}p{margin:0 0 12px}.text{white-space:pre-line}</style>
</head>
<body>
<main>
    <h1>سياسة الخصوصية في {{ $name }}</h1>
    @if($info['policy'] !== '')
    <p class="text">{{ $info['policy'] }}</p>
    @else
    <h2>البيانات اللي بناخدها</h2>
    <p>اسمك ورقم موبايلك وعنوانك ومكان التوصيل وتفاصيل طلبك، لما تطلب من الموقع أو من الفرع. ولو كلمتنا على واتساب أو ماسنجر أو إنستجرام، بتوصلنا رسايلك واسم حسابك.</p>
    <h2>بنستخدمها في إيه</h2>
    <p>تجهيز طلبك وتوصيله، والرد عليك، ومتابعة أي ملاحظة على الخدمة. مش بنبيع بياناتك لأي حد.</p>
    <h2>مين بيشوفها</h2>
    <p>موظفين {{ $name }} والمندوب اللي بيوصّل طلبك، والشركات اللي بتشغّل لنا البرنامج والرسايل على قد شغلهم.</p>
    @endif
    <h2>مسح بياناتك</h2>
    <p>اطلب مسح بياناتك من أي فرع
    @if($info['phone'] !== '') أو على رقم <bdi dir="ltr">{{ $info['phone'] }}</bdi> @endif
    @if($info['email'] !== '') أو على <bdi dir="ltr">{{ $info['email'] }}</bdi> @endif
    وهنمسحها ما عدا اللي القانون بيلزمنا نحتفظ بيه زي الفواتير.</p>
</main>
</body>
</html>
