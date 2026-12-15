@extends('layouts.admin')
@section('title', 'Email')
@section('console', 'Management')
@section('heading', 'Email Settings')

@section('content')
  <div class="row g-3">
    <div class="col-lg-7">
      <form method="POST" action="{{ route('manage.email-settings.update') }}">
        @csrf
        @method('PUT')

        <div class="card p-3 p-lg-4 mb-3">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <h6 class="fw-bold mb-0">Sending</h6>
            <span class="badge text-bg-{{ $enabled && $ready ? 'success' : 'secondary' }}">{{ $enabled && $ready ? 'On — Resend' : 'Off' }}</span>
          </div>
          <p class="text-secondary small">When this is off, the system does not send real email (in development it only writes emails to the log).</p>

          <div class="form-check form-switch">
            <input type="hidden" name="enabled" value="0">
            <input class="form-check-input" type="checkbox" name="enabled" value="1" id="email-on" @checked(old('enabled', $enabled))>
            <label class="form-check-label" for="email-on">
              Send email through <strong>Resend</strong>
              <span class="d-block text-secondary small">Send a test email first, then switch this on.</span>
            </label>
          </div>
        </div>

        <div class="card p-3 p-lg-4">
          <h6 class="fw-bold mb-1">Resend Credentials</h6>
          <p class="text-secondary small">
            From your Resend dashboard → <strong>API Keys</strong>. A key with <em>Sending access</em> is enough.
            The key is encrypted before it is stored and is never shown again.
          </p>

          <label class="form-label small fw-semibold" for="api_key">API Key</label>
          <input type="password" name="api_key" id="api_key" class="form-control mb-1 @error('api_key') is-invalid @enderror" autocomplete="new-password"
                 placeholder="{{ $maskedKey ? 'Saved — leave blank to keep ' . $maskedKey : 're_…' }}">
          <div class="form-text mb-3">
            @if ($maskedKey)
              Currently set{{ $keySource === 'env' ? ' from .env (RESEND_API_KEY)' : '' }}. Type a new key to replace it.
            @else
              Not set yet.
            @endif
          </div>

          <label class="form-label small fw-semibold" for="from_address">From address</label>
          <input type="email" name="from_address" id="from_address" required
                 value="{{ old('from_address', $fromAddress === 'hello@example.com' ? '' : $fromAddress) }}"
                 class="form-control mb-1 @error('from_address') is-invalid @enderror" placeholder="e.g. no-reply@yourdomain.com">
          <div class="form-text mb-3">Must be on a domain you have verified in Resend → <strong>Domains</strong>.</div>

          <label class="form-label small fw-semibold" for="from_name">From name</label>
          <input type="text" name="from_name" id="from_name" value="{{ old('from_name', $fromName) }}"
                 class="form-control mb-3 @error('from_name') is-invalid @enderror" placeholder="{{ config('app.name') }}">

          <label class="form-label small fw-semibold" for="reply_to">Reply-to address <span class="text-secondary fw-normal">(optional)</span></label>
          <input type="email" name="reply_to" id="reply_to" value="{{ old('reply_to', $replyTo) }}"
                 class="form-control mb-1 @error('reply_to') is-invalid @enderror" placeholder="e.g. support@yourdomain.com">
          <div class="form-text mb-3">Where replies go when customers answer an email.</div>

          <div>
            <button class="btn btn-primary">Save Settings</button>
          </div>
        </div>
      </form>
    </div>

    <div class="col-lg-5">
      <form method="POST" action="{{ route('manage.email-settings.test') }}" class="card p-3 p-lg-4 mb-3">
        @csrf
        <h6 class="fw-bold mb-1">Send a test email</h6>
        <p class="text-secondary small">Sends one real email through Resend with the <strong>saved</strong> settings, even while sending is off. Save first if you changed anything.</p>

        <label class="form-label small fw-semibold" for="test_to">Send to</label>
        <input type="email" name="test_to" id="test_to" required value="{{ old('test_to', $testTo) }}"
               class="form-control mb-3 @error('test_to') is-invalid @enderror">

        <div class="d-flex gap-2 align-items-center">
          <button class="btn btn-outline-secondary" @disabled(! $ready)>Send Test Email</button>
          <a href="{{ route('manage.email-log.index') }}" class="small">View email log →</a>
        </div>
        @unless ($ready)
          <div class="form-text">Save an API key and a From address to enable this.</div>
        @endunless
      </form>

      <div class="card p-3 p-lg-4">
        <h6 class="fw-bold mb-3">Setting up Resend</h6>
        <ol class="small text-secondary mb-0 ps-3" style="line-height:1.7">
          <li>Create an account at <strong>resend.com</strong>.</li>
          <li>Under <strong>Domains</strong>, add your domain and add the DNS records it gives you. Wait until it shows <em>Verified</em>.</li>
          <li>Under <strong>API Keys</strong>, create a key with <em>Sending access</em> and paste it here.</li>
          <li>Set the From address to an address on that domain, save, then send a test email.</li>
          <li>When the test arrives, switch sending on.</li>
        </ol>
      </div>
    </div>
  </div>
@endsection
