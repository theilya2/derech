<?php
/*
 * End-to-end check of a full ride against the running API, from inside the web container:
 *   docker compose -f deploy/compose.yaml exec -T web php < deploy/scripts/e2e-check.php
 * Passenger logs in and books, a test driver applies, gets approved (as in /admin),
 * goes online and bids, the passenger picks the bid, the driver completes the ride,
 * payment (cash, then Bit) is marked paid, and both sides rate. Test accounts use
 * the phones 0509990001 / 0509990002 and stay behind (reset-users.php removes them).
 * Exit code 0 = everything passed.
 */
chdir('/var/www/html');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Driver;
use App\Models\User;
use Illuminate\Support\Facades\Http;

const BASE = 'http://localhost:8080/api/v1';
$failed = 0;

function step(string $name, bool $ok, $detail = ''): void
{
    global $failed;
    if (! $ok) $failed++;
    echo ($ok ? 'PASS ' : 'FAIL ').$name.($ok || $detail === '' ? '' : '  -> '.(is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE)))."\n";
}

function api(?string $token = null)
{
    $r = Http::acceptJson()->timeout(20)->baseUrl(BASE);
    return $token ? $r->withToken($token) : $r;
}

function login(string $phone, string $name): ?string
{
    // Test accounts get a random password each run (reset-users.php removes them afterwards).
    $password = bin2hex(random_bytes(12));
    \App\Models\User::where('phone', \App\Services\PhoneNumber::normalize($phone))->first()?->update(['password' => $password]);
    $r = api()->post('auth/register', ['phone' => $phone, 'name' => $name, 'password' => $password, 'device_name' => 'e2e-check']);
    if ($r->status() === 422) {
        $r = api()->post('auth/login', ['phone' => $phone, 'password' => $password, 'device_name' => 'e2e-check']);
    }
    step("login $phone: token", $r->successful() && $r->json('token'), $r->body());
    return $r->json('token');
}

function finish(): never
{
    global $failed;
    echo $failed ? "\nRESULT: $failed FAILED\n" : "\nRESULT: ALL PASSED\n";
    exit($failed ? 1 : 0);
}

$health = Http::timeout(10)->get('http://localhost:8080/up');
step('server health', $health->successful(), $health->status());

$pTok = login('0509990001', 'נוסע בדיקה');
$dTok = login('0509990002', 'נהג בדיקה');
if (! $pTok || ! $dTok) finish();

// Driver applies (two small licence photos), admin approves.
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$apply = api($dTok)
    ->attach('license_front', $png, 'front.png')
    ->attach('license_back', $png, 'back.png')
    ->post('driver/apply', [
        'name' => 'נהג בדיקה', 'type' => 'taxi', 'id_number' => '123456782',
        'license_number' => 'E2E-1', 'license_issued_at' => '2015-01-01', 'taxi_license_number' => 'T-E2E-1',
        'vehicle_make' => 'Skoda', 'vehicle_model' => 'Octavia', 'vehicle_color' => 'צהוב',
        'vehicle_year' => '2022', 'plate_number' => '00-000-00', 'insurance_expires_at' => now()->addYear()->toDateString(),
    ]);
$already = $apply->status() === 422 && str_contains($apply->body(), 'driver');
step('driver: apply with licence photos', $apply->successful() || $already, $apply->body());

$driver = Driver::whereHas('user', fn ($q) => $q->where('phone', 'like', '%509990002'))->first();
step('driver: application saved', (bool) $driver);
if (! $driver) finish();
$driver->forceFill(['status' => 'approved', 'approved_at' => now(), 'admin_note' => null, 'warnings_count' => 0])->save();
step('driver: approved (same as the /admin button)', $driver->fresh()->isApproved());

$on = api($dTok)->post('driver/online', ['online' => true]);
step('driver: go online', $on->successful(), $on->body());
$loc = api($dTok)->post('driver/location', ['lat' => 32.0760, 'lng' => 34.7750, 'heading' => 90]);
step('driver: send location', $loc->successful(), $loc->body());

$trip = [
    'pickup' => ['lat' => 32.0753, 'lng' => 34.7748, 'address' => 'בדיקה: דיזנגוף סנטר'],
    'dropoff' => ['lat' => 32.0745, 'lng' => 34.7920, 'address' => 'בדיקה: עזריאלי'],
];

foreach (['cash' => 4500, 'bit' => 3900] as $method => $price) {
    echo "\n-- ride paid by $method --\n";
    $est = api($pTok)->post('rides/estimate', $trip);
    step('passenger: price estimate', $est->successful(), $est->body());

    $book = api($pTok)->post('rides', $trip + ['payment_method' => $method]);
    $rideId = $book->json('data.id');
    step('passenger: order ride', $book->status() === 201 && $rideId, $book->body());
    if (! $rideId) continue;

    $open = api($dTok)->get('driver/open-rides');
    step('driver: sees the ride', collect($open->json('data'))->pluck('id')->contains($rideId), $open->body());

    $bid = api($dTok)->post("driver/rides/$rideId/bid", ['amount' => $price]);
    $bidId = $bid->json('data.id');
    step("driver: offers ₪".($price / 100), $bid->successful() && $bidId, $bid->body());

    $bids = api($pTok)->get("rides/$rideId/bids");
    step('passenger: sees the offer', collect($bids->json('data'))->pluck('id')->contains($bidId), $bids->body());

    $pick = api($pTok)->post("rides/$rideId/bids/$bidId/accept");
    step('passenger: picks the offer', $pick->successful() && $pick->json('data.status') === 'accepted' && $pick->json('data.driver.id') === $driver->id, $pick->body());

    $cur = api($dTok)->get('driver/rides/current');
    step('driver: ride is assigned to them', $cur->successful() && $cur->json('data.id') === $rideId, $cur->body());

    foreach (['arrived', 'in_progress', 'completed'] as $s) {
        $r = api($dTok)->post("driver/rides/$rideId/status", ['status' => $s]);
        step("driver: status $s", $r->successful() && $r->json('data.status') === $s, $r->body());
    }

    $done = api($pTok)->get("rides/$rideId");
    step('passenger: ride completed', $done->json('data.status') === 'completed', $done->body());
    step('passenger: price is the agreed offer', $done->json('data.final_fare') === $price, $done->body());
    step("payment: $method marked paid", $done->json('data.payment_method') === $method && $done->json('data.payment_status') === 'paid', $done->body());

    $pr = api($pTok)->post("rides/$rideId/rate", ['stars' => 5, 'comment' => 'בדיקה']);
    step('passenger: rates driver', $pr->successful(), $pr->body());
    $dr = api($dTok)->post("driver/rides/$rideId/rate", ['stars' => 5]);
    step('driver: rates passenger', $dr->successful(), $dr->body());
}

echo "\n";
$earn = api($dTok)->get('driver/earnings');
step('driver: earnings screen', $earn->successful(), $earn->body());
echo '       earnings: '.$earn->body()."\n";
$hist = api($pTok)->get('rides');
step('passenger: ride history', $hist->successful() && count($hist->json('data') ?? []) >= 2, $hist->body());
$off = api($dTok)->post('driver/online', ['online' => false]);
step('driver: go offline', $off->successful(), $off->body());

finish();
