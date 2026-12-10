{{-- Makes the back office installable and push-capable. iPhones only allow push from an
     installed home-screen app, hence the manifest. Include inside <head>. --}}
<link rel="manifest" href="{{ asset('manifest-staff.webmanifest') }}">
<link rel="apple-touch-icon" href="{{ asset('images/icon-192.png') }}">
<script>
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('{{ asset('sw.js') }}', { scope: '/' }).catch(function () {});
    });
  }
</script>
@include('partials.agent-push', ['subscribeUrl' => route('staff.push.subscribe')])
