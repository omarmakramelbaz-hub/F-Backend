<label>رصيد سابق (اختياري)<input name="opening" value="{{ old('opening') }}" inputmode="decimal" autocomplete="off" placeholder="0"></label>
<fieldset class="choice"><legend>الرصيد السابق</legend>
  <label><input type="radio" name="opening_side" value="owes" @if(old('opening_side', $kind === 'customer' ? 'owes' : 'has') === 'owes') checked @endif> عليه فلوس ليك</label>
  <label><input type="radio" name="opening_side" value="has" @if(old('opening_side', $kind === 'customer' ? 'owes' : 'has') === 'has') checked @endif> ليه فلوس عندك</label>
</fieldset>
