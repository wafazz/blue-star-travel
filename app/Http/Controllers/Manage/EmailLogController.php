<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use Illuminate\Http\Request;

/** HQ/super-admin: every email the system tried to send, newest first. */
class EmailLogController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:' . implode(',', array_keys(EmailLog::STATUSES))],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $logs = EmailLog::query()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%' . addcslashes($term, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('recipients', 'like', $like)
                    ->orWhere('subject', 'like', $like)
                    ->orWhere('provider_id', 'like', $like));
            })
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $since = now()->subDay();
        $counts = EmailLog::where('created_at', '>=', $since)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('manage.settings.email-log', [
            'logs' => $logs,
            'filters' => $filters,
            'counts' => $counts,
            'keepDays' => EmailLog::KEEP_DAYS,
        ]);
    }
}
