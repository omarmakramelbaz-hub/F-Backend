@php($customer = $kind === 'customer')
<dialog id="goods"><form method="POST" action="{{ route('trader.goods', $slug) }}" data-goods>@csrf
  <h2>{{ $customer ? 'تسجيل بضاعة لعميل' : 'تسجيل بضاعة من تاجر' }}</h2>
  @include('trader.once', ['form' => 'goods'])
  @include('trader.pick')
  <label>المنتج<input name="product" list="products" value="{{ old('product') }}" maxlength="120" required autocomplete="off" placeholder="اختار أو اكتب منتج جديد"></label>
  <datalist id="products">@foreach($products as $product)<option value="{{ $product }}"></option>@endforeach</datalist>
  <div class="two"><label>الكمية<input name="quantity" value="{{ old('quantity') }}" inputmode="decimal" autocomplete="off" required></label><label>السعر<input name="price" value="{{ old('price') }}" inputmode="decimal" autocomplete="off" required></label></div>
  <label>مبلغ الخصم<input name="discount" value="{{ old('discount') }}" inputmode="decimal" autocomplete="off" placeholder="0"></label>
  <div class="total"><span>الإجمالي</span><output>0 ج</output></div>
  @include('trader.foot')
</form></dialog>
<dialog id="money"><form method="POST" action="{{ route('trader.money', $slug) }}">@csrf
  <h2>{{ $customer ? 'تحصيل دفعة من عميل' : 'دفع لتاجر' }}</h2>
  @include('trader.once', ['form' => 'money'])
  @include('trader.pick')
  <label>المبلغ<input name="amount" value="{{ old('amount') }}" inputmode="decimal" autocomplete="off" required></label>
  <label>ملاحظة (اختياري)<input name="note" value="{{ old('note') }}" maxlength="190"></label>
  @include('trader.foot')
</form></dialog>
