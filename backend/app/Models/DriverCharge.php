<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line in a driver's account with the platform, in agorot (+ owed, − paid). */
class DriverCharge extends Model
{
    public const TYPES = [
        'subscription' => 'מנוי חודשי',
        'commission' => 'עמלה על נסיעה',
        'payment' => 'תשלום',
        'adjustment' => 'תיקון ידני',
    ];

    protected $fillable = ['driver_id', 'type', 'amount', 'ride_id', 'period', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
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
