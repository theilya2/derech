<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One phone's Expo push token for one of the two apps. */
class PushToken extends Model
{
    public const APPS = ['passenger', 'driver'];

    protected $fillable = ['user_id', 'app', 'token', 'last_seen_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
