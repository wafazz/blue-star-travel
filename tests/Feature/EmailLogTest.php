<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\User;
use App\Services\Mail\EmailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Email log: every Resend call (sent / failed) and every email held back while sending is off. */
class EmailLogTest extends TestCase
{
    use RefreshDatabase;

    private function resendOn(): void
    {
        $settings = app(EmailSettings::class);
        $settings->saveApiKey('re_test_1234567890abcd');
        $settings->saveSender('no-reply@bluetravel.test', 'Blue Travel', null);
        $settings->setEnabled(true);

        $this->app->forgetInstance('mail.manager');
        $this->app->forgetInstance('mailer');
        Mail::clearResolvedInstances();
    }

    public function test_successful_resend_call_is_logged(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_abc'])]);
        $this->resendOn();

        Mail::raw('Hi', fn ($m) => $m->to('ali@example.com')->cc('cc@example.com')->subject('Booking confirmed'));

        $log = EmailLog::sole();
        $this->assertSame('sent', $log->status);
        $this->assertSame('resend-api', $log->mailer);
        $this->assertSame('ali@example.com, cc@example.com', $log->recipients);
        $this->assertSame('Booking confirmed', $log->subject);
        $this->assertSame('em_abc', $log->provider_id);
        $this->assertSame(200, $log->http_status);
        $this->assertNotNull($log->duration_ms);
    }

    public function test_rejected_resend_call_is_logged_and_still_throws(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['message' => 'Domain not verified'], 403)]);
        $this->resendOn();

        try {
            Mail::raw('Hi', fn ($m) => $m->to('ali@example.com')->subject('Hello'));
            $this->fail('Expected the send to throw.');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('Domain not verified', $e->getMessage());
        }

        $log = EmailLog::sole();
        $this->assertSame('failed', $log->status);
        $this->assertSame(403, $log->http_status);
        $this->assertStringContainsString('Domain not verified', $log->error);
    }

    public function test_email_while_sending_is_off_is_logged_as_not_sent(): void
    {
        Http::fake();
        config(['mail.default' => 'log']);
        $this->app->forgetInstance('mail.manager');
        Mail::clearResolvedInstances();

        Mail::raw('Hi', fn ($m) => $m->to('ali@example.com')->subject('Hello'));

        $this->assertSame('not_sent', EmailLog::sole()->status);
        $this->assertSame('log', EmailLog::sole()->mailer);
        Http::assertNothingSent();
    }

    public function test_hq_can_view_and_filter_the_log_and_others_cannot(): void
    {
        $hq = User::factory()->create(['role' => 'hq', 'status' => 'active']);
        EmailLog::create(['mailer' => 'resend-api', 'status' => 'sent', 'recipients' => 'ali@example.com', 'subject' => 'Booking BK-1 confirmed']);
        EmailLog::create(['mailer' => 'resend-api', 'status' => 'failed', 'recipients' => 'siti@example.com', 'subject' => 'Refund due', 'error' => 'Domain not verified']);

        $this->actingAs($hq)->get('/manage/email-log')->assertOk()
            ->assertSee('Booking BK-1 confirmed')->assertSee('Domain not verified');

        $this->actingAs($hq)->get('/manage/email-log?status=failed')->assertOk()
            ->assertSee('siti@example.com')->assertDontSee('ali@example.com');

        $this->actingAs($hq)->get('/manage/email-log?q=BK-1')->assertOk()
            ->assertSee('ali@example.com')->assertDontSee('siti@example.com');

        foreach (['admin', 'agent', 'customer'] as $role) {
            $user = User::factory()->create(['role' => $role, 'status' => 'active']);
            $this->actingAs($user)->get('/manage/email-log')->assertForbidden();
        }
    }

    public function test_old_entries_are_pruned(): void
    {
        $old = EmailLog::create(['mailer' => 'log', 'status' => 'not_sent', 'recipients' => 'a@example.com']);
        $old->forceFill(['created_at' => now()->subDays(EmailLog::KEEP_DAYS + 1)])->save();
        EmailLog::create(['mailer' => 'log', 'status' => 'not_sent', 'recipients' => 'b@example.com']);

        $this->artisan('model:prune', ['--model' => [EmailLog::class]])->assertSuccessful();

        $this->assertSame(['b@example.com'], EmailLog::pluck('recipients')->all());
    }
}
