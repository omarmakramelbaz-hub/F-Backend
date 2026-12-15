<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-dashboard-invoice-details="1">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('takeaway.voided_title') }}</title>
</head>
<body style="margin:0;font-family:Tahoma,Arial,sans-serif;background:#f6f6f6">
<main style="max-width:380px;margin:40px auto;padding:20px;border-radius:12px;background:#fff;border:1px solid #ddd;text-align:center">
    <div style="font-size:40px;color:#2e7d32">✓</div>
    <h1 style="font-size:20px;margin:8px 0">{{ __('takeaway.voided_title') }}</h1>
    <p style="color:#444;line-height:1.7">{{ __('takeaway.voided_body', ['number'=>$result['number'], 'total'=>$result['total'], 'cash'=>$result['cash']]) }}</p>
</main>
</body>
</html>
