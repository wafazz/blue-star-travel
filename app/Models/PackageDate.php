<?php

namespace App\Models;

use App\Services\AgentAnnouncementService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackageDate extends Model
{
    protected $guarded = [];

    protected $casts = [
        'depart_date' => 'date',
        'return_date' => 'date',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /** Tell agents the moment a departure sells out, whichever flow took the last seat. */
    protected static function booted(): void
    {
        static::updated(function (self $date) {
            $was = (new self)->forceFill($date->getOriginal());
            if (! $was->isBookable() || $date->isBookable()) {
                return;
            }

            $package = $date->package()->first();
            if ($package?->status !== 'active' || ! $date->depart_date || $date->depart_date->lt(today())) {
                return;
            }

            // Another departure the same day may still have room.
            $day = $date->depart_date->toDateString();
            if ($package->dates()->whereDate('depart_date', $day)->get()->contains->isBookable()) {
                return;
            }

            app(AgentAnnouncementService::class)->datesUnavailable($package, collect([$day]));
        });
    }

    /** Whether any booking, postponement or amendment request points at this departure. */
    public function isReferenced(): bool
    {
        return Booking::where('package_date_id', $this->id)->exists()
            || BookingPostponement::where('package_date_id', $this->id)->exists()
            || BookingAmendment::where('requested_package_date_id', $this->id)->exists();
    }

    /** seats_total 0 means unlimited. */
    public function isBookable(): bool
    {
        return $this->status === 'open' && ((int) $this->seats_total === 0 || $this->seatsAvailable() > 0);
    }

    public function seatsAvailable(): int
    {
        return max(0, (int) $this->seats_total - (int) $this->seats_booked);
    }
}
