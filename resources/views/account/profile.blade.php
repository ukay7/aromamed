@extends('account.layout')
@section('title', 'My details')
@section('content')
<div class="acct-head"><div><p class="eyebrow">My account</p><h1 class="display display-sm">My <em>details</em></h1></div></div>
<div class="tiles">
    <form method="post" action="{{ url('/account/profile') }}" class="box">
        @csrf @method('PUT')
        <h2>About me</h2>
        <label class="field">Full name<input name="name" value="{{ old('name', $account->name) }}" required maxlength="100"></label>
        <label class="field">Email<input value="{{ $account->email }}" disabled><small>To change your email, please ask the clinic.</small></label>
        <label class="field">Phone<input name="phone" value="{{ old('phone', $account->phone) }}" required maxlength="40"></label>
        <label class="field">Date of birth<input type="date" name="birth_date" value="{{ old('birth_date', $client?->birth_date) }}"></label>
        <label class="field">Address<input name="address" value="{{ old('address', $client?->address) }}" maxlength="255"></label>
        <div class="field-row">
            <label class="field">Emergency contact<input name="emergency_name" value="{{ old('emergency_name', $client?->emergency_name) }}" maxlength="100"></label>
            <label class="field">Their phone<input name="emergency_phone" value="{{ old('emergency_phone', $client?->emergency_phone) }}" maxlength="40"></label>
        </div>
        <button class="btn btn-brand">Save</button>
    </form>
    <form method="post" action="{{ url('/account/password') }}" class="box">
        @csrf @method('PUT')
        <h2>Password</h2>
        <label class="field">Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
        <label class="field">New password<input type="password" name="password" autocomplete="new-password" required minlength="8"></label>
        <label class="field">New password again<input type="password" name="password_confirmation" autocomplete="new-password" required minlength="8"></label>
        <button class="btn btn-ghost">Change password</button>
    </form>
</div>
@endsection
