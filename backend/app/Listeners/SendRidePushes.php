<?php

namespace App\Listeners;

use App\Enums\RideStatus;
use App\Events\RideBidRequested;
use App\Events\RideBidsChanged;
use App\Events\RideOffered;
use App\Events\RideUpdated;
use App\Models\Ride;
use App\Services\Bidding\Bidding;
use App\Services\Push\Push;
use Illuminate\Support\Facades\Cache;

/**
 * Turns ride events into phone notifications, so drivers and passengers hear
 * about them with the app closed. The apps hide them while they are open,
 * because the screen already shows the change.
 */
class SendRidePushes
{
    public function __construct(private Push $push) {}

    public function bidRequested(RideBidRequested $event): void
    {
        $ride = $event->ride;
        $from = $this->from($ride);

        if ($ride->scheduled_at) {
            $this->push->toDriver($event->driver->user, [
                'title' => 'נסיעה מוזמנת חדשה',
                'body' => $this->when($ride).' '.$from.'. אפשר להציע מחיר.',
                'data' => ['screen' => 'driver', 'ride_id' => $ride->id],
                'channel' => Push::CHANNEL_SCHEDULED,
            ]);

            return;
        }

        $this->push->toDriver($event->driver->user, [
            'title' => 'בקשת נסיעה חדשה',
            'body' => $from.'. אפשר להציע מחיר עכשיו.',
            'data' => ['screen' => 'driver', 'ride_id' => $ride->id],
            'channel' => Push::CHANNEL_REQUESTS,
            'ttl' => Bidding::windowS(),
        ]);
    }

    public function offered(RideOffered $event): void
    {
        $ride = $event->ride;
        $seconds = $ride->offer_expires_at ? max(1, (int) now()->diffInSeconds($ride->offer_expires_at, false)) : (int) config('rides.offer_timeout_s');

        $this->push->toDriver($event->driver->user, [
            'title' => 'נסיעה חדשה בשבילך',
            'body' => $this->from($ride).". יש {$seconds} שניות לאשר.",
            'data' => ['screen' => 'driver', 'ride_id' => $ride->id],
            'channel' => Push::CHANNEL_REQUESTS,
            'ttl' => $seconds,
        ]);
    }

    public function bidsChanged(RideBidsChanged $event): void
    {
        $ride = $event->ride;
        // Several drivers can bid within seconds: one notification is enough.
        if (! Cache::add("push:ride:{$ride->id}:bids", 1, now()->addSeconds(20))) {
            return;
        }

        $this->push->toPassenger($ride->passenger, [
            'title' => 'הצעת מחיר חדשה',
            'body' => 'נהג הציע מחיר לנסיעה שלך. כדאי לבחור לפני שהזמן נגמר.',
            'data' => ['screen' => 'ride', 'ride_id' => $ride->id],
        ]);
    }

    public function updated(RideUpdated $event): void
    {
        $ride = $event->ride->loadMissing(['passenger', 'driver.user']);
        $status = $ride->status;

        // RideUpdated also fires for small changes: notify once per status.
        if (! Cache::add("push:ride:{$ride->id}:{$status->value}", 1, now()->addDays(2))) {
            return;
        }

        $passenger = $ride->passenger;
        $driver = $ride->driver?->user;
        $driverName = $driver?->name ?: 'הנהג';
        $toRide = ['screen' => 'ride', 'ride_id' => $ride->id];
        $toDriverRide = ['screen' => 'driver-ride', 'ride_id' => $ride->id];

        switch ($status) {
            case RideStatus::Scheduled:
                // The passenger picked this driver's offer for a booked ride.
                $this->push->toDriver($driver, [
                    'title' => 'הנוסע בחר בהצעה שלך',
                    'body' => 'נסיעה מוזמנת '.$this->when($ride).' '.$this->from($ride).'.',
                    'data' => ['screen' => 'driver', 'ride_id' => $ride->id],
                ]);
                break;

            case RideStatus::Accepted:
                if ($ride->scheduled_at) {
                    // A booked ride starts about 30 minutes before pickup.
                    $this->push->toDriver($driver, [
                        'title' => 'נסיעה מוזמנת מתחילה',
                        'body' => 'איסוף '.$this->when($ride).' '.$this->from($ride).'. הגיע הזמן לצאת.',
                        'data' => $toDriverRide,
                        'channel' => Push::CHANNEL_REQUESTS,
                    ]);
                    $this->push->toPassenger($passenger, [
                        'title' => 'הנסיעה שלך מתקרבת',
                        'body' => "איסוף {$this->when($ride)} עם {$driverName}.",
                        'data' => $toRide,
                    ]);
                    break;
                }
                if ($ride->agreed_fare !== null) {
                    // Price offers: the passenger chose this driver.
                    $this->push->toDriver($driver, [
                        'title' => 'הנוסע בחר בך',
                        'body' => 'סעו לאיסוף '.$this->from($ride).'.',
                        'data' => $toDriverRide,
                        'channel' => Push::CHANNEL_REQUESTS,
                    ]);
                }
                $this->push->toPassenger($passenger, [
                    'title' => 'נמצא נהג',
                    'body' => "{$driverName} בדרך לנקודת האיסוף.",
                    'data' => $toRide,
                ]);
                break;

            case RideStatus::Arrived:
                $this->push->toPassenger($passenger, [
                    'title' => 'הנהג הגיע',
                    'body' => "{$driverName} מחכה בנקודת האיסוף.",
                    'data' => $toRide,
                ]);
                break;

            case RideStatus::Completed:
                $this->push->toPassenger($passenger, [
                    'title' => 'הנסיעה הסתיימה',
                    'body' => 'תודה שנסעתם עם דרך. אפשר לדרג את הנסיעה.',
                    'data' => $toRide,
                ]);
                break;

            case RideStatus::NoDriver:
                $this->push->toPassenger($passenger, [
                    'title' => 'לא נמצא נהג',
                    'body' => 'אף נהג לא היה פנוי הפעם. אפשר לנסות שוב.',
                    'data' => $toRide,
                ]);
                break;

            case RideStatus::Cancelled:
                if ($ride->cancelled_by !== 'passenger') {
                    $this->push->toPassenger($passenger, [
                        'title' => 'הנסיעה בוטלה',
                        'body' => 'הנהג לא יוכל להגיע. אפשר להזמין נסיעה חדשה.',
                        'data' => $toRide,
                    ]);
                }
                if ($ride->cancelled_by !== 'driver') {
                    $this->push->toDriver($driver, [
                        'title' => 'הנוסע ביטל את הנסיעה',
                        'body' => 'הנסיעה '.$this->from($ride).' בוטלה.',
                        'data' => ['screen' => 'driver'],
                    ]);
                }
                break;

            default:
                break;
        }
    }

    private function from(Ride $ride): string
    {
        return $ride->pickup_address ? "מ{$ride->pickup_address}" : 'מנוסע קרוב';
    }

    private function when(Ride $ride): string
    {
        $at = $ride->scheduled_at?->copy()->timezone('Asia/Jerusalem');
        if (! $at) {
            return 'עכשיו';
        }
        $today = now('Asia/Jerusalem');
        $day = match (true) {
            $at->isSameDay($today) => 'היום',
            $at->isSameDay($today->copy()->addDay()) => 'מחר',
            default => $at->format('d/m'),
        };

        return "{$day} ב-{$at->format('H:i')}";
    }
}
