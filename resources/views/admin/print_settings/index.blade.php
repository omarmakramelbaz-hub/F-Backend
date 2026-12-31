@extends('admin.index')
@section('content')
<div class="content-wrapper"><section class="content pt-4"><div class="card mx-auto" style="max-width:850px"><div class="card-header"><h1 class="h4 mb-0">{{ __('printing.title') }}</h1></div><div class="card-body">
<p>{{ __('printing.intro') }}</p>
<ol class="pl-4 pr-4"><li class="mb-3">{{ __('printing.step_printer') }}</li><li class="mb-3">{{ __('printing.step_download') }}</li><li class="mb-3">{{ __('printing.step_launch') }}</li><li>{{ __('printing.step_test') }}</li></ol>
<a class="btn btn-success mb-3" href="{{ \App\Support\Client::isHome() ? asset('dashboard/start-branch-pos-printing.cmd').'?v='.filemtime(public_path('dashboard/start-branch-pos-printing.cmd')) : route('print-settings.launcher') }}" download="{{ \App\Support\Client::isHome() ? 'start-branch-pos-printing.cmd' : 'go-erp-pos-printing.cmd' }}" data-spa-off>{{ __('printing.download') }}</a>
<button class="btn btn-outline-primary mb-3" type="button" data-test-pos-print data-url="{{ route('print-settings.test') }}">{{ __('printing.test') }}</button>
<div class="border rounded p-3 mb-3" data-print-shift dir="rtl"><h2 class="h5">{{ __('printing.shift_title') }}</h2><p class="mb-2">{{ __('printing.shift_hint') }}</p>
<div class="d-flex flex-wrap align-items-center" style="gap:10px"><button type="button" class="btn btn-outline-secondary" style="min-height:44px" data-shift-step="0.5"><i class="fas fa-arrow-right" aria-hidden="true"></i> {{ __('printing.shift_right') }}</button>
<strong role="status" data-shift-value data-centre="{{ __('printing.shift_none') }}" data-left="{{ __('printing.shift_to_left') }}" data-right="{{ __('printing.shift_to_right') }}" style="min-width:150px;text-align:center"></strong>
<button type="button" class="btn btn-outline-secondary" style="min-height:44px" data-shift-step="-0.5">{{ __('printing.shift_left') }} <i class="fas fa-arrow-left" aria-hidden="true"></i></button></div></div>
<p class="alert alert-info">{{ __('printing.note') }}</p><p>{{ __('printing.devices') }}</p><p role="status" data-print-setup-status></p>
</div></div></section></div>
@endsection
@push('custom-js')<script src="{{ asset('dashboard/js/print-settings.js') }}?v={{ filemtime(public_path('dashboard/js/print-settings.js')) }}"></script>@endpush
