@extends('admin.index')
@push('custom-css')
<style>
  .devices-page .device-row{display:flex;flex-wrap:wrap;align-items:center;gap:12px;justify-content:space-between;padding:14px 16px;border:1px solid #e5e7eb;border-radius:12px;margin-bottom:10px;background:#fff}
  .devices-page .device-row.pending{border-color:#f59e0b;background:#fffbeb}
  .devices-page .device-row.rejected{opacity:.75}
  .devices-page .device-name{font-weight:700;font-size:16px}
  .devices-page .device-meta{color:#6b7280;font-size:13px}
  .devices-page .badge-state{padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700}
  .devices-page .state-pending{background:#fef3c7;color:#92400e}
  .devices-page .state-approved{background:#dcfce7;color:#166534}
  .devices-page .state-rejected{background:#fee2e2;color:#991b1b}
  .devices-page form{display:inline}
</style>
@endpush
@section('content')
<div class="content-wrapper devices-page" dir="rtl">
  <section class="content">
    <div class="container-fluid pt-3">
      <h3 class="mb-1">أجهزة الدخول</h3>
      <p class="text-muted mb-3">أي جهاز جديد يفتح الداشبورد بيستنى موافقتك هنا. الجهاز المرفوض بيخرج من الداشبورد خلال دقيقة.</p>
      @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
      @forelse($devices as $device)
        <div class="device-row {{ $device->status }}">
          <div>
            <div class="device-name">{{ $device->label }}</div>
            <div class="device-meta">حساب: {{ $device->account_name ?? ('#'.$device->user_id) }}</div>
            <div class="device-meta">
              أول مرة: {{ \Carbon\Carbon::parse($device->created_at, 'UTC')->setTimezone('Africa/Cairo')->format('Y-m-d h:i a') }}
              @if($device->last_seen_at) · آخر مرة: {{ \Carbon\Carbon::parse($device->last_seen_at, 'UTC')->setTimezone('Africa/Cairo')->format('Y-m-d h:i a') }}@endif
              @if($device->ip) · IP: {{ $device->ip }}@endif
              @if($device->grandfathered) · كان داخل قبل تفعيل الموافقة@endif
            </div>
          </div>
          <div class="d-flex align-items-center" style="gap:8px">
            <span class="badge-state state-{{ $device->status }}">{{ ['pending'=>'مستني موافقتك', 'approved'=>'مسموح', 'rejected'=>'مرفوض'][$device->status] ?? $device->status }}</span>
            @if($device->status !== 'approved')
              <form method="POST" action="{{ route('dashboard-devices.decide', $device->id) }}">@csrf<input type="hidden" name="decision" value="approve"><button class="btn btn-success btn-sm">موافقة</button></form>
            @endif
            @if($device->status !== 'rejected' && (int) $device->user_id !== 1)
              <form method="POST" action="{{ route('dashboard-devices.decide', $device->id) }}" onsubmit="return confirm('رفض الجهاز ده؟ هيخرج من الداشبورد.')">@csrf<input type="hidden" name="decision" value="reject"><button class="btn btn-danger btn-sm">رفض</button></form>
            @endif
          </div>
        </div>
      @empty
        <div class="alert alert-light">لسه مفيش أجهزة متسجلة.</div>
      @endforelse
    </div>
  </section>
</div>
@endsection
