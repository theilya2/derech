<?php
/*
 * Remove every passenger and driver (and their rides, offers, tokens and licence photos)
 * before launch. Admin accounts and all settings stay. Dry run by default:
 *   docker compose -f deploy/compose.yaml exec -T web php < deploy/scripts/reset-users.php
 * To really delete, set RESET_CONFIRM=yes:
 *   docker compose -f deploy/compose.yaml exec -T -e RESET_CONFIRM=yes web php < deploy/scripts/reset-users.php
 * Take a pg_dump backup first.
 */
chdir('/var/www/html');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

$admins = DB::table('users')->where('role', 'admin')->pluck('id');
$others = DB::table('users')->where('role', '!=', 'admin')->pluck('id');
$adminDrivers = DB::table('drivers')->whereIn('user_id', $admins)->pluck('id');

$count = fn () => [
    'admins (kept)' => $admins->count(),
    'users to delete' => DB::table('users')->where('role', '!=', 'admin')->count(),
    'drivers to delete' => DB::table('drivers')->whereNotIn('user_id', $admins)->count(),
    'rides' => DB::table('rides')->count(),
    'ride_bids' => DB::table('ride_bids')->count(),
    'admin_alerts' => DB::table('admin_alerts')->count(),
    'driver_charges' => DB::table('driver_charges')->count(),
    'otp_codes' => DB::table('otp_codes')->count(),
    'settings (kept)' => DB::table('settings')->count(),
];

echo "Before:\n";
foreach ($count() as $k => $v) echo "  $k: $v\n";
echo '  admin phones: '.DB::table('users')->where('role', 'admin')->pluck('phone')->map(fn ($p) => substr((string) $p, 0, 3).'***'.substr((string) $p, -2))->join(', ')."\n";

if (getenv('RESET_CONFIRM') !== 'yes') {
    echo "\nDry run, nothing deleted. Run again with RESET_CONFIRM=yes to delete.\n";
    exit(0);
}
if ($admins->isEmpty()) {
    echo "\nNo admin account found, stopping so the panel stays reachable.\n";
    exit(1);
}

DB::transaction(function () use ($admins, $others) {
    // Rides belong to passengers and drivers; ratings and offers go with them.
    DB::table('rides')->delete();
    DB::table('admin_alerts')->delete();
    DB::table('driver_charges')->delete();
    DB::table('otp_codes')->delete();
    DB::table('personal_access_tokens')->where('tokenable_type', App\Models\User::class)->whereIn('tokenable_id', $others)->delete();
    DB::table('sessions')->whereIn('user_id', $others)->delete();
    DB::table('drivers')->whereNotIn('user_id', $admins)->delete();
    DB::table('users')->where('role', '!=', 'admin')->delete();
});

foreach ($others as $id) {
    Storage::disk('local')->deleteDirectory("driver-licenses/$id");
}

echo "\nDeleted. After:\n";
foreach ($count() as $k => $v) echo "  $k: $v\n";
