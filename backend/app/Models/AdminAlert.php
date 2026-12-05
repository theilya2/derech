<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something the admin should look at, shown in the admin panel. */
class AdminAlert extends Model
{
    protected $fillable = ['type', 'title', 'body', 'driver_id', 'ride_id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }
}
