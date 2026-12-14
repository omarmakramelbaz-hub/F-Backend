<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta http-equiv="refresh" content="20">
  <title>في انتظار الموافقة</title>
  <style>
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0f172a;color:#f8fafc;font-family:Tahoma,Arial,sans-serif}
    .box{max-width:440px;margin:24px;padding:28px;border-radius:16px;background:#1e293b;text-align:center}
    h1{font-size:22px;margin:0 0 12px}
    p{line-height:1.8;color:#cbd5e1}
    .device{font-weight:700;color:#fbbf24}
    a{display:inline-block;margin-top:16px;color:#f8fafc;background:#ea580c;padding:10px 18px;border-radius:10px;text-decoration:none}
  </style>
</head>
<body>
  <div class="box">
    <h1>في انتظار موافقة الإدارة</h1>
    <p>{{ $message }}</p>
    <p class="device">{{ $device->label }}</p>
    <p>الصفحة هتتحدث لوحدها أول ما الإدارة توافق.</p>
    <a href="{{ url('admin/adminLogout') }}">تسجيل الخروج</a>
  </div>
</body>
</html>
