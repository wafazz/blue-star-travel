<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'title',
        'address',
        'role',
        'referrer_id',
        'agent_code',
        'agent_tier',
        'permissions',
        'status',
        'avatar',
        'password',
    ];

    const ROLE_HOME = [
        'super_admin' => 'hq.dashboard',
        'hq'          => 'hq.dashboard',
        'admin'       => 'admin.dashboard',
        'agent'       => 'agent.dashboard',
        'customer'    => 'customer.dashboard',
        'provider'    => 'provider.dashboard',
    ];

    // Agent rank levels (ordered lowest → highest).
    const TIERS = [
        'agent'            => 'Agent',
        'assistant_mentor' => 'Assistant Mentor',
        'mentor'           => 'Mentor',
    ];

    const TIER_ICONS = [
        'agent'            => '🎖️',
        'assistant_mentor' => '⭐',
        'mentor'           => '💎',
    ];

    public function tierLabel(): string
    {
        return self::TIERS[$this->agent_tier] ?? ucfirst((string) $this->agent_tier);
    }

    public static function tierLabelFor(?string $tier): string
    {
        return self::TIERS[$tier] ?? ucfirst((string) $tier);
    }

    public function provider()
    {
        return $this->hasOne(Provider::class);
    }

    public function referrer()
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function referrals()
    {
        return $this->hasMany(User::class, 'referrer_id');
    }

    public function wallet()
    {
        return $this->hasOne(Wallet::class);
    }

    public function commissions()
    {
        return $this->hasMany(Commission::class, 'earner_id')->latest();
    }

    public function withdrawals()
    {
        return $this->hasMany(Withdrawal::class)->latest();
    }

    public function agentBookings()
    {
        return $this->hasMany(Booking::class, 'agent_id');
    }

    public function streak()
    {
        return $this->hasOne(Streak::class);
    }

    public function checkins()
    {
        return $this->hasMany(Checkin::class);
    }

    public function pointTransactions()
    {
        return $this->hasMany(PointTransaction::class)->latest();
    }

    public function achievements()
    {
        return $this->belongsToMany(Achievement::class, 'agent_achievements')
            ->withPivot('unlocked_at')->withTimestamps();
    }

    public function redemptions()
    {
        return $this->hasMany(Redemption::class)->latest();
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class)->latest();
    }

    public function pushSubscriptions()
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class)->latest();
    }

    public function customerProfile()
    {
        return $this->hasOne(Customer::class);
    }

    public function unreadNotificationsCount(): int
    {
        return $this->notifications()->whereNull('read_at')->count();
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['super_admin', 'hq', 'admin']);
    }

    /** Device push goes to the sales force and HQ. Customers and providers are inbox-only. */
    public function receivesPush(): bool
    {
        return $this->status === 'active' && ($this->hasRole('agent') || $this->isStaff());
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function homeRoute(): string
    {
        return self::ROLE_HOME[$this->role] ?? 'login';
    }

    /**
     * Next free agent code, BT-AG001 upwards. Reads the highest numeric suffix
     * rather than counting rows, so deleted agents never hand a code out twice.
     */
    public static function nextAgentCode(): string
    {
        $codes = static::where('agent_code', 'like', 'BT-AG%')->pluck('agent_code');
        $max = 0;
        foreach ($codes as $code) {
            $n = (int) substr((string) $code, 5);
            $max = $n > $max ? $n : $max;
        }

        return 'BT-AG' . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $a = isset($parts[0][0]) ? $parts[0][0] : '';
        $b = isset($parts[1][0]) ? $parts[1][0] : '';
        return strtoupper($a . $b) ?: 'U';
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
        ];
    }

    /** Can this user access a back-office section? super_admin & hq → everything; admin → granted set only. */
    public function hasAccess(string $ability): bool
    {
        if (in_array($this->role, ['super_admin', 'hq'], true)) {
            return true;
        }
        if ($this->role !== 'admin') {
            return false;
        }

        return in_array($ability, $this->permissions ?? [], true);
    }
}
