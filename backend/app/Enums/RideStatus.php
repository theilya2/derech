<?php

namespace App\Enums;

enum RideStatus: string
{
    case Searching = 'searching';
    // A booked future ride with its driver chosen; becomes Accepted shortly before the time.
    case Scheduled = 'scheduled';
    case Accepted = 'accepted';
    case Arrived = 'arrived';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoDriver = 'no_driver';

    public function isActive(): bool
    {
        return in_array($this, [self::Searching, self::Accepted, self::Arrived, self::InProgress], true);
    }

    /** Statuses a driver may move the ride to from this one. */
    public function nextForDriver(): ?self
    {
        return match ($this) {
            self::Accepted => self::Arrived,
            self::Arrived => self::InProgress,
            self::InProgress => self::Completed,
            default => null,
        };
    }
}
