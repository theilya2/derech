<?php

namespace App\Services\Billing;

use App\Enums\DriverStatus;
use App\Models\AdminAlert;
use App\Models\Driver;
use App\Models\DriverCharge;
use App\Models\Ride;
use App\Models\Setting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * What drivers pay the platform: a monthly subscription and a percentage of
 * each completed ride. Passengers pay drivers directly (cash or Bit), so the
 * platform can't take its share automatically: each driver has an account
 * (driver_charges) that grows with charges, and the admin records payments.
 *
 * Everything is an admin setting and billing is OFF by default. While off,
 * nothing is charged and nobody is blocked.
 *
 *  - Commission is charged when a ride is completed, on its final price.
 *  - The subscription is charged on the 1st of each month to drivers approved
 *    before that month, starting with the first month that began after
 *    billing was switched on (so switching on mid-month charges nothing
 *    until the next 1st).
 *  - Above the debt limit (0 = no limit) the driver is taken offline and
 *    can't go online or offer prices until they pay.
 */
class DriverBilling
{
    public static function enabled(): bool
    {
        return (bool) Setting::get('driver_billing_enabled', false);
    }

    /** Monthly subscription, agorot. */
    public static function subscription(): int
    {
        return max(0, (int) Setting::get('driver_subscription', 0));
    }

    /** Commission per ride, percent of the final price. */
    public static function commissionPercent(): float
    {
        return min(100, max(0, (float) Setting::get('driver_commission_percent', 0)));
    }

    /** Debt above which the driver is blocked, agorot. 0 = never block. */
    public static function debtLimit(): int
    {
        return max(0, (int) Setting::get('driver_debt_limit', 0));
    }

    /** How drivers pay the platform, shown in the driver app. */
    public static function payInstructions(): string
    {
        return (string) Setting::get('driver_pay_instructions', '');
    }

    public static function enabledSince(): ?Carbon
    {
        $at = Setting::get('driver_billing_enabled_at');

        return $at ? Carbon::parse($at) : null;
    }

    /** Called when the admin saves the switch; remembers when it was turned on. */
    public static function setEnabled(bool $on): void
    {
        if ($on && ! self::enabled()) {
            Setting::put('driver_billing_enabled_at', now()->toIso8601String());
        }
        Setting::put('driver_billing_enabled', $on);
    }

    public function isBlocked(Driver $driver): bool
    {
        return self::enabled() && self::debtLimit() > 0 && $driver->balance() > self::debtLimit();
    }

    /** Charge the commission for a completed ride (once per ride). */
    public function chargeCommission(Ride $ride): ?DriverCharge
    {
        $pct = self::commissionPercent();
        if (! self::enabled() || $pct <= 0 || ! $ride->driver_id || ! $ride->final_fare) {
            return null;
        }

        $amount = (int) round($ride->final_fare * $pct / 100);
        if ($amount <= 0) {
            return null;
        }

        $charge = $this->create([
            'driver_id' => $ride->driver_id,
            'type' => 'commission',
            'ride_id' => $ride->id,
            'amount' => $amount,
            'note' => rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.')."% מנסיעה #{$ride->id}",
        ]);

        if ($charge) {
            $this->checkLimit($ride->driver);
        }

        return $charge;
    }

    /** Charge this month's subscription to every driver who owes it. Safe to run many times. */
    public function chargeSubscriptions(?Carbon $now = null): int
    {
        $now ??= now();
        $amount = self::subscription();
        $since = self::enabledSince();
        // Months follow Israel time; the database stores UTC.
        $monthStart = $now->copy()->tz('Asia/Jerusalem')->startOfMonth();
        $monthStartUtc = $monthStart->copy()->utc();
        if (! self::enabled() || $amount <= 0 || ($since && $since->gt($monthStart))) {
            return 0;
        }

        $period = $monthStart->format('Y-m');
        $count = 0;

        Driver::where('status', DriverStatus::Approved->value)
            ->where(fn ($q) => $q->whereNull('approved_at')->orWhere('approved_at', '<', $monthStartUtc))
            ->whereDoesntHave('charges', fn ($q) => $q->where('type', 'subscription')->where('period', $period))
            ->with('user')
            ->each(function (Driver $driver) use ($amount, $period, &$count) {
                if ($this->create(['driver_id' => $driver->id, 'type' => 'subscription', 'period' => $period, 'amount' => $amount, 'note' => "מנוי {$period}"])) {
                    $count++;
                    $this->checkLimit($driver);
                }
            });

        return $count;
    }

    /** Admin records money received from the driver (agorot, positive). */
    public function recordPayment(Driver $driver, int $amount, ?string $note = null, ?int $adminId = null): DriverCharge
    {
        return DriverCharge::create([
            'driver_id' => $driver->id,
            'type' => 'payment',
            'amount' => -abs($amount),
            'note' => $note,
            'created_by' => $adminId,
        ]);
    }

    /** Admin adds a charge (positive) or a credit (negative) by hand. */
    public function adjust(Driver $driver, int $amount, ?string $note = null, ?int $adminId = null): DriverCharge
    {
        return DriverCharge::create([
            'driver_id' => $driver->id,
            'type' => 'adjustment',
            'amount' => $amount,
            'note' => $note,
            'created_by' => $adminId,
        ]);
    }

    /** Over the limit: take the driver offline and tell the admin (once per crossing). */
    private function checkLimit(?Driver $driver): void
    {
        if (! $driver || self::debtLimit() <= 0) {
            return;
        }
        $balance = $driver->balance();
        if ($balance <= self::debtLimit()) {
            return;
        }

        $driver->forceFill(['is_online' => false])->save();

        $last = $driver->charges()->latest('id')->first();
        $before = $balance - (int) $last?->amount;
        if ($before <= self::debtLimit()) {
            $driver->loadMissing('user');
            AdminAlert::create([
                'type' => 'driver_debt',
                'title' => "נהג עבר את תקרת החוב: {$driver->user?->name} ({$driver->user?->phone})",
                'body' => 'חוב של ₪'.number_format($balance / 100, 2).'. הנהג לא יכול להתחבר ולהציע מחירים עד שישלם.',
                'driver_id' => $driver->id,
            ]);
        }
    }

    private function create(array $attributes): ?DriverCharge
    {
        try {
            return DriverCharge::create($attributes);
        } catch (UniqueConstraintViolationException) {
            return null; // already charged
        }
    }
}
