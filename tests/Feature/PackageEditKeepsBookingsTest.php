<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\PackageDate;
use App\Models\PackagePricing;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Saving a package must not unlink the bookings already made on its dates and room types. */
class PackageEditKeepsBookingsTest extends TestCase
{
    use RefreshDatabase;

    private User $hq;
    private User $agent;
    private Package $package;
    private Booking $booking;
    private PackageDate $date;
    private PackagePricing $tier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hq = User::factory()->create(['role' => 'hq', 'status' => 'active']);
        $this->agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);

        $this->actingAs($this->hq)->post(route('manage.packages.store'), $this->form())->assertRedirect();
        $this->package = Package::sole();
        $this->date = $this->package->dates()->orderBy('depart_date')->first();
        $this->tier = $this->package->pricings()->sole();

        $customer = Customer::create(['name' => 'C', 'agent_id' => $this->agent->id]);
        $this->booking = app(BookingService::class)->create([
            'package_id' => $this->package->id, 'package_date_id' => $this->date->id, 'customer_id' => $customer->id,
            'rooms' => [['package_pricing_id' => $this->tier->id, 'adults' => 4]],
        ], $this->agent);
        app(BookingService::class)->confirm($this->booking, $this->hq);
        Notification::query()->delete();
    }

    private function form(array $extra = []): array
    {
        return array_replace([
            'title' => 'Mama Chalet', 'category' => 'domestic', 'duration_days' => 3, 'duration_nights' => 2,
            'date_mode' => 'fixed', 'status' => 'active',
            'pricings' => [$this->tierRow()], 'dates' => [$this->dateRow(30), $this->dateRow(60)],
        ], $extra);
    }

    private function tierRow(array $extra = []): array
    {
        return $extra + ['tier_name' => 'Quad', 'capacity' => 4, 'adult_price' => '300', 'promo_price' => '',
            'early_bird_price' => '', 'early_bird_until' => '', 'group_min' => '', 'group_discount_percent' => ''];
    }

    private function dateRow(int $days, array $extra = []): array
    {
        return $extra + ['depart_date' => today()->addDays($days)->toDateString(), 'return_date' => '',
            'seats_total' => 10, 'seats_booked' => 0, 'status' => 'open'];
    }

    private function save(array $extra = []): void
    {
        $this->actingAs($this->hq)->put(route('manage.packages.update', $this->package), $this->form($extra))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->booking->refresh();
    }

    public function test_a_plain_save_keeps_the_departure_and_room_type_linked(): void
    {
        $this->save();

        $this->assertSame($this->date->id, $this->booking->package_date_id);
        $this->assertSame($this->tier->id, $this->booking->package_pricing_id);
        $this->assertSame($this->tier->id, $this->booking->rooms()->sole()->package_pricing_id);
        $this->assertSame(2, $this->package->dates()->count());
        $this->assertSame(1, $this->package->pricings()->count());
    }

    public function test_editing_a_row_by_id_updates_it_in_place(): void
    {
        $this->save([
            'pricings' => [$this->tierRow(['id' => $this->tier->id, 'tier_name' => 'Quad Seaview', 'adult_price' => '350'])],
            'dates'    => [$this->dateRow(31, ['id' => $this->date->id]), $this->dateRow(60)],
        ]);

        $this->assertSame($this->date->id, $this->booking->package_date_id);
        $this->assertTrue($this->date->refresh()->depart_date->isSameDay(today()->addDays(31)));
        $this->assertSame('Quad Seaview', $this->tier->refresh()->tier_name);
        $this->assertSame(2, $this->package->dates()->count());
    }

    public function test_cancelling_after_a_package_save_still_frees_the_seats(): void
    {
        $this->save(['dates' => [$this->dateRow(30, ['seats_booked' => 4]), $this->dateRow(60)]]);

        app(BookingService::class)->cancel($this->booking->fresh(), $this->hq);

        $this->assertSame(0, (int) $this->date->refresh()->seats_booked);
    }

    public function test_removing_a_booked_departure_closes_it_and_an_unused_one_is_deleted(): void
    {
        $this->save(['dates' => [$this->dateRow(90)]]);

        $this->assertSame($this->date->id, $this->booking->package_date_id);
        $this->assertSame('closed', $this->date->refresh()->status);
        $this->assertSame(2, $this->package->dates()->count());
    }

    public function test_switching_to_open_dates_keeps_booked_departures_closed(): void
    {
        $this->save(['date_mode' => 'open']);

        $this->assertSame($this->date->id, $this->booking->package_date_id);
        $this->assertSame('closed', $this->package->dates()->sole()->status);
    }

    public function test_a_row_id_from_another_package_is_never_touched(): void
    {
        $other = Package::create(['code' => 'X', 'title' => 'X', 'slug' => 'x', 'category' => 'domestic', 'status' => 'active', 'duration_nights' => 1]);
        $foreign = $other->dates()->create(['depart_date' => today()->addDays(5), 'seats_total' => 7]);

        $this->save(['dates' => [$this->dateRow(30), $this->dateRow(45, ['id' => $foreign->id])]]);

        $this->assertSame($other->id, $foreign->refresh()->package_id);
        $this->assertSame(7, (int) $foreign->seats_total);
    }

    public function test_closing_a_date_in_the_form_is_announced_once(): void
    {
        $this->save(['dates' => [$this->dateRow(30, ['status' => 'full']), $this->dateRow(60)]]);

        $this->assertSame(1, Notification::where('user_id', $this->agent->id)->where('type', 'availability')->count());
    }

    public function test_the_form_posts_row_ids(): void
    {
        $this->actingAs($this->hq)->get(route('manage.packages.edit', $this->package))->assertOk()
            ->assertSee('name="dates[0][id]" value="' . $this->date->id . '"', false)
            ->assertSee('name="pricings[0][id]" value="' . $this->tier->id . '"', false);
    }
}
