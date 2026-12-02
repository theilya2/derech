<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\RideStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ride extends Model
{
    use HasFactory;

    public const ACTIVE_STATUSES = ['searching', 'accepted', 'arrived', 'in_progress'];

    protected $fillable = [
        'passenger_id', 'pickup_lat', 'pickup_lng', 'pickup_address',
        'dropoff_lat', 'dropoff_lng', 'dropoff_address',
        'estimated_distance_m', 'estimated_duration_s', 'estimated_fare', 'payment_method',
    ];

    protected $attributes = [
        'status' => 'searching',
    ];

    protected function casts(): array
    {
        return [
            'status' => RideStatus::class,
            'payment_method' => PaymentMethod::class,
            'pickup_lat' => 'float',
            'pickup_lng' => 'float',
            'dropoff_lat' => 'float',
            'dropoff_lng' => 'float',
            'declined_driver_ids' => 'array',
            'offer_expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'arrived_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'passenger_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function offeredDriver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'offered_driver_id');
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(RideRating::class);
    }
}
