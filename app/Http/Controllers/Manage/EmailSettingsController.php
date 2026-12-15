<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Services\Mail\EmailSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * HQ/super-admin screen for outgoing email through Resend.com. Mirrors the payment gateway
 * screen: the API key is write-only, and every change is logged without the key.
 */
class EmailSettingsController extends Controller
{
    public function __construct(private readonly EmailSettings $settings) {}

    public function edit(Request $request)
    {
        return view('manage.settings.email', [
            'enabled' => $this->settings->enabled(),
            'ready' => $this->settings->ready(),
            'maskedKey' => $this->settings->maskedKey(),
            'keySource' => $this->settings->keySource(),
            'fromAddress' => $this->settings->fromAddress(),
            'fromName' => $this->settings->fromName(),
            'replyTo' => $this->settings->replyTo(),
            'testTo' => $request->user()->email,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'api_key' => ['nullable', 'string', 'max:200', 'regex:/^re_[A-Za-z0-9_\-]+$/'],
            'from_address' => ['required', 'email', 'max:190'],
            'from_name' => ['nullable', 'string', 'max:100'],
            'reply_to' => ['nullable', 'email', 'max:190'],
        ], [
            'api_key.regex' => 'That does not look like a Resend API key (they start with re_).',
        ]);

        $turningOn = $request->boolean('enabled');
        $hasKey = trim((string) ($data['api_key'] ?? '')) !== '' || $this->settings->apiKey() !== null;

        if ($turningOn && ! $hasKey) {
            return back()->withErrors(['api_key' => 'Add a Resend API key before switching email on.'])->withInput();
        }

        $this->settings->saveApiKey($data['api_key'] ?? null); // blank keeps the stored key
        $this->settings->saveSender($data['from_address'], $data['from_name'] ?? null, $data['reply_to'] ?? null);
        $this->settings->setEnabled($turningOn);

        // Queue workers built their mailer at start-up; ask them to restart so they pick this up.
        try {
            Artisan::call('queue:restart');
        } catch (Throwable) {
            // No cache store reachable: workers pick it up on their next restart instead.
        }

        Log::info('email.settings_updated', [
            'by' => $request->user()?->id,
            'enabled' => $turningOn,
            'from' => $data['from_address'],
            'key_changed' => trim((string) ($data['api_key'] ?? '')) !== '',
        ]);

        return redirect()->route('manage.email-settings.edit')
            ->with('ok', 'Email settings saved. ' . ($turningOn ? 'Emails now go out through Resend.' : 'Email sending through Resend is OFF.'));
    }

    /** Sends one real email through Resend, whether or not sending is switched on yet. */
    public function test(Request $request)
    {
        $data = $request->validate(['test_to' => ['required', 'email', 'max:190']]);

        if (! $this->settings->ready()) {
            return back()->withErrors(['test_to' => 'Save a Resend API key and a From address first.'])->withInput();
        }

        try {
            Mail::mailer(EmailSettings::MAILER)->raw(
                "This is a test email from " . config('app.name') . ".\n\n"
                . "If you can read this, Resend is set up correctly.\n"
                . "Sent by " . $request->user()->name . ' at ' . now()->toDayDateTimeString() . '.',
                function ($message) use ($data) {
                    $message->to($data['test_to'])
                        ->from($this->settings->fromAddress(), $this->settings->fromName())
                        ->subject(config('app.name') . ' — test email');
                    if ($reply = $this->settings->replyTo()) {
                        $message->replyTo($reply);
                    }
                },
            );
        } catch (Throwable $e) {
            Log::warning('email.test_failed', ['by' => $request->user()?->id, 'error' => $e->getMessage()]);

            return back()->withErrors(['test_to' => $e->getMessage()])->withInput();
        }

        Log::info('email.test_sent', ['by' => $request->user()?->id, 'to' => $data['test_to']]);

        return back()->with('ok', 'Test email sent to ' . $data['test_to'] . '. Check the inbox (and spam folder).');
    }
}
