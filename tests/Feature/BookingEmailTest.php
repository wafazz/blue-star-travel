<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmedMail;
use App\Mail\NotificationMail;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Booking notifications by email, and the customer's confirmation email with invoice + voucher. */
class BookingEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $hq;
    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();

        $this->hq = User::factory()->create(['role' => 'hq', 'status' => 'active', 'email' => 'hq@bluetravel.test']);
        $this->agent = User::factory()->create(['role' => 'agent', 'status' => 'active', 'email' => 'aina@bluetravel.test', 'name' => 'Aina']);
    }

    private function package(): Package
    {
        $this->actingAs($this->hq)->post(route('manage.packages.store'), [
            'title' => 'Mama Chalet', 'category' => 'domestic', 'duration_days' => 3, 'duration_nights' => 2,
            'date_mode' => 'both', 'status' => 'active', 'inclusions' => 'Breakfast',
            'pricings' => [['tier_name' => 'Quad', 'capacity' => 4, 'adult_price' => '300', 'promo_price' => '',
                'early_bird_price' => '', 'early_bird_until' => '', 'group_min' => '', 'group_discount_percent' => '']],
            'dates' => [['depart_date' => today()->addDays(30)->toDateString(), 'return_date' => '',
                'seats_total' => 10, 'seats_booked' => 0, 'status' => 'open']],
        ])->assertSessionHasNoErrors();

        return Package::latest('id')->first();
    }

    private function booking(array $customer = []): Booking
    {
        $customer = Customer::create($customer + ['name' => 'Siti Aminah', 'agent_id' => $this->agent->id]);

        return app(BookingService::class)->create([
            'package_id' => $this->package()->id, 'customer_id' => $customer->id, 'agent_id' => $this->agent->id,
            'travel_date' => today()->addDays(30)->toDateString(), 'adults' => 2,
        ], $this->agent);
    }

    public function test_new_booking_emails_the_booking_staff(): void
    {
        $booking = $this->booking();

        Mail::assertQueued(NotificationMail::class, fn ($m) => $m->hasTo('hq@bluetravel.test')
            && str_contains($m->title, "New booking {$booking->booking_no}"));
    }

    public function test_confirming_emails_the_customer_with_invoice_and_voucher(): void
    {
        $booking = $this->booking(['email' => 'siti@example.com']);

        app(BookingService::class)->confirm($booking, $this->hq);

        Mail::assertQueued(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($booking) {
            return $mail->hasTo('siti@example.com')
                && $mail->booking->is($booking)
                && count($mail->attachments()) === 2;
        });
        // The agent hears about it by email too.
        Mail::assertQueued(NotificationMail::class, fn ($m) => $m->hasTo('aina@bluetravel.test')
            && $m->title === "Booking {$booking->booking_no} confirmed");
    }

    public function test_customer_with_a_portal_account_gets_one_confirmation_email_not_two(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'status' => 'active', 'email' => 'siti@portal.test']);
        $booking = $this->booking(['user_id' => $user->id]);

        app(BookingService::class)->confirm($booking, $this->hq);

        Mail::assertQueued(BookingConfirmedMail::class, fn ($m) => $m->hasTo('siti@portal.test'));
        Mail::assertNotQueued(NotificationMail::class, fn ($m) => $m->hasTo('siti@portal.test'));
    }

    public function test_customer_without_an_email_gets_no_confirmation_email(): void
    {
        $booking = $this->booking();

        app(BookingService::class)->confirm($booking, $this->hq);

        Mail::assertNotQueued(BookingConfirmedMail::class);
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_inactive_users_are_not_emailed(): void
    {
        $this->agent->update(['status' => 'inactive']);
        $booking = $this->booking();

        app(BookingService::class)->confirm($booking, $this->hq);

        Mail::assertNotQueued(NotificationMail::class, fn ($m) => $m->hasTo('aina@bluetravel.test'));
    }

    public function test_confirmation_email_shows_the_booking(): void
    {
        $booking = $this->booking(['email' => 'siti@example.com']);
        app(BookingService::class)->confirm($booking, $this->hq);

        $html = (new BookingConfirmedMail($booking->fresh()))->render();

        $this->assertStringContainsString($booking->booking_no, $html);
        $this->assertStringContainsString('Siti Aminah', $html);
        $this->assertStringContainsString('Mama Chalet', $html);
    }
}
