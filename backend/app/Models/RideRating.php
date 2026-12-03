<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideRating extends Model
{
    protected $fillable = ['ride_id', 'rater_id', 'ratee_id', 'stars', 'comment'];

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }
}
