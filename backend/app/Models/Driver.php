<?php

namespace App\Models;

use App\Enums\DriverStatus;
use App\Enums\DriverType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Driver extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'type', 'status', 'id_number', 'license_number', 'license_issued_at',
        'taxi_license_number', 'vehicle_make', 'vehicle_model', 'vehicle_color', 'vehicle_year',
        'plate_number', 'insurance_expires_at', 'admin_note', 'license_front_path', 'license_back_path',
    ];

    protected static function booted(): void
    {
        // Every non-taxi driver gets a permanent number, whichever way the record is saved.
        // It is given once and kept, even if the driver later becomes a licensed taxi.
        static::saving(function (Driver $driver) {
            if ($driver->type === DriverType::Private && $driver->driver_number === null) {
                $driver->driver_number = self::newDriverNumber();
            }
        });
    }

    /** Random rather than sequential, so a misheard digit rarely matches another driver. */
    private static function newDriverNumber(): string
    {
        do {
            $number = (string) random_int(100000, 999999);
        } while (self::where('driver_number', $number)->exists());

        return $number;
    }

    protected function casts(): array
    {
        return [
            'type' => DriverType::class,
            'status' => DriverStatus::class,
            'is_online' => 'boolean',
            'lat' => 'float',
            'lng' => 'float',
            'license_issued_at' => 'date',
            'insurance_expires_at' => 'date',
            'location_updated_at' => 'datetime',
            'warnings_count' => 'integer',
            'ride_radius_km' => 'float',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(DriverCharge::class);
    }

    /** What the driver owes the platform, in agorot (negative = credit). */
    public function balance(): int
    {
        return (int) $this->charges()->sum('amount');
    }

    public function activeRide(): ?Ride
    {
        return $this->rides()->activeNow()->latest('id')->first();
    }

    public function isApproved(): bool
    {
        return $this->status === DriverStatus::Approved;
    }

    /** Online, approved drivers whose location is fresh enough to dispatch. */
    public function scopeDispatchable(Builder $query): Builder
    {
        $types = [DriverType::Taxi->value];
        if (Setting::get('private_drivers_enabled', false)) {
            $types[] = DriverType::Private->value;
        }

        return $query->where('is_online', true)
            ->where('status', DriverStatus::Approved->value)
            ->whereIn('type', $types)
            ->whereNotNull('lat')
            ->where('location_updated_at', '>=', now()->subSeconds((int) config('rides.location_stale_after_s')))
            ->whereDoesntHave('rides', fn ($q) => $q->whereIn('status', Ride::ACTIVE_STATUSES));
    }
}
