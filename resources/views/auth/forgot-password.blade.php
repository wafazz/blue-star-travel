<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Blue Travel — Forgot Password</title>
@include('partials.favicon')
@include('partials.pwa', ['portal' => 'customer'])
@include('auth.partials.mobile-styles')
<style>.okmsg{background:#e7f8ee;border:1px solid #bfe9cf;color:#1d7a46;font-size:12.5px;font-weight:700;padding:10px 13px;border-radius:12px;margin-bottom:14px}</style>
</head>
<body>
<div class="app">

  <div class="hero">
    <div class="logo"><img src="{{ asset('images/logo.png') }}" alt="Blue Star Travel &amp; Tours"></div>
    <p>Your journey starts here · Travel &amp; Tours</p>
    <div class="badge">🔒 Reset your password</div>
  </div>

  <div class="card">
    <h2>Forgot password? 🔑</h2>
    <div class="sub">Enter the email you sign in with and we'll send you a link to set a new password.</div>

    @if (session('status'))
      <div class="okmsg">✅ {{ session('status') }}</div>
    @endif
    @if ($errors->any())
      <div class="err">⚠️ <span>{{ $errors->first() }}</span></div>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
      @csrf
      <div class="field">
        <label>Email</label>
        <div class="inp">
          <span class="ic">✉️</span>
          <input type="email" name="email" value="{{ old('email') }}" placeholder="you@email.com" autocomplete="email" required>
        </div>
      </div>

      <button type="submit" class="btn"><span class="lbl">Send Reset Link →</span></button>
    </form>
  </div>

  <div class="foot">
    Remembered it? <a href="{{ route('login') }}">Back to sign in</a>
  </div>
</div>
</body>
</html>
