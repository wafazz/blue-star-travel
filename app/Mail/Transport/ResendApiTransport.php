<?php

namespace App\Mail\Transport;

use App\Models\EmailLog;
use App\Services\Mail\EmailSettings;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

/**
 * Sends mail through the Resend HTTP API (POST https://api.resend.com/emails) with Laravel's
 * HTTP client, so no SDK dependency is needed. The key is read at send time, so a key changed
 * in HQ settings takes effect even inside a long-running queue worker.
 */
class ResendApiTransport extends AbstractTransport
{
    public const ENDPOINT = 'https://api.resend.com/emails';

    public function __construct(private readonly EmailSettings $settings)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $key = $this->settings->apiKey();
        if (! $key) {
            $this->fail($email, 'Resend API key is not set.');
        }
        $list = fn (array $addresses) => array_map(fn (Address $a) => $a->toString(), $addresses);

        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();

        $payload = array_filter([
            'from' => $from->toString(),
            'to' => $list($email->getTo()),
            'cc' => $list($email->getCc()),
            'bcc' => $list($email->getBcc()),
            'reply_to' => $list($email->getReplyTo()),
            'subject' => (string) $email->getSubject(),
            'html' => $email->getHtmlBody() !== null ? (string) $email->getHtmlBody() : null,
            'text' => $email->getTextBody() !== null ? (string) $email->getTextBody() : null,
            'attachments' => array_map(fn ($part) => [
                'filename' => $part->getFilename() ?? 'attachment',
                'content' => base64_encode($part->getBody()),
            ], $email->getAttachments()),
        ], fn ($v) => $v !== null && $v !== []);

        $started = hrtime(true);
        $elapsed = fn () => (int) round((hrtime(true) - $started) / 1e6);

        try {
            $response = Http::withToken($key)->acceptJson()->timeout(20)->post(self::ENDPOINT, $payload);
        } catch (Throwable $e) {
            $this->fail($email, 'Could not reach Resend: ' . $e->getMessage(), ['duration_ms' => $elapsed()], $e);
        }

        if (! $response->successful()) {
            $reason = $response->json('message') ?: $response->reason();
            $this->fail($email, 'Resend rejected the email (HTTP ' . $response->status() . '): ' . $reason,
                ['http_status' => $response->status(), 'duration_ms' => $elapsed()]);
        }

        $id = $response->json('id');
        if ($id) {
            $message->setMessageId((string) $id);
        }

        EmailLog::record($email, (string) $this, 'sent', [
            'provider_id' => $id ? (string) $id : null,
            'http_status' => $response->status(),
            'duration_ms' => $elapsed(),
        ]);
    }

    /** Log the failed attempt, then throw so Laravel (and the queue) sees the failure. */
    private function fail(Email $email, string $error, array $extra = [], ?Throwable $previous = null): never
    {
        EmailLog::record($email, (string) $this, 'failed', $extra + ['error' => $error]);

        throw new TransportException($error, 0, $previous);
    }

    public function __toString(): string
    {
        return 'resend-api';
    }
}
