<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * One row per email the app tried to send: every Resend API call (sent or failed), and every
 * email that only went to another mailer (log) because sending was off. Bodies are never stored.
 */
class EmailLog extends Model
{
    use MassPrunable;

    public const STATUSES = ['sent' => 'Sent', 'failed' => 'Failed', 'not_sent' => 'Not sent (email off)'];

    /** How long rows are kept; `model:prune` runs daily (routes/console.php). */
    public const KEEP_DAYS = 90;

    protected $guarded = [];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    /** Record an attempt. Logging must never break sending, so a failure here is only noted. */
    public static function record(Email $email, string $mailer, string $status, array $extra = []): void
    {
        try {
            $addresses = array_merge($email->getTo(), $email->getCc(), $email->getBcc());

            static::create($extra + [
                'mailer' => $mailer,
                'status' => $status,
                'recipients' => implode(', ', array_map(fn (Address $a) => $a->getAddress(), $addresses)),
                'subject' => mb_substr((string) $email->getSubject(), 0, 255),
                'attachments' => count($email->getAttachments()),
            ]);
        } catch (Throwable $e) {
            Log::warning('email_log.record_failed', ['error' => $e->getMessage()]);
        }
    }

    public function statusBadge(): string
    {
        return ['sent' => 'success', 'failed' => 'danger', 'not_sent' => 'secondary'][$this->status] ?? 'secondary';
    }
}
