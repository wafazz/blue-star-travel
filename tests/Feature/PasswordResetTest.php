<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** Customer self-service "Forgot password". Agents and staff stay HQ-reset only. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const SENT = 'If that email belongs to a customer account';

    public function test_login_page_links_to_forgot_password(): void
    {
        $this->get('/login')->assertSee(route('password.request'), false)->assertDontSee('Password reset link sent');
        $this->get('/forgot-password')->assertOk()->assertSee('Send Reset Link');
    }

    public function test_customer_gets_a_reset_link(): void
    {
        Notification::fake();
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active']);

        $this->post('/forgot-password', ['email' => $customer->email])
            ->assertSessionHas('status', fn ($s) => str_contains($s, self::SENT));

        Notification::assertSentTo($customer, ResetPassword::class);
    }

    public function test_agents_staff_and_unknown_emails_get_no_link_and_the_same_answer(): void
    {
        Notification::fake();
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $hq = User::factory()->create(['role' => 'hq', 'status' => 'active']);
        $blocked = User::factory()->create(['role' => 'customer', 'status' => 'inactive']);

        foreach ([$agent->email, $hq->email, $blocked->email, 'nobody@example.com'] as $email) {
            $this->post('/forgot-password', ['email' => $email])
                ->assertSessionHas('status', fn ($s) => str_contains($s, self::SENT));
        }

        Notification::assertNothingSent();
    }

    public function test_reset_email_link_opens_the_reset_page(): void
    {
        Notification::fake();
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active']);
        $this->post('/forgot-password', ['email' => $customer->email]);

        Notification::assertSentTo($customer, ResetPassword::class, function (ResetPassword $n) use ($customer) {
            $mail = $n->toMail($customer);
            $this->get($mail->actionUrl)->assertOk()->assertSee('Save New Password')->assertSee($customer->email);

            return str_contains($mail->subject, 'reset your password');
        });
    }

    public function test_valid_token_sets_the_new_password_and_signs_out_other_devices(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active']);
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $customer->id, 'payload' => '', 'last_activity' => time()]);
        $token = Password::createToken($customer);

        $this->post('/reset-password', [
            'token' => $token, 'email' => $customer->email,
            'password' => 'new-secret-123', 'password_confirmation' => 'new-secret-123',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $this->assertTrue(Hash::check('new-secret-123', $customer->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->assertGuest();
    }

    public function test_bad_token_is_refused(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active']);

        $this->post('/reset-password', [
            'token' => 'forged', 'email' => $customer->email,
            'password' => 'new-secret-123', 'password_confirmation' => 'new-secret-123',
        ])->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check('new-secret-123', $customer->fresh()->password));
    }

    public function test_an_agent_token_cannot_reset_through_the_customer_flow(): void
    {
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $token = Password::createToken($agent);

        $this->post('/reset-password', [
            'token' => $token, 'email' => $agent->email,
            'password' => 'new-secret-123', 'password_confirmation' => 'new-secret-123',
        ])->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check('new-secret-123', $agent->fresh()->password));
    }
}
