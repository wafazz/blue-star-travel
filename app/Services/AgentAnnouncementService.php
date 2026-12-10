<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * News that goes out to the whole sales force: package launches and changes, sold-out
 * dates, and colleagues' achievements. Delivery (inbox + device push) is
 * NotificationService's job; this class decides what is worth announcing and how it reads.
 */
class AgentAnnouncementService
{
    public function __construct(private NotificationService $notifications) {}

    // ---- Packages --------------------------------------------------------

    /** What agents can see of a package, taken before and after a save to find what changed. */
    public function snapshot(Package $package): array
    {
        $package = $package->fresh(['pricings', 'dates']);

        $upcoming = $package->dates->toBase()->filter(fn ($d) => $d->depart_date && $d->depart_date->gte(today()));

        return [
            'active'   => $package->status === 'active',
            'has_departures' => $package->date_mode !== 'open',
            'bookable' => $upcoming->filter->isBookable()->map(fn ($d) => $d->depart_date->toDateString())->unique()->values(),
            'details'  => [
                'Name'        => $this->text($package->title),
                'Destination' => $this->text($package->destination),
                'Duration'    => [(int) $package->duration_days, (int) $package->duration_nights, $package->date_mode],
                'Prices'      => $package->pricings->sortBy('id')->map(fn ($p) => [
                    $this->text($p->tier_name), (int) $p->capacity,
                    (float) $p->adult_price, (float) $p->child_price, (float) $p->senior_price, (float) $p->infant_price,
                    (float) $p->promo_price, (float) $p->early_bird_price, $p->early_bird_until?->toDateString(),
                    (int) $p->group_min, (float) $p->group_discount_percent,
                ])->values()->all(),
                'Inclusions'  => [$this->text($package->inclusions), $this->text($package->exclusions)],
                'Itinerary'   => $this->text($package->itinerary),
                'Description' => [$this->text($package->summary), $this->text($package->description)],
                'Terms'       => [$this->text($package->terms), $package->cancellationFeePerPack()],
                'Photos'      => [$package->cover_image, $package->gallery ?? []],
            ],
        ];
    }

    public function packagePublished(Package $package): void
    {
        $this->toAgents('package', "New package: {$package->title}",
            implode(' · ', array_filter([
                $package->destination,
                "{$package->duration_days}D{$package->duration_nights}N",
                $package->fromPrice() > 0 ? 'from RM ' . number_format($package->fromPrice(), 2) : null,
            ])),
            route('agent.bookings.create'));
    }

    /**
     * Announce whatever a save changed. Silent for packages agents cannot sell, and for
     * saves that touch nothing they can see (seat counts, commission, featured flag).
     */
    public function packageSaved(Package $package, array $before): void
    {
        $after = $this->snapshot($package);
        $package = $package->fresh();

        if (! $after['active']) {
            return;
        }
        if (! $before['active']) {
            $this->packagePublished($package);

            return;
        }

        $changed = array_keys(array_filter($after['details'], fn ($v, $k) => $v !== $before['details'][$k], ARRAY_FILTER_USE_BOTH));
        if ($after['bookable']->diff($before['bookable'])->isNotEmpty()) {
            $changed[] = 'Travel dates';
        }
        if ($changed) {
            $this->toAgents('package', "Package updated: {$package->title}",
                'Changed: ' . implode(', ', $changed) . '.', route('agent.bookings.create'));
        }

        // Switching to open dates drops every departure without making any date unavailable.
        if ($after['has_departures']) {
            $this->datesUnavailable($package, $before['bookable']->diff($after['bookable']));
        }
    }

    /** @param Collection<int, string> $dates departure dates (Y-m-d) that can no longer be booked */
    public function datesUnavailable(Package $package, Collection $dates): void
    {
        if ($dates->isEmpty()) {
            return;
        }

        $this->toAgents('availability', "Fully booked / unavailable: {$package->title}",
            $dates->sort()->map(fn ($d) => Carbon::parse($d)->format('d M Y'))->implode(', ')
                . ' can no longer be booked.',
            route('agent.bookings.create'));
    }

    // ---- Achievements ----------------------------------------------------

    public function achievementUnlocked(User $agent, Achievement $achievement): void
    {
        if (! $agent->hasRole('agent')) {
            return;
        }

        $this->notifications->notify($agent, 'achievement', "Achievement unlocked: {$achievement->name}",
            $achievement->description, route('agent.dashboard'));
        $this->toAgents('achievement', "{$agent->name} unlocked \"{$achievement->name}\"",
            'Congratulate your fellow agent!', route('agent.dashboard'), $agent);
    }

    /** Colleagues only — the agent's own message comes from TierService. */
    public function rankUp(User $agent, string $tierLabel): void
    {
        $this->toAgents('achievement', "{$agent->name} is now {$tierLabel}",
            'Congratulate your fellow agent on the promotion!', route('agent.dashboard'), $agent);
    }

    // ----------------------------------------------------------------------

    private function toAgents(string $type, string $title, ?string $body, string $url, ?User $except = null): void
    {
        $agents = User::where('role', 'agent')->where('status', 'active')
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->get();

        $this->notifications->notifyMany($agents, $type, mb_strimwidth($title, 0, 250, '…'), $body, $url);
    }

    /** Browsers post textareas as CRLF, so an untouched field must not read as a change. */
    private function text(?string $value): string
    {
        return trim(str_replace("\r\n", "\n", (string) $value));
    }
}
