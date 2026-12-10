<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\Achievement;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\BookingService;
use App\Services\GamificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;
use Tests\TestCase;

class PushNotificationModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $hq;
    private User $agent;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $keys = VAPID::createVapidKeys();
        config(['services.webpush.public_key' => $keys['publicKey'], 'services.webpush.private_key' => $keys['privateKey']]);

        $this->hq = User::factory()->create(['role' => 'hq', 'status' => 'active']);
        $this->agent = User::factory()->create(['role' => 'agent', 'status' => 'active', 'name' => 'Aina']);
        $this->other = User::factory()->create(['role' => 'agent', 'status' => 'active', 'name' => 'Badrul']);
    }

    private function form(array $extra = []): array
    {
        return array_replace([
            'title' => 'Mama Chalet', 'category' => 'domestic', 'duration_days' => 3, 'duration_nights' => 2,
            'date_mode' => 'both', 'status' => 'active', 'inclusions' => "Breakfast\r\nBoat",
            'pricings' => [['tier_name' => 'Quad', 'capacity' => 4, 'adult_price' => '300', 'promo_price' => '',
                'early_bird_price' => '', 'early_bird_until' => '', 'group_min' => '', 'group_discount_percent' => '']],
            'dates' => [$this->date(30), $this->date(60)],
        ], $extra);
    }

    private function date(int $days, array $extra = []): array
    {
        return array_replace(['depart_date' => today()->addDays($days)->toDateString(), 'return_date' => '',
            'seats_total' => 10, 'seats_booked' => 0, 'status' => 'open'], $extra);
    }

    private function package(array $extra = []): Package
    {
        $this->actingAs($this->hq)->post(route('manage.packages.store'), $this->form($extra))->assertSessionHasNoErrors()->assertRedirect();
        Notification::query()->delete();

        return Package::latest('id')->first();
    }

    private function save(Package $package, array $extra = []): void
    {
        $this->actingAs($this->hq)->put(route('manage.packages.update', $package), $this->form($extra))->assertSessionHasNoErrors()->assertRedirect();
    }

    private function titles(User $user): array
    {
        return Notification::where('user_id', $user->id)->orderBy('id')->pluck('title')->all();
    }

    private function submit(Package $package, ?User $actor = null, array $extra = []): Booking
    {
        $customer = Customer::create(['name' => 'Private Customer', 'agent_id' => $this->agent->id]);

        return app(BookingService::class)->create($extra + [
            'package_id' => $package->id, 'customer_id' => $customer->id, 'agent_id' => $this->agent->id,
            'travel_date' => today()->addDays(30)->toDateString(), 'adults' => 2,
        ], $actor ?? $this->agent);
    }

    // ---- Packages

    public function test_a_new_live_package_reaches_active_agents_by_push(): void
    {
        $off = User::factory()->create(['role' => 'agent', 'status' => 'inactive']);

        $this->actingAs($this->hq)->post(route('manage.packages.store'), $this->form())->assertSessionHasNoErrors();

        $this->assertSame(['New package: Mama Chalet'], $this->titles($this->agent));
        $this->assertSame(['New package: Mama Chalet'], $this->titles($this->other));
        $this->assertSame([], $this->titles($off));
        $this->assertStringContainsString('from RM 300.00', Notification::first()->body);
        Queue::assertPushed(SendPushNotification::class, 2);
    }

    public function test_a_draft_is_silent_until_it_goes_live(): void
    {
        $package = $this->package(['status' => 'draft']);
        $this->save($package, ['status' => 'draft', 'title' => 'Renamed']);
        $this->assertSame([], $this->titles($this->agent));

        $this->save($package);
        $this->assertSame(['New package: Mama Chalet'], $this->titles($this->agent));
    }

    public function test_an_update_says_what_changed(): void
    {
        $package = $this->package();
        $form = $this->form(['inclusions' => 'Breakfast, boat, free lunch']);
        $form['pricings'][0]['adult_price'] = '280';
        $this->save($package, $form);

        $this->assertSame(['Package updated: Mama Chalet'], $this->titles($this->agent));
        $this->assertSame('Changed: Prices, Inclusions.', Notification::first()->body);
    }

    public function test_saving_without_visible_changes_is_silent(): void
    {
        $package = $this->package();
        $package->update(['inclusions' => "Breakfast\nBoat"]);

        $this->save($package, ['featured' => '1', 'dates' => [$this->date(30, ['seats_booked' => 3]), $this->date(60)]]);

        $this->assertSame([], $this->titles($this->agent));
    }

    public function test_a_new_departure_counts_as_an_update(): void
    {
        $package = $this->package();
        $this->save($package, ['dates' => [$this->date(30), $this->date(60), $this->date(90)]]);

        $this->assertSame('Changed: Travel dates.', Notification::first()->body);
    }

    // ---- Availability

    public function test_closing_or_removing_dates_tells_agents_which_ones(): void
    {
        $package = $this->package();
        $this->save($package, ['dates' => [$this->date(30, ['status' => 'full'])]]);

        $this->assertSame(['Fully booked / unavailable: Mama Chalet'], $this->titles($this->agent));
        $this->assertSame(today()->addDays(30)->format('d M Y') . ', ' . today()->addDays(60)->format('d M Y')
            . ' can no longer be booked.', Notification::first()->body);
    }

    public function test_selling_the_last_seat_announces_the_date_once(): void
    {
        $date = $this->package()->dates()->first();

        $date->increment('seats_booked', 9);
        $this->assertSame([], $this->titles($this->agent));

        $date->increment('seats_booked', 1);
        $date->increment('seats_booked', 1);
        $this->assertSame(['Fully booked / unavailable: Mama Chalet'], $this->titles($this->agent));
    }

    public function test_confirming_a_booking_that_fills_the_departure_announces_it(): void
    {
        $package = $this->package();
        $date = $package->dates()->first();
        $date->update(['seats_total' => 2]);
        $booking = $this->submit($package, null, ['package_date_id' => $date->id]);

        app(BookingService::class)->confirm($booking, $this->hq);

        $this->assertContains('Fully booked / unavailable: Mama Chalet', $this->titles($this->other));
    }

    public function test_unlimited_and_past_departures_never_announce(): void
    {
        $package = $this->package();
        [$a, $b] = $package->dates()->get()->all();
        $a->update(['seats_total' => 0]);
        $a->increment('seats_booked', 50);
        $b->update(['depart_date' => today()->subDay()]);
        $b->update(['status' => 'full']);

        $this->assertSame([], $this->titles($this->agent));
    }

    // ---- Bookings

    public function test_hq_and_permitted_admins_hear_about_an_agents_booking(): void
    {
        $allowed = User::factory()->create(['role' => 'admin', 'status' => 'active', 'permissions' => ['bookings']]);
        $denied = User::factory()->create(['role' => 'admin', 'status' => 'active', 'permissions' => ['tickets']]);
        $package = $this->package();
        Queue::fake();

        $booking = $this->submit($package);

        $expected = ["New booking {$booking->booking_no} from Aina"];
        $this->assertSame($expected, $this->titles($this->hq));
        $this->assertSame($expected, $this->titles($allowed));
        $this->assertSame([], $this->titles($denied));
        // Shows on a lock screen, so it must not carry the customer's name.
        $this->assertStringNotContainsString('Private Customer', Notification::first()->body);
        Queue::assertPushed(SendPushNotification::class, 2);
    }

    public function test_drafts_and_staff_made_bookings_do_not_alert_hq(): void
    {
        $package = $this->package();
        $this->submit($package, null, ['status' => 'draft']);
        $this->submit($package, $this->hq);

        $this->assertSame([], $this->titles($this->hq));
    }

    public function test_the_agent_hears_when_hq_approves(): void
    {
        $booking = $this->submit($this->package());
        Notification::query()->delete();

        app(BookingService::class)->submitToProvider($booking, $this->hq);

        $this->assertSame(["Booking {$booking->booking_no} approved by HQ"], $this->titles($this->agent));
        $this->assertSame([], $this->titles($this->other));
    }

    // ---- Promotions

    public function test_a_promotion_broadcast_is_pushed_with_its_own_icon(): void
    {
        $this->actingAs($this->hq)->post(route('manage.broadcast.send'), [
            'audience' => 'agent', 'category' => 'promotion', 'title' => 'Free snorkelling',
        ])->assertSessionHas('ok');

        $this->assertSame(['Free snorkelling'], $this->titles($this->agent));
        $this->assertSame('promotion', Notification::first()->type);
        $this->assertSame('🎉', Notification::first()->icon);
        Queue::assertPushed(SendPushNotification::class, 2);
    }

    public function test_an_unknown_broadcast_type_is_rejected(): void
    {
        $this->actingAs($this->hq)->post(route('manage.broadcast.send'), [
            'audience' => 'agent', 'category' => 'spam', 'title' => 'x',
        ])->assertSessionHasErrors('category');
    }

    // ---- Achievements

    public function test_an_achievement_is_announced_once_to_the_agent_and_colleagues(): void
    {
        Achievement::create(['code' => 'first', 'name' => 'First Customer', 'criteria_type' => 'customers_count', 'criteria_value' => 1]);
        Customer::create(['name' => 'C', 'agent_id' => $this->agent->id]);

        app(GamificationService::class)->evaluateAchievements($this->agent);
        app(GamificationService::class)->evaluateAchievements($this->agent);

        $this->assertSame(['Achievement unlocked: First Customer'], $this->titles($this->agent));
        $this->assertSame(['Aina unlocked "First Customer"'], $this->titles($this->other));
    }

    // ---- Staff devices

    public function test_staff_can_register_a_device_and_others_cannot_use_the_staff_endpoint(): void
    {
        $device = ['endpoint' => 'https://push.example/hq', 'keys' => ['p256dh' => 'k', 'auth' => 'a']];

        $this->actingAs($this->agent)->postJson(route('staff.push.subscribe'), $device)->assertForbidden();
        $this->actingAs($this->hq)->postJson(route('staff.push.subscribe'), $device)->assertOk();

        $this->assertSame($this->hq->id, PushSubscription::sole()->user_id);
    }

    public function test_staff_pages_offer_push_but_the_provider_portal_does_not(): void
    {
        $this->actingAs($this->hq)->get(route('manage.broadcast.create'))->assertOk()
            ->assertSee(json_encode(route('staff.push.subscribe')), false)
            ->assertSee('manifest-staff.webmanifest');

        $provider = User::factory()->create(['role' => 'provider', 'status' => 'active']);
        $this->actingAs($provider)->get(route('provider.dashboard'))->assertOk()
            ->assertDontSee('manifest-staff.webmanifest');
    }

    public function test_suspended_staff_are_not_pushed(): void
    {
        $this->hq->update(['status' => 'inactive']);

        $this->assertFalse($this->hq->receivesPush());
        $this->assertTrue($this->agent->receivesPush());
    }
}
