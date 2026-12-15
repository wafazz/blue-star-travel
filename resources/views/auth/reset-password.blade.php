<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<meta name="referrer" content="no-referrer">
<title>Blue Travel — Set New Password</title>
@include('partials.favicon')
@include('auth.partials.mobile-styles')
</head>
<body>
<div class="app">

  <div class="hero">
    <div class="logo"><img src="{{ asset('images/logo.png') }}" alt="Blue Star Travel &amp; Tours"></div>
    <p>Your journey starts here · Travel &amp; Tours</p>
    <div class="badge">🔒 Set a new password</div>
  </div>

  <div class="card">
    <h2>New password 🔑</h2>
    <div class="sub">Choose a password with at least 8 characters. You'll be signed out on your other devices.</div>

    @if ($errors->any())
      <div class="err">⚠️ <span>{{ $errors->first() }}</span></div>
    @endif

    <form method="POST" action="{{ route('password.store') }}">
      @csrf
      <input type="hidden" name="token" value="{{ $token }}">

      <div class="field">
        <label>Email</label>
        <div class="inp">
          <span class="ic">✉️</span>
          <input type="email" name="email" value="{{ old('email', $email) }}" autocomplete="username" required>
        </div>
      </div>

      <div class="field">
        <label>New password</label>
        <div class="inp">
          <span class="ic">🔑</span>
          <input type="password" name="password" autocomplete="new-password" minlength="8" required>
        </div>
      </div>

      <div class="field">
        <label>Confirm new password</label>
        <div class="inp">
          <span class="ic">🔑</span>
          <input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required>
        </div>
      </div>

      <button type="submit" class="btn"><span class="lbl">Save New Password →</span></button>
    </form>
  </div>

  <div class="foot">
    <a href="{{ route('login') }}">Back to sign in</a>
  </div>
</div>
</body>
</html>
