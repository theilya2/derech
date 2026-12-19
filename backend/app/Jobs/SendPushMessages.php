<?php

namespace App\Jobs;

use App\Models\PushToken;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Posts up to 100 notifications to the Expo push service in one request. */
class SendPushMessages implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    /** @param  list<array<string, mixed>>  $messages */
    public function __construct(public array $messages) {}

    public function handle(): void
    {
        $request = Http::acceptJson()->asJson()->timeout(15);
        if ($token = config('services.expo_push.access_token')) {
            $request = $request->withToken($token);
        }

        $response = $request->post(config('services.expo_push.url'), $this->messages);
        if ($response->serverError() || $response->status() === 429) {
            $response->throw(); // the queue retries
        }
        if (! $response->successful()) {
            Log::warning('Push request refused', ['status' => $response->status(), 'body' => $response->body()]);

            return;
        }

        // One ticket per message, in the same order.
        foreach ((array) $response->json('data', []) as $i => $ticket) {
            if (($ticket['status'] ?? null) !== 'error') {
                continue;
            }
            $error = $ticket['details']['error'] ?? null;
            $to = $this->messages[$i]['to'] ?? null;
            if ($error === 'DeviceNotRegistered' && $to) {
                // The app was removed or the token replaced: stop sending to it.
                PushToken::where('token', $to)->delete();
            } else {
                Log::warning('Push not sent', ['error' => $error, 'message' => $ticket['message'] ?? null]);
            }
        }
    }
}
