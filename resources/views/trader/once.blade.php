<input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="_form" value="{{ $form }}">
@if(old('_form') === $form && $errors->any())<div class="say bad" role="alert" data-open>@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
