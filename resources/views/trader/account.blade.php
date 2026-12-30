@extends('trader.layout')
@section('title', 'حسابي')
@section('page')
@include('trader.head', ['title' => 'حسابي', 'back' => $to('home')])
<form class="form narrow" method="POST" action="{{ route('trader.password') }}">@csrf
  <h2>تغيير كلمة السر</h2>
  <label>كلمة السر الحالية<input type="password" name="current" autocomplete="current-password" required></label>
  <label>كلمة السر الجديدة<input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
  <label>اكتبها تاني<input type="password" name="password_confirmation" minlength="8" maxlength="72" autocomplete="new-password" required></label>
  <button class="btn main">غيّرها</button>
</form>
@endsection
