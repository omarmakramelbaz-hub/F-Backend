@php
  $id = 'erp-'.($client->id ?? ($prefix ?? 'new')).'-';
  $hosted = $hosted ?? ($client->hosted ?? false);
  $value = fn ($name, $default = '') => $client ? $client->{$name} : old($name, $default);
@endphp
<div class="fields">
  <div><label for="{{ $id }}name">اسم المطعم</label><input id="{{ $id }}name" class="form-control" name="name" value="{{ $value('name') }}" maxlength="120" required></div>
  @unless($hosted)<div><label for="{{ $id }}domain">عنوان الموقع (من غير https)</label><input id="{{ $id }}domain" class="form-control" dir="ltr" name="domain" value="{{ $value('domain') }}" maxlength="190" required></div>@endunless
  <div><label for="{{ $id }}owner">اسم الأونر</label><input id="{{ $id }}owner" class="form-control" name="owner_name" value="{{ $value('owner_name') }}" maxlength="120" @if($hosted) required @endif></div>
  <div><label for="{{ $id }}phone">موبايل الأونر{{ $hosted ? ' (بيدخل بيه)' : '' }}</label><input id="{{ $id }}phone" class="form-control" dir="ltr" type="tel" name="owner_phone" @if($hosted) placeholder="01012345678" @endif value="{{ $value('owner_phone') }}" maxlength="30"></div>
  <div><label for="{{ $id }}fee">الاشتراك السنوي (جنيه)</label><input id="{{ $id }}fee" class="form-control" type="number" min="0" max="10000000" name="yearly_fee" value="{{ $value('yearly_fee') }}" required></div>
  <div><label for="{{ $id }}paid">مدفوع لحد يوم</label><input id="{{ $id }}paid" class="form-control" type="date" name="paid_until" value="{{ $value('paid_until', today('Africa/Cairo')->addYearNoOverflow()->format('Y-m-d')) }}" required></div>
  <div><label for="{{ $id }}grace">أيام السماح بعد الميعاد</label><input id="{{ $id }}grace" class="form-control" type="number" min="0" max="90" name="grace_days" value="{{ $value('grace_days', 7) }}" required></div>
</div>
