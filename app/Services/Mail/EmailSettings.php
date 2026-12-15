<?php

namespace App\Services\Mail;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Outgoing email (Resend.com) as HQ configures it in the admin panel.
 *
 * Precedence: value saved in HQ settings > .env (RESEND_API_KEY, MAIL_FROM_*).
 * The API key is stored encrypted with the app key and never returned to a browser in full.
 * While switched off, the app keeps whatever MAIL_MAILER .env names (log, in development).
 */
class EmailSettings
{
    /** Mailer name registered for the Resend API transport. */
    public const MAILER = 'resend-api';

    public function enabled(): bool
    {
        return Setting::get('email.enabled') === '1';
    }

    public function setEnabled(bool $on): void
    {
        Setting::put('email.enabled', $on ? '1' : '0');
    }

    /** Decrypted key, or the env fallback. Null when none is configured. */
    public function apiKey(): ?string
    {
        $stored = Setting::get('email.resend.key');
        if ($stored) {
            try {
                return Crypt::decryptString($stored);
            } catch (Throwable) {
                // App key rotated or row corrupt: fall through to env rather than fail the send.
            }
        }

        return config('services.resend.key') ?: null;
    }

    /** Store a new key (encrypted). Blank input keeps the existing key. */
    public function saveApiKey(?string $plain): void
    {
        $plain = trim((string) $plain);
        if ($plain === '') {
            return;
        }
        Setting::put('email.resend.key', Crypt::encryptString($plain));
    }

    /** What the admin page shows: the last 4 characters only. */
    public function maskedKey(): ?string
    {
        $key = $this->apiKey();

        return $key ? str_repeat('•', 8) . substr($key, -4) : null;
    }

    public function keySource(): string
    {
        return Setting::get('email.resend.key') ? 'settings' : (config('services.resend.key') ? 'env' : 'none');
    }

    public function fromAddress(): ?string
    {
        $saved = Setting::get('email.from.address');
        $value = $saved !== null && $saved !== '' ? $saved : config('mail.from.address');

        return $value ? (string) $value : null;
    }

    public function fromName(): string
    {
        $saved = Setting::get('email.from.name');

        return (string) ($saved !== null && $saved !== '' ? $saved : (config('mail.from.name') ?: config('app.name')));
    }

    public function replyTo(): ?string
    {
        $saved = Setting::get('email.reply_to');

        return $saved !== null && $saved !== '' ? (string) $saved : null;
    }

    public function saveSender(string $fromAddress, ?string $fromName, ?string $replyTo): void
    {
        Setting::put('email.from.address', trim($fromAddress));
        Setting::put('email.from.name', trim((string) $fromName));
        Setting::put('email.reply_to', trim((string) $replyTo));
    }

    /** A key and a sender address: the minimum Resend needs to accept a message. */
    public function ready(): bool
    {
        return $this->apiKey() !== null && $this->fromAddress() !== null;
    }

    /**
     * Point Laravel's mailer at Resend. Called when the mail manager is first built, so pages that
     * never send email never read these settings. The mailer entry is always registered (the test
     * button needs it while email is still off); it becomes the default only when switched on.
     */
    public function applyToConfig(): void
    {
        config(['mail.mailers.' . self::MAILER => ['transport' => self::MAILER]]);

        try {
            if (! $this->enabled() || ! $this->ready()) {
                return;
            }

            config([
                'mail.default' => self::MAILER,
                'mail.from' => ['address' => $this->fromAddress(), 'name' => $this->fromName()],
            ]);
            if ($reply = $this->replyTo()) {
                config(['mail.reply_to' => ['address' => $reply, 'name' => $this->fromName()]]);
            }
        } catch (Throwable) {
            // Settings table missing (fresh install before migrate): keep the .env mailer.
        }
    }
}
