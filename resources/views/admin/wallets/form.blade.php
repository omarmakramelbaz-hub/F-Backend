<input type="number" name="from_user" value="" class="form-control" hidden>
<div class="row">
<input type="text" name="type" value="transfer" class="form-control" hidden>

<div class="form-group col-lg-8">
    <label for="to_user"> @lang('main.to_user')</label><span class="text-danger">*</span>
    @include('admin.wallets.user_picker', ['field' => 'to_user', 'selectClass' => ''])
</div>

<div class="form-group col-lg-4">
    <label for="amount"> @lang('main.amount')</label><span class="text-danger">*</span>
    <input type="number" min="1" max="5000" name="amount" value="{{ old('amount') }}"  required
        class="form-control @error('amount') is-invalid @enderror" id="amount" placeholder="@lang('main.send amount')">
</div>

</div>
<div class="form-group col-sm-10">
    <button type="submit" class="btn btn-success">@lang('main.save')</button>
</div>
