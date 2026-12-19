<?php

namespace App\Services\Rides;

use App\Enums\DriverStatus;
use App\Enums\RideStatus;
use App\Events\RideUpdated;
use App\Models\AdminAlert;
use App\Models\Ride;
use App\Models\Setting;
use App\Services\Push\Push;

/**
 * Drivers who break the agreement with a passenger get a warning; enough
 * warnings suspend the account. Every warning and suspension shows up as an
 * alert in the admin panel. The numbers are admin settings.
 *
 * A warning is given when a chosen driver:
 *  - cancels more than `breach_cancel_after_min` minutes after being chosen
 *    (for a booked ride: within `schedule_lock_hours` of its time), or
 *  - hasn't marked "arrived" `breach_late_min` minutes after the agreed time
 *    (the ride is then cancelled so the passenger can book again).
 */
class DriverBreach
{
    public static function cancelAfterMin(): int
    {
        return (int) Setting::get('breach_cancel_after_min', 20);
    }

    public static function lateMin(): int
    {
        return (int) Setting::get('breach_late_min', 20);
    }

    public static function warningsToSuspend(): int
    {
        return max(1, (int) Setting::get('breach_warnings_to_suspend', 2));
    }

    public static function scheduleLockHours(): int
    {
        return (int) Setting::get('schedule_lock_hours', 6);
    }

    /** Does a driver cancelling this ride now count as breaking the agreement? */
    public function cancelIsBreach(Ride $ride): bool
    {
        if ($ride->agreed_fare === null) {
            return false; // not a ride the passenger picked this driver for
        }
        if ($ride->scheduled_at) {
            return now()->gte($ride->scheduled_at->copy()->subHours(self::scheduleLockHours()));
        }

        return $ride->accepted_at && $ride->accepted_at->lt(now()->subMinutes(self::cancelAfterMin()));
    }

    public function warn(Ride $ride, string $reason): void
    {
        $driver = $ride->driver;
        if (! $driver) {
            return;
        }

        $driver->increment('warnings_count');
        $driver->refresh();
        $name = "{$driver->user?->name} ({$driver->user?->phone})";
        $where = "נסיעה #{$ride->id}".($ride->pickup_address ? " מ{$ride->pickup_address}" : '');
        $limit = self::warningsToSuspend();

        if ($driver->warnings_count >= $limit) {
            $driver->forceFill([
                'status' => DriverStatus::Suspended,
                'is_online' => false,
                'admin_note' => "החשבון הושעה אוטומטית אחרי {$driver->warnings_count} אזהרות. האחרונה: {$reason}. לבירור פנו להנהלה.",
            ])->save();

            app(Push::class)->toDriver($driver->user, [
                'title' => 'החשבון הושעה',
                'body' => "אחרי {$driver->warnings_count} אזהרות החשבון הושעה. לבירור פנו להנהלה.",
                'data' => ['screen' => 'driver'],
                'channel' => Push::CHANNEL_ACCOUNT,
            ]);

            AdminAlert::create([
                'type' => 'driver_suspended',
                'title' => "נהג הושעה: {$name}",
                'body' => "{$driver->warnings_count} אזהרות. האחרונה: {$reason}. {$where}.",
                'driver_id' => $driver->id,
                'ride_id' => $ride->id,
            ]);

            return;
        }

        app(Push::class)->toDriver($driver->user, [
            'title' => "אזהרה {$driver->warnings_count} מתוך {$limit}",
            'body' => "{$reason}. אחרי {$limit} אזהרות החשבון מושעה.",
            'data' => ['screen' => 'driver'],
            'channel' => Push::CHANNEL_ACCOUNT,
        ]);

        AdminAlert::create([
            'type' => 'driver_warning',
            'title' => "אזהרה {$driver->warnings_count} מתוך {$limit}: {$name}",
            'body' => "{$reason}. {$where}.",
            'driver_id' => $driver->id,
            'ride_id' => $ride->id,
        ]);
    }

    /** Chosen drivers who haven't marked "arrived" in time: warn and cancel. Returns how many. */
    public function sweepLate(): int
    {
        $rides = Ride::where('status', RideStatus::Accepted->value)
            ->whereNotNull('arrive_by')
            ->where('arrive_by', '<', now()->subMinutes(self::lateMin()))
            ->with('driver.user')
            ->get();

        foreach ($rides as $ride) {
            $ride->forceFill([
                'status' => RideStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => 'driver',
                'cancel_reason' => 'הנהג לא הגיע בזמן',
            ])->save();
            RideUpdated::dispatch($ride);
            $this->warn($ride, 'לא סימן "הגעתי" '.self::lateMin().' דקות אחרי הזמן שסוכם');
        }

        return $rides->count();
    }

    /** Booked rides whose time is near: they become live rides for the driver. */
    public function startScheduled(): int
    {
        $rides = Ride::where('status', RideStatus::Scheduled->value)
            ->where('scheduled_at', '<=', now()->addMinutes(30))
            ->get();

        foreach ($rides as $ride) {
            $ride->forceFill(['status' => RideStatus::Accepted])->save();
            RideUpdated::dispatch($ride);
        }

        return $rides->count();
    }
}
