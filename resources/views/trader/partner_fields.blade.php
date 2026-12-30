@php($current = $partner ?? null)
<label>اسم الشريك<input name="name" value="{{ old('name', $current->name ?? '') }}" maxlength="120" required></label>
<label>رقم الهاتف<input name="phone" value="{{ old('phone', $current->phone ?? '') }}" type="tel" dir="ltr" maxlength="30"></label>
<div class="two"><label>نسبة الشراكة %<input name="share" value="{{ old('share', $current ? $current->share_bp / 100 : '') }}" inputmode="decimal" autocomplete="off" required></label>
<label>النسبة تبدأ من يوم<input name="from" type="date" value="{{ old('from', now()->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}" required></label></div>
<p class="note">{{ $current ? 'الأرباح اللي قبل اليوم ده بتفضل بالنسبة القديمة.' : 'الشريك بياخد نصيبه من الأرباح من اليوم ده.' }}</p>
