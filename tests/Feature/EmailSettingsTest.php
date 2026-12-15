<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Mail\EmailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** HQ email settings (Resend.com): access, key storage, the on/off switch, and real sending. */
class EmailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 're_test_1234567890abcd';

    private function hq(): User
    {
        return User::factory()->create(['role' => 'hq', 'status' => 'active']);
    }

    private function save(User $user, array $overrides = [])
    {
        return $this->actingAs($user)->put('/manage/email-settings', $overrides + [
            'enabled' => '0',
            'api_key' => self::KEY,
            'from_address' => 'no-reply@bluetravel.test',
            'from_name' => 'Blue Travel',
            'reply_to' => 'support@bluetravel.test',
        ]);
    }

    /** Build the mail manager fresh, the way the next request or queue job would. */
    private function freshMailer(): void
    {
        $this->app->forgetInstance('mail.manager');
        $this->app->forgetInstance('mailer');
        Mail::clearResolvedInstances();
    }

    public function test_hq_sees_the_page_and_other_roles_do_not(): void
    {
        $this->actingAs($this->hq())->get('/manage/email-settings')->assertOk()->assertSee('Resend Credentials');

        foreach (['admin', 'agent', 'customer'] as $role) {
            $user = User::factory()->create(['role' => $role, 'status' => 'active']);
            $this->actingAs($user)->get('/manage/email-settings')->assertForbidden();
            $this->actingAs($user)->put('/manage/email-settings', [])->assertForbidden();
        }
    }

    public function test_key_is_stored_encrypted_and_only_shown_masked(): void
    {
        $hq = $this->hq();
        $this->save($hq)->assertRedirect('/manage/email-settings');

        $this->assertNotSame(self::KEY, Setting::get('email.resend.key'));
        $this->assertSame(self::KEY, app(EmailSettings::class)->apiKey());

        $this->actingAs($hq)->get('/manage/email-settings')
            ->assertDontSee(self::KEY)
            ->assertSee('abcd');
    }

    public function test_blank_key_keeps_the_saved_key(): void
    {
        $hq = $this->hq();
        $this->save($hq);
        $this->save($hq, ['api_key' => ''])->assertSessionHasNoErrors();

        $this->assertSame(self::KEY, app(EmailSettings::class)->apiKey());
    }

    public function test_cannot_switch_on_without_a_key_and_rejects_a_malformed_key(): void
    {
        $hq = $this->hq();

        $this->save($hq, ['enabled' => '1', 'api_key' => ''])->assertSessionHasErrors('api_key');
        $this->assertFalse(app(EmailSettings::class)->enabled());

        $this->save($hq, ['api_key' => 'sk-not-resend'])->assertSessionHasErrors('api_key');
    }

    public function test_when_on_app_email_goes_through_resend(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_123'])]);
        $this->save($this->hq(), ['enabled' => '1'])->assertSessionHasNoErrors();
        $this->freshMailer();

        Mail::raw('Your booking is confirmed.', fn ($m) => $m->to('ali@example.com')->subject('Booking confirmed'));

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.resend.com/emails'
                && $request->hasHeader('Authorization', 'Bearer ' . self::KEY)
                && $request['from'] === '"Blue Travel" <no-reply@bluetravel.test>'
                && $request['to'] === ['ali@example.com']
                && $request['reply_to'] === ['"Blue Travel" <support@bluetravel.test>']
                && $request['subject'] === 'Booking confirmed'
                && $request['text'] === 'Your booking is confirmed.';
        });
    }

    public function test_when_off_app_email_does_not_touch_resend(): void
    {
        Http::fake();
        $this->save($this->hq(), ['enabled' => '0']);
        $this->freshMailer();

        Mail::raw('Hello', fn ($m) => $m->to('ali@example.com')->subject('Hi'));

        Http::assertNothingSent();
        $this->assertSame('array', config('mail.default'));
    }

    public function test_test_button_sends_through_resend_even_while_off(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_456'])]);
        $hq = $this->hq();
        $this->save($hq, ['enabled' => '0']);

        $this->actingAs($hq)->post('/manage/email-settings/test', ['test_to' => 'boss@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('ok');

        Http::assertSent(fn (Request $r) => $r['to'] === ['boss@example.com']);
    }

    public function test_test_button_shows_resend_error(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['message' => 'The bluetravel.test domain is not verified.'], 403)]);
        $hq = $this->hq();
        $this->save($hq);

        $this->actingAs($hq)->post('/manage/email-settings/test', ['test_to' => 'boss@example.com'])
            ->assertSessionHasErrors(['test_to' => 'Resend rejected the email (HTTP 403): The bluetravel.test domain is not verified.']);
    }

    public function test_test_button_needs_saved_settings(): void
    {
        Http::fake();

        $this->actingAs($this->hq())->post('/manage/email-settings/test', ['test_to' => 'boss@example.com'])
            ->assertSessionHasErrors('test_to');

        Http::assertNothingSent();
    }
}
