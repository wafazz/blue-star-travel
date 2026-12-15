@extends('layouts.admin')
@section('title', 'Email Log')
@section('console', 'Management')
@section('heading', 'Email Log')

@section('content')
  <div class="row g-3 mb-3">
    @foreach (['sent' => 'success', 'failed' => 'danger', 'not_sent' => 'secondary'] as $status => $tone)
      <div class="col-sm-4">
        <a href="{{ route('manage.email-log.index', ['status' => $status]) }}" class="card p-3 text-decoration-none h-100">
          <div class="text-secondary small">{{ \App\Models\EmailLog::STATUSES[$status] }} · last 24 hours</div>
          <div class="fs-3 fw-bold text-{{ $tone }}">{{ number_format($counts[$status] ?? 0) }}</div>
        </a>
      </div>
    @endforeach
  </div>

  <div class="card p-3 p-lg-4">
    <form method="GET" class="row g-2 align-items-end mb-3">
      <div class="col-md-4">
        <label class="form-label small fw-semibold" for="q">Search</label>
        <input type="search" name="q" id="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Recipient, subject or Resend ID">
      </div>
      <div class="col-md-2">
        <label class="form-label small fw-semibold" for="status">Status</label>
        <select name="status" id="status" class="form-select form-select-sm">
          <option value="">All</option>
          @foreach (\App\Models\EmailLog::STATUSES as $value => $label)
            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small fw-semibold" for="from">From</label>
        <input type="date" name="from" id="from" value="{{ $filters['from'] ?? '' }}" class="form-control form-control-sm">
      </div>
      <div class="col-md-2">
        <label class="form-label small fw-semibold" for="to">To</label>
        <input type="date" name="to" id="to" value="{{ $filters['to'] ?? '' }}" class="form-control form-control-sm">
      </div>
      <div class="col-md-2 d-flex gap-2">
        <button class="btn btn-sm btn-primary flex-fill">Filter</button>
        @if (array_filter($filters))
          <a href="{{ route('manage.email-log.index') }}" class="btn btn-sm btn-outline-secondary">Clear</a>
        @endif
      </div>
    </form>

    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead>
          <tr>
            <th>Time</th>
            <th>Status</th>
            <th>To</th>
            <th>Subject</th>
            <th>Details</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($logs as $log)
            <tr>
              <td class="small text-nowrap">{{ $log->created_at->format('d M Y, H:i:s') }}</td>
              <td><span class="badge text-bg-{{ $log->statusBadge() }}">{{ \App\Models\EmailLog::STATUSES[$log->status] ?? $log->status }}</span></td>
              <td class="small text-break" style="max-width:220px">{{ $log->recipients }}</td>
              <td class="small">
                {{ $log->subject ?: '(no subject)' }}
                @if ($log->attachments)<span class="text-secondary">· 📎 {{ $log->attachments }}</span>@endif
                @if ($log->error)<div class="text-danger mt-1">{{ $log->error }}</div>@endif
              </td>
              <td class="small text-secondary text-nowrap">
                {{ $log->mailer }}@if ($log->http_status) · HTTP {{ $log->http_status }}@endif
                @if ($log->duration_ms !== null) · {{ $log->duration_ms }} ms @endif
                @if ($log->provider_id)<div class="font-monospace" style="font-size:.75rem">{{ $log->provider_id }}</div>@endif
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="text-secondary small">No emails recorded{{ array_filter($filters) ? ' for this filter' : ' yet' }}.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>

    <div class="mt-3">{{ $logs->links() }}</div>
    <p class="text-secondary small mb-0 mt-2">Entries are kept for {{ $keepDays }} days. Email contents are never stored.</p>
  </div>
@endsection
