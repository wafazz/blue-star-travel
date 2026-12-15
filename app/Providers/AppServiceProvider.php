<?php

namespace App\Providers;

use App\Mail\Transport\ResendApiTransport;
use App\Models\EmailLog;
use App\Services\Mail\EmailSettings;
use App\Services\WebPushService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Mime\MessageConverter;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Minishlink\WebPush\WebPush;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // VAPID is only attached once keys exist, so the app still boots (and in-app
        // notifications still work) on a machine that has not configured web push yet.
        $this->app->bind(WebPush::class, fn () => new WebPush(WebPushService::configured() ? [
            'VAPID' => [
                'subject' => config('services.webpush.subject'),
                'publicKey' => config('services.webpush.public_key'),
                'privateKey' => config('services.webpush.private_key'),
            ],
        ] : []));

        // Outgoing email via Resend, as HQ sets it in Manage → Email. Applied only when the mail
        // manager is first built, so requests that send no email never read the settings.
        $this->app->afterResolving('mail.manager', function (MailManager $manager, $app) {
            $settings = $app->make(EmailSettings::class);
            $manager->extend(EmailSettings::MAILER, fn () => new ResendApiTransport($settings));
            $settings->applyToConfig();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Email log: the Resend transport records its own API calls (sent and failed). Other mailers
        // are recorded here; `log` means email is off and the message never left the server.
        Event::listen(MessageSent::class, function (MessageSent $event) {
            $mailer = (string) ($event->data['mailer'] ?? '');
            if ($mailer === EmailSettings::MAILER || $mailer === 'array') {
                return;
            }
            EmailLog::record(MessageConverter::toEmail($event->message), $mailer ?: 'unknown',
                $mailer === 'log' ? 'not_sent' : 'sent');
        });

        // Customer "Forgot password" email (see Auth\PasswordResetController).
        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject(config('app.name') . ' — reset your password')
            ->greeting('Hi ' . $user->name . ',')
            ->line('We received a request to reset the password for your ' . config('app.name') . ' account.')
            ->action('Set a new password', route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]))
            ->line('This link expires in ' . config('auth.passwords.users.expire') . ' minutes.')
            ->line('If you did not ask for this, you can ignore this email. Your password stays the same.'));
    }
}
